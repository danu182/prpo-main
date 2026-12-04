<?php

namespace App\Http\Controllers;

use App\Models\BackupLog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

class BackupMonitorController extends Controller
{
    public function index()
    {
        $logs         = BackupLog::latest()->paginate(15);
        $lastSuccess  = BackupLog::where('status', 'SUCCESS')->latest()->first();
        $totalFailed  = BackupLog::where('status', 'FAILED')->where('created_at', '>=', now()->subDays(7))->count();

        return view('admin.backups.index', compact('logs', 'lastSuccess', 'totalFailed'));
    }

    public function runNow()
    {
        try {
            // Pastikan Windows Winsock (SystemRoot) terbaca oleh sub-proses mysqldump
            if (PHP_OS_FAMILY === 'Windows' && !getenv('SystemRoot')) {
                putenv('SystemRoot=C:\\Windows');
                $_ENV['SystemRoot'] = 'C:\\Windows';
            }

            Artisan::call('backup:run');
            return back()->with('success', 'Proses backup selesai dijalankan! Silakan cek status pada tabel riwayat.');
        } catch (\Exception $e) {
            return back()->with('error', 'Backup gagal dijalankan: ' . $e->getMessage());
        }
    }

    public function download($id)
    {
        $log = BackupLog::findOrFail($id);

        if ($log->status !== 'SUCCESS' || !$log->file_path || !Storage::disk($log->disk_name)->exists($log->file_path)) {
            return back()->with('error', 'File backup tidak ditemukan atau sudah terhapus oleh jadwal retensi.');
        }

        return Storage::disk($log->disk_name)->download($log->file_path, $log->file_name);
    }


    public function destroy($id)
    {
        $log = BackupLog::findOrFail($id);

        if ($log->file_path && Storage::disk($log->disk_name)->exists($log->file_path)) {
            Storage::disk($log->disk_name)->delete($log->file_path);
        }

        $log->delete();

        return back()->with('success', 'Arsip backup dan riwayat log berhasil dihapus.');
}



}
