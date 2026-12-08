<?php

namespace App\Services;

use App\Mail\WorkflowApprovalMail;
use App\Models\DocumentApproval;
use App\Models\DocumentType;
use App\Models\MailSetting;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

class ApprovalEmailDispatcher
{
    /**
     * Dipanggil saat step baru berstatus PENDING (Tahap 1 saat dibuat, atau Tahap 2+ saat naik jenjang)
     */
    public static function notifyStepPending(DocumentApproval $step): void
    {
        if (!MailSetting::applyRuntimeConfig()) {
            return;
        }

        $doc = self::resolveDocument($step);
        if (!$doc) return;

        $meta       = self::extractDocumentMeta($step->document_type, $doc);
        $approvers  = self::resolveStepTargetUsers($step, $meta['requester']);
        $requester  = $meta['requester'];

        // 1. Kirim email ke masing-masing Approver yang bertugas di tahap ini
        foreach ($approvers as $approver) {
            if (!$approver->wantsEmailNotification($meta['class'], 'approver')) {
                continue;
            }

            self::safeSend($approver->email, [
                'subject'          => "[Butuh Approval - Tahap {$step->step_order}] {$meta['label']} {$meta['doc_number']}",
                'module_label'     => $meta['label'],
                'headline'         => "Permintaan Persetujuan (Tahap {$step->step_order})",
                'header_color'     => '#2563eb',
                'recipient_name'   => $approver->name,
                'message'          => "Terdapat pengajuan {$meta['label']} yang memerlukan tinjauan dan persetujuan Anda.",
                'doc_number'       => $meta['doc_number'],
                'requester_name'   => optional($requester)->name ?? 'System',
                'amount_text'      => $meta['amount_text'],
                'status_label'     => "Menunggu Persetujuan Tahap {$step->step_order}",
                'status_color'     => '#d97706',
                'current_approver' => $approver->name,
                'action_url'       => $meta['url'],
            ]);
        }

        // 2. Kirim update status ke Pembuat Transaksi (Requester)
        if ($requester && $requester->wantsEmailNotification($meta['class'], 'requester')) {
            $approverNames = $approvers->pluck('name')->implode(', ') ?: 'Approver Terkait';
            $isFirstStep   = ((int) $step->step_order === 1);

            self::safeSend($requester->email, [
                'subject'          => "[Info Pengajuan] {$meta['label']} {$meta['doc_number']} - Menunggu Tahap {$step->step_order}",
                'module_label'     => $meta['label'],
                'headline'         => $isFirstStep ? 'Pengajuan Berhasil Dikirim' : "Lanjut ke Persetujuan Tahap {$step->step_order}",
                'header_color'     => '#0284c7',
                'recipient_name'   => $requester->name,
                'message'          => $isFirstStep
                    ? "Dokumen pengajuan Anda telah masuk ke antrean persetujuan. Anda dapat mem-follow up ke approver di bawah ini jika diperlukan:"
                    : "Tahap sebelumnya telah disetujui. Dokumen Anda kini diteruskan ke tahap berikutnya:",
                'doc_number'       => $meta['doc_number'],
                'requester_name'   => $requester->name,
                'amount_text'      => $meta['amount_text'],
                'status_label'     => "Menunggu Approval (Tahap {$step->step_order})",
                'status_color'     => '#d97706',
                'current_approver' => $approverNames,
                'action_url'       => $meta['url'],
            ]);
        }
    }

    /**
     * Dipanggil saat step berubah menjadi APPROVED atau REJECTED
     */
    public static function notifyStepDecision(DocumentApproval $step): void
    {
        if (!MailSetting::applyRuntimeConfig()) {
            return;
        }

        $doc = self::resolveDocument($step);
        if (!$doc) return;

        $meta      = self::extractDocumentMeta($step->document_type, $doc);
        $requester = $meta['requester'];
        $actor     = $step->approved_by ? User::find($step->approved_by) : null;
        $actorName = optional($actor)->name ?? 'Approver';
        $decision  = strtoupper($step->status);

        if ($decision === 'REJECTED') {
            if ($requester && $requester->wantsEmailNotification($meta['class'], 'requester')) {
                self::safeSend($requester->email, [
                    'subject'        => "[DITOLAK] {$meta['label']} {$meta['doc_number']}",
                    'module_label'   => $meta['label'],
                    'headline'       => 'Pengajuan Dokumen Ditolak',
                    'header_color'   => '#dc2626',
                    'recipient_name' => $requester->name,
                    'message'        => "Pengajuan {$meta['label']} Anda telah ditolak oleh {$actorName} pada Tahap {$step->step_order}.",
                    'doc_number'     => $meta['doc_number'],
                    'requester_name' => $requester->name,
                    'amount_text'    => $meta['amount_text'],
                    'status_label'   => "REJECTED (Ditolak oleh {$actorName})",
                    'status_color'   => '#dc2626',
                    'reason'         => $doc->rejection_reason ?? $step->notes ?? null,
                    'action_url'     => $meta['url'],
                ]);
            }
            return;
        }

        if ($decision === 'APPROVED') {
            // Cek apakah masih ada tahap berikutnya yang menunggu (WAITING atau PENDING)
            $nextStep = DocumentApproval::where('document_id', $step->document_id)
                ->where('document_type', $step->document_type)
                ->where('step_order', '>', $step->step_order)
                ->orderBy('step_order', 'asc')
                ->first();

            // Jika belum ada tahap berikutnya -> Dokumen FINAL APPROVED! Kabari Requester
            if (!$nextStep && $requester && $requester->wantsEmailNotification($meta['class'], 'requester')) {
                self::safeSend($requester->email, [
                    'subject'        => "[APPROVED - SELESAI] {$meta['label']} {$meta['doc_number']}",
                    'module_label'   => $meta['label'],
                    'headline'       => 'Seluruh Persetujuan Selesai (Approved)',
                    'header_color'   => '#16a34a',
                    'recipient_name' => $requester->name,
                    'message'        => "Kabar baik! Pengajuan {$meta['label']} Anda telah disetujui sepenuhnya (persetujuan terakhir oleh {$actorName}).",
                    'doc_number'     => $meta['doc_number'],
                    'requester_name' => $requester->name,
                    'amount_text'    => $meta['amount_text'],
                    'status_label'   => 'APPROVED (Disetujui Penuh)',
                    'status_color'   => '#16a34a',
                    'action_url'     => $meta['url'],
                ]);
            }
        }
    }

    /**
     * Resolusi model dokumen secara dinamis untuk semua modul
     */
    private static function resolveDocument(DocumentApproval $step)
    {
        $map = [
            'OPEX'        => \App\Models\BillRequest::class,
            'BillRequest' => \App\Models\BillRequest::class,
            'PR'          => \App\Models\PurchaseRequest::class,
            'PO'          => \App\Models\PurchaseOrder::class,
            'SO'          => \App\Models\StockOpname::class,
        ];

        $class = $map[$step->document_type] ?? $step->document_type;
        if (!class_exists($class)) {
            return null;
        }

        return $class::find($step->document_id);
    }

    /**
     * Ekstrak nomor dokumen, pembuat, nominal, dan link detail secara seragam
     */
    private static function extractDocumentMeta(string $rawType, $doc): array
    {
        $class = get_class($doc);
        $docTypeRow = DocumentType::where('model_class', $class)->first();
        $label = $docTypeRow->name ?? class_basename($class);

        $requester = $doc->user ?? $doc->creator ?? null;
        $docNumber = $doc->bill_number
            ?? $doc->pr_number
            ?? $doc->po_number
            ?? $doc->document_number
            ?? $doc->batch_number
            ?? ('#' . $doc->id);

        $amountText = null;
        $curr = strtoupper($doc->currency ?? 'IDR');
        $dec  = in_array($curr, ['IDR', 'JPY']) ? 0 : 2;

        if (isset($doc->grand_total) && $doc->grand_total > 0) {
            $amountText = "{$curr} " . number_format($doc->grand_total, $dec, ',', '.');
        } elseif (isset($doc->amount) && $doc->amount > 0) {
            $amountText = "{$curr} " . number_format($doc->amount, $dec, ',', '.');
        } elseif (isset($doc->total_rows)) {
            $amountText = "{$doc->total_rows} Baris Data";
        }

        // Tentukan URL Detail Dokumen
        $url = url('/');
        if ($doc instanceof \App\Models\BillRequest && Route::has('bills.show')) {
            $url = route('bills.show', $doc->bill_number);
        } elseif ($doc instanceof \App\Models\PurchaseRequest && Route::has('pr.show')) {
            $url = route('pr.show', $doc->pr_number);
        } elseif ($doc instanceof \App\Models\PurchaseOrder && Route::has('po.show')) {
            $url = route('po.show', $doc->po_number);
        } elseif ($doc instanceof \App\Models\StockOpname && Route::has('stock-opnames.show')) {
            $url = route('stock-opnames.show', $doc->document_number ?? $doc->id);
        } elseif ($doc instanceof \App\Models\FixedAssetImportBatch && Route::has('fixed-assets.import_history')) {
            $url = route('fixed-assets.import_history');
        } elseif ($doc instanceof \App\Models\ItemImportBatch && Route::has('items.index')) {
            $url = route('items.index');
        }

        return [
            'class'       => $class,
            'label'       => $label,
            'doc_number'  => $docNumber,
            'requester'   => $requester,
            'amount_text' => $amountText,
            'url'         => $url,
        ];
    }

    /**
     * Cari User Approver yang harus menerima email (mendukung user spesifik maupun role + departemen)
     */
    private static function resolveStepTargetUsers(DocumentApproval $step, $requester)
    {
        if (!empty($step->user_id)) {
            return User::where('id', $step->user_id)->get();
        }

        $query = User::whereHas('roles', fn($q) => $q->where('id', $step->role_id));

        if (!is_null($step->target_department_id) && $step->target_department_id !== 0 && $step->target_department_id !== 'all') {
            $query->where('department_id', $step->target_department_id);
        } elseif (is_null($step->target_department_id) && $requester && $requester->department_id) {
            $query->where('department_id', $requester->department_id);
        }

        return $query->get();
    }

    private static function safeSend(string $toEmail, array $payload): void
    {
        try {
            Mail::to($toEmail)->queue(new WorkflowApprovalMail($payload));
        } catch (\Exception $e) {
            Log::error("Gagal memasukkan email workflow ke antrean ({$toEmail}): " . $e->getMessage());
        }
    }
}
