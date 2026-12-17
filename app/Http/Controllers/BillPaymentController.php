<?php

namespace App\Http\Controllers;

use App\Models\Bank;
use App\Models\BillPayment;
use App\Models\BillRequest;
use App\Models\Company;
use App\Models\History;
use App\Models\PaymentMethod;
use App\Models\Status;
use App\Services\DocumentNumberService;
use iio\libmergepdf\Merger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use setasign\Fpdi\Fpdi;
use Webklex\PDFMerger\Facades\PDFMergerFacade;

class BillPaymentController extends Controller
{
    /**
     * Helper Sakti untuk mencari status_id khusus tagihan OPEX
     */
    private function getStatusId($slug)
    {
        $status = Status::where('type', 'OPEX')->where('slug', $slug)->first();

        return $status ? $status->id : null;
    }

    private function generatePaymentNumber($payingCompanyId)
    {
        // 1. Ambil Kode Perusahaan Pembayar
        $company = Company::find($payingCompanyId);
        // Jika ada kolom 'code', pakai itu. Jika tidak, ambil 3 huruf pertama nama.
        $code = ($company && ! empty($company->code))
                ? strtoupper($company->code)
                : strtoupper(substr($company->name ?? 'GEN', 0, 3));

        // 2. Format Tanggal: YYYY/MM/DD
        $dateStr = now()->format('Y/m/d');

        // 3. Susun Prefix: PAY/TLKM/2026/02/12/
        $prefix = "PAY/{$code}/{$dateStr}/";

        // 4. Cari Nomor Terakhir (Lock For Update agar tidak duplikat)
        $lastPayment = BillPayment::where('payment_number', 'like', $prefix.'%')
            ->orderBy('id', 'desc')
            ->lockForUpdate()
            ->first();

        if ($lastPayment) {
            // Ambil 4 digit terakhir
            $lastNumber = (int) substr($lastPayment->payment_number, -4);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        // 5. Hasil: PAY/TLKM/2026/02/12/0001
        return $prefix.sprintf('%04d', $newNumber);
    }

    public function index(Request $request)
    {
        $tab = $request->get('tab', 'unpaid');

        // Hitung jumlah antrean untuk badge di Tab
        $unpaidCount = BillRequest::whereHas('status', function ($q) {
            $q->whereIn('slug', ['approved', 'partial']);
        })->count();

        $paidCount = BillRequest::whereHas('status', function ($q) {
            $q->where('slug', 'paid');
        })->count();

        $query = BillRequest::with(['company', 'user', 'payments', 'status'])
            ->orderBy('due_date', 'asc')
            ->latest('id');

        if ($tab === 'paid') {
            $query->whereHas('status', function ($q) {
                $q->where('slug', 'paid');
            });
        } else {
            $query->whereHas('status', function ($q) {
                $q->whereIn('slug', ['approved', 'partial']);
            });
        }

        $debts = $query->get();

        // Data filter dropdown
        $companies = Company::orderBy('name')->get();
        $vendors = $debts->pluck('vendor_name')->filter()->unique()->sort()->values();

        return view('payments.index', compact(
            'debts',
            'companies',
            'vendors',
            'tab',
            'unpaidCount',
            'paidCount'
        ));
    }

    // --- Menampilkan Halaman Form Pembayaran ---
    // --- Menampilkan Halaman Form Pembayaran ---
    public function process($slug)
    {
        $bill = BillRequest::with(['items', 'payments.paymentMethod', 'media', 'status', 'rounding'])
            ->where('bill_number', $slug)
            ->firstOrFail();

        $companies = Company::orderBy('name')->get();
        $paymentMethods = PaymentMethod::where('is_active', true)->orderBy('name')->get();
        $banks = Bank::where('is_active', true)->orderBy('name', 'asc')->get();

        return view('payments.process', compact('bill', 'companies', 'paymentMethods', 'banks'));
    }

    // --- Menyimpan Data Pembayaran (Logika Utama) ---
    public function store(Request $request, $slug)
    {
        $bill = BillRequest::where('bill_number', $slug)->firstOrFail();

        $totalPaidBefore = (float) $bill->payments->sum('amount_paid');
        $remaining = round((float) $bill->amount - $totalPaidBefore, 2);

        $request->validate([
            'amount_paid' => [
                'required',
                'numeric',
                'min:0.01',
                function ($attribute, $value, $fail) use ($remaining) {
                    if (round((float) $value, 2) > $remaining) {
                        $fail('Nominal pembayaran tidak boleh melebihi sisa hutang ('.number_format($remaining, 2, ',', '.').').');
                    }
                },
            ],
            'paid_by_company_id' => 'required|exists:companies,id',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'bank_id' => 'nullable|exists:banks,id',
            'payment_date' => 'required|date',
            'payment_proofs' => 'nullable|array|min:1',
            'payment_proofs.*' => 'nullable|file|max:5120',
        ]);

        $method = PaymentMethod::find($request->payment_method_id);
        if ($method && $method->require_reference && empty($request->transaction_reference)) {
            return back()->withInput()->withErrors(['transaction_reference' => 'Nomor Referensi wajib diisi untuk metode ini.']);
        }

        \DB::beginTransaction();
        try {
            $autoNumber = DocumentNumberService::billPayment(
                $request->paid_by_company_id,
                $request->payment_date
            );

            $selectedBank = $request->filled('bank_id') ? Bank::find($request->bank_id) : null;
            $bankLabel = $selectedBank
                ? ($selectedBank->name.(! empty($selectedBank->account_number) ? ' - '.$selectedBank->account_number : ''))
                : null;

            $paymentCols = Schema::getColumnListing('bill_payments');
            $paymentData = [
                'paid_by_company_id' => $request->paid_by_company_id,
                'payment_number' => $autoNumber,
                'payment_method_id' => $request->payment_method_id,
                'transaction_reference' => $request->transaction_reference,
                'amount_paid' => $request->amount_paid,
                'payment_date' => $request->payment_date,
                'note' => $request->note,
            ];

            if (in_array('bank_id', $paymentCols)) {
                $paymentData['bank_id'] = $selectedBank?->id;
            }
            if (in_array('bank_name', $paymentCols)) {
                $paymentData['bank_name'] = $bankLabel;
            }
            if (! in_array('bank_id', $paymentCols) && ! in_array('bank_name', $paymentCols) && $bankLabel) {
                $paymentData['note'] = trim(($request->note ? $request->note.' | ' : '').'Bank: '.$bankLabel);
            }

            $payment = $bill->payments()->create($paymentData);

            // Upload File Bukti Bayar
            if ($request->hasFile('payment_proofs')) {
                $basePath = \DB::table('system_settings')->where('setting_key', 'path_payment_opex')->value('setting_value') ?: 'attachments/payment_opex';
                $safePaymentNumber = str_replace(['/', '\\'], '-', $autoNumber);
                $storagePath = $basePath.'/'.$safePaymentNumber;

                foreach ($request->file('payment_proofs') as $index => $file) {
                    if ($file && $file->isValid()) {
                        $description = $request->payment_proof_descriptions[$index] ?? 'Dokumen Pendukung';
                        $originalName = $file->getClientOriginalName();

                        $path = $file->storeAs($storagePath, time().'_'.uniqid().'_'.str_replace(' ', '_', $originalName), 'public');

                        \DB::table('payment_attachments')->insert([
                            'bill_payment_id' => $payment->id,
                            'file_name' => $originalName,
                            'file_path' => str_replace('\\', '/', $path),
                            'description' => $description,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }

            // Update Status Tagihan
            $totalPaidNow = round($totalPaidBefore + (float) $request->amount_paid, 2);
            $isLunas = false;

            if ($totalPaidNow >= round((float) $bill->amount, 2)) {
                $bill->status_id = $this->getStatusId('paid');
                $isLunas = true;

                if ($bill->is_recurring) {
                    $interval = $bill->recurring_interval ?? 1;
                    $period = $bill->recurring_period ?? 'months';
                    $bill->next_generation_date = now()->add($interval, $period);
                }
            } else {
                $bill->status_id = $this->getStatusId('partial');
            }
            $bill->save();

            $curr = strtoupper($bill->currency ?? 'IDR');
            $decimals = in_array($curr, ['IDR', 'JPY']) ? 0 : 2;
            $actionTitle = $isLunas ? 'Pembayaran Lunas' : 'Pembayaran Termin (Cicilan)';
            $bankNote = $bankLabel ? " | Bank: {$bankLabel}" : '';

            History::create([
                'user_id' => auth()->id(),
                'record_type' => BillRequest::class,
                'record_id' => $bill->id,
                'action' => $actionTitle,
                'note' => "Via: {$method->name}{$bankNote} | Ref: {$autoNumber} | {$curr} ".number_format((float) $request->amount_paid, $decimals, ',', '.'),
            ]);

            \DB::commit();

            return redirect()->route('payments.index')->with('success', "Pembayaran berhasil. No Ref: $autoNumber");

        } catch (\Exception $e) {
            \DB::rollback();

            return back()->withInput()->with('error', 'Gagal menyimpan: '.$e->getMessage());
        }
    }

    public function destroy(Request $request, $payment_slug)
    {
        // 🔥 PERBAIKAN: Cari Pembayaran berdasarkan payment_number
        $payment = BillPayment::where('payment_number', $payment_slug)->firstOrFail();
        $bill = BillRequest::findOrFail($payment->bill_request_id);

        \DB::beginTransaction();
        try {
            $reason = $request->input('void_reason', 'Tanpa alasan');
            $amount = number_format($payment->amount_paid, 0, ',', '.');
            $user = auth()->user()->name;

            History::create([
                'user_id' => auth()->id(),
                'record_type' => BillRequest::class,
                'record_id' => $bill->id,
                'action' => 'VOID PAYMENT',
                'note' => "Void Ref: {$payment->payment_number} ({$bill->currency} {$amount}). Alasan: {$reason} (oleh {$user})",
            ]);

            // B. HAPUS DATA PEMBAYARAN & FILE FISIK (KONSEP CUSTOM)
            $attachments = \DB::table('payment_attachments')->where('bill_payment_id', $payment->id)->get();
            foreach ($attachments as $att) {
                if (\Storage::disk('public')->exists($att->file_path)) {
                    \Storage::disk('public')->delete($att->file_path);
                }
            }
            \DB::table('payment_attachments')->where('bill_payment_id', $payment->id)->delete();
            $payment->delete();

            $bill->load('payments');
            $totalPaidNow = $bill->payments->sum('amount_paid');

            if ($totalPaidNow <= 0) {
                $bill->status_id = $this->getStatusId('approved');
            } else {
                $bill->status_id = $this->getStatusId('partial');
            }
            $bill->save();

            \DB::commit();

            return back()->with('success', 'Pembayaran berhasil dibatalkan (VOID).');

        } catch (\Exception $e) {
            \DB::rollback();

            return back()->with('error', 'Gagal membatalkan: '.$e->getMessage());
        }
    }

    // Cetak Bukti Bayar Satuan (Kuitansi)
    public function printReceipt($payment_slug)
    {
        // 🔥 PERBAIKAN: Cari Pembayaran berdasarkan payment_number
        $payment = BillPayment::with(['billRequest', 'paymentMethod', 'paidByCompany'])
            ->where('payment_number', $payment_slug)->firstOrFail();

        $pdf = \PDF::loadView('payments.print_receipt', compact('payment'));

        return $pdf->stream('Receipt-'.str_replace('/', '-', $payment->payment_number).'.pdf');
    }

    // Cetak Rekapitulasi Pembayaran (Keseluruhan / Per Periode)
    public function printStatement(Request $request, $slug)
    {
        $bill = BillRequest::with(['company', 'items', 'payments.paymentMethod', 'status'])
            ->where('bill_number', $slug)->firstOrFail();

        $paymentsQuery = $bill->payments()->with('paymentMethod');

        if ($request->filled('start_date')) {
            $paymentsQuery->whereDate('payment_date', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $paymentsQuery->whereDate('payment_date', '<=', $request->end_date);
        }

        $payments = $paymentsQuery->orderBy('payment_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $rows = $payments->map(function ($pay) {
            $rawNote   = trim((string) ($pay->note ?? ''));
            $bankInfo  = $pay->bank_name ?? null;
            $cleanNote = $rawNote;

            if (!$bankInfo && str_contains($rawNote, 'Bank:')) {
                $parts          = explode('|', $rawNote);
                $remainingNotes = [];
                foreach ($parts as $p) {
                    $pTrim = trim($p);
                    if (str_starts_with($pTrim, 'Bank:')) {
                        $bankInfo = trim(substr($pTrim, 5));
                    } elseif ($pTrim !== '') {
                        $remainingNotes[] = $pTrim;
                    }
                }
                $cleanNote = implode(' | ', $remainingNotes);
            }

            return [
                'date'      => $pay->payment_date,
                'number'    => $pay->payment_number,
                'reference' => $pay->transaction_reference,
                'method'    => optional($pay->paymentMethod)->name ?? '-',
                'bank'      => $bankInfo,
                'note'      => $cleanNote,
                'amount'    => (float) $pay->amount_paid,
            ];
        })->toArray();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('prints.statement_of_account', [
            'docType'             => 'OPEX',
            'companyName'         => optional($bill->company)->name ?? 'PERUSAHAAN INTERNAL',
            'docNumber'           => $bill->bill_number,
            'vendorName'          => $bill->vendor_name ?? '-',
            'subject'             => $bill->title ?? '-',
            'vendorInvoiceNumber' => $bill->vendor_invoice_number ?? null,
            'invoiceDate'         => $bill->invoice_date,
            'dueDate'             => $bill->due_date,
            'statusName'          => strtoupper(optional($bill->status)->name ?? 'PROSES'),
            'currency'            => $bill->currency ?? 'IDR',
            'totalBilled'         => (float) $bill->amount,
            'totalPaidAll'        => (float) $bill->payments->sum('amount_paid'),
            'totalPaidFiltered'   => (float) $payments->sum('amount_paid'),
            'start_date'          => $request->start_date,
            'end_date'            => $request->end_date,
            'rows'                => $rows,
        ])->setPaper('a4', 'portrait')
        ->setOptions(['isPhpEnabled' => true]);;

        $fileName = 'Rekap-Pembayaran-' . str_replace(['/', '\\'], '-', $bill->bill_number) . '.pdf';

        return $pdf->stream($fileName);
    }

    // =========================================================================
    // 12. SKENARIO 2: BATALKAN PEMBAYARAN (VOID PAYMENT) DARI KASIR
    // =========================================================================
    public function voidPayment(Request $request, $payment_id)
    {
        // 1. Gembok fitur ini hanya untuk Manager & Super Admin
        if (! auth()->user()->hasAnyRole(['super-admin', 'manager', 'Super Administrator'])) {
            abort(403, 'Anda tidak memiliki wewenang membatalkan pembayaran.');
        }

        $request->validate([
            'void_reason' => 'required|string|min:10',
        ]);

        DB::beginTransaction();
        try {
            $payment = BillPayment::findOrFail($payment_id);
            $bill = BillRequest::findOrFail($payment->bill_request_id);

            // 2. Kembalikan status Bill menjadi Unpaid / Approved (Gunakan Helper Sakti)
            $bill->update(['status_id' => $this->getStatusId('approved')]);

            // 3. Catat di Riwayat (Audit Trail) SIAPA yang membatalkan dan ALASANNYA
            // 🔥 Perbaikan: Gunakan Model History yang benar
            History::create([
                'user_id' => auth()->id(),
                'record_type' => BillRequest::class,
                'record_id' => $bill->id,
                'action' => 'Pembayaran Dibatalkan',
                'note' => 'Nominal Rp '.number_format($payment->amount_paid, 0, ',', '.').' dibatalkan. Alasan: '.$request->void_reason,
            ]);

            // 4. Hapus data pembayaran
            $payment->delete();

            DB::commit();

            return back()->with('success', 'Pembayaran berhasil dibatalkan. Tagihan kembali berstatus Belum Dibayar (Approved).');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Gagal membatalkan pembayaran: '.$e->getMessage());
        }
    }

    // =========================================================================
    // 13. SKENARIO 1: UPLOAD BUKTI BAYAR SUSULAN DARI KASIR
    // =========================================================================
    public function addLateAttachment(Request $request, $payment_id)
    {
        $request->validate([
            'attachment' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'note' => 'nullable|string',
        ]);

        try {
            $payment = BillPayment::findOrFail($payment_id);

            // 🔥 1. Ambil path dinamis dari system_settings (Sama seperti PO/PR)
            $basePath = \DB::table('system_settings')->where('setting_key', 'path_payment_opex')->value('setting_value') ?: 'attachments/payment_opex';
            $safePaymentNumber = str_replace(['/', '\\'], '-', $payment->payment_number);
            $storagePath = $basePath.'/'.$safePaymentNumber;

            // 2. Simpan file fisik
            $file = $request->file('attachment');
            $originalName = $file->getClientOriginalName();
            $path = $file->storeAs($storagePath, time().'_'.uniqid().'_'.str_replace(' ', '_', $originalName), 'public');

            // 🔥 3. Masukkan ke database menggunakan DB Builder agar seragam dengan fungsi store()
            \DB::table('payment_attachments')->insert([
                'bill_payment_id' => $payment->id,
                'file_name' => $originalName,
                'file_path' => str_replace('\\', '/', $path),
                'description' => $request->note ?? 'Lampiran Susulan',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return back()->with('success', 'Lampiran bukti susulan berhasil ditambahkan!');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal mengunggah lampiran: '.$e->getMessage());
        }
    }

    public function printReceiptWithAttachments($payment_slug)
    {
        $payment = BillPayment::with(['billRequest', 'paymentMethod', 'paidByCompany', 'attachments'])
            ->where('payment_number', $payment_slug)
            ->firstOrFail();

        $mergeablePdfs = [];
        $attachmentStatus = []; // Menyimpan status tiap file untuk ditampilkan menyatu di Blade

        if ($payment->attachments && $payment->attachments->count() > 0) {
            foreach ($payment->attachments as $attachment) {
                $attachmentPath = storage_path('app/public/'.ltrim($attachment->file_path, '/'));
                if (! file_exists($attachmentPath)) {
                    $attachmentPath = public_path('storage/'.ltrim($attachment->file_path, '/'));
                }

                $ext = strtolower(pathinfo($attachment->file_path, PATHINFO_EXTENSION));
                $fileName = $attachment->file_name ?? basename($attachment->file_path);

                if (! file_exists($attachmentPath)) {
                    $attachmentStatus[$attachment->id] = [
                        'status' => 'missing',
                        'message' => 'Berkas fisik tidak ditemukan di server.',
                    ];

                    continue;
                }

                if ($ext === 'pdf') {
                    try {
                        $fpdi = new Fpdi;
                        $fpdi->setSourceFile($attachmentPath);

                        $mergeablePdfs[] = $attachmentPath;
                        $attachmentStatus[$attachment->id] = [
                            'status' => 'merged',
                            'message' => 'Dokumen PDF ini telah digabungkan secara otomatis di halaman akhir kuitansi ini.',
                        ];
                    } catch (\Throwable $e) {
                        $attachmentStatus[$attachment->id] = [
                            'status' => 'compressed',
                            'message' => 'Format kompresi PDF lanjutan / terkunci (tidak dapat digabung otomatis). Silakan unduh berkas asli langsung melalui halaman detail pembayaran di ProcureApp.',
                        ];
                    }
                } elseif (in_array($ext, ['jpg', 'jpeg', 'png'])) {
                    $attachmentStatus[$attachment->id] = [
                        'status' => 'image',
                        'message' => 'Lampiran gambar ditampilkan di atas.',
                    ];
                }
            }
        }

        $company = $payment->paidByCompany ?? optional($payment->billRequest)->company;

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('prints.payment_voucher', [
            'payment'           => $payment,
            'companyName'       => optional($company)->name ?? 'PERUSAHAAN INTERNAL',
            'companyAddress'    => optional($company)->address ?? 'Finance & Accounting Department',
            'docType'           => 'OPEX',
            'payeeName'         => optional($payment->billRequest)->vendor_name ?? '-',
            'refNumber'         => optional($payment->billRequest)->bill_number ?? '-',
            'paymentMethodName' => optional($payment->paymentMethod)->name ?? '-',
            'bankName'          => $payment->bank_name ?? null,
            'referenceNumber'   => $payment->transaction_reference ?? null,
            'description'       => 'Pembayaran tagihan OPEX: ' . (optional($payment->billRequest)->title ?? '-'),
            'notes'             => $payment->note ?? null,
            'currency'          => optional($payment->billRequest)->currency ?? 'IDR',
            'amount'            => (float) $payment->amount_paid,
            'remainingBalance'  => null, // atau isi sisa hutang OPEX jika ingin ditampilkan
            'withAttachments'   => true,
            'attachmentStatus'  => $attachmentStatus,
        ])->setPaper('A4', 'portrait');

        $tempMainPdfPath = storage_path('app/temp_opex_payment_'.uniqid().'.pdf');
        $pdf->save($tempMainPdfPath);

        try {
            $merger = new Merger;
            $merger->addFile($tempMainPdfPath);

            // 2. HANYA GABUNGKAN PDF YANG KOMPATIBEL
            foreach ($mergeablePdfs as $validPdfPath) {
                $merger->addFile($validPdfPath);
            }

            $mergedPdfData = $merger->merge();
            $filename = 'Kuitansi_Lengkap_'.str_replace(['/', '\\'], '_', $payment->payment_number).'.pdf';

            return response($mergedPdfData)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="'.$filename.'"');
        } finally {
            if (file_exists($tempMainPdfPath)) {
                @unlink($tempMainPdfPath);
            }
        }
    }

    


    // =========================================================================
    // HELPER: SIAPKAN DATA BPR OPEX (SATUAN / UOM KONSISTEN & ANTI-HARDCODE)
    // =========================================================================
    protected function prepareOpexBprData($slug)
    {
        $bill = BillRequest::with([
            'company',
            'items',
            'payments',
        ])->where('bill_number', $slug)->firstOrFail();

        // Ambil user pembuat secara aman (menyesuaikan nama kolom di tabel bill_requests)
        $creatorId = $bill->user_id ?? $bill->created_by ?? $bill->requester_id ?? null;
        $creator   = $creatorId
            ? \App\Models\User::with('department')->find($creatorId)
            : null;

        $approvals = \App\Models\DocumentApproval::with('role')
            ->where('document_id', $bill->id)
            ->whereIn('document_type', [BillRequest::class, 'BillRequest', 'OPEX'])
            ->orderBy('step_order', 'asc')
            ->get();

        // 1. Siapkan cache Master Item (jika bill_request_items menyimpan item_id)
        $itemUomIdMap = [];
        $itemIds = $bill->items->pluck('item_id')->filter()->unique()->values()->toArray();
        if (!empty($itemIds) && \Illuminate\Support\Facades\Schema::hasTable('items')) {
            $itemUomIdMap = \Illuminate\Support\Facades\DB::table('items')
                ->whereIn('id', $itemIds)
                ->pluck('uom_id', 'id')
                ->toArray();
        }

        // 2. Gabungkan uom_id dari bill_request_items DAN dari master items
        $uomMap = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('uoms')) {
            $directUomIds = $bill->items->pluck('uom_id')->filter()->toArray();
            $masterUomIds = array_filter(array_values($itemUomIdMap));
            $allUomIds    = array_unique(array_merge($directUomIds, $masterUomIds));

            if (!empty($allUomIds)) {
                $uomRows = \Illuminate\Support\Facades\DB::table('uoms')
                    ->whereIn('id', $allUomIds)
                    ->get();
                foreach ($uomRows as $u) {
                    $uomMap[$u->id] = $u->name ?? $u->uom_name ?? $u->code ?? '';
                }
            }
        }

        $items = $bill->items->map(function ($item) use ($uomMap, $itemUomIdMap) {
            $uomName = null;

            // 1. Cek kolom uom_id langsung di bill_request_items
            if (!empty($item->uom_id) && !empty($uomMap[$item->uom_id])) {
                $uomName = $uomMap[$item->uom_id];
            }

            // 2. Fallback ke uom_id milik Master Item (items.uom_id -> uoms.name)
            if (!$uomName && !empty($item->item_id) && !empty($itemUomIdMap[$item->item_id])) {
                $masterUomId = $itemUomIdMap[$item->item_id];
                if (!empty($uomMap[$masterUomId])) {
                    $uomName = $uomMap[$masterUomId];
                }
            }

            // 3. Cek kolom teks langsung (uom_name / unit / uom)
            if (!$uomName) {
                $rawUom = $item->uom_name ?? $item->unit ?? $item->uom ?? null;
                if (is_object($rawUom)) {
                    $uomName = $rawUom->name ?? $rawUom->uom_name ?? $rawUom->code ?? null;
                } elseif (is_string($rawUom) && trim($rawUom) !== '') {
                    $uomName = trim($rawUom);
                }
            }

            return [
                'name'            => $item->name ?? $item->description ?? '-',
                'description'     => $item->description ?? '',
                'qty'             => (float) ($item->qty ?? 1),
                'uom'             => $uomName ?: 'LS',
                'discount_amount' => (float) ($item->discount_amount ?? 0),
                'tax_amount'      => (float) ($item->tax_amount ?? 0),
                'subtotal'        => (float) ($item->subtotal ?? $item->amount ?? 0),
                'total'           => (float) ($item->amount ?? 0),
            ];
        })->toArray();

        return [
            'bill' => $bill,
            'bpr'  => [
                'company'        => $bill->company,
                'creator'        => $creator,
                'created_at'     => $bill->created_at,
                'doc_number'     => $bill->bill_number,
                'doc_date'       => $bill->invoice_date ?? $bill->created_at,
                'due_date'       => $bill->due_date,
                'vendor_name'    => $bill->vendor_name ?? '-',
                'vendor_invoice' => $bill->vendor_invoice_number ?? null,
                'account_number' => $bill->account_number ?? null,
                'title'          => $bill->title ?? '-',
                'notes'          => $bill->notes ?? $bill->description ?? '',
                'currency'       => $bill->currency ?? 'IDR',
                'items'          => $items,
                'charges'        => [],
                'discounts'      => [],
                'total_tax'      => (float) ($bill->tax_amount ?? 0),
                'grand_total'    => (float) $bill->amount,
                'approvals'      => $approvals,
            ],
        ];
    }

    // =========================================================================
    // CETAK BPR STANDAR (RINGKAS)
    // =========================================================================
    public function printBpr(Request $request, $slug)
    {
        $type   = $request->query('type', 'digital');
        $format = $request->query('format', 'standar');
        $data   = $this->prepareOpexBprData($slug);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('prints.bpr', [
            'bpr'    => $data['bpr'],
            'type'   => $type,
            'format' => $format,
        ])->setPaper('a4', 'portrait');

        $fileName = 'BPR-' . str_replace(['/', '\\'], '-', $slug) . '.pdf';
        return $pdf->stream($fileName);
    }

    // =========================================================================
    // CETAK BPR DETAIL (PAJAK, DISKON & BIAYA)
    // =========================================================================
    public function printBprDetail(Request $request, $slug)
    {
        $type = $request->query('type', 'digital');
        $data = $this->prepareOpexBprData($slug);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('prints.bpr', [
            'bpr'    => $data['bpr'],
            'type'   => $type,
            'format' => 'detail',
        ])->setPaper('a4', 'portrait');

        $fileName = 'BPR-Detail-' . str_replace(['/', '\\'], '-', $slug) . '.pdf';
        return $pdf->stream($fileName);
    }

    // =========================================================================
    // CETAK BPR + GABUNG LAMPIRAN PDF
    // =========================================================================
    public function printBprWithAttachments(Request $request, $slug)
    {
        $type   = $request->query('type', 'digital');
        $format = $request->query('format', 'standar');
        $data   = $this->prepareOpexBprData($slug);
        $bill   = $data['bill'];

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('prints.bpr', [
            'bpr'    => $data['bpr'],
            'type'   => $type,
            'format' => $format,
        ])->setPaper('a4', 'portrait');

        $tempMainPdfPath = storage_path('app/temp_bpr_opex_' . uniqid() . '.pdf');
        $pdf->save($tempMainPdfPath);

        try {
            $merger = new Merger;
            $merger->addFile($tempMainPdfPath);

            // Gabungkan lampiran PDF tagihan OPEX jika ada
            if ($bill->attachments && $bill->attachments->count() > 0) {
                foreach ($bill->attachments as $att) {
                    $attPath = storage_path('app/public/' . ltrim($att->file_path, '/'));
                    if (!file_exists($attPath)) {
                        $attPath = public_path('storage/' . ltrim($att->file_path, '/'));
                    }
                    if (!file_exists($attPath)) continue;

                    $ext = strtolower(pathinfo($att->file_path, PATHINFO_EXTENSION));
                    if ($ext === 'pdf') {
                        try {
                            $fpdi = new Fpdi;
                            $fpdi->setSourceFile($attPath);
                            $merger->addFile($attPath);
                        } catch (\Throwable $e) {
                            // Lewati PDF dengan kompresi tidak didukung FPDI
                        }
                    }
                }
            }

            $mergedPdfData = $merger->merge();
            $fileName = 'BPR-Lengkap-' . str_replace(['/', '\\'], '-', $slug) . '.pdf';

            return response($mergedPdfData)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="' . $fileName . '"');
        } finally {
            if (file_exists($tempMainPdfPath)) {
                @unlink($tempMainPdfPath);
            }
        }
    }
    



}
