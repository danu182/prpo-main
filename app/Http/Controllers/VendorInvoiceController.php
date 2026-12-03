<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\GoodsReceipt;
use App\Models\VendorInvoice;
use App\Models\VendorInvoiceItem;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;
use App\Services\DocumentNumberService;
use PDF;

class VendorInvoiceController extends Controller
{
    // ==========================================
    // 1. GENERATE NOMOR INVOICE (PAKAI STRIP)
    // ==========================================


    // ==========================================
    // 2. TAMPILKAN INDEX & MODAL GR (DENGAN FILTER LENGKAP)
    // ==========================================
    public function index(\Illuminate\Http\Request $request)
    {
        $search      = trim((string) $request->input('search', ''));
        $vendorId    = $request->input('vendor_id');
        $statusSlug  = $request->input('status');
        $dueDateFrom = $request->input('due_date_from');
        $dueDateTo   = $request->input('due_date_to');

        $invoices = VendorInvoice::with(['vendor', 'purchaseOrder', 'status', 'payments'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('invoice_number', 'like', "%{$search}%")
                      ->orWhere('vendor_invoice_number', 'like', "%{$search}%")
                      ->orWhereHas('vendor', function ($qVendor) use ($search) {
                          $qVendor->where('name', 'like', "%{$search}%");
                      })
                      ->orWhereHas('purchaseOrder', function ($qPo) use ($search) {
                          $qPo->where('po_number', 'like', "%{$search}%")
                              ->orWhere('vendor_sub_name', 'like', "%{$search}%");
                      });
                });
            })
            ->when(!empty($vendorId), function ($query) use ($vendorId) {
                $query->where('vendor_id', $vendorId);
            })
            ->when(!empty($statusSlug), function ($query) use ($statusSlug) {
                if ($statusSlug === 'overdue') {
                    // Filter khusus tagihan yang belum lunas dan sudah lewat jatuh tempo
                    $query->whereDate('due_date', '<', now()->toDateString())
                          ->whereHas('status', function ($qStatus) {
                              $qStatus->whereNotIn('slug', ['paid', 'canceled', 'cancelled']);
                          });
                } else {
                    $query->whereHas('status', function ($qStatus) use ($statusSlug) {
                        $qStatus->where('slug', $statusSlug);
                    });
                }
            })
            ->when(!empty($dueDateFrom), function ($query) use ($dueDateFrom) {
                $query->whereDate('due_date', '>=', $dueDateFrom);
            })
            ->when(!empty($dueDateTo), function ($query) use ($dueDateTo) {
                $query->whereDate('due_date', '<=', $dueDateTo);
            })
            ->latest()
            ->paginate(10)
            ->withQueryString();


        // Data Master untuk Dropdown Filter
        $vendors = \App\Models\Vendor::orderBy('name', 'asc')->get();
        $statuses = \App\Models\Status::where('type', 'INV')
            ->orderBy('id', 'asc')
            ->get();

        // Data GR yang siap ditagihkan (untuk Modal Buat Tagihan Baru)
        $readyGrs = GoodsReceipt::with(['po.vendor', 'po.company', 'receiver'])
            ->whereDoesntHave('vendorInvoice')
            ->latest()
            ->get();

        return view('vendor_invoices.index', compact(
            'invoices',
            'readyGrs',
            'vendors',
            'statuses',
            'search',
            'vendorId',
            'statusSlug',
            'dueDateFrom',
            'dueDateTo'
        ));
    }

    // ==========================================
    // 3. CREATE INVOICE BERDASARKAN GR (SINGLE)
    // ==========================================
    public function createFromGr($grSlug)
    {
        $gr = GoodsReceipt::with(['po', 'items.purchaseOrderItem', 'items.item'])
                ->where('gr_number', $grSlug)
                ->firstOrFail();

        $existingInvoice = VendorInvoice::where('goods_receipt_id', $gr->id)->first();
        if ($existingInvoice) {
            return redirect()->route('vendor-invoices.show', $existingInvoice->invoice_number)
                             ->with('info', 'Tagihan untuk Penerimaan Barang ini sudah pernah dibuat.');
        }

        DB::beginTransaction();
        try {
            $po = $gr->po;
            $subtotalGross = 0; $itemDiscountTotal = 0; $taxTotal = 0;
            $hasValidItems = false;

            $statusDraft = \App\Models\Status::where('type', 'INV')->where('slug', 'draft')->first();

            $invoice = VendorInvoice::create([
                'invoice_number' => DocumentNumberService::vendorInvoice($po->bill_to_company_id, now()),
                'purchase_order_id' => $po->id,
                'goods_receipt_id'  => $gr->id,
                'vendor_id'         => $po->vendor_id,
                'company_id'        => $po->bill_to_company_id,
                'invoice_date'      => now(),
                'status_id'         => $statusDraft ? $statusDraft->id : null,
                'created_by'        => auth()->id(),
                'notes'             => "Tagihan otomatis dari Penerimaan Barang No: " . $gr->gr_number,
            ]);

            foreach ($gr->items as $grItem) {
                $poItem = $grItem->purchaseOrderItem;

                $totalReturned = \App\Models\ReturnToVendorItem::where('goods_receipt_item_id', $grItem->id)
                                    ->sum('qty_returned');

                $qty = (float) $grItem->qty_received - (float) $totalReturned;
                if ($qty <= 0) continue;

                $hasValidItems = true;

                $price = (float) $poItem->unit_price;
                $rowGross = $qty * $price;

                $proportion = $poItem->qty_ordered > 0 ? ($qty / (float) $poItem->qty_ordered) : 1;

                $itemDiscount = (float) $poItem->discount_amount * $proportion;
                $itemTax = (float) $poItem->tax_amount * $proportion;
                $taxPercent = ($rowGross - $itemDiscount) > 0 ? ($itemTax / ($rowGross - $itemDiscount)) * 100 : 0;
                $rowNetSubtotal = $rowGross - $itemDiscount + $itemTax;

                $subtotalGross += $rowGross;
                $itemDiscountTotal += $itemDiscount;
                $taxTotal += $itemTax;

                VendorInvoiceItem::create([
                    'vendor_invoice_id'     => $invoice->id,
                    'goods_receipt_item_id' => $grItem->id,
                    'item_id'               => $grItem->item_id,
                    'qty_invoiced'          => $qty,
                    'price'                 => $price,
                    'discount_amount'       => $itemDiscount,
                    'tax_percent'           => round($taxPercent, 2),
                    'tax_amount'            => $itemTax,
                    'subtotal'              => $rowNetSubtotal,
                ]);
            }

            if (!$hasValidItems || $subtotalGross <= 0) {
                DB::rollback();
                return back()->with('error', 'Gagal membuat tagihan. Seluruh barang pada dokumen penerimaan ini telah diretur ke vendor.');
            }

            $headerProportion = $po->subtotal > 0 ? ($subtotalGross / (float) $po->subtotal) : 1;

            $poGlobalDiscount = \DB::table('purchase_order_discounts')->where('purchase_order_id', $po->id)->sum('amount');
            $poGlobalCharge   = \DB::table('purchase_order_charges')->where('purchase_order_id', $po->id)->sum('amount');
            $poExtraDiscount  = $po->extra_discount_total ?? 0; // Mengambil Potongan Tambahan

            $globalDiscount = (float) $poGlobalDiscount * $headerProportion;
            $globalCharge   = (float) $poGlobalCharge * $headerProportion;
            $extraDiscount  = (float) $poExtraDiscount * $headerProportion; // Kalkulasi Proporsional

            // 🔥 Hitung Grand Total baru dengan Extra Discount
            $grandTotal = $subtotalGross - $itemDiscountTotal + $taxTotal - $globalDiscount - $extraDiscount + $globalCharge;

            $invoice->update([
                'subtotal'              => $subtotalGross,
                'item_discount_total'   => $itemDiscountTotal,
                'tax_amount'            => $taxTotal,
                'global_discount_total' => $globalDiscount,
                'extra_discount_total'  => $extraDiscount, // 🔥 Laci Diskon Tambahan
                'charge_total'          => $globalCharge,
                'grand_total'           => $grandTotal,
            ]);

            DB::commit();
            return redirect()->route('vendor-invoices.show', $invoice->invoice_number)->with('success', 'Faktur Tagihan berhasil dibuat!');

        } catch (\Exception $e) {
            DB::rollback();
            return back()->with('error', 'Gagal membuat tagihan: ' . $e->getMessage());
        }
    }

    // ==========================================
    // 4. CREATE INVOICE GABUNGAN (BULK GR)
    // ==========================================
    public function createBulkFromGr(Request $request)
    {
        $grIds = explode(',', $request->gr_ids);
        if (empty($grIds[0])) return back()->with('error', 'Pilih minimal 1 Penerimaan (GR) untuk digabungkan.');

        $grs = GoodsReceipt::with(['po', 'items.purchaseOrderItem', 'items.item'])->whereIn('id', $grIds)->get();
        $poIds = $grs->pluck('purchase_order_id')->unique();

        if ($poIds->count() > 1) return back()->with('error', 'Penerimaan yang digabung harus berasal dari Purchase Order (PO) yang sama!');
        $po = $grs->first()->po;

        foreach($grs as $gr) {
            $grItemIds = $gr->items->pluck('id');
            $exists = VendorInvoiceItem::whereIn('goods_receipt_item_id', $grItemIds)->exists();
            if($exists) return back()->with('error', 'Penerimaan No. ' . $gr->gr_number . ' sudah pernah ditagihkan.');
        }

        DB::beginTransaction();
        try {
            $subtotalGross = 0; $itemDiscountTotal = 0; $taxTotal = 0;
            $hasValidItems = false;

            $statusDraft = \App\Models\Status::where('type', 'INV')->where('slug', 'draft')->first();

            $invoice = VendorInvoice::create([
                'invoice_number' => DocumentNumberService::vendorInvoice($po->bill_to_company_id, now()),
                'purchase_order_id' => $po->id,
                'goods_receipt_id'  => null,
                'vendor_id'         => $po->vendor_id,
                'company_id'        => $po->bill_to_company_id,
                'invoice_date'      => now(),
                'status_id'         => $statusDraft ? $statusDraft->id : null,
                'created_by'        => auth()->id(),
                'notes'             => "Tagihan Gabungan (Bulk) dari GR: " . $grs->pluck('gr_number')->implode(', '),
            ]);

            foreach ($grs as $gr) {
                foreach ($gr->items as $grItem) {
                    $poItem = $grItem->purchaseOrderItem;

                    $totalReturned = \App\Models\ReturnToVendorItem::where('goods_receipt_item_id', $grItem->id)
                                        ->sum('qty_returned');

                    $qty = (float) $grItem->qty_received - (float) $totalReturned;
                    if ($qty <= 0) continue;

                    $hasValidItems = true;

                    $price = (float) $poItem->unit_price;
                    $rowGross = $qty * $price;
                    $proportion = $poItem->qty_ordered > 0 ? ($qty / (float) $poItem->qty_ordered) : 1;

                    $itemDiscount = (float) $poItem->discount_amount * $proportion;
                    $itemTax = (float) $poItem->tax_amount * $proportion;
                    $taxPercent = ($rowGross - $itemDiscount) > 0 ? ($itemTax / ($rowGross - $itemDiscount)) * 100 : 0;
                    $rowNetSubtotal = $rowGross - $itemDiscount + $itemTax;

                    $subtotalGross += $rowGross;
                    $itemDiscountTotal += $itemDiscount;
                    $taxTotal += $itemTax;

                    VendorInvoiceItem::create([
                        'vendor_invoice_id'     => $invoice->id,
                        'goods_receipt_item_id' => $grItem->id,
                        'item_id'               => $grItem->item_id,
                        'qty_invoiced'          => $qty,
                        'price'                 => $price,
                        'discount_amount'       => $itemDiscount,
                        'tax_percent'           => round($taxPercent, 2),
                        'tax_amount'            => $itemTax,
                        'subtotal'              => $rowNetSubtotal,
                    ]);
                }
            }

            if (!$hasValidItems || $subtotalGross <= 0) {
                DB::rollback();
                return back()->with('error', 'Gagal membuat tagihan. Seluruh barang pada dokumen-dokumen GR yang Anda pilih telah diretur ke vendor.');
            }

            $headerProportion = $po->subtotal > 0 ? ($subtotalGross / (float) $po->subtotal) : 1;

            $poGlobalDiscount = \DB::table('purchase_order_discounts')->where('purchase_order_id', $po->id)->sum('amount');
            $poGlobalCharge   = \DB::table('purchase_order_charges')->where('purchase_order_id', $po->id)->sum('amount');
            $poExtraDiscount  = $po->extra_discount_total ?? 0; // Mengambil Potongan Tambahan

            $globalDiscount = (float) $poGlobalDiscount * $headerProportion;
            $globalCharge   = (float) $poGlobalCharge * $headerProportion;
            $extraDiscount  = (float) $poExtraDiscount * $headerProportion;

            // 🔥 Hitung Grand Total baru dengan Extra Discount
            $grandTotal = $subtotalGross - $itemDiscountTotal + $taxTotal - $globalDiscount - $extraDiscount + $globalCharge;

            $invoice->update([
                'subtotal'              => $subtotalGross,
                'item_discount_total'   => $itemDiscountTotal,
                'tax_amount'            => $taxTotal,
                'global_discount_total' => $globalDiscount,
                'extra_discount_total'  => $extraDiscount, // 🔥 Laci Diskon Tambahan
                'charge_total'          => $globalCharge,
                'grand_total'           => $grandTotal,
            ]);

            DB::commit();
            return redirect()->route('vendor-invoices.show', $invoice->invoice_number)->with('success', 'Faktur Tagihan Gabungan berhasil dibuat!');

        } catch (\Exception $e) {
            DB::rollback();
            return back()->with('error', 'Gagal membuat tagihan gabungan: ' . $e->getMessage());
        }
    }

    // ==========================================
    // 5. TAMPILKAN INVOICE LENGKAP (SHOW)
    // ==========================================
    public function show($slug)
    {
        $invoice = VendorInvoice::with([
            'vendor',
            'company',
            'purchaseOrder',
            'goodsReceipt',
            'items.item',
            'items.goodsReceiptItem.purchaseOrderItem',
            'creator',
            'status',
            'payments.bank',
            'payments.attachments',
            'attachments'
        ])->where('invoice_number', $slug)->firstOrFail();

        $payment_method = PaymentMethod::all();
        $banks = \App\Models\Bank::orderBy('name', 'asc')->get();

        return view('vendor_invoices.show', compact('invoice', 'payment_method', 'banks'));
    }




    // ==========================================
    // 6. UPDATE DATA INVOICE FISIK (BISA REVISI METADATA + AUDIT TRAIL)
    // ==========================================
    public function update(\Illuminate\Http\Request $request, $slug)
    {
        $invoice = VendorInvoice::with('status')->where('invoice_number', $slug)->firstOrFail();

        $statusSlug = $invoice->status ? strtolower($invoice->status->slug) : 'draft';
        if (in_array($statusSlug, ['canceled', 'cancelled'])) {
            return redirect()->back()->with('error', 'Akses Ditolak: Tagihan yang sudah dibatalkan tidak dapat diubah.');
        }

        $request->validate([
            'vendor_invoice_number' => 'required|string|max:150',
            'due_date'              => 'required|date',
        ]);

        $oldInvNum  = $invoice->vendor_invoice_number;
        $oldDueDate = $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('Y-m-d') : null;

        $newInvNum  = trim($request->input('vendor_invoice_number'));
        $newDueDate = \Carbon\Carbon::parse($request->input('due_date'))->format('Y-m-d');

        // Catat jejak audit jika sudah bukan DRAFT dan ada perubahan data
        $changes = [];
        if ($statusSlug !== 'draft') {
            if ($oldInvNum !== $newInvNum) {
                $changes[] = "No. Faktur Vendor: '{$oldInvNum}' -> '{$newInvNum}'";
            }
            if ($oldDueDate !== $newDueDate) {
                $changes[] = "Jatuh Tempo: '{$oldDueDate}' -> '{$newDueDate}'";
            }
        }

        $invoice->vendor_invoice_number = $newInvNum;
        $invoice->due_date              = $newDueDate;

        if (!empty($changes)) {
            $user = auth()->user()->name ?? 'Sistem';
            $invoice->notes .= "\n\n[REVISI DATA FAKTUR - " . now()->format('d/m/Y H:i') . " oleh {$user}]\n" . implode("\n", $changes);
        }

        if ($statusSlug === 'draft' && $request->has('post_invoice')) {
            $statusPosted = \App\Models\Status::where('type', 'INV')->where('slug', 'posted')->first();
            if ($statusPosted) {
                $invoice->status_id = $statusPosted->id;
            }
        }

        $invoice->save();

        $pesan = ($statusSlug === 'draft' && $request->has('post_invoice'))
            ? 'Tagihan berhasil diposting dan kini siap dibayar!'
            : 'Data faktur fisik berhasil diperbarui!';

        return redirect()->back()->with('success', $pesan);
    }



    // ==========================================
    // 7. BAYAR INVOICE (DENGAN MULTI ATTACHMENT DINAMIS)
    // ==========================================
    public function storePayment(Request $request, $slug)
    {
        $request->validate([
            'payment_date'     => 'required|date',
            'payment_method'   => 'required|string',
            'bank_id'          => 'nullable|exists:banks,id',
            'amount'           => 'required|numeric|min:1',
            'attachments'      => 'nullable|array',
            'attachments.*'    => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        DB::beginTransaction();
        try {
            $invoice = VendorInvoice::where('invoice_number', $slug)->firstOrFail();

            // Generate nomor pembayaran terpusat & concurrency-safe via DocumentNumberService
            $paymentNumber = DocumentNumberService::vendorPayment($invoice->company_id, $request->payment_date);

            // Ambil data bank dari master jika dipilih (simpan bank_id sekaligus snapshot bank_name)
            $selectedBank = $request->filled('bank_id') ? \App\Models\Bank::find($request->bank_id) : null;
            $bankDisplayName = $selectedBank
                ? ($selectedBank->name . (!empty($selectedBank->account_number) ? ' - ' . $selectedBank->account_number : ''))
                : ($request->bank_name ?? null);

            $payment = \App\Models\VendorPayment::create([
                'payment_number'    => $paymentNumber,
                'vendor_invoice_id' => $invoice->id,
                'payment_date'      => $request->payment_date,
                'payment_method'    => $request->payment_method,
                'bank_id'           => $selectedBank?->id,
                'bank_name'         => $bankDisplayName,
                'reference_number'  => $request->reference_number,
                'amount'            => $request->amount,
                'notes'             => $request->notes,
                'created_by'        => auth()->id(),
            ]);

            if ($request->hasFile('attachments')) {
                $setting = \DB::table('system_settings')->where('setting_key', 'path_payment_attachment')->first();
                $rootFolder = $setting ? $setting->setting_value : 'attachments/payments';
                $targetFolder = trim($rootFolder, '/') . '/' . str_replace('/', '-', $payment->payment_number);

                foreach ($request->file('attachments') as $file) {
                    if ($file->isValid()) {
                        $originalName = $file->getClientOriginalName();
                        $filename = time() . '_' . uniqid() . '_' . str_replace(' ', '_', $originalName);
                        $path = $file->storeAs($targetFolder, $filename, 'public');

                        \App\Models\VendorPaymentAttachment::create([
                            'vendor_payment_id' => $payment->id,
                            'file_name'         => $originalName,
                            'file_path'         => $path,
                        ]);
                    }
                }
            }

            $totalPaidSoFar = round($invoice->payments()->sum('amount'), 2);
            $grandTotal     = round($invoice->grand_total, 2);

            $statusTarget = ($totalPaidSoFar >= $grandTotal) ? 'paid' : 'partial';

            $newStatus = \App\Models\Status::where('type', 'INV')->where('slug', $statusTarget)->first();
            if ($newStatus) {
                $invoice->update(['status_id' => $newStatus->id]);
            }

            // Update PO Status jika invoice lunas DAN seluruh barang di PO sudah diterima penuh
            if ($statusTarget === 'paid' && $invoice->purchase_order_id) {
                $po = \App\Models\PurchaseOrder::with('items')->find($invoice->purchase_order_id);

                if ($po) {
                    $allItemsFullyReceived = $po->items->every(function ($poItem) {
                        return round((float) ($poItem->qty_received ?? 0), 4) >= round((float) $poItem->qty_ordered, 4);
                    });

                    // Juga pastikan tidak ada invoice lain pada PO ini yang belum lunas
                    $hasUnpaidInvoices = \App\Models\VendorInvoice::where('purchase_order_id', $po->id)
                        ->whereHas('status', function ($q) {
                            $q->where('slug', '!=', 'paid');
                        })
                        ->exists();

                    if ($allItemsFullyReceived && !$hasUnpaidInvoices) {
                        $poCompletedStatus = \App\Models\Status::where('type', 'PO')->where('slug', 'completed')->first();
                        if ($poCompletedStatus) {
                            $po->update(['status_id' => $poCompletedStatus->id]);
                        }
                    }
                }
            }

            DB::commit();
            return back()->with('success', 'Pembayaran Berhasil Dicatat dengan Multi-Lampiran!');
        } catch (\Exception $e) {
            DB::rollback();
            return back()->with('error', 'Gagal mencatat pembayaran: ' . $e->getMessage());
        }
    }


    // ==========================================
    // 8. FUNGSI BARU: UPLOAD DOKUMEN INVOICE (MULTI BANYAK FILE)
    // ==========================================
    public function uploadAttachment(Request $request, $slug)
    {
        // Validasi Array
        $request->validate([
            'document_types'     => 'required|array',
            'document_types.*'   => 'required|string',
            'attachment_files'   => 'required|array',
            'attachment_files.*' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120', // Maks 5MB
        ]);

        try {
            $invoice = VendorInvoice::where('invoice_number', $slug)->firstOrFail();

            // Membaca lokasi folder dari tabel
            $setting = \DB::table('system_settings')->where('setting_key', 'path_invoice_attachment')->first();
            $rootFolder = $setting ? $setting->setting_value : 'attachments/invoices';
            $targetFolder = trim($rootFolder, '/') . '/' . str_replace('/', '-', $invoice->invoice_number);

            // Looping (Berputar) sebanyak file yang di-upload
            foreach ($request->file('attachment_files') as $index => $file) {
                if ($file->isValid()) {
                    // Ambil jenis dokumen sesuai urutan baris
                    $docType = $request->document_types[$index] ?? 'Dokumen Lainnya';

                    $originalName = $file->getClientOriginalName();
                    $filename = time() . '_' . uniqid() . '_' . str_replace(' ', '_', $originalName);

                    // Simpan fisik file
                    $path = $file->storeAs($targetFolder, $filename, 'public');

                    // Simpan jejak di database
                    \App\Models\VendorInvoiceAttachment::create([
                        'vendor_invoice_id' => $invoice->id,
                        'document_type'     => $docType,
                        'file_name'         => $originalName,
                        'file_path'         => $path,
                    ]);
                }
            }

            $jumlah = count($request->file('attachment_files'));
            return back()->with('success', $jumlah . ' Dokumen berhasil dilampirkan!');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal mengunggah dokumen: ' . $e->getMessage());
        }
    }

    // ==========================================
    // 9. FUNGSI BARU: HAPUS DOKUMEN INVOICE
    // ==========================================
    public function deleteAttachment($id)
    {
        try {
            $attachment = \App\Models\VendorInvoiceAttachment::findOrFail($id);
            if (\Storage::disk('public')->exists($attachment->file_path)) {
                \Storage::disk('public')->delete($attachment->file_path);
            }
            $attachment->delete();
            return back()->with('success', 'Dokumen lampiran berhasil dihapus.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menghapus dokumen: ' . $e->getMessage());
        }
    }



    // ==========================================
    // 10. FUNGSI BARU: BATALKAN PEMBAYARAN (VOID PAYMENT) + ALASAN
    // ==========================================
    public function cancelPayment(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $payment = \App\Models\VendorPayment::with(['invoice.purchaseOrder.items', 'attachments'])->findOrFail($id);
            $invoice = $payment->invoice;

            // Tangkap alasan dari Pop-up SweetAlert
            $reason = $request->input('cancel_reason', 'Tanpa Keterangan');

            // 1. Hapus fisik file bukti bayar jika ada
            foreach ($payment->attachments as $att) {
                if (\Storage::disk('public')->exists($att->file_path)) {
                    \Storage::disk('public')->delete($att->file_path);
                }
            }
            \App\Models\VendorPaymentAttachment::where('vendor_payment_id', $payment->id)->delete();

            // JEJAK AUDIT: Catat alasan batal di kolom notes invoice
            $auditTrail = "\n\n[VOID] Pembayaran " . $payment->payment_number . " senilai " . number_format($payment->amount, 0, ',', '.') . " dibatalkan pada " . date('d/m/Y H:i') . ".\nAlasan: " . $reason;
            $invoice->notes = $invoice->notes . $auditTrail;
            $invoice->save();

            // Hapus data pembayaran
            $payment->delete();

            // 2. Hitung ulang sisa tagihan & Status Invoice
            $totalPaidSoFar = round($invoice->payments()->sum('amount'), 2);
            $statusTarget   = ($totalPaidSoFar <= 0) ? 'posted' : 'partial';

            $newInvStatus = \App\Models\Status::where('type', 'INV')->where('slug', $statusTarget)->first();
            if ($newInvStatus) {
                $invoice->update(['status_id' => $newInvStatus->id]);
            }

            // 3. Kembalikan Status PO secara akurat berdasarkan kondisi penerimaan barang (GR)
            $po = $invoice->purchaseOrder;
            if ($po && strtolower(optional($po->status)->slug) === 'completed') {
                $allItemsFullyReceived = $po->items->every(function ($poItem) {
                    return round((float) ($poItem->qty_received ?? 0), 4) >= round((float) $poItem->qty_ordered, 4);
                });

                $anyReceived = $po->items->contains(function ($poItem) {
                    return round((float) ($poItem->qty_received ?? 0), 4) > 0;
                });

                if ($allItemsFullyReceived) {
                    $poRestoreStatus = \App\Models\Status::where('type', 'PO')
                        ->whereIn('slug', ['fully_received', 'processing', 'issued'])
                        ->first();
                } elseif ($anyReceived) {
                    $poRestoreStatus = \App\Models\Status::where('type', 'PO')
                        ->where(function ($q) {
                            $q->whereIn('slug', ['partial_receipt', 'partial_received', 'partial'])
                              ->orWhere('name', 'like', '%Parsial%');
                        })
                        ->first();
                } else {
                    $poRestoreStatus = \App\Models\Status::where('type', 'PO')
                        ->whereIn('slug', ['issued', 'processing'])
                        ->first();
                }

                if ($poRestoreStatus) {
                    $po->update(['status_id' => $poRestoreStatus->id]);
                }
            }

            DB::commit();
            return back()->with('success', 'Pembayaran dibatalkan! Alasan telah dicatat di sistem.');
        } catch (\Exception $e) {
            DB::rollback();
            return back()->with('error', 'Gagal membatalkan pembayaran: ' . $e->getMessage());
        }
    }

    // ==========================================
    // 11. UPDATE: BATALKAN TAGIHAN (VOID INVOICE) + ALASAN
    // ==========================================
    public function cancelInvoice(Request $request, $slug)
    {
        try {
            $invoice = VendorInvoice::with(['payments', 'attachments'])->where('invoice_number', $slug)->firstOrFail();

            // Kunci Pengaman: Tidak boleh hapus jika sudah ada uang yang dibayar!
            if ($invoice->payments->count() > 0) {
                return back()->with('error', 'Akses Ditolak: Tagihan ini sudah memiliki riwayat pembayaran.');
            }

            $reason = $request->input('cancel_reason', 'Tanpa Alasan');

            // --- LOGIKA AUDIT (Opsional) ---
            // \Log::info("Invoice $slug dibatalkan oleh " . auth()->user()->name . ". Alasan: $reason");

            // Hapus fisik file di laci dokumen
            foreach ($invoice->attachments as $att) {
                if (\Storage::disk('public')->exists($att->file_path)) {
                    \Storage::disk('public')->delete($att->file_path);
                }
            }

            // Hapus tagihan
            $invoice->delete();

            return redirect()->route('vendor-invoices.index')->with('success', "Tagihan $slug berhasil dibatalkan. Alasan: $reason");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal membatalkan tagihan: ' . $e->getMessage());
        }
    }


    // Jangan lupa pastikan Facade PDF sudah di-import di bagian paling atas file Controller Anda:
    // use Barryvdh\DomPDF\Facade\Pdf;

    public function print($invoice_number)
    {
        $invoice = \App\Models\VendorInvoice::with(['vendor', 'purchaseOrder', 'goodsReceipt', 'items.item', 'payments', 'company', 'creator'])
            ->where('invoice_number', $invoice_number)
            ->firstOrFail();

        // ====================================================
        // MENGGUNAKAN RENDER PDF (Sama seperti modul lain)
        // ====================================================
        $pdf = Pdf::loadView('vendor_invoices.print', compact('invoice'))
                  ->setPaper('a4', 'portrait');

        // Gunakan stream() untuk melihat di tab baru, atau download() untuk langsung unduh file
        return $pdf->stream('Tagihan_Vendor_' . str_replace('/', '_', $invoice->invoice_number) . '.pdf');
    }


    // =========================================================================
    // HALAMAN DAFTAR SEMUA PEMBAYARAN (KAS KELUAR)
    // =========================================================================
    public function paymentList()
    {
        // Tambahkan with(['vendorInvoice.vendor']) agar query ringan dan tidak error
        $payments = \App\Models\VendorPayment::with(['vendorInvoice.vendor'])
            ->orderBy('payment_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();

        return view('vendor_invoices.payment_list', compact('payments'));
    }


    // ==========================================
    // 8. CETAK BUKTI PEMBAYARAN (PAYMENT VOUCHER)
    // ==========================================
    public function printPayment($id)
    {
        // 🔥 PERBAIKAN: Hanya panggil relasi yang benar-benar ada dan dibutuhkan (invoice dan vendor)
        // $payment = \App\Models\VendorPayment::with(['invoice.vendor'])->findOrFail($id);
        // $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'bank', 'attachments'])->findOrFail($id);
        $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'invoice.purchaseOrder', 'bank', 'attachments'])->findOrFail($id);

        // Hitung total yang sudah dibayar hingga titik pembayaran ini (untuk mengetahui sisa)
        $invoice = $payment->invoice;
        $totalPaid = $invoice->payments()->sum('amount');
        $sisaTagihan = $invoice->grand_total - $totalPaid;

        // Return ke tampilan cetak khusus
        return view('vendor_invoices.print_payment', compact('payment', 'invoice', 'sisaTagihan'));
    }


    // ==========================================
    // VERSI 1: HANYA VOUCHER BUKTI BAYAR (PDF)
    // ==========================================
    public function pdfVoucher($id)
    {
        // $payment = \App\Models\VendorPayment::with(['invoice.vendor'])->findOrFail($id);
        // $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'bank', 'attachments'])->findOrFail($id);
        $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'invoice.purchaseOrder', 'bank', 'attachments'])->findOrFail($id);

        $invoice = $payment->invoice;
        $totalPaid = $invoice->payments()->sum('amount');
        $sisaTagihan = max(0, $invoice->grand_total - $totalPaid);
        $withAttachments = false; // Tanpa lampiran

        $pdf = Pdf::loadView('vendor_invoices.pdf_payment', compact('payment', 'invoice', 'sisaTagihan', 'withAttachments'))
                  ->setPaper('a4', 'portrait');

        return $pdf->stream('Voucher_Payment_' . $payment->payment_number . '.pdf');
    }

    // ========================================================
    // VERSI 2: VOUCHER + GABUNGAN LAMPIRAN PDF & GAMBAR (MURNI MERGER)
    // ========================================================
    public function pdfComplete($id)
    {
        // $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'attachments'])->findOrFail($id);
        // $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'bank', 'attachments'])->findOrFail($id);
        $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'invoice.purchaseOrder', 'bank', 'attachments'])->findOrFail($id);

        $invoice = $payment->invoice;
        $totalPaid = $invoice->payments()->sum('amount');
        $sisaTagihan = max(0, $invoice->grand_total - $totalPaid);

        // 🔥 1. RENDER DOMPDF: Khusus untuk halaman utama Voucher & Lampiran berformat Gambar (JPG/PNG)
        $withAttachments = true;
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('vendor_invoices.pdf_payment', compact('payment', 'invoice', 'sisaTagihan', 'withAttachments'))
                  ->setPaper('a4', 'portrait');

        // 🔥 2. SIMPAN HASIL DOMPDF SEMENTARA DI STORAGE
        $tempMainPdfPath = storage_path('app/temp_payment_' . uniqid() . '.pdf');
        $pdf->save($tempMainPdfPath);

        // 🔥 3. INISIASI MESIN PENGGABUNG PDF (MERGER)
        $merger = new \iio\libmergepdf\Merger();

        // Masukkan file utama (Voucher + Lampiran Gambar) ke halaman paling depan
        $merger->addFile($tempMainPdfPath);

        // 🔥 4. CARI LAMPIRAN BERFORMAT PDF ASLI & MASUKKAN KE MERGER
        if ($payment->attachments) {
            foreach ($payment->attachments as $attachment) {
                $ext = strtolower(pathinfo($attachment->file_path, PATHINFO_EXTENSION));

                if ($ext === 'pdf') {
                    // Gunakan public_path karena file disimpan di folder public storage
                    $pdfAttachmentPath = public_path('storage/' . $attachment->file_path);

                    // Pastikan berkas fisiknya benar-benar ada di server sebelum dijahit
                    if (file_exists($pdfAttachmentPath)) {
                        $merger->addFile($pdfAttachmentPath);
                    }
                }
            }
        }

        // 🔥 5. JAHIT/GABUNGKAN SEMUA PDF MENJADI SATU FILE UTUH
        $mergedPdfData = $merger->merge();

        // 🔥 6. BERSIHKAN FILE SEMENTARA (Agar RAM & Disk Server Lega)
        if (file_exists($tempMainPdfPath)) {
            unlink($tempMainPdfPath);
        }

        // 🔥 7. TAMPILKAN HASIL GABUNGAN KE BROWSER USER
        $filename = 'Complete_Payment_' . str_replace('/', '_', $payment->payment_number) . '.pdf';

        return response($mergedPdfData)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="' . $filename . '"');
    }



    // ========================================================
    // 9. CETAK KWITANSI PELUNASAN FINAL (OFFICIAL RECEIPT)
    // ========================================================
    // public function finalReceipt($slug)
    // {

    //     // Panggil invoice beserta seluruh riwayat pembayarannya
    //     // $invoice = \App\Models\VendorInvoice::with(['vendor', 'payments'])->where('invoice_number', $slug)->firstOrFail();
    //     $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'invoice.purchaseOrder', 'bank', 'attachments'])->findOrFail($id);

    //     // Proteksi keamanan: Jika belum lunas, tidak boleh cetak kwitansi final
    //     if (optional($invoice->status)->slug !== 'paid') {
    //         return back()->with('error', 'Kwitansi Final belum bisa dicetak karena tagihan belum lunas!');
    //     }

    //     // Render menggunakan DomPDF
    //     $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('vendor_invoices.pdf_final_receipt', compact('invoice'))
    //               ->setPaper('a4', 'portrait');

    //     return $pdf->stream('Kwitansi_Lunas_Final_' . str_replace('/', '_', $invoice->invoice_number) . '.pdf');
    // }


    // ========================================================
    // 9. CETAK KWITANSI PELUNASAN FINAL (OFFICIAL RECEIPT)
    // ========================================================
    public function finalReceipt($slug)
    {
        $invoice = \App\Models\VendorInvoice::with(['vendor', 'purchaseOrder', 'payments.bank', 'status'])
            ->where('invoice_number', $slug)
            ->firstOrFail();

        if (optional($invoice->status)->slug !== 'paid') {
            return back()->with('error', 'Kwitansi Final belum bisa dicetak karena tagihan belum lunas!');
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('vendor_invoices.pdf_final_receipt', compact('invoice'))
                  ->setPaper('a4', 'portrait');

        return $pdf->stream('Kwitansi_Lunas_Final_' . str_replace('/', '_', $invoice->invoice_number) . '.pdf');
    }



}
