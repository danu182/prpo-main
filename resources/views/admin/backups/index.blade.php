@extends('layouts.app')

@section('content')
<div class="px-4 py-4 container-fluid text-dark">
    {{-- Header --}}
    <div class="flex-wrap gap-3 mb-4 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="gap-2 mb-1 fw-bold d-flex align-items-center text-dark">
                <span class="p-2 bg-primary bg-opacity-10 text-primary rounded-3 d-inline-flex">
                    <i class="bi bi-cloud-check-fill fs-5"></i>
                </span>
                Monitoring Backup &amp; Restore Sistem
            </h4>
            <p class="mb-0 text-muted small">Riwayat pencadangan otomatis Database MySQL &amp; Lampiran Dokumen</p>
        </div>

        <form action="{{ route('admin.backups.run') }}" method="POST" id="formRunBackup">
            @csrf
            <button type="submit" id="btnRunBackup" class="gap-2 px-4 py-2 shadow-sm btn btn-primary rounded-pill fw-semibold d-inline-flex align-items-center text-nowrap">
                <i class="bi bi-play-circle-fill" id="iconRunBackup"></i>
                <span class="spinner-border spinner-border-sm d-none" id="spinnerRunBackup" role="status"></span>
                <span id="textRunBackup">Backup Manual Sekarang</span>
            </button>
        </form>
    </div>

    {{-- Alert Notifikasi --}}
    @if(session('success'))
        <div class="mb-4 border-0 border-4 shadow-sm alert alert-success rounded-4 fw-bold border-start border-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="mb-4 border-0 border-4 shadow-sm alert alert-danger rounded-4 fw-bold border-start border-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="mb-4 border-0 border-4 shadow-sm alert alert-danger rounded-4 fw-bold border-start border-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ $errors->first() }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- Kartu Statistik Ringkas --}}
    <div class="mb-4 row g-3">
        <div class="col-md-4">
            <div class="border-0 shadow-sm card rounded-4 h-100">
                <div class="p-4 card-body d-flex justify-content-between align-items-center">
                    <div>
                        <span class="mb-1 text-uppercase text-muted fw-bold d-block" style="font-size: 0.72rem; letter-spacing: 0.5px;">
                            Backup Sukses Terakhir
                        </span>
                        <h4 class="mb-1 fw-bold text-success">
                            {{ $lastSuccess ? $lastSuccess->created_at->format('d M Y, H:i') . ' WIB' : 'Belum Ada' }}
                        </h4>
                        <span class="text-muted small">
                            {{ $lastSuccess ? $lastSuccess->created_at->diffForHumans() : 'Belum ada riwayat sukses' }}
                        </span>
                    </div>
                    <div class="p-3 bg-success bg-opacity-10 text-success rounded-4">
                        <i class="bi bi-check-circle-fill fs-3"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="border-0 shadow-sm card rounded-4 h-100">
                <div class="p-4 card-body d-flex justify-content-between align-items-center">
                    <div>
                        <span class="mb-1 text-uppercase text-muted fw-bold d-block" style="font-size: 0.72rem; letter-spacing: 0.5px;">
                            Ukuran Arsip Terakhir
                        </span>
                        <h4 class="mb-1 fw-bold text-dark">
                            {{ $lastSuccess ? number_format($lastSuccess->file_size / 1048576, 2) . ' MB' : '0 MB' }}
                        </h4>
                        <span class="text-muted small">
                            Storage: <strong class="text-uppercase">{{ $lastSuccess->disk_name ?? '-' }}</strong>
                        </span>
                    </div>
                    <div class="p-3 bg-primary bg-opacity-10 text-primary rounded-4">
                        <i class="bi bi-file-earmark-zip-fill fs-3"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="border-0 shadow-sm card rounded-4 h-100">
                <div class="p-4 card-body d-flex justify-content-between align-items-center">
                    <div>
                        <span class="mb-1 text-uppercase text-muted fw-bold d-block" style="font-size: 0.72rem; letter-spacing: 0.5px;">
                            Kegagalan (7 Hari Terakhir)
                        </span>
                        <h4 class="fw-bold {{ $totalFailed > 0 ? 'text-danger' : 'text-primary' }} mb-1">
                            {{ $totalFailed }} Kali Gagal
                        </h4>
                        <span class="text-muted small">
                            {{ $totalFailed > 0 ? 'Periksa detail pada tabel riwayat' : 'Sistem berjalan sehat & normal' }}
                        </span>
                    </div>
                    <div class="{{ $totalFailed > 0 ? 'bg-danger bg-opacity-10 text-danger' : 'bg-info bg-opacity-10 text-info' }} rounded-4 p-3">
                        <i class="bi {{ $totalFailed > 0 ? 'bi-exclamation-triangle-fill' : 'bi-shield-check' }} fs-3"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Tabel Riwayat Backup --}}
    <div class="overflow-hidden border-0 shadow-sm card rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Riwayat Eksekusi Backup</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill">
                Total {{ $logs->total() }} Log
            </span>
        </div>

        <div class="table-responsive">
            <table class="table mb-0 align-middle table-hover">
                <thead class="bg-light text-secondary" style="font-size: 0.75rem; letter-spacing: 0.4px;">
                    <tr>
                        <th class="py-3 ps-4 text-uppercase text-nowrap">Waktu Eksekusi</th>
                        <th class="py-3 text-uppercase text-nowrap">Status</th>
                        <th class="py-3 text-uppercase text-nowrap">Storage</th>
                        <th class="py-3 text-uppercase text-nowrap">File Arsip</th>
                        <th class="py-3 text-uppercase text-nowrap">Pemicu</th>
                        <th class="py-3 text-uppercase">Keterangan</th>
                        <th class="py-3 pe-4 text-uppercase text-end text-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody style="font-size: 0.875rem;">
                    @forelse($logs as $log)
                        <tr>
                            {{-- Waktu Eksekusi --}}
                            <td class="py-3 ps-4 text-nowrap">
                                <div class="fw-semibold text-dark">{{ $log->created_at->format('d M Y, H:i:s') }}</div>
                                <div class="text-muted" style="font-size: 0.75rem;">{{ $log->created_at->diffForHumans() }}</div>
                            </td>

                            {{-- Status --}}
                            <td class="py-3 text-nowrap">
                                @if($log->status === 'SUCCESS')
                                    <span class="px-3 py-1 border border-opacity-25 badge rounded-pill bg-success bg-opacity-10 text-success border-success fw-semibold">
                                        <i class="bi bi-check-circle-fill me-1"></i> Berhasil
                                    </span>
                                @else
                                    <span class="px-3 py-1 border border-opacity-25 badge rounded-pill bg-danger bg-opacity-10 text-danger border-danger fw-semibold">
                                        <i class="bi bi-x-circle-fill me-1"></i> Gagal
                                    </span>
                                @endif
                            </td>

                            {{-- Penyimpanan --}}
                            <td class="py-3 text-nowrap">
                                <span class="px-2 py-1 border badge bg-light text-dark fw-semibold text-uppercase">
                                    {{ $log->disk_name }}
                                </span>
                            </td>

                            {{-- Nama File & Ukuran --}}
                            <td class="py-3 text-nowrap">
                                @if($log->status === 'SUCCESS')
                                    <div class="fw-semibold text-dark">{{ $log->file_name }}</div>
                                    <div class="text-muted" style="font-size: 0.75rem;">
                                        {{ number_format($log->file_size / 1048576, 2) }} MB
                                    </div>
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>

                            {{-- Pemicu --}}
                            <td class="py-3 text-nowrap">
                                @php
                                    $isManual = str_starts_with($log->triggered_by, 'MANUAL');
                                @endphp
                                <div class="fw-medium text-dark">
                                    {{ $isManual ? 'Manual' : 'Terjadwal' }}
                                </div>
                                <div class="text-muted" style="font-size: 0.75rem;">
                                    {{ str_replace(['MANUAL (', ')', 'SCHEDULE'], '', $log->triggered_by) ?: 'Sistem Otomatis' }}
                                </div>
                            </td>

                            {{-- Keterangan / Error Ringkas --}}
                            <td class="py-3" style="max-width: 320px;">
                                @if($log->status === 'FAILED')
                                    <div class="text-danger text-truncate fw-medium" title="{{ $log->message }}">
                                        {{ Str::limit($log->message, 85) }}
                                    </div>
                                    <button type="button" class="p-0 btn btn-link btn-sm text-danger text-decoration-underline" style="font-size: 0.75rem;" data-bs-toggle="modal" data-bs-target="#errorModal{{ $log->id }}">
                                        Lihat detail error
                                    </button>

                                    {{-- Modal Detail Error --}}
                                    <div class="modal fade" id="errorModal{{ $log->id }}" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="border-0 shadow modal-content rounded-4">
                                                <div class="modal-header border-bottom">
                                                    <h6 class="modal-title fw-bold text-danger">
                                                        <i class="bi bi-exclamation-octagon-fill me-1"></i> Detail Error Backup
                                                    </h6>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <pre class="p-3 mb-0 bg-light rounded-3 text-danger small" style="white-space: pre-wrap;">{{ $log->message }}</pre>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @else
                                    <span class="text-muted">{{ $log->message }}</span>
                                @endif
                            </td>

                            {{-- Aksi --}}
                            <td class="py-3 pe-4 text-end text-nowrap">
                                <div class="gap-2 d-inline-flex align-items-center justify-content-end">
                                    @if($log->status === 'SUCCESS')
                                        <a href="{{ route('admin.backups.download', $log->id) }}" class="gap-1 px-3 py-1 btn btn-sm btn-outline-primary rounded-pill fw-semibold d-inline-flex align-items-center text-nowrap">
                                            <i class="bi bi-download"></i> Unduh ZIP
                                        </a>

                                        @if(auth()->user()->hasAnyRole(['Super Admin', 'Super Administrator', 'super-admin']))
                                            <button type="button"
                                                class="gap-1 px-3 py-1 shadow-sm btn btn-sm btn-warning text-dark rounded-pill fw-bold d-inline-flex align-items-center text-nowrap btn-restore-backup"
                                                data-url="{{ route('admin.backups.restore', $log->id) }}"
                                                data-filename="{{ $log->file_name }}"
                                                data-date="{{ $log->created_at->format('d M Y, H:i:s') }} WIB"
                                                title="Pulihkan Sistem dari Arsip Ini">
                                                <i class="bi bi-arrow-counterclockwise"></i> Restore
                                            </button>
                                        @endif
                                    @endif

                                    <button type="button"
                                        class="btn btn-sm btn-outline-danger rounded-circle d-inline-flex align-items-center justify-content-center btn-delete-backup"
                                        style="width: 31px; height: 31px;"
                                        title="Hapus Log &amp; File"
                                        data-url="{{ route('admin.backups.destroy', $log->id) }}"
                                        data-filename="{{ $log->status === 'SUCCESS' ? $log->file_name : 'Log Gagal (' . $log->created_at->format('d M Y, H:i') . ')' }}">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-5 text-center text-muted">
                                <i class="mb-2 opacity-50 bi bi-inbox fs-2 d-block"></i>
                                Belum ada riwayat aktivitas backup.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->hasPages())
            <div class="px-4 py-3 bg-white card-footer border-top">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>

{{-- Modal Konfirmasi Restore Database --}}
<div class="modal fade" id="restoreBackupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form id="formRestoreBackup" method="POST">
                @csrf
                <div class="py-3 border-0 modal-header bg-warning text-dark">
                    <h5 class="mb-0 modal-title fw-bold">
                        <i class="bi bi-exclamation-triangle-fill me-2"></i> Konfirmasi Restore Database
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="border-0 shadow-sm alert alert-danger small">
                        <strong>PERHATIAN KRITIS:</strong>
                        <ul class="mt-1 mb-0 ps-3">
                            <li>Seluruh data transaksi setelah titik waktu backup ini akan ditimpa.</li>
                            <li>Sistem akan otomatis membuat <strong>Safety Backup</strong> kondisi terakhir sebelum proses restore dijalankan.</li>
                        </ul>
                    </div>

                    <div class="p-3 mb-3 bg-white border rounded-3 small">
                        <div class="text-muted">File Arsip Target:</div>
                        <div class="fw-bold text-primary text-break" id="restoreFileName">-</div>
                        <div class="mt-1 text-muted">Waktu Backup: <strong class="text-dark" id="restoreFileDate">-</strong></div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-bold small text-dark">
                            Ketik <span class="px-2 py-1 text-white rounded bg-danger font-monospace">RESTORE</span> untuk melanjutkan:
                        </label>
                        <input type="text" name="confirm_text" id="restoreConfirmInput" class="shadow-sm form-control fw-bold text-uppercase border-danger" placeholder="Ketik RESTORE di sini..." autocomplete="off" required>
                    </div>
                </div>
                <div class="p-3 bg-white modal-footer border-top">
                    <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" id="btnSubmitRestore" class="px-4 shadow-sm btn btn-danger rounded-pill fw-bold" disabled>
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Eksekusi Restore
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal Konfirmasi Hapus Modern --}}
<div class="modal fade" id="deleteBackupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                    <i class="bi bi-trash3-fill fs-4"></i>
                </div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Arsip Backup?</h6>
                <p class="mb-2 text-muted small">File dan catatan riwayat berikut akan dihapus permanen:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-semibold text-dark small" id="deleteBackupFileName">
                    -
                </div>

                <form id="formDeleteBackup" method="POST" class="gap-2 d-flex justify-content-center">
                    @csrf
                    @method('DELETE')
                    <button type="button" class="px-3 border btn btn-light rounded-pill fw-semibold w-50" data-bs-dismiss="modal">
                        Batal
                    </button>
                    <button type="submit" class="px-3 btn btn-danger rounded-pill fw-semibold w-50">
                        Ya, Hapus
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // Loading state tombol Backup Manual
    document.getElementById('formRunBackup')?.addEventListener('submit', function () {
        const btn = document.getElementById('btnRunBackup');
        const icon = document.getElementById('iconRunBackup');
        const spinner = document.getElementById('spinnerRunBackup');
        const text = document.getElementById('textRunBackup');

        btn.disabled = true;
        icon.classList.add('d-none');
        spinner.classList.remove('d-none');
        text.textContent = 'Sedang Memproses Backup...';
    });

    // Modal Konfirmasi Restore
    document.querySelectorAll('.btn-restore-backup').forEach(button => {
        button.addEventListener('click', function () {
            document.getElementById('formRestoreBackup').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('restoreFileName').textContent = this.getAttribute('data-filename');
            document.getElementById('restoreFileDate').textContent = this.getAttribute('data-date');

            const input = document.getElementById('restoreConfirmInput');
            const submitBtn = document.getElementById('btnSubmitRestore');
            input.value = '';
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="bi bi-arrow-counterclockwise me-1"></i> Eksekusi Restore';

            new bootstrap.Modal(document.getElementById('restoreBackupModal')).show();
        });
    });

    document.getElementById('restoreConfirmInput')?.addEventListener('input', function () {
        document.getElementById('btnSubmitRestore').disabled = (this.value.trim().toUpperCase() !== 'RESTORE');
    });

    document.getElementById('formRestoreBackup')?.addEventListener('submit', function () {
        const submitBtn = document.getElementById('btnSubmitRestore');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Sedang Memulihkan...';
    });

    // Modal Konfirmasi Hapus Kustom
    document.querySelectorAll('.btn-delete-backup').forEach(button => {
        button.addEventListener('click', function () {
            document.getElementById('formDeleteBackup').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deleteBackupFileName').textContent = this.getAttribute('data-filename');

            new bootstrap.Modal(document.getElementById('deleteBackupModal')).show();
        });
    });
</script>
@endsection