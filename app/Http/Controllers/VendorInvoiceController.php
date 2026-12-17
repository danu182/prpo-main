<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\GoodsReceipt;
use App\Models\VendorInvoice;
use App\Models\VendorInvoiceItem;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\DocumentNumberService;
use PDF;

class VendorInvoiceController extends Controller
{
    // ==========================================
    // 1. TAMPILKAN INDEX & MODAL GR (DENGAN FILTER LENGKAP)
    // ==========================================
    public function index(Request $request)
    {
        $search      = trim((string) $request->input('search', ''));
        $companyId   = $request->input('company_id');
        $vendorId    = $request->input('vendor_id');
        $statusSlug  = $request->input('status');
        $dueDateFrom = $request->input('due_date_from');
        $dueDateTo   = $request->input('due_date_to');

        $invoices = VendorInvoice::with([
                'vendor',
                'company',
                'purchaseOrder.company',
                'purchaseOrder.billToCompany',
                'status',
                'payments.paidByCompany',
            ])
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
            ->when(!empty($companyId), function ($query) use ($companyId) {
                $query->where(function ($q) use ($companyId) {
                    $q->where('company_id', $companyId)
                      ->orWhereHas('purchaseOrder', function ($qPo) use ($companyId) {
                          $qPo->where('bill_to_company_id', $companyId)
                              ->orWhere('company_id', $companyId);
                      })
                      ->orWhereHas('payments', function ($qPay) use ($companyId) {
                          if (\Illuminate\Support\Facades\Schema::hasColumn('vendor_payments', 'paid_by_company_id')) {
                              $qPay->where('paid_by_company_id', $companyId);
                          }
                      });
                });
            })
            ->when(!empty($vendorId), function ($query) use ($vendorId) {
                $query->where('vendor_id', $vendorId);
            })
            ->when(!empty($statusSlug), function ($query) use ($statusSlug) {
                if ($statusSlug === 'overdue') {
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

        $companies = \App\Models\Company::orderBy('name', 'asc')->get();
        $vendors   = \App\Models\Vendor::orderBy('name', 'asc')->get();
        $statuses  = \App\Models\Status::where('type', 'INV')
            ->orderBy('id', 'asc')
            ->get();

        $readyGrs = GoodsReceipt::with(['po.vendor', 'po.company', 'receiver'])
            ->whereDoesntHave('vendorInvoice')
            ->latest()
            ->get();

        return view('vendor_invoices.index', compact(
            'invoices',
            'readyGrs',
            'companies',
            'vendors',
            'statuses',
            'search',
            'companyId',
            'vendorId',
            'statusSlug',
            'dueDateFrom',
            'dueDateTo'
        ));
    }

    // ==========================================
    // 2. CREATE INVOICE BERDASARKAN GR (SINGLE)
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
                'invoice_number'    => DocumentNumberService::vendorInvoice($po->bill_to_company_id, now()),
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

            $poGlobalDiscount = DB::table('purchase_order_discounts')->where('purchase_order_id', $po->id)->sum('amount');
            $poGlobalCharge   = DB::table('purchase_order_charges')->where('purchase_order_id', $po->id)->sum('amount');
            $poExtraDiscount  = $po->extra_discount_total ?? 0;

            $globalDiscount = (float) $poGlobalDiscount * $headerProportion;
            $globalCharge   = (float) $poGlobalCharge * $headerProportion;
            $extraDiscount  = (float) $poExtraDiscount * $headerProportion;

            $grandTotal = $subtotalGross - $itemDiscountTotal + $taxTotal - $globalDiscount - $extraDiscount + $globalCharge;

            $invoice->update([
                'subtotal'              => $subtotalGross,
                'item_discount_total'   => $itemDiscountTotal,
                'tax_amount'            => $taxTotal,
                'global_discount_total' => $globalDiscount,
                'extra_discount_total'  => $extraDiscount,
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
    // 3. CREATE INVOICE GABUNGAN (BULK GR)
    // ==========================================
    public function createBulkFromGr(Request $request)
    {
        $grIds = explode(',', $request->gr_ids);
        if (empty($grIds[0])) return back()->with('error', 'Pilih minimal 1 Penerimaan (GR) untuk digabungkan.');

        $grs = GoodsReceipt::with(['po', 'items.purchaseOrderItem', 'items.item'])->whereIn('id', $grIds)->get();
        $poIds = $grs->pluck('purchase_order_id')->unique();

        if ($poIds->count() > 1) return back()->with('error', 'Penerimaan yang digabung harus berasal dari Purchase Order (PO) yang sama!');
        $po = $grs->first()->po;

        foreach ($grs as $gr) {
            $grItemIds = $gr->items->pluck('id');
            $exists = VendorInvoiceItem::whereIn('goods_receipt_item_id', $grItemIds)->exists();
            if ($exists) return back()->with('error', 'Penerimaan No. ' . $gr->gr_number . ' sudah pernah ditagihkan.');
        }

        DB::beginTransaction();
        try {
            $subtotalGross = 0; $itemDiscountTotal = 0; $taxTotal = 0;
            $hasValidItems = false;

            $statusDraft = \App\Models\Status::where('type', 'INV')->where('slug', 'draft')->first();

            $invoice = VendorInvoice::create([
                'invoice_number'    => DocumentNumberService::vendorInvoice($po->bill_to_company_id, now()),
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

            $poGlobalDiscount = DB::table('purchase_order_discounts')->where('purchase_order_id', $po->id)->sum('amount');
            $poGlobalCharge   = DB::table('purchase_order_charges')->where('purchase_order_id', $po->id)->sum('amount');
            $poExtraDiscount  = $po->extra_discount_total ?? 0;

            $globalDiscount = (float) $poGlobalDiscount * $headerProportion;
            $globalCharge   = (float) $poGlobalCharge * $headerProportion;
            $extraDiscount  = (float) $poExtraDiscount * $headerProportion;

            $grandTotal = $subtotalGross - $itemDiscountTotal + $taxTotal - $globalDiscount - $extraDiscount + $globalCharge;

            $invoice->update([
                'subtotal'              => $subtotalGross,
                'item_discount_total'   => $itemDiscountTotal,
                'tax_amount'            => $taxTotal,
                'global_discount_total' => $globalDiscount,
                'extra_discount_total'  => $extraDiscount,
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
    // 4. TAMPILKAN INVOICE LENGKAP (SHOW)
    // ==========================================
    public function show($slug)
    {
        $invoice = VendorInvoice::with([
            'vendor',
            'company',
            'purchaseOrder.company',
            'purchaseOrder.billToCompany',
            'goodsReceipt',
            'items.item',
            'items.goodsReceiptItem.purchaseOrderItem',
            'creator',
            'status',
            'payments.bank',
            'payments.paidByCompany',
            'payments.attachments',
            'attachments'
        ])->where('invoice_number', $slug)->firstOrFail();

        $payment_method = PaymentMethod::all();
        $banks          = \App\Models\Bank::where('is_active', true)->orderBy('name', 'asc')->get();
        $companies      = \App\Models\Company::orderBy('name', 'asc')->get();

        return view('vendor_invoices.show', compact('invoice', 'payment_method', 'banks', 'companies'));
    }

    // ==========================================
    // 5. UPDATE DATA INVOICE FISIK (BISA REVISI METADATA + AUDIT TRAIL)
    // ==========================================
    public function update(Request $request, $slug)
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
    // 6. BAYAR INVOICE (MENDUKUNG PATUNGAN ANTAR PERUSAHAAN + MULTI ATTACHMENT)
    // ==========================================
    public function storePayment(Request $request, $slug)
    {
        $request->validate([
            'paid_by_company_id' => 'nullable|exists:companies,id',
            'payment_date'       => 'required|date',
            'payment_method'     => 'required|string',
            'bank_id'            => 'nullable|exists:banks,id',
            'amount'             => 'required|numeric|min:1',
            'attachments'        => 'nullable|array',
            'attachments.*'      => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        DB::beginTransaction();
        try {
            $invoice = VendorInvoice::with('purchaseOrder')->where('invoice_number', $slug)->firstOrFail();

            // Default perusahaan pembayar mengikuti perusahaan pembuat PO
            $defaultCompanyId = optional($invoice->purchaseOrder)->bill_to_company_id
                ?? optional($invoice->purchaseOrder)->company_id
                ?? $invoice->company_id;

            $paidByCompanyId = $request->filled('paid_by_company_id')
                ? (int) $request->input('paid_by_company_id')
                : $defaultCompanyId;

            $paymentNumber = DocumentNumberService::vendorPayment($paidByCompanyId, $request->payment_date);

            $selectedBank = $request->filled('bank_id') ? \App\Models\Bank::find($request->bank_id) : null;
            $bankDisplayName = $selectedBank
                ? ($selectedBank->name . (!empty($selectedBank->account_number) ? ' - ' . $selectedBank->account_number : ''))
                : ($request->bank_name ?? null);

            $paymentPayload = [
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
            ];

            if (Schema::hasColumn('vendor_payments', 'paid_by_company_id')) {
                $paymentPayload['paid_by_company_id'] = $paidByCompanyId;
            } elseif ($paidByCompanyId && $paidByCompanyId != $defaultCompanyId) {
                $payerComp = \App\Models\Company::find($paidByCompanyId);
                if ($payerComp) {
                    $paymentPayload['notes'] = trim(($request->notes ? $request->notes . ' | ' : '') . "Dibayar oleh PT: {$payerComp->name}");
                }
            }

            $payment = \App\Models\VendorPayment::create($paymentPayload);

            // Catat di log invoice jika pembayaran dilakukan oleh PT berbeda (Patungan)
            if ($paidByCompanyId && $paidByCompanyId != $defaultCompanyId) {
                $payerCompany = \App\Models\Company::find($paidByCompanyId);
                if ($payerCompany) {
                    $user = auth()->user()->name ?? 'Sistem';
                    $invoice->notes .= "\n\n[PEMBAYARAN PATUNGAN {$paymentNumber} - " . now()->format('d/m/Y H:i') . " oleh {$user}]\nDibayarkan oleh: {$payerCompany->name} sebesar IDR " . number_format((float) $request->amount, 2, ',', '.');
                    $invoice->save();
                }
            }

            if ($request->hasFile('attachments')) {
                $setting = DB::table('system_settings')->where('setting_key', 'path_payment_attachment')->first();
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

                    $hasUnpaidInvoices = VendorInvoice::where('purchase_order_id', $po->id)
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
    // 7. UPDATE DETAIL PEMBAYARAN (PT PEMBAYAR, METODE, BANK, REF, TANGGAL, CATATAN)
    // ==========================================
    public function updatePayment(Request $request, $id)
    {
        $request->validate([
            'paid_by_company_id' => 'nullable|exists:companies,id',
            'payment_date'       => 'required|date',
            'payment_method'     => 'required|string',
            'bank_id'            => 'nullable|exists:banks,id',
            'reference_number'   => 'nullable|string|max:150',
            'notes'              => 'nullable|string',
        ]);

        $payment = \App\Models\VendorPayment::with(['invoice', 'paidByCompany'])->findOrFail($id);
        $invoice = $payment->invoice;

        $selectedBank = $request->filled('bank_id') ? \App\Models\Bank::find($request->bank_id) : null;
        $bankDisplayName = $selectedBank
            ? ($selectedBank->name . (!empty($selectedBank->account_number) ? ' - ' . $selectedBank->account_number : ''))
            : null;

        $oldDate    = $payment->payment_date ? \Carbon\Carbon::parse($payment->payment_date)->format('Y-m-d') : '-';
        $newDate    = \Carbon\Carbon::parse($request->payment_date)->format('Y-m-d');
        $oldCompany = optional($payment->paidByCompany)->name ?? '-';

        $updatePayload = [
            'payment_date'     => $newDate,
            'payment_method'   => $request->payment_method,
            'bank_id'          => $selectedBank?->id,
            'bank_name'        => $bankDisplayName,
            'reference_number' => $request->reference_number,
            'notes'            => $request->notes,
        ];

        $newCompanyName = $oldCompany;
        if (Schema::hasColumn('vendor_payments', 'paid_by_company_id') && $request->filled('paid_by_company_id')) {
            $updatePayload['paid_by_company_id'] = (int) $request->input('paid_by_company_id');
            $newCompanyName = optional(\App\Models\Company::find($updatePayload['paid_by_company_id']))->name ?? '-';
        }

        $oldInfo = "PT: {$oldCompany} | Tgl: {$oldDate} | {$payment->payment_method} | Bank: " . ($payment->bank_name ?? '-') . " | Ref: " . ($payment->reference_number ?? '-') . " | Catatan: " . ($payment->notes ?? '-');

        $payment->update($updatePayload);

        $newInfo = "PT: {$newCompanyName} | Tgl: {$newDate} | {$payment->payment_method} | Bank: " . ($payment->bank_name ?? '-') . " | Ref: " . ($payment->reference_number ?? '-') . " | Catatan: " . ($payment->notes ?? '-');

        if ($invoice && $oldInfo !== $newInfo) {
            $user = auth()->user()->name ?? 'Sistem';
            $invoice->notes .= "\n\n[REVISI PEMBAYARAN {$payment->payment_number} - " . now()->format('d/m/Y H:i') . " oleh {$user}]\nDari: {$oldInfo}\nMenjadi: {$newInfo}";
            $invoice->save();
        }

        return back()->with('success', "Detail pembayaran {$payment->payment_number} berhasil diperbarui!");
    }

    // ==========================================
    // 8. UPLOAD DOKUMEN INVOICE (MULTI BANYAK FILE)
    // ==========================================
    public function uploadAttachment(Request $request, $slug)
    {
        $request->validate([
            'document_types'     => 'required|array',
            'document_types.*'   => 'required|string',
            'attachment_files'   => 'required|array',
            'attachment_files.*' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        try {
            $invoice = VendorInvoice::where('invoice_number', $slug)->firstOrFail();

            $setting = DB::table('system_settings')->where('setting_key', 'path_invoice_attachment')->first();
            $rootFolder = $setting ? $setting->setting_value : 'attachments/invoices';
            $targetFolder = trim($rootFolder, '/') . '/' . str_replace('/', '-', $invoice->invoice_number);

            foreach ($request->file('attachment_files') as $index => $file) {
                if ($file->isValid()) {
                    $docType = $request->document_types[$index] ?? 'Dokumen Lainnya';

                    $originalName = $file->getClientOriginalName();
                    $filename = time() . '_' . uniqid() . '_' . str_replace(' ', '_', $originalName);

                    $path = $file->storeAs($targetFolder, $filename, 'public');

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
    // 9. HAPUS DOKUMEN INVOICE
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
    // 10. BATALKAN PEMBAYARAN (VOID PAYMENT) + ALASAN
    // ==========================================
    public function cancelPayment(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $payment = \App\Models\VendorPayment::with(['invoice.purchaseOrder.items', 'attachments'])->findOrFail($id);
            $invoice = $payment->invoice;

            $reason = $request->input('cancel_reason', 'Tanpa Keterangan');

            foreach ($payment->attachments as $att) {
                if (\Storage::disk('public')->exists($att->file_path)) {
                    \Storage::disk('public')->delete($att->file_path);
                }
            }
            \App\Models\VendorPaymentAttachment::where('vendor_payment_id', $payment->id)->delete();

            $auditTrail = "\n\n[VOID] Pembayaran " . $payment->payment_number . " senilai " . number_format($payment->amount, 0, ',', '.') . " dibatalkan pada " . date('d/m/Y H:i') . ".\nAlasan: " . $reason;
            $invoice->notes = $invoice->notes . $auditTrail;
            $invoice->save();

            $payment->delete();

            $totalPaidSoFar = round($invoice->payments()->sum('amount'), 2);
            $statusTarget   = ($totalPaidSoFar <= 0) ? 'posted' : 'partial';

            $newInvStatus = \App\Models\Status::where('type', 'INV')->where('slug', $statusTarget)->first();
            if ($newInvStatus) {
                $invoice->update(['status_id' => $newInvStatus->id]);
            }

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
    // 11. BATALKAN TAGIHAN (VOID INVOICE) + ALASAN
    // ==========================================
    public function cancelInvoice(Request $request, $slug)
    {
        try {
            $invoice = VendorInvoice::with(['payments', 'attachments'])->where('invoice_number', $slug)->firstOrFail();

            if ($invoice->payments->count() > 0) {
                return back()->with('error', 'Akses Ditolak: Tagihan ini sudah memiliki riwayat pembayaran.');
            }

            $reason = $request->input('cancel_reason', 'Tanpa Alasan');

            foreach ($invoice->attachments as $att) {
                if (\Storage::disk('public')->exists($att->file_path)) {
                    \Storage::disk('public')->delete($att->file_path);
                }
            }

            $invoice->delete();

            return redirect()->route('vendor-invoices.index')->with('success', "Tagihan $slug berhasil dibatalkan. Alasan: $reason");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal membatalkan tagihan: ' . $e->getMessage());
        }
    }

    

    // ==========================================
    // 12. CETAK TAGIHAN RESMI (PDF)
    // ==========================================
    public function print($invoice_number)
    {
        $invoice = VendorInvoice::with([
            'vendor',
            'purchaseOrder',
            'goodsReceipt',
            'items.item',
            'payments',
            'company',
            'creator',
        ])
            ->where('invoice_number', $invoice_number)
            ->firstOrFail();

        $pdf = Pdf::loadView('vendor_invoices.print', compact('invoice'))
            ->setPaper('a4', 'portrait')
            ->setOptions(['isPhpEnabled' => true]);

        return $pdf->stream('Tagihan_Vendor_' . str_replace(['/', '\\'], '_', $invoice->invoice_number) . '.pdf');
    }



    // ==========================================
    // 13. HALAMAN DAFTAR SEMUA PEMBAYARAN (KAS KELUAR)
    // ==========================================
    public function paymentList(Request $request)
    {
        $search        = $request->input('search');
        $companyId     = $request->input('company_id');
        $vendorId      = $request->input('vendor_id');
        $paymentMethod = $request->input('payment_method');
        $startDate     = $request->input('start_date');
        $endDate       = $request->input('end_date');

        $companies = \App\Models\Company::orderBy('name')->get();
        $vendors   = \App\Models\Vendor::orderBy('name')->get();

        $query = \App\Models\VendorPayment::with(['vendorInvoice.vendor', 'vendorInvoice.company'])
            ->when($search, function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('payment_number', 'like', "%{$search}%")
                        ->orWhere('bank_name', 'like', "%{$search}%")
                        ->orWhereHas('vendorInvoice', function ($inv) use ($search) {
                            $inv->where('invoice_number', 'like', "%{$search}%")
                                ->orWhereHas('vendor', function ($v) use ($search) {
                                    $v->where('name', 'like', "%{$search}%");
                                });
                        });
                });
            })
            ->when($companyId, function ($q) use ($companyId) {
                $q->whereHas('vendorInvoice', function ($inv) use ($companyId) {
                    $inv->where('company_id', $companyId);
                });
            })
            ->when($vendorId, function ($q) use ($vendorId) {
                $q->whereHas('vendorInvoice', function ($inv) use ($vendorId) {
                    $inv->where('vendor_id', $vendorId);
                });
            })
            ->when($paymentMethod, function ($q) use ($paymentMethod) {
                $q->where('payment_method', $paymentMethod);
            })
            ->when($startDate, function ($q) use ($startDate) {
                $q->whereDate('payment_date', '>=', $startDate);
            })
            ->when($endDate, function ($q) use ($endDate) {
                $q->whereDate('payment_date', '<=', $endDate);
            });

        // Hitung total nominal sesuai hasil filter (sebelum pagination)
        $totalAmount = (clone $query)->sum('amount');

        // Ambil daftar metode pembayaran yang ada di DB untuk isi dropdown filter
        $paymentMethods = \App\Models\VendorPayment::select('payment_method')
            ->whereNotNull('payment_method')
            ->where('payment_method', '!=', '')
            ->distinct()
            ->orderBy('payment_method')
            ->pluck('payment_method');

        $payments = $query->orderBy('payment_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20)
            ->withQueryString();

        return view('vendor_invoices.payment_list', compact(
            'payments',
            'totalAmount',
            'paymentMethods',
            'companies',
            'vendors',
            'search',
            'companyId',
            'vendorId',
            'paymentMethod',
            'startDate',
            'endDate'
        ));
        
        // return view('vendor_invoices.payment_list', compact('payments'));
    }

    // ==========================================
    // 14. CETAK BUKTI PEMBAYARAN (HTML PRINT)
    // ==========================================
    public function printPayment($id)
    {
        $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'invoice.purchaseOrder', 'bank', 'paidByCompany', 'attachments'])->findOrFail($id);

        $invoice = $payment->invoice;
        $totalPaid = $invoice->payments()->sum('amount');
        $sisaTagihan = $invoice->grand_total - $totalPaid;

        return view('vendor_invoices.print_payment', compact('payment', 'invoice', 'sisaTagihan'));
    }

    // ==========================================
    // 15. VERSI 1: HANYA VOUCHER BUKTI BAYAR (PDF)
    // ==========================================
    public function pdfVoucher($id)
    {
        $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'invoice.purchaseOrder', 'bank', 'paidByCompany', 'attachments'])->findOrFail($id);

        $invoice = $payment->invoice;
        $totalPaid = $invoice->payments()->sum('amount');
        $sisaTagihan = max(0, $invoice->grand_total - $totalPaid);
        $withAttachments = false;

        $pdf = Pdf::loadView('vendor_invoices.pdf_payment', compact('payment', 'invoice', 'sisaTagihan', 'withAttachments'))
                  ->setPaper('a4', 'portrait');

        return $pdf->stream('Voucher_Payment_' . $payment->payment_number . '.pdf');
    }

    // ==========================================
    // 16. VERSI 2: VOUCHER BUKTI BAYAR + GABUNG LAMPIRAN (PDF & GAMBAR)
    // ==========================================
    public function pdfComplete($id)
    {
        $payment = \App\Models\VendorPayment::with(['invoice.vendor', 'invoice.purchaseOrder', 'bank', 'paidByCompany', 'attachments'])->findOrFail($id);

        $invoice         = $payment->invoice;
        $totalPaid       = $invoice->payments()->sum('amount');
        $sisaTagihan     = max(0, $invoice->grand_total - $totalPaid);
        $withAttachments = true;

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('vendor_invoices.pdf_payment', compact('payment', 'invoice', 'sisaTagihan', 'withAttachments'))
                  ->setPaper('a4', 'portrait');

        $tempMainPdfPath = storage_path('app/temp_payment_' . uniqid() . '.pdf');
        $pdf->save($tempMainPdfPath);

        $tempFiles = [$tempMainPdfPath];

        try {
            $merger = new \iio\libmergepdf\Merger();
            $merger->addFile($tempMainPdfPath);

            if ($payment->attachments) {
                foreach ($payment->attachments as $attachment) {
                    $pdfAttachmentPath = storage_path('app/public/' . ltrim($attachment->file_path, '/'));
                    if (!file_exists($pdfAttachmentPath)) {
                        $pdfAttachmentPath = public_path('storage/' . ltrim($attachment->file_path, '/'));
                    }

                    if (!file_exists($pdfAttachmentPath)) {
                        continue;
                    }

                    $ext      = strtolower(pathinfo($pdfAttachmentPath, PATHINFO_EXTENSION));
                    $fileName = e($attachment->file_name ?? basename($pdfAttachmentPath));

                    if ($ext === 'pdf') {
                        try {
                            $fpdi = new \setasign\Fpdi\Fpdi();
                            $fpdi->setSourceFile($pdfAttachmentPath);

                            $merger->addFile($pdfAttachmentPath);
                        } catch (\Throwable $e) {
                            $infoHtml = "
                                <div style='border:2px solid #0d6efd; padding:24px; text-align:center; font-family:sans-serif; margin-top:40px; border-radius:8px;'>
                                    <h3 style='color:#0d6efd; margin-bottom:10px;'>LAMPIRAN PDF (TERKOMPRESI / TERKUNCI)</h3>
                                    <p style='margin:6px 0;'>Nama Berkas: <b>{$fileName}</b></p>
                                    <p style='margin:6px 0; color:#555;'>Berkas ini menggunakan format kompresi PDF lanjutan yang tidak dapat digabung otomatis.</p>
                                    <p style='margin:10px 0 0; font-size:12px; color:#777;'>Silakan unduh atau buka lampiran asli langsung melalui halaman detail tagihan di sistem ProcureApp.</p>
                                </div>";
                            $infoPdf  = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($infoHtml)->setPaper('a4', 'portrait');
                            $infoPath = storage_path('app/temp_info_' . uniqid() . '.pdf');
                            $infoPdf->save($infoPath);

                            $merger->addFile($infoPath);
                            $tempFiles[] = $infoPath;
                        }
                    } elseif (in_array($ext, ['jpg', 'jpeg', 'png'])) {
                        $base64  = 'data:' . mime_content_type($pdfAttachmentPath) . ';base64,' . base64_encode(file_get_contents($pdfAttachmentPath));
                        $imgHtml = "<html><body style='margin:0;padding:20px;text-align:center;font-family:sans-serif;'>
                                        <div style='font-size:11pt;color:#475569;margin-bottom:12px;'>Lampiran Bukti Bayar: <b>{$fileName}</b></div>
                                        <img src='{$base64}' style='max-width:100%;max-height:960px;object-fit:contain;'>
                                    </body></html>";
                        $imgPdf  = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($imgHtml)->setPaper('a4', 'portrait');
                        $imgPath = storage_path('app/temp_img_' . uniqid() . '.pdf');
                        $imgPdf->save($imgPath);

                        $merger->addFile($imgPath);
                        $tempFiles[] = $imgPath;
                    }
                }
            }

            $mergedPdfData = $merger->merge();
            $filename      = 'Complete_Payment_' . str_replace('/', '_', $payment->payment_number) . '.pdf';

            return response($mergedPdfData)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="' . $filename . '"');
        } finally {
            foreach ($tempFiles as $tmp) {
                if (file_exists($tmp)) {
                    @unlink($tmp);
                }
            }
        }
    }

    // ==========================================
    // 17. CETAK KWITANSI PELUNASAN FINAL (OFFICIAL RECEIPT)
    // ==========================================
    public function finalReceipt($slug)
    {
        $invoice = VendorInvoice::with([
            'company',
            'vendor',
            'purchaseOrder',
            'payments.bank',
            'payments.paidByCompany',
            'status',
            'creator',
        ])
            ->where('invoice_number', $slug)
            ->firstOrFail();

        if (optional($invoice->status)->slug !== 'paid') {
            return back()->with('error', 'Kwitansi Final belum bisa dicetak karena tagihan belum lunas!');
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('vendor_invoices.pdf_final_receipt', compact('invoice'))
            ->setPaper('a4', 'portrait')
            ->setOptions(['isPhpEnabled' => true]);

        return $pdf->stream('Kwitansi_Lunas_Final_' . str_replace(['/', '\\'], '_', $invoice->invoice_number) . '.pdf');
    }

    // ==========================================
    // 18. CETAK BUNDLE AUDIT LENGKAP (INVOICE + BPR + PO + GR + LAMPIRAN)
    // ==========================================
    public function printAuditBundle(Request $request, $slug)
    {
        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', 300);

        $type   = $request->query('type', 'digital');
        $format = $request->query('format', 'standar');

        $invoice = VendorInvoice::with([
            'vendor',
            'company',
            'purchaseOrder.items.item.itemUoms',
            'purchaseOrder.vendor',
            'purchaseOrder.company',
            'purchaseOrder.billToCompany',
            'purchaseOrder.status',
            'purchaseOrder.user',
            'purchaseOrder.purchaseRequest.department',
            'purchaseOrder.approvals.approver',
            'purchaseOrder.approvals.role',
            'purchaseOrder.attachments',
            'goodsReceipt.items.item',
            'goodsReceipt.po.vendor',
            'goodsReceipt.po.company',
            'goodsReceipt.receiver',
            'items.item',
            'items.goodsReceiptItem.goodsReceipt',
            'payments.attachments',
            'payments.bank',
            'payments.paidByCompany',
            'attachments',
            'creator',
            'status',
        ])->where('invoice_number', $slug)->firstOrFail();

        $tempDir = storage_path('app/public/temp_pdf');
        if (!file_exists($tempDir)) {
            mkdir($tempDir, 0777, true);
        }

        foreach (glob($tempDir . '/*.pdf') as $oldFile) {
            if (is_file($oldFile) && (time() - filemtime($oldFile)) > 3600) {
                @unlink($oldFile);
            }
        }

        $tempFiles = [];

        try {
            $merger = \Webklex\PDFMerger\Facades\PDFMergerFacade::init();

            // DOKUMEN 1: TAGIHAN VENDOR (VENDOR INVOICE)
            $invPdf  = Pdf::loadView('vendor_invoices.print', compact('invoice'))->setPaper('a4', 'portrait');
            $invPath = $tempDir . '/bundle_inv_' . $invoice->id . '_' . uniqid() . '.pdf';
            file_put_contents($invPath, $invPdf->output());
            $merger->addPDF($invPath, 'all');
            $tempFiles[] = $invPath;

            // DOKUMEN 2: BPR (BANK PAYMENT REQUEST)
            $bprPdf  = \App\Services\BprPrintService::renderBprPdf('inv', $slug, $type, $format);
            $bprPath = $tempDir . '/bundle_inv_bpr_' . $invoice->id . '_' . uniqid() . '.pdf';
            file_put_contents($bprPath, $bprPdf->output());
            $merger->addPDF($bprPath, 'all');
            $tempFiles[] = $bprPath;

            // DOKUMEN 3: PURCHASE ORDER (PO) TERKAIT
            if ($invoice->purchaseOrder) {
                $po              = $invoice->purchaseOrder;
                $charges         = DB::table('purchase_order_charges')->where('purchase_order_id', $po->id)->get();
                $extraDiscounts  = DB::table('purchase_order_discounts')->where('purchase_order_id', $po->id)->get();
                $hasBeenApproved = $po->approvals->where('status', 'APPROVED')->isNotEmpty();

                $poPdf  = Pdf::loadView('po.print_pdf', compact('po', 'charges', 'extraDiscounts', 'hasBeenApproved', 'type'))
                    ->setPaper('a4', 'portrait');
                $poPath = $tempDir . '/bundle_inv_po_' . $po->id . '_' . uniqid() . '.pdf';
                file_put_contents($poPath, $poPdf->output());
                $merger->addPDF($poPath, 'all');
                $tempFiles[] = $poPath;
            }

            // DOKUMEN 4: GOODS RECEIPT / SURAT JALAN (GR) TERKAIT
            $grIds = collect();
            if ($invoice->goods_receipt_id) {
                $grIds->push($invoice->goods_receipt_id);
            }
            foreach ($invoice->items as $invItem) {
                if ($invItem->goodsReceiptItem && $invItem->goodsReceiptItem->goods_receipt_id) {
                    $grIds->push($invItem->goodsReceiptItem->goods_receipt_id);
                }
            }
            $grIds = $grIds->unique()->values();

            if ($grIds->isNotEmpty() && view()->exists('gr.print')) {
                $grList = GoodsReceipt::with(['items.item.uom', 'items.purchaseOrderItem', 'po.vendor', 'po.company', 'receiver', 'status'])
                    ->whereIn('id', $grIds)
                    ->orderBy('received_date', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();

                foreach ($grList as $gr) {
                    $groupedItems = $gr->items->groupBy(function ($item) use ($gr) {
                        $whId = $item->warehouse_id ?? $gr->warehouse_id ?? null;
                        if ($whId && Schema::hasTable('warehouses')) {
                            $whName = DB::table('warehouses')->where('id', $whId)->value('name');
                            if ($whName) {
                                return $whName;
                            }
                        }
                        return $item->warehouse_name ?? $gr->warehouse_name ?? 'Gudang Utama';
                    });

                    $grPdf  = Pdf::loadView('gr.print', compact('gr', 'groupedItems'))->setPaper('a4', 'portrait');
                    $grPath = $tempDir . '/bundle_inv_gr_' . $gr->id . '_' . uniqid() . '.pdf';
                    file_put_contents($grPath, $grPdf->output());
                    $merger->addPDF($grPath, 'all');
                    $tempFiles[] = $grPath;
                }
            }

            // DOKUMEN 5: SELURUH LAMPIRAN
            $allFiles = [];
            foreach ($invoice->attachments as $att) {
                $allFiles[] = [
                    'path' => storage_path('app/public/' . ltrim($att->file_path, '/')),
                    'name' => ($att->document_type ? "[{$att->document_type}] " : '') . $att->file_name,
                ];
            }
            foreach ($invoice->payments as $pay) {
                foreach ($pay->attachments as $att) {
                    $allFiles[] = [
                        'path' => storage_path('app/public/' . ltrim($att->file_path, '/')),
                        'name' => "Bukti_Bayar_{$pay->payment_number}_" . $att->file_name,
                    ];
                }
            }
            if ($invoice->purchaseOrder && $invoice->purchaseOrder->attachments) {
                foreach ($invoice->purchaseOrder->attachments as $att) {
                    $allFiles[] = [
                        'path' => storage_path('app/public/' . ltrim($att->file_path, '/')),
                        'name' => 'Lampiran_PO_' . $att->file_name,
                    ];
                }
            }

            foreach ($allFiles as $file) {
                $path = $file['path'];
                $name = $file['name'];

                if (!file_exists($path)) {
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

            $merger->merge();
            $finalOutput = $merger->output();

            $safeInv   = str_replace(['/', '\\'], '_', $invoice->invoice_number);
            $formatTag = $format === 'detail' ? 'DTL' : 'STD';
            $typeTag   = ucfirst($type);

            return response($finalOutput)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', "inline; filename=\"BUNDLE_AUDIT_INV_BPR_PO_GR_{$formatTag}_{$typeTag}_{$safeInv}.pdf\"");
        } finally {
            foreach ($tempFiles as $tmp) {
                if (file_exists($tmp)) {
                    @unlink($tmp);
                }
            }
        }
    }


    // ==========================================
    // CETAK BPR KHUSUS PER TRANSAKSI PEMBAYARAN (PATUNGAN ANTAR PT)
    // ==========================================
    public function printPaymentBpr(Request $request, $id)
    {
        $type = $request->query('type', 'digital');

        $payment = \App\Models\VendorPayment::with([
            'paidByCompany',
            'bank',
            'invoice.vendor',
            'invoice.company',
            'invoice.purchaseOrder.company',
            'invoice.purchaseOrder.billToCompany',
            'invoice.purchaseOrder.approvals.role',
            'invoice.purchaseOrder.approvals.approver',
            'invoice.creator',
            'invoice.items.item',
        ])->findOrFail($id);

        $invoice = $payment->invoice;
        $po      = $invoice->purchaseOrder;

        // Perusahaan pembayar untuk BPR ini mengikuti PT yang dipilih saat bayar
        $payerCompany = $payment->paidByCompany
            ?? ($payment->paid_by_company_id ? \App\Models\Company::find($payment->paid_by_company_id) : null)
            ?? optional($po)->billToCompany
            ?? optional($po)->company
            ?? $invoice->company;

        $invGrandTotal = max(0.01, (float) $invoice->grand_total);
        $payAmount     = (float) $payment->amount;
        $ratio         = min(1, $payAmount / $invGrandTotal);

        $itemNames = $invoice->items->map(fn($it) => optional($it->item)->name ?? 'Item')->unique()->implode(', ');
        $descText  = trim(($itemNames ?: 'Pembayaran Tagihan') . " (Porsi Pembayaran {$payment->payment_number} dari Total " . number_format($invGrandTotal, 0, ',', '.') . ")");

        $bpr = [
            'company'        => $payerCompany,
            'doc_number'     => $payment->payment_number,
            'doc_date'       => $payment->payment_date,
            'due_date'       => $invoice->due_date,
            'created_at'     => $payment->created_at,
            'creator'        => $invoice->creator ?? auth()->user(),
            'vendor_name'    => optional($invoice->vendor)->name ?? '-',
            'vendor_sub_name'=> optional($po)->vendor_sub_name ?? '',
            'vendor_invoice' => $invoice->vendor_invoice_number ?? $invoice->invoice_number,
            'account_number' => optional($po)->account_number ?? '-',
            'currency'       => optional($po)->currency ?? 'IDR',
            'title'          => $itemNames ?: $invoice->invoice_number,
            'notes'          => $payment->notes ?: ($itemNames ?: ''),
            'items'          => [
                [
                    'name'        => $descText,
                    'description' => "Ref Invoice: {$invoice->invoice_number}" . ($po ? " | Ref PO: {$po->po_number}" : ''),
                    'qty'         => 1,
                    'uom'         => 'LS',
                    'total'       => $payAmount,
                    'subtotal'    => $payAmount,
                ],
            ],
            'charges'     => [],
            'discounts'   => [],
            'total_tax'   => 0,
            'grand_total' => $payAmount,
            'approvals'   => $po ? $po->approvals : collect(),
        ];

        $format = 'standar';
        $pdf    = \Barryvdh\DomPDF\Facade\Pdf::loadView('prints.bpr', compact('bpr', 'type', 'format'))
            ->setPaper('a4', 'portrait');

        $safePay = str_replace(['/', '\\'], '_', $payment->payment_number);
        return $pdf->stream("BPR_PAYMENT_{$safePay}.pdf");
    }




}
