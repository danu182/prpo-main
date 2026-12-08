<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\BillRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use App\Services\GoogleSheetService;
use App\Services\DocumentNumberService;
use App\Services\RoundingService;

class GenerateRecurringBills extends Command
{
    protected $signature = 'bills:generate-recurring {--start= : Tarikh Mula (YYYY-MM-DD)} {--end= : Tarikh Akhir (YYYY-MM-DD)}';

    protected $description = 'Mengecek dan meng-generate tagihan berulang (OPEX) berdasarkan tarikh tertentu, lalu mengirimkannya ke Google Sheet.';

    public function handle()
    {
        $startDate = $this->option('start');
        $endDate   = $this->option('end');
        $today     = Carbon::today()->toDateString();

        // LOGIKA TARGET TARIKH MAKSIMAL
        if ($endDate) {
            $limitDate = Carbon::parse($endDate)->endOfDay();
        } elseif ($startDate) {
            $limitDate = Carbon::parse(max($today, $startDate))->endOfDay();
        } else {
            $limitDate = Carbon::parse($today)->endOfDay();
        }

        // Ambil semua tagihan induk yang aktif
        $query = BillRequest::with(['items.item', 'charges.chargeType', 'discounts.discountType', 'company', 'user'])
                    ->where('is_recurring', true)
                    ->whereNotNull('next_generation_date');

        if ($startDate && $endDate) {
            $this->info("Memulakan semakan dari {$startDate} hingga {$endDate}...");
            $query->whereDate('next_generation_date', '<=', $endDate);
        } elseif ($startDate) {
            $this->info("Memulakan semakan bermula dari {$startDate}...");
            $query->whereDate('next_generation_date', '>=', $startDate);
        } elseif ($endDate) {
            $this->info("Memulakan semakan sehingga {$endDate}...");
            $query->whereDate('next_generation_date', '<=', $endDate);
        } else {
            $this->info("Memulakan semakan sehingga hari ini ({$today})...");
            $query->whereDate('next_generation_date', '<=', $today);
        }

        $recurringBills = $query->get();

        if ($recurringBills->isEmpty()) {
            $this->info("Tidak ada jadwal tagihan berulang untuk tempoh yang dipilih.");
            return;
        }

        $countSuccess   = 0;
        $roundingConfig = RoundingService::getConfig();

        foreach ($recurringBills as $masterBill) {
            $loopCount = 0; // Pengaman max 60 siklus sekaligus

            while (Carbon::parse($masterBill->next_generation_date)->lte($limitDate) && $loopCount < 60) {

                DB::beginTransaction();
                try {
                    $companyName   = $masterBill->company ? $masterBill->company->name : '-';
                    $newBillNumber = DocumentNumberService::billOpex(
                        $masterBill->company_id,
                        $masterBill->next_generation_date
                    );

                    // Warisi rounding_mode dari tagihan induk, atau fallback ke default system_settings
                    $roundingMode = $masterBill->rounding_mode ?: $roundingConfig['default_mode'];

                    $newBill = $masterBill->replicate();
                    $newBill->bill_number            = $newBillNumber;
                    $newBill->invoice_date           = $masterBill->next_generation_date;
                    $newBill->rounding_mode          = $roundingMode;

                    $daysToDue = Carbon::parse($masterBill->invoice_date)->diffInDays(Carbon::parse($masterBill->due_date));
                    $newBill->due_date = Carbon::parse($masterBill->next_generation_date)->addDays($daysToDue);

                    $newBill->is_recurring           = false;
                    $newBill->recurring_interval     = null;
                    $newBill->recurring_period       = null;
                    $newBill->next_generation_date   = null;
                    $newBill->current_approval_level = 0;
                    $newBill->rejection_reason       = null;

                    // Perbarui label [Periode: ...] secara akurat untuk siklus baru
                    $periodeBaru = Carbon::parse($newBill->invoice_date)
                        ->addMonths((int) $masterBill->period_offset)
                        ->translatedFormat('F Y');

                    $cleanDesc = trim((string) preg_replace('/\[Periode:\s*[^\]]+\]/i', '', (string) ($masterBill->description ?? '')));
                    $newBill->description = $cleanDesc !== ''
                        ? "{$cleanDesc} [Periode: {$periodeBaru}]"
                        : "[Periode: {$periodeBaru}]";

                    // Hitung ulang grand total menggunakan RoundingService (mengikuti kelipatan step di database)
                    $rawTotal = max(0, ((float) $masterBill->subtotal - (float) $masterBill->total_discount) + (float) $masterBill->total_tax + (float) $masterBill->total_charge);
                    $newBill->amount = RoundingService::calculate($rawTotal, $roundingMode);

                    $newBill->save();

                    $childRows = [];

                    foreach ($masterBill->items as $item) {
                        $newItem = $item->replicate();
                        $newItem->bill_request_id = $newBill->id;
                        $newItem->save();

                        $infoTambahan = "";
                        if ($newItem->discount_amount > 0) {
                            $infoTambahan .= (strtoupper($newItem->discount_type) === 'PERCENT')
                                ? " (-Disc {$newItem->discount_value}%)"
                                : " (-Diskon Rp" . number_format($newItem->discount_amount, 0, ',', '.') . ")";
                        }
                        if ($newItem->tax_amount > 0) {
                            $infoTambahan .= (strtoupper($newItem->tax_type) === 'PERCENT')
                                ? " (+PPN {$newItem->tax_value}%)"
                                : " (+Pajak Rp" . number_format($newItem->tax_amount, 0, ',', '.') . ")";
                        }

                        $dppSheet     = $newItem->subtotal - $newItem->discount_amount;
                        $categoryName = optional(optional($newItem->item)->category)->name ?? 'Lainnya';

                        $childRows[] = [
                            Carbon::parse($newBill->invoice_date)->format('d-M-Y'),
                            $companyName,
                            $newBill->vendor_name,
                            "  ↳ [Item] " . $newItem->name . " (Periode: " . $periodeBaru . ")" . $infoTambahan,
                            $categoryName,
                            $dppSheet,
                            $newItem->tax_amount,
                            $newItem->amount,
                            $newBill->vendor_invoice_number ?? '-',
                            $newBill->account_number ?? '-',
                            $newBillNumber,
                            $masterBill->user->name ?? 'System',
                            '-',
                            $newItem->description ?? '-'
                        ];
                    }

                    foreach ($masterBill->charges as $charge) {
                        $newCharge = $charge->replicate();
                        $newCharge->bill_request_id = $newBill->id;
                        $newCharge->save();

                        $chargeName = optional($newCharge->chargeType)->name ?? 'Biaya Tambahan';
                        $note       = !empty($newCharge->note) ? ' (' . $newCharge->note . ')' : '';

                        $childRows[] = [
                            Carbon::parse($newBill->invoice_date)->format('d-M-Y'),
                            $companyName,
                            $newBill->vendor_name,
                            "  ↳ [+] " . $chargeName . $note,
                            'Biaya Tambahan',
                            $newCharge->amount,
                            0,
                            $newCharge->amount,
                            $newBill->vendor_invoice_number ?? '-',
                            $newBill->account_number ?? '-',
                            $newBillNumber,
                            $masterBill->user->name ?? 'System',
                            '-',
                            $newCharge->note ?? '-'
                        ];
                    }

                    foreach ($masterBill->discounts as $discount) {
                        $newDiscount = $discount->replicate();
                        $newDiscount->bill_request_id = $newBill->id;
                        $newDiscount->save();

                        $discName = optional($newDiscount->discountType)->name ?? 'Potongan';
                        $note     = !empty($newDiscount->note) ? ' (' . $newDiscount->note . ')' : '';

                        $childRows[] = [
                            Carbon::parse($newBill->invoice_date)->format('d-M-Y'),
                            $companyName,
                            $newBill->vendor_name,
                            "  ↳ [-] " . $discName . $note,
                            'Potongan / Diskon',
                            -abs($newDiscount->amount),
                            0,
                            -abs($newDiscount->amount),
                            $newBill->vendor_invoice_number ?? '-',
                            $newBill->account_number ?? '-',
                            $newBillNumber,
                            $masterBill->user->name ?? 'System',
                            '-',
                            $newDiscount->note ?? '-'
                        ];
                    }

                    // COPY WORKFLOW (SEQUENTIAL: STEP 1 = PENDING, STEP BERIKUTNYA = WAITING)
                    $historyLog = \App\Models\History::where('record_id', $masterBill->id)
                        ->whereIn('record_type', [get_class($masterBill), 'App\Models\BillRequest', 'OPEX'])
                        ->where('action', 'SYSTEM')
                        ->where('note', 'like', '%Rute Persetujuan Khusus:%')
                        ->orderBy('id', 'desc')
                        ->first();

                    $needsApproval = false;
                    if ($historyLog) {
                        $parts        = explode('Rute Persetujuan Khusus:', $historyLog->note);
                        $workflowName = trim($parts[1] ?? '');
                        $workflow     = \App\Models\ApprovalWorkflow::with('steps')
                            ->where('name', $workflowName)
                            ->where('is_active', true)
                            ->first();

                        if ($workflow && $workflow->steps->count() > 0) {
                            $isFirstStep = true;
                            foreach ($workflow->steps->sortBy('step_order') as $step) {
                                \App\Models\DocumentApproval::create([
                                    'document_id'          => $newBill->id,
                                    'document_type'        => get_class($newBill),
                                    'role_id'              => $step->role_id,
                                    'user_id'              => $step->user_id ?? $step->specific_user_id ?? $step->approver_id ?? null,
                                    'target_department_id' => $step->target_department_id ?? $step->department_id ?? null,
                                    'step_order'           => $step->step_order,
                                    'status'               => $isFirstStep ? 'PENDING' : 'WAITING'
                                ]);
                                $isFirstStep = false;
                            }
                            $needsApproval = true;
                            \App\Models\History::create([
                                'user_id'     => $masterBill->user_id,
                                'record_type' => BillRequest::class,
                                'record_id'   => $newBill->id,
                                'action'      => 'SYSTEM',
                                'note'        => "Menggunakan Rute Persetujuan Khusus: " . $workflow->name
                            ]);
                        }
                    }

                    if (!$needsApproval) {
                        $needsApproval = \App\Services\ApprovalService::generateWorkflow($newBill);
                        if ($needsApproval) {
                            $allAppr = \App\Models\DocumentApproval::where('document_id', $newBill->id)
                                ->whereIn('document_type', [get_class($newBill), 'OPEX', 'BillRequest'])
                                ->orderBy('step_order', 'asc')
                                ->get();

                            $isFirstStep = true;
                            foreach ($allAppr as $ap) {
                                $ap->update(['status' => $isFirstStep ? 'PENDING' : 'WAITING']);
                                $isFirstStep = false;
                            }

                            \App\Models\History::create([
                                'user_id'     => $masterBill->user_id,
                                'record_type' => BillRequest::class,
                                'record_id'   => $newBill->id,
                                'action'      => 'SYSTEM',
                                'note'        => "Menggunakan Rute Persetujuan Departemen Standar yang berlaku saat ini."
                            ]);
                        }
                    }

                    if ($needsApproval) {
                        $statusPending = \App\Models\Status::where('type', 'OPEX')->where('slug', 'pending')->first();
                        $newBill->update(['status_id' => $statusPending ? $statusPending->id : 1]);
                    } else {
                        $statusApproved = \App\Models\Status::where('type', 'OPEX')->where('slug', 'approved')->first();
                        $newBill->update(['status_id' => $statusApproved ? $statusApproved->id : 3]);
                        \App\Models\History::create([
                            'user_id'     => $masterBill->user_id,
                            'record_type' => BillRequest::class,
                            'record_id'   => $newBill->id,
                            'action'      => 'AUTO-APPROVED',
                            'note'        => "Tagihan langsung disetujui karena tidak ada aturan batas persetujuan yang aktif."
                        ]);
                    }

                    // MAJUKAN TANGGAL INDUK UNTUK PUTARAN BERIKUTNYA
                    $interval = $masterBill->recurring_interval ?? 1;
                    $period   = $masterBill->recurring_period ?? 'months';
                    $masterBill->next_generation_date = Carbon::parse($masterBill->next_generation_date)->add($interval, $period);
                    $masterBill->save();

                    \App\Models\History::create([
                        'user_id'     => $masterBill->user_id,
                        'record_type' => BillRequest::class,
                        'record_id'   => $masterBill->id,
                        'action'      => 'AUTO-GENERATE',
                        'note'        => "Sistem berhasil membuat tagihan periode ini secara otomatis. (Ref Baru: {$newBillNumber})"
                    ]);
                    \App\Models\History::create([
                        'user_id'     => $masterBill->user_id,
                        'record_type' => BillRequest::class,
                        'record_id'   => $newBill->id,
                        'action'      => 'CREATED',
                        'note'        => "Tagihan dibuat otomatis (Recurring dari: {$masterBill->bill_number})."
                    ]);

                    // FORMAT PARENT SHEET
                    $catatanParent = trim(($cleanDesc !== '' ? $cleanDesc . ' ' : '') . "(Periode: " . $periodeBaru . ")");

                    $parentRow = [
                        Carbon::parse($newBill->invoice_date)->format('d-M-Y'),
                        $companyName,
                        $newBill->vendor_name,
                        "⭐ GRAND TOTAL",
                        "SUMMARY",
                        ($newBill->subtotal - ($newBill->items->sum('discount_amount') ?? 0) + $newBill->total_charge - $newBill->discounts->sum('amount')),
                        $newBill->total_tax,
                        $newBill->amount,
                        $newBill->vendor_invoice_number ?? '-',
                        $newBill->account_number ?? '-',
                        $newBillNumber,
                        $masterBill->user->name ?? 'System',
                        $catatanParent,
                        '-'
                    ];

                    $googleSheetRows = array_merge([$parentRow], $childRows);

                    try {
                        $sheetService = new GoogleSheetService();
                        $tabName      = env('GOOGLE_SHEET_OPEX_TAB_NAME', 'Sheet1');
                        foreach ($googleSheetRows as $rowData) {
                            $sheetService->appendRow($tabName, $rowData);
                        }
                    } catch (\Exception $e) {
                        \Log::error("Google Sheet Sync Error pada Auto-Recurring {$newBillNumber}: " . $e->getMessage());
                    }

                    DB::commit();
                    $countSuccess++;
                    $loopCount++;

                    $this->info("Berhasil meng-generate tagihan & sync Sheet: {$newBillNumber}");

                } catch (\Exception $e) {
                    DB::rollBack();
                    $this->error("Gagal memproses master bill {$masterBill->bill_number}: " . $e->getMessage());
                    break;
                }
            }
        }

        $this->info("Selesai! Total tagihan yang berhasil di-generate: {$countSuccess}");
    }
}
