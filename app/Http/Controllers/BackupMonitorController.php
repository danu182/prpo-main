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



    public function restore(Request $request, $id)
    {
        // 1. Kunci ketat hanya untuk Super Admin
        if (!auth()->user()->hasAnyRole(['Super Admin', 'Super Administrator', 'super-admin'])) {
            abort(403, 'Akses Ditolak: Hanya Super Admin yang diizinkan melakukan Restore Database.');
        }

        $request->validate([
            'confirm_text' => 'required|in:RESTORE',
        ], [
            'confirm_text.in' => 'Konfirmasi gagal. Ketik kata RESTORE dengan huruf kapital untuk melanjutkan.',
        ]);

        ini_set('memory_limit', '1024M');
        ini_set('max_execution_time', 600);

        // Sesuaikan model/tabel log backup Anda (misal: BackupLog::findOrFail($id))
        $backup = \App\Models\BackupLog::findOrFail($id);

        // Sesuaikan disk/path penyimpanan file backup Anda
        $disk     = $backup->disk ?? 'local';
        $fullPath = \Illuminate\Support\Facades\Storage::disk($disk)->path($backup->file_path);

        if (!file_exists($fullPath)) {
            return back()->with('error', 'File backup fisik tidak ditemukan di server: ' . $backup->file_name);
        }

        $tempExtractDir = storage_path('app/temp_restore_' . uniqid());
        if (!file_exists($tempExtractDir)) {
            mkdir($tempExtractDir, 0777, true);
        }

        try {
            // 2. LANGKAH PENGAMAN: Buat Auto Safety Backup sebelum menimpa database
            $this->createPreRestoreSafetyBackup();

            $ext     = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
            $sqlFile = null;

            if ($ext === 'sql') {
                $sqlFile = $fullPath;
            } elseif ($ext === 'zip') {
                $zip = new \ZipArchive();
                if ($zip->open($fullPath) === true) {
                    $zip->extractTo($tempExtractDir);
                    $zip->close();

                    // Cari file .sql di dalam hasil ekstrak ZIP (mendukung struktur Spatie db-dumps/*.sql)
                    $iterator = new \RecursiveIteratorIterator(
                        new \RecursiveDirectoryIterator($tempExtractDir)
                    );
                    foreach ($iterator as $file) {
                        if ($file->isFile() && strtolower($file->getExtension()) === 'sql') {
                            $sqlFile = $file->getPathname();
                            break;
                        }
                    }

                    // Opsional: Pulihkan folder lampiran storage/app/public jika ikut di-backup di dalam ZIP
                    $extractedPublicStorage = $tempExtractDir . '/storage/app/public';
                    if (is_dir($extractedPublicStorage)) {
                        \Illuminate\Support\Facades\File::copyDirectory(
                            $extractedPublicStorage,
                            storage_path('app/public')
                        );
                    }
                } else {
                    throw new \Exception('Gagal membuka arsip ZIP backup. File kemungkinan rusak.');
                }
            } else {
                throw new \Exception("Format file backup (.{$ext}) tidak didukung untuk restore otomatis.");
            }

            if (!$sqlFile || !file_exists($sqlFile)) {
                throw new \Exception('File dump SQL (.sql) tidak ditemukan di dalam paket backup ini.');
            }

            // 3. EKSEKUSI RESTORE DATABASE MYSQL
            $this->importSqlFile($sqlFile);

            // 4. Bersihkan cache aplikasi & catat log restore
            \Illuminate\Support\Facades\Artisan::call('optimize:clear');

            \Illuminate\Support\Facades\Log::warning("DATABASE RESTORED oleh " . auth()->user()->name . " menggunakan file: {$backup->file_name}");

            return back()->with('success', "Restore Berhasil! Seluruh data sistem telah dikembalikan ke titik backup ({$backup->file_name}).");

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error Restore Backup: ' . $e->getMessage());
            return back()->with('error', 'Gagal melakukan Restore: ' . $e->getMessage());
        } finally {
            // Hapus folder ekstrak sementara
            if (is_dir($tempExtractDir)) {
                \Illuminate\Support\Facades\File::deleteDirectory($tempExtractDir);
            }
        }
    }

    /**
     * Membuat snapshot database otomatis sebelum proses restore dijalankan
     */
    private function createPreRestoreSafetyBackup(): void
    {
        $db   = config('database.connections.mysql');
        $dir  = storage_path('app/backups/pre-restore-safety');
        if (!file_exists($dir)) {
            mkdir($dir, 0777, true);
        }

        $fileName = 'safety_before_restore_' . now()->format('Ymd_His') . '.sql';
        $outPath  = $dir . '/' . $fileName;

        // Gunakan mysqldump jika tersedia, atau fallback pure-PHP dump
        $command = sprintf(
            'mysqldump --user=%s --password=%s --host=%s --port=%s --single-transaction %s > %s 2>&1',
            escapeshellarg($db['username']),
            escapeshellarg($db['password']),
            escapeshellarg($db['host']),
            escapeshellarg($db['port'] ?? 3306),
            escapeshellarg($db['database']),
            escapeshellarg($outPath)
        );

        @exec($command, $output, $returnVar);

        // Fallback jika mysqldump tidak ada di PATH Windows/Laragon
        if ($returnVar !== 0 || !file_exists($outPath) || filesize($outPath) === 0) {
            $tables = \Illuminate\Support\Facades\DB::select('SHOW TABLES');
            $dbKey  = 'Tables_in_' . $db['database'];
            $sql    = "SET FOREIGN_KEY_CHECKS=0;\n\n";

            foreach ($tables as $t) {
                $tableName = $t->$dbKey;
                $create    = \Illuminate\Support\Facades\DB::select("SHOW CREATE TABLE `{$tableName}`")[0]->{'Create Table'};
                $sql      .= "DROP TABLE IF EXISTS `{$tableName}`;\n{$create};\n\n";

                $rows = \Illuminate\Support\Facades\DB::table($tableName)->get();
                foreach ($rows as $row) {
                    $vals = array_map(function ($v) {
                        if (is_null($v)) return 'NULL';
                        return "'" . addslashes((string) $v) . "'";
                    }, (array) $row);
                    $sql .= "INSERT INTO `{$tableName}` VALUES (" . implode(', ', $vals) . ");\n";
                }
                $sql .= "\n";
            }

            $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
            file_put_contents($outPath, $sql);
        }
    }

    /**
     * Mengimpor file .sql ke database dengan aman (mendukung CLI mysql maupun pure PHP streaming)
     */
    private function importSqlFile(string $sqlPath): void
    {
        $db = config('database.connections.mysql');

        // Prioritas 1: Gunakan binary mysql CLI (sangat cepat untuk file puluhan/ratusan MB)
        $command = sprintf(
            'mysql --user=%s --password=%s --host=%s --port=%s %s < %s 2>&1',
            escapeshellarg($db['username']),
            escapeshellarg($db['password']),
            escapeshellarg($db['host']),
            escapeshellarg($db['port'] ?? 3306),
            escapeshellarg($db['database']),
            escapeshellarg($sqlPath)
        );

        @exec($command, $output, $returnVar);
        if ($returnVar === 0) {
            return;
        }

        // Prioritas 2: Fallback Pure PHP per-statement (jika binary mysql tidak ada di PATH server)
        $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0;');

        $handle = fopen($sqlPath, 'r');
        if (!$handle) {
            throw new \Exception('Tidak dapat membaca stream file SQL.');
        }

        $query = '';
        while (($line = fgets($handle)) !== false) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '--') || str_starts_with($trimmed, '/*') || str_starts_with($trimmed, '#')) {
                continue;
            }

            $query .= $line;
            if (str_ends_with($trimmed, ';')) {
                $pdo->exec($query);
                $query = '';
            }
        }
        fclose($handle);

        $pdo->exec('SET FOREIGN_KEY_CHECKS=1;');
    }



}
