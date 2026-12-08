<?php

namespace App\Providers;

use App\Models\BackupLog;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use App\Models\DocumentApproval;
use App\Models\MailSetting;
use App\Services\ApprovalEmailDispatcher;
use Illuminate\Support\Facades\Queue;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        

        // Muat pengaturan SMTP Gmail dari database SEBELUM worker mengeksekusi job
        Queue::before(function () {
            MailSetting::applyRuntimeConfig();
        });


        Gate::before(function ($user, $ability) {
            return $user->hasRole('Super Admin') ? true : null;
        });

        if (env('APP_ENV') !== 'local') {
            URL::forceScheme('https');
        }

        if (str_contains(request()->url(), 'ngrok-free.app')) {
            URL::forceScheme('https');
        }


        // 1. Saat baris approval baru dibuat dengan status PENDING
    DocumentApproval::created(function (DocumentApproval $step) {
        if (strtoupper($step->status) === 'PENDING') {
            ApprovalEmailDispatcher::notifyStepPending($step);
        }
    });

    // 2. Saat status approval berubah (misal WAITING -> PENDING untuk jenjang ke-2, atau APPROVED / REJECTED)
    DocumentApproval::updated(function (DocumentApproval $step) {
        if ($step->wasChanged('status')) {
            $newStatus = strtoupper($step->status);
            if ($newStatus === 'PENDING') {
                ApprovalEmailDispatcher::notifyStepPending($step);
            } elseif (in_array($newStatus, ['APPROVED', 'REJECTED'])) {
                ApprovalEmailDispatcher::notifyStepDecision($step);
            }
        }
    });



        // 1. Jika Backup Berhasil
        Event::listen(BackupWasSuccessful::class, function (BackupWasSuccessful $event) {
            $diskName = $event->diskName ?? 'local';
            $appName  = config('backup.backup.name', env('APP_NAME', 'Laravel'));

            // Ambil file .zip terbaru di folder tujuan disk tersebut
            $files = collect(Storage::disk($diskName)->files($appName))
                ->filter(fn($f) => str_ends_with($f, '.zip'))
                ->sortByDesc(fn($f) => Storage::disk($diskName)->lastModified($f));

            $latestFile = $files->first();

            BackupLog::create([
                'disk_name'    => $diskName,
                'file_name'    => $latestFile ? basename($latestFile) : '-',
                'file_path'    => $latestFile,
                'file_size'    => $latestFile ? Storage::disk($diskName)->size($latestFile) : 0,
                'status'       => 'SUCCESS',
                'triggered_by' => app()->runningInConsole() ? 'SCHEDULE' : 'MANUAL (' . (auth()->user()->name ?? 'Admin') . ')',
                'message'      => 'Backup database & lampiran berhasil disimpan.',
            ]);
        });

        // 2. Jika Backup Gagal
        Event::listen(BackupHasFailed::class, function (BackupHasFailed $event) {
            BackupLog::create([
                'disk_name'    => $event->diskName ?? 'local',
                'status'       => 'FAILED',
                'triggered_by' => app()->runningInConsole() ? 'SCHEDULE' : 'MANUAL (' . (auth()->user()->name ?? 'Admin') . ')',
                'message'      => $event->exception->getMessage(),
            ]);
        });


    }
}
