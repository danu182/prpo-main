<?php

namespace App\Services;

use App\Models\BillRequest;
use App\Models\DocumentApproval;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\VendorInvoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webklex\PDFMerger\Facades\PDFMergerFacade;

class BprPrintService
{
    /**
     * Render BPR ke browser (stream PDF) secara terpusat untuk semua modul.
     */
    public static function stream(
        string $module,
        string $slug,
        string $type = 'digital',
        string $format = 'standar',
        bool $withAttachments = false
    ) {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', 300);

        $module = strtolower($module);
        $type   = in_array($type, ['digital', 'manual', 'hybrid']) ? $type : 'digital';
        $format = in_array($format, ['standar', 'detail']) ? $format : 'standar';

        $bpr = self::resolveModuleData($module, $slug);

        $pdf = Pdf::loadView('prints.bpr', [
            'bpr'    => $bpr,
            'type'   => $type,
            'format' => $format,
        ])->setPaper('a4', 'portrait');

        $safeDocNo   = str_replace(['/', '\\'], '_', $bpr['doc_number']);
        $formatLabel = ucfirst($format);
        $typeLabel   = ucfirst($type);

        if (!$withAttachments) {
            return $pdf->stream("BPR_{$formatLabel}_{$typeLabel}_{$safeDocNo}.pdf");
        }

        return self::mergeWithAttachments($pdf, $bpr['attachments'], "BPR_{$formatLabel}_{$typeLabel}_Lampiran_{$safeDocNo}.pdf");
    }

    /**
     * Menghasilkan objek DomPDF BPR mentah (untuk digabung ke dalam Bundle PO / Invoice).
     */
    public static function renderBprPdf(
        string $module,
        string $slug,
        string $type = 'digital',
        string $format = 'standar'
    ) {
        $module = strtolower($module);
        $type   = in_array($type, ['digital', 'manual', 'hybrid']) ? $type : 'digital';
        $format = in_array($format, ['standar', 'detail']) ? $format : 'standar';

        $bpr = self::resolveModuleData($module, $slug);

        return Pdf::loadView('prints.bpr', [
            'bpr'    => $bpr,
            'type'   => $type,
            'format' => $format,
        ])->setPaper('a4', 'portrait');
    }

    /**
     * Pemilih mapper sesuai nama modul.
     */
    private static function resolveModuleData(string $module, string $slug): array
    {
        return match ($module) {
            'opex', 'bills', 'payments' => self::mapFromOpex($slug),
            'po', 'purchase-orders'     => self::mapFromPo($slug),
            'inv', 'vendor-invoices'    => self::mapFromVendorInvoice($slug),
            default                     => abort(404, "Modul cetak BPR [{$module}] tidak dikenali."),
        };
    }

    /**
     * Mapper 1: Dari Tagihan OPEX (BillRequest)
     */
    /**
     * Mapper 1: Dari Tagihan OPEX (BillRequest)
     */
    private static function mapFromOpex(string $billNumber): array
    {
        $bill = BillRequest::with([
            'items.item',
            'company',
            'user.department',
            'payments.paymentMethod',
            'charges.chargeType',
            'discounts.discountType',
            'status',
        ])->where('bill_number', $billNumber)->firstOrFail();

        $approvals = DocumentApproval::with(['role'])
            ->where('document_id', $bill->id)
            ->whereIn('document_type', ['App\Models\BillRequest', 'OPEX', 'BillRequest', get_class($bill)])
            ->orderBy('step_order', 'asc')
            ->get();

        $attachments = [];
        if (Schema::hasTable('bill_attachments')) {
            foreach (DB::table('bill_attachments')->where('bill_request_id', $bill->id)->get() as $att) {
                $attachments[] = [
                    'path' => storage_path('app/public/' . ltrim($att->file_path, '/')),
                    'name' => $att->file_name ?? 'Lampiran Tagihan',
                ];
            }
        }
        if (Schema::hasTable('payment_attachments') && $bill->payments->count() > 0) {
            $payAtts = DB::table('payment_attachments')
                ->whereIn('bill_payment_id', $bill->payments->pluck('id')->toArray())
                ->get();
            foreach ($payAtts as $att) {
                $attachments[] = [
                    'path' => storage_path('app/public/' . ltrim($att->file_path, '/')),
                    'name' => 'Bukti_Bayar_' . ($att->file_name ?? ''),
                ];
            }
        }

        $items = $bill->items->map(function ($it) {
            $gross  = (float) $it->subtotal ?: ((float) $it->qty * (float) $it->price);
            $satuan = 'LS';
            if ($it->item) {
                $namaSatuan = optional($it->item->uom)->name ?? optional($it->item->unit)->name ?? $it->item->uom_code ?? 'LS';
                $pecah      = explode(' - ', $namaSatuan);
                $satuan     = trim(end($pecah));
            }
            return [
                'code'            => optional($it->item)->code ?? '-',
                'name'            => $it->name,
                'description'     => $it->description,
                'qty'             => (float) $it->qty,
                'uom'             => $satuan,
                'price'           => (float) $it->price,
                'gross'           => $gross,
                'discount_amount' => (float) ($it->discount_amount ?? 0),
                'tax_amount'      => (float) ($it->tax_amount ?? 0),
                'total'           => (float) $it->amount,
            ];
        })->toArray();

        $charges = $bill->charges->map(fn($c) => [
            'name'   => optional($c->chargeType)->name ?? 'Biaya Tambahan',
            'note'   => $c->note,
            'amount' => (float) $c->amount,
        ])->toArray();

        $discounts = $bill->discounts->map(fn($d) => [
            'name'   => optional($d->discountType)->name ?? 'Potongan',
            'note'   => $d->note,
            'amount' => (float) $d->amount,
        ])->toArray();

        // Ekstrak label periode dari description [Periode: ...] dan bersihkan catatan
        $rawDesc     = (string) ($bill->description ?? '');
        $periodLabel = null;

        if (preg_match('/\[Periode:\s*([^\]]+)\]/i', $rawDesc, $matches)) {
            $periodLabel = trim($matches[1]);
        } elseif ($bill->invoice_date) {
            // Fallback untuk data tagihan lama
            $periodLabel = \Carbon\Carbon::parse($bill->invoice_date)
                ->addMonths($bill->period_offset ?? 0)
                ->translatedFormat('F Y');
        }

        $cleanNotes = trim(preg_replace('/\[Periode:\s*[^\]]+\]/i', '', $rawDesc));

        return [
            'module_label'     => 'OPERATIONAL EXPENSE (OPEX)',
            'doc_number'       => $bill->bill_number,
            'doc_date'         => $bill->invoice_date,
            'due_date'         => $bill->due_date,
            'created_at'       => $bill->created_at,
            'period_label'     => $periodLabel,
            'vendor_invoice'   => $bill->vendor_invoice_number,
            'account_number'   => $bill->account_number,
            'company'          => $bill->company,
            'vendor_name'      => $bill->vendor_name,
            'vendor_sub_name'  => null,
            'currency'         => $bill->currency ?? 'IDR',
            'title'            => $bill->title,
            'notes'            => $cleanNotes !== '' ? $cleanNotes : null,
            'creator'          => $bill->user,
            'status_name'      => optional($bill->status)->name ?? 'PENDING',
            'status_slug'      => strtolower(optional($bill->status)->slug ?? 'pending'),
            'items'            => $items,
            'charges'          => $charges,
            'discounts'        => $discounts,
            'subtotal'         => (float) $bill->subtotal,
            'total_discount'   => (float) $bill->total_discount,
            'total_tax'        => (float) $bill->total_tax,
            'total_charge'     => (float) $bill->total_charge,
            'grand_total'      => (float) $bill->amount,
            'approvals'        => $approvals,
            'attachments'      => $attachments,
        ];
    }

    /**
     * Mapper 2: Dari Purchase Order (PO)
     */
    private static function mapFromPo(string $poNumber): array
    {
        $po = PurchaseOrder::with([
            'items.item.uom',
            'company',
            'billToCompany',
            'vendor',
            'creator.department',
            'attachments',
            'status',
        ])->where('po_number', $poNumber)->firstOrFail();

        $approvals = DocumentApproval::with(['role'])
            ->where('document_id', $po->id)
            ->whereIn('document_type', ['App\Models\PurchaseOrder', 'PO', 'PurchaseOrder', get_class($po)])
            ->orderBy('step_order', 'asc')
            ->get();

        $calcGross = 0;
        $calcDisc  = 0;
        $calcTax   = 0;

        $items = $po->items->map(function ($it) use (&$calcGross, &$calcDisc, &$calcTax) {
            $qty   = (float) ($it->qty_ordered ?? $it->qty ?? 1);
            $price = (float) ($it->unit_price ?? $it->price ?? 0);
            $gross = $qty * $price;
            $disc  = (float) ($it->discount_amount ?? 0);
            $tax   = (float) ($it->tax_amount ?? 0);
            $total = $gross - $disc + $tax;

            $calcGross += $gross;
            $calcDisc  += $disc;
            $calcTax   += $tax;

            $uomText = trim(preg_replace('/ \[PO\]| \[PR\]| \[GR\]/i', '', (string) ($it->uom ?? '')));
            if ($uomText === '') {
                $uomText = optional(optional($it->item)->uom)->name ?? 'Unit';
            }

            return [
                'code'            => optional($it->item)->code ?? '-',
                'name'            => $it->item_name ?? optional($it->item)->name ?? '-',
                'description'     => $it->description ?? $it->notes ?? null,
                'qty'             => $qty,
                'uom'             => $uomText,
                'price'           => $price,
                'gross'           => $gross,
                'discount_amount' => $disc,
                'tax_amount'      => $tax,
                'total'           => $total,
            ];
        })->toArray();

        $charges = DB::table('purchase_order_charges')
            ->where('purchase_order_id', $po->id)
            ->get()
            ->map(fn($c) => [
                'name'   => $c->name ?? 'Biaya Tambahan',
                'note'   => $c->note ?? null,
                'amount' => (float) $c->amount,
            ])->toArray();

        $discounts = DB::table('purchase_order_discounts')
            ->where('purchase_order_id', $po->id)
            ->get()
            ->map(fn($d) => [
                'name'   => $d->name ?? 'Potongan PO',
                'note'   => $d->note ?? null,
                'amount' => (float) $d->amount,
            ])->toArray();

        $attachments = [];
        if ($po->attachments) {
            foreach ($po->attachments as $att) {
                $attachments[] = [
                    'path' => storage_path('app/public/' . ltrim($att->file_path, '/')),
                    'name' => $att->file_name ?? 'Lampiran Header PO',
                ];
            }
        }
        $poItemIds = $po->items->pluck('id')->toArray();
        if (!empty($poItemIds)) {
            $itemAtts = DB::table('purchase_order_item_attachments')
                ->whereIn('purchase_order_item_id', $poItemIds)
                ->get();
            foreach ($itemAtts as $att) {
                $attachments[] = [
                    'path' => storage_path('app/public/' . ltrim($att->file_path, '/')),
                    'name' => $att->file_name ?? 'Lampiran Item PO',
                ];
            }
        }

        $companyObj = $po->company ?? $po->billToCompany;
        $subtotal   = (float) ($po->subtotal ?? 0) > 0 ? (float) $po->subtotal : $calcGross;
        $totalDisc  = (float) ($po->discount_total ?? 0) > 0 ? (float) $po->discount_total : $calcDisc;
        $totalTax   = (float) ($po->tax_total ?? 0) > 0 ? (float) $po->tax_total : $calcTax;
        $totalChg   = (float) ($po->charge_total ?? collect($charges)->sum('amount'));
        $grandTotal = (float) ($po->grand_total ?? 0) > 0
            ? (float) $po->grand_total
            : max(0, $subtotal - $totalDisc + $totalTax + $totalChg - collect($discounts)->sum('amount'));

        return [
            'module_label'     => 'PURCHASE ORDER (PROCUREMENT)',
            'doc_number'       => $po->po_number,
            'doc_date'         => $po->po_date ?? $po->created_at,
            'due_date'         => $po->due_date ?? $po->delivery_date ?? null,
            'created_at'       => $po->created_at,
            'period_label'     => null,
            'vendor_invoice'   => $po->invoice_number ?? null,
            'account_number'   => $po->account_number ?? optional($po->vendor)->bank_account ?? null,
            'company'          => $companyObj,
            'vendor_name'      => optional($po->vendor)->name ?? '-',
            'vendor_sub_name'  => $po->vendor_sub_name ?? null,
            'currency'         => $po->currency ?? 'IDR',
            'title'            => 'Purchase Order - ' . (optional($po->vendor)->name ?? ''),
            'notes'            => $po->notes,
            'creator'          => $po->creator,
            'status_name'      => optional($po->status)->name ?? 'ISSUED',
            'status_slug'      => strtolower(optional($po->status)->slug ?? 'issued'),
            'items'            => $items,
            'charges'          => $charges,
            'discounts'        => $discounts,
            'subtotal'         => $subtotal,
            'total_discount'   => $totalDisc,
            'total_tax'        => $totalTax,
            'total_charge'     => $totalChg,
            'grand_total'      => $grandTotal,
            'approvals'        => $approvals,
            'attachments'      => $attachments,
        ];
    }

    /**
     * Mapper 3: Dari Vendor Invoice (A/P)
     */
    private static function mapFromVendorInvoice(string $invoiceNumber): array
    {
        $inv = VendorInvoice::with([
            'items.item.uom',
            'company',
            'vendor',
            'purchaseOrder.company',
            'goodsReceipt',
            'creator.department',
            'attachments',
            'payments.attachments',
            'payments.bank',
            'status',
        ])->where('invoice_number', $invoiceNumber)->firstOrFail();

        $attachments = [];
        foreach ($inv->attachments as $att) {
            $attachments[] = [
                'path' => storage_path('app/public/' . ltrim($att->file_path, '/')),
                'name' => ($att->document_type ? "[{$att->document_type}] " : '') . $att->file_name,
            ];
        }
        foreach ($inv->payments as $pay) {
            foreach ($pay->attachments as $att) {
                $attachments[] = [
                    'path' => storage_path('app/public/' . ltrim($att->file_path, '/')),
                    'name' => "Bukti_Bayar_{$pay->payment_number}_" . $att->file_name,
                ];
            }
        }

        $items = $inv->items->map(function ($it) {
            $grItem = $it->goods_receipt_item_id ? GoodsReceiptItem::find($it->goods_receipt_item_id) : null;
            $poItem = ($grItem && $grItem->purchase_order_item_id) ? PurchaseOrderItem::find($grItem->purchase_order_item_id) : null;

            $masterName   = optional($it->item)->name ?? '-';
            $specificName = optional($grItem)->item_name ?? optional($poItem)->item_name ?? $masterName;

            $uomText = trim(preg_replace('/ \[PO\]| \[PR\]| \[GR\]/i', '', (string) (optional($poItem)->uom ?? '')));
            if ($uomText === '') {
                $uomText = optional(optional($it->item)->uom)->name ?? 'Unit';
            }

            $qty   = (float) $it->qty_invoiced;
            $price = (float) $it->price;
            $gross = $qty * $price;
            $disc  = (float) ($it->discount_amount ?? 0);
            $tax   = (float) ($it->tax_amount ?? 0);

            $refParts = [];
            if ($poItem && $poItem->purchaseOrder) {
                $refParts[] = 'PO: ' . $poItem->purchaseOrder->po_number;
            }
            if ($grItem && $grItem->goodsReceipt) {
                $refParts[] = 'GR: ' . $grItem->goodsReceipt->gr_number;
            }

            return [
                'code'            => optional($it->item)->code ?? '-',
                'name'            => $specificName,
                'description'     => !empty($refParts) ? implode(' | ', $refParts) : null,
                'qty'             => $qty,
                'uom'             => $uomText,
                'price'           => $price,
                'gross'           => $gross,
                'discount_amount' => $disc,
                'tax_amount'      => $tax,
                'total'           => (float) $it->subtotal,
            ];
        })->toArray();

        $discounts = [];
        if ((float) ($inv->global_discount_total ?? 0) > 0) {
            $discounts[] = [
                'name'   => 'Diskon Global (PO)',
                'note'   => null,
                'amount' => (float) $inv->global_discount_total,
            ];
        }
        if ((float) ($inv->extra_discount_total ?? 0) > 0) {
            $discounts[] = [
                'name'   => 'Potongan Tambahan',
                'note'   => null,
                'amount' => (float) $inv->extra_discount_total,
            ];
        }

        $accountNumber = optional($inv->purchaseOrder)->account_number
            ?? optional($inv->vendor)->bank_account
            ?? optional($inv->vendor)->account_number
            ?? null;

        if (empty($accountNumber) && $inv->vendor && !empty($inv->vendor->bank_name)) {
            $accountNumber = $inv->vendor->bank_name;
        }

        $approvals = collect();
        if ($inv->purchase_order_id) {
            $approvals = DocumentApproval::with(['role'])
                ->where('document_id', $inv->purchase_order_id)
                ->whereIn('document_type', ['App\Models\PurchaseOrder', 'PO', 'PurchaseOrder'])
                ->orderBy('step_order', 'asc')
                ->get();
        }

        $companyObj = $inv->company ?? optional($inv->purchaseOrder)->company;
        $poRef      = optional($inv->purchaseOrder)->po_number;

        return [
            'module_label'     => 'VENDOR INVOICE (ACCOUNTS PAYABLE)',
            'doc_number'       => $inv->invoice_number,
            'doc_date'         => $inv->invoice_date,
            'due_date'         => $inv->due_date,
            'created_at'       => $inv->created_at,
            'period_label'     => null,
            'vendor_invoice'   => $inv->vendor_invoice_number,
            'account_number'   => $accountNumber,
            'company'          => $companyObj,
            'vendor_name'      => optional($inv->vendor)->name ?? '-',
            'vendor_sub_name'  => optional($inv->purchaseOrder)->vendor_sub_name,
            'currency'         => optional($inv->purchaseOrder)->currency ?? 'IDR',
            'title'            => 'Tagihan Vendor' . ($poRef ? " (Ref PO: {$poRef})" : ''),
            'notes'            => $inv->notes,
            'creator'          => $inv->creator,
            'status_name'      => optional($inv->status)->name ?? 'DRAFT',
            'status_slug'      => strtolower(optional($inv->status)->slug ?? 'draft'),
            'items'            => $items,
            'charges'          => [],
            'discounts'        => $discounts,
            'subtotal'         => (float) $inv->subtotal,
            'total_discount'   => (float) (($inv->item_discount_total ?? 0) + ($inv->global_discount_total ?? 0) + ($inv->extra_discount_total ?? 0)),
            'total_tax'        => (float) $inv->tax_amount,
            'total_charge'     => (float) $inv->charge_total,
            'grand_total'      => (float) $inv->grand_total,
            'approvals'        => $approvals,
            'attachments'      => $attachments,
        ];
    }

    /**
     * Penggabung PDF & Gambar Lampiran (Universal Smart Merger + Auto Cleanup)
     */
    private static function mergeWithAttachments($pdf, array $files, string $downloadFilename)
    {
        $tempDir = storage_path('app/public/temp_pdf');
        if (!file_exists($tempDir)) {
            mkdir($tempDir, 0777, true);
        }

        // Bersihkan otomatis sisa file temp yang lebih dari 1 jam (jika ada)
        foreach (glob($tempDir . '/*.pdf') as $oldFile) {
            if (is_file($oldFile) && (time() - filemtime($oldFile)) > 3600) {
                @unlink($oldFile);
            }
        }

        $tempFiles = [];

        try {
            $tempMainPath = $tempDir . '/bpr_main_' . uniqid() . '.pdf';
            file_put_contents($tempMainPath, $pdf->output());
            $tempFiles[] = $tempMainPath;

            $merger = PDFMergerFacade::init();
            $merger->addPDF($tempMainPath, 'all');

            if (count($files) > 0) {
                foreach ($files as $file) {
                    $path = $file['path'];
                    $name = $file['name'];

                    if (!file_exists($path)) {
                        $errPdf  = Pdf::loadHTML("<div style='border:2px solid #dc3545;padding:24px;text-align:center;font-family:sans-serif;margin-top:40px;'><h3 style='color:#dc3545;'>File Fisik Tidak Ditemukan</h3><p>Lampiran <b>{$name}</b> tidak ditemukan di server.</p></div>")->setPaper('a4', 'portrait');
                        $errPath = $tempDir . '/err_' . uniqid() . '.pdf';
                        file_put_contents($errPath, $errPdf->output());
                        $merger->addPDF($errPath, 'all');
                        $tempFiles[] = $errPath;
                        continue;
                    }

                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

                    if ($ext === 'pdf') {
                        try {
                            $fpdi = new \setasign\Fpdi\Fpdi();
                            $fpdi->setSourceFile($path);
                            $merger->addPDF($path, 'all');
                        } catch (\Exception $e) {
                            $infoPdf  = Pdf::loadHTML("<div style='border:2px solid #0d6efd;padding:24px;text-align:center;font-family:sans-serif;margin-top:40px;'><h3 style='color:#0d6efd;'>Lampiran PDF Terenkripsi</h3><p>Berkas: <b>{$name}</b></p><p>Silakan unduh file asli langsung melalui sistem.</p></div>")->setPaper('a4', 'portrait');
                            $infoPath = $tempDir . '/info_' . uniqid() . '.pdf';
                            file_put_contents($infoPath, $infoPdf->output());
                            $merger->addPDF($infoPath, 'all');
                            $tempFiles[] = $infoPath;
                        }
                    } elseif (in_array($ext, ['jpg', 'jpeg', 'png'])) {
                        $base64  = 'data:' . mime_content_type($path) . ';base64,' . base64_encode(file_get_contents($path));
                        $imgPdf  = Pdf::loadHTML("<html><body style='margin:0;padding:20px;text-align:center;'><div style='font-family:sans-serif;font-size:10pt;color:#64748b;margin-bottom:10px;'>Lampiran: {$name}</div><img src='{$base64}' style='max-width:100%;max-height:980px;object-fit:contain;'></body></html>")->setPaper('a4', 'portrait');
                        $imgPath = $tempDir . '/img_' . uniqid() . '.pdf';
                        file_put_contents($imgPath, $imgPdf->output());
                        $merger->addPDF($imgPath, 'all');
                        $tempFiles[] = $imgPath;
                    }
                }
            } else {
                $emptyPdf  = Pdf::loadHTML("<div style='border:2px solid #f59e0b;padding:24px;text-align:center;font-family:sans-serif;margin-top:40px;'><h3 style='color:#d97706;'>Tidak Ada Lampiran</h3><p>Dokumen ini belum memiliki file lampiran di server.</p></div>")->setPaper('a4', 'portrait');
                $emptyPath = $tempDir . '/empty_' . uniqid() . '.pdf';
                file_put_contents($emptyPath, $emptyPdf->output());
                $merger->addPDF($emptyPath, 'all');
                $tempFiles[] = $emptyPath;
            }

            $merger->merge();
            $finalOutput = $merger->output();

            return response($finalOutput)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', "inline; filename=\"{$downloadFilename}\"");
        } finally {
            // Dijamin tetap dieksekusi meskipun terjadi error di tengah proses!
            foreach ($tempFiles as $tmp) {
                if (file_exists($tmp)) {
                    @unlink($tmp);
                }
            }
        }
    }
}
