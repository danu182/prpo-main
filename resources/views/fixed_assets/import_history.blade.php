@extends('layouts.app')

@push('css')
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
<style>
    /* 🔥 TAMPILAN CLEAN & LOS (FLOATING ROWS) 🔥 */
    .table-los {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0 12px;
    }

    .table-los thead th {
        background-color: transparent;
        color: #64748b;
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        padding: 0.5rem 1.25rem;
        font-weight: 800;
        border: none;
    }

    .table-los tbody tr {
        background-color: #ffffff;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04), 0 1px 3px rgba(0, 0, 0, 0.03);
        border-radius: 14px;
        transition: all 0.25s ease;
        position: relative;
        z-index: 1;
    }

    .table-los tbody tr:hover {
        transform: translateY(-3px);
        box-shadow: 0 8px 15px rgba(0, 0, 0, 0.08);
        z-index: 50;
    }

    .table-los tbody td {
        padding: 1.25rem 1.25rem;
        vertical-align: middle;
        border: none;
        color: #334155;
    }

    .table-los tbody tr td:first-child { border-top-left-radius: 14px; border-bottom-left-radius: 14px; }
    .table-los tbody tr td:last-child { border-top-right-radius: 14px; border-bottom-right-radius: 14px; }

    .badge-soft {
        padding: 0.5em 0.85em;
        font-weight: 700;
        border-radius: 8px;
        font-size: 0.725rem;
        letter-spacing: 0.2px;
    }

    .btn-action-los { transition: all 0.2s; }
    .btn-action-los:hover { transform: scale(1.05); }

    .dropdown-menu { z-index: 1050 !important; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.1) !important; }

    /* Kartu Pilihan Metode Tanda Tangan di Modal */
    .sig-method-card {
        border: 1.5px solid #cbd5e1;
        border-radius: 10px;
        padding: 0.65rem 0.8rem;
        cursor: pointer;
        transition: all 0.2s ease;
        background-color: #ffffff;
        color: #334155;
        display: block;
    }
    .sig-method-card:hover {
        border-color: #0d6efd;
    }
    .btn-check:checked + .sig-method-card {
        background-color: #0d6efd;
        border-color: #0d6efd;
        color: #ffffff;
        box-shadow: 0 4px 10px rgba(13, 110, 253, 0.25);
    }
    .btn-check:checked + .sig-method-card .sig-subtext {
        color: rgba(255, 255, 255, 0.85) !important;
    }
</style>
@endpush

@section('content')
<div class="pb-5 container-fluid text-dark px-md-4">

    {{-- HEADER --}}
    <div class="mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h3 class="mb-0 fw-bold text-dark d-flex align-items-center">
                <div class="p-2 bg-primary bg-opacity-10 text-primary rounded-3 me-3 d-inline-flex">
                    <i class="bi bi-clock-history fs-4"></i>
                </div>
                Riwayat Import Aset
            </h3>
            <div class="mt-2 text-muted small">Daftar riwayat proses unggah, karantina, dan validasi aset secara massal.</div>
        </div>
        <div class="mt-3 mt-md-0">
            <a href="{{ route('fixed-assets.index') }}" class="bg-white border shadow-sm btn btn-white rounded-pill fw-bold text-secondary btn-action-los">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Master Aset
            </a>
        </div>
    </div>

    {{-- TABEL CLEAN (FLOATING ROWS) --}}
    <div class="pb-5 w-100 position-relative">
        <table class="align-middle table-los">
            <thead>
                <tr>
                    <th class="ps-4" width="20%">Waktu Upload</th>
                    <th width="25%">Nomor Batch &amp; Status</th>
                    <th width="20%">Diupload Oleh</th>
                    <th class="text-center" width="12%">Dokumen Bukti</th>
                    <th class="pe-4 text-end" width="23%">Aksi Detail &amp; Cetak</th>
                </tr>
            </thead>
            <tbody>
                @forelse($batches as $batch)
                <tr>
                    {{-- 1. TANGGAL UPLOAD --}}
                    <td class="ps-4">
                        <div class="d-flex align-items-center">
                            <div class="p-2 border bg-light rounded-3 me-3 text-secondary border-secondary-subtle">
                                <i class="bi bi-calendar2-check fs-5"></i>
                            </div>
                            <div>
                                <div class="fw-bold text-dark">{{ $batch->created_at->format('d M Y') }}</div>
                                <div class="small text-muted font-monospace" style="font-size: 0.78rem;">{{ $batch->created_at->format('H:i:s') }} WIB</div>
                            </div>
                        </div>
                    </td>

                    {{-- 2. BATCH ID & STATUS --}}
                    <td>
                        <a href="{{ route('fixed-assets.import_staging', $batch->id) }}" class="mb-2 fw-bold text-primary text-decoration-none fs-6 d-inline-block btn-action-los">
                            <i class="bi bi-file-earmark-spreadsheet me-1"></i> {{ $batch->batch_number }}
                        </a>
                        <div>
                            @php
                                $statusBg = 'bg-secondary-subtle';
                                $statusText = 'text-secondary';
                                $statusBorder = 'border-secondary-subtle';
                                $statusName = strtoupper($batch->status);

                                if(strtolower($batch->status) == 'waiting_approval') {
                                    $statusBg = 'bg-warning-subtle'; $statusText = 'text-warning-emphasis'; $statusBorder = 'border-warning-subtle'; $statusName = 'MENUNGGU APPROVAL';
                                }
                                elseif(strtolower($batch->status) == 'approved') {
                                    $statusBg = 'bg-success-subtle'; $statusText = 'text-success'; $statusBorder = 'border-success-subtle'; $statusName = 'DISETUJUI';
                                }
                                elseif(strtolower($batch->status) == 'rejected') {
                                    $statusBg = 'bg-danger-subtle'; $statusText = 'text-danger'; $statusBorder = 'border-danger-subtle'; $statusName = 'DITOLAK';
                                }
                            @endphp
                            <span class="badge badge-soft {{ $statusBg }} {{ $statusText }} border {{ $statusBorder }}">
                                @if(strtolower($batch->status) == 'waiting_approval') <i class="bi bi-hourglass-split me-1"></i>
                                @elseif(strtolower($batch->status) == 'approved') <i class="bi bi-check-circle-fill me-1"></i>
                                @elseif(strtolower($batch->status) == 'rejected') <i class="bi bi-x-circle-fill me-1"></i>
                                @endif
                                {{ $statusName }}
                            </span>
                        </div>
                    </td>

                    {{-- 3. DIUPLOAD OLEH --}}
                    <td>
                        <div class="fw-bold text-dark d-flex align-items-center">
                            <div class="text-white shadow-sm bg-primary rounded-circle d-flex align-items-center justify-content-center me-3 fw-bold" style="width: 38px; height: 38px; font-size: 0.9rem;">
                                {{ strtoupper(substr(optional($batch->user)->name ?? 'S', 0, 2)) }}
                            </div>
                            <div class="d-flex flex-column">
                                <span>{{ optional($batch->user)->name ?? 'Sistem Robot' }}</span>
                                <span class="text-muted fw-normal" style="font-size: 0.75rem;">Administrator</span>
                            </div>
                        </div>
                    </td>

                    {{-- 4. DOKUMEN BUKTI --}}
                    <td class="text-center">
                        @if($batch->support_doc)
                            <a href="{{ asset('storage/' . $batch->support_doc) }}" target="_blank" class="px-3 py-2 border shadow-sm badge bg-light text-primary text-decoration-none btn-action-los" title="Lihat Dokumen BAST/Pendukung">
                                <i class="bi bi-paperclip fs-6 me-1"></i> Lihat File
                            </a>
                        @else
                            <span class="px-3 py-2 border badge bg-light text-muted fw-normal"><i class="bi bi-dash"></i> Tidak Ada</span>
                        @endif
                    </td>

                    {{-- 5. AKSI CETAK --}}
                    <td class="pe-4 text-end text-nowrap">
                        <div class="gap-2 d-flex justify-content-end align-items-center">
                            <a href="{{ route('fixed-assets.import_staging', $batch->id) }}" class="px-3 shadow-sm btn btn-sm btn-primary rounded-pill fw-bold btn-action-los">
                                <i class="bi bi-shield-check me-1"></i> Karantina
                            </a>

                            <div class="dropdown d-inline-block">
                                <button class="shadow-sm btn btn-sm btn-success rounded-pill fw-bold dropdown-toggle btn-action-los" type="button" data-bs-toggle="dropdown" data-bs-boundary="window" aria-expanded="false">
                                    <i class="bi bi-printer-fill me-1"></i> Cetak Dokumen
                                </button>
                                <ul class="py-2 border-0 shadow-lg dropdown-menu dropdown-menu-end" style="min-width: 245px;">
                                    <li>
                                        <button type="button"
                                                class="py-2 dropdown-item fw-bold text-primary btn-open-import-report-modal"
                                                data-batch-number="{{ $batch->batch_number }}"
                                                data-action-url="{{ route('fixed-assets.print_import_report', $batch->batch_number) }}"
                                                data-default-creator="{{ $batch->user_id ?? auth()->id() }}">
                                            <i class="bi bi-file-earmark-spreadsheet-fill me-2"></i> Laporan Daftar Item Import
                                        </button>
                                    </li>

                                    @if(strtolower($batch->status) == 'approved')
                                    <li><hr class="my-1 dropdown-divider"></li>
                                    <li>
                                        <button type="button"
                                                class="py-2 dropdown-item fw-bold text-success btn-open-bast-modal"
                                                data-batch-number="{{ $batch->batch_number }}"
                                                data-action-url="{{ route('fixed-assets.print_bast_batch', $batch->batch_number) }}"
                                                data-default-p1="{{ $batch->user_id ?? auth()->id() }}">
                                            <i class="bi bi-file-earmark-check me-2"></i> BAST Serah Terima Massal
                                        </button>
                                    </li>
                                    <li><hr class="my-1 dropdown-divider"></li>
                                    <li>
                                        <a class="py-2 dropdown-item fw-bold text-dark" href="{{ route('fixed-assets.print_mass_qr', $batch->batch_number) }}" target="_blank">
                                            <i class="bi bi-qr-code-scan me-2"></i> Cetak Label QR Massal
                                        </a>
                                    </li>
                                    @endif
                                </ul>
                            </div>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="py-5 text-center bg-white border-0 shadow-sm text-muted rounded-4">
                        <div class="py-5">
                            <i class="mb-3 opacity-25 bi bi-inbox display-1 d-block text-secondary"></i>
                            <h5 class="fw-bold text-dark">Belum Ada Riwayat Import</h5>
                            <p class="mb-0 small text-muted">Semua proses import massal (karantina &amp; approval) akan tercatat di sini.</p>
                        </div>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- PAGINASI --}}
    @if($batches->hasPages())
    <div class="mt-2 d-flex justify-content-center">
        {{ $batches->links() }}
    </div>
    @endif
</div>

{{-- MODAL PILIHAN PENANDA TANGAN BAST MASSAL --}}
<div class="modal fade" id="modalPrintBastMassal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="py-3 text-white border-0 modal-header bg-dark">
                <h6 class="mb-0 modal-title fw-bold">
                    <i class="bi bi-printer-fill me-2"></i> Cetak BAST (<span id="modalBastBatchTitle">-</span>)
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="formPrintBastMassal" method="GET" target="_blank">
                <div class="p-4 modal-body bg-light text-start">
                    {{-- 1. PIHAK PERTAMA --}}
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">1. Pihak Pertama (Yang Menyerahkan) <span class="text-danger">*</span></label>
                        <select name="pihak_pertama_id" id="bastPihakPertamaSelect" class="form-select" required>
                            @foreach($users ?? [] as $u)
                                <option value="{{ $u->id }}">
                                    {{ $u->name }}{{ optional($u->department)->name ? ' (' . optional($u->department)->name . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 2. PIHAK KEDUA (OTOMATIS PER PEMINJAM) --}}
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">2. Pihak Kedua (Yang Menerima)</label>
                        <input type="text" class="bg-white form-control form-control-sm text-muted fw-semibold" value="Otomatis sesuai Peminjam / PIC masing-masing aset di Batch" readonly>
                    </div>

                    {{-- 3. SAKSI / MENGETAHUI (OPSIONAL) --}}
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">3. Saksi / Mengetahui (Opsional)</label>
                        <select name="witness_ids[]" id="bastWitnessSelect" class="form-select" multiple="multiple" data-placeholder="Pilih Saksi / Mengetahui (bisa lebih dari 1)...">
                            @foreach($users ?? [] as $u)
                                <option value="{{ $u->id }}">
                                    {{ $u->name }}{{ optional($u->department)->name ? ' (' . optional($u->department)->name . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="mt-1 form-text text-muted" style="font-size: 0.72rem;">
                            <i class="bi bi-info-circle-fill text-primary me-1"></i>Nama yang ditambahkan di sini akan otomatis dicetak di kolom <strong>Mengetahui / Saksi</strong>.
                        </div>
                    </div>

                    {{-- 4. METODE TANDA TANGAN PADA PDF --}}
                    <div>
                        <label class="form-label small fw-bold text-dark">Metode Tanda Tangan pada PDF <span class="text-danger">*</span></label>
                        <div class="row g-2">
                            <div class="col-6">
                                <input type="radio" class="btn-check" name="signature_mode" id="sigModeDigital" value="digital" checked>
                                <label class="sig-method-card h-100" for="sigModeDigital">
                                    <div class="fw-bold small"><i class="bi bi-pen-fill me-1"></i> Tanda Tangan Digital</div>
                                    <div class="sig-subtext text-muted" style="font-size: 0.68rem;">Tampilkan gambar TTD dari profil user</div>
                                </label>
                            </div>
                            <div class="col-6">
                                <input type="radio" class="btn-check" name="signature_mode" id="sigModeManual" value="manual">
                                <label class="sig-method-card h-100" for="sigModeManual">
                                    <div class="fw-bold small"><i class="bi bi-pencil-square me-1"></i> Tanda Tangan Manual</div>
                                    <div class="sig-subtext text-muted" style="font-size: 0.68rem;">Kosongkan kolom untuk TTD basah</div>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="gap-2 py-2 bg-white modal-footer border-top">
                    <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-4 btn btn-dark rounded-pill fw-bold" id="btnSubmitPrintBast">
                        <i class="bi bi-printer-fill me-1"></i> Cetak PDF
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL PILIHAN PENANDA TANGAN LAPORAN HASIL IMPORT ASET --}}
<div class="modal fade" id="modalPrintImportReport" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="py-3 text-white border-0 modal-header bg-dark">
                <h6 class="mb-0 modal-title fw-bold">
                    <i class="bi bi-file-earmark-text-fill me-2 text-info"></i> Cetak Laporan Import (<span id="modalReportBatchTitle">-</span>)
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="formPrintImportReport" method="GET" target="_blank">
                <div class="p-4 modal-body bg-light text-start">
                    {{-- 1. DIBUAT OLEH --}}
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">1. Dibuat / Diupload Oleh <span class="text-danger">*</span></label>
                        <select name="creator_id" id="reportCreatorSelect" class="form-select" required>
                            @foreach($users ?? [] as $u)
                                <option value="{{ $u->id }}">
                                    {{ $u->name }}{{ optional($u->department)->name ? ' (' . optional($u->department)->name . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 2. DIPERIKSA / DIVERIFIKASI OLEH (OPSIONAL) --}}
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">2. Diperiksa / Diverifikasi Oleh (Opsional)</label>
                        <select name="verifier_id" id="reportVerifierSelect" class="form-select">
                            <option value="">-- Tidak Perlu Pemeriksa --</option>
                            @foreach($users ?? [] as $u)
                                <option value="{{ $u->id }}">
                                    {{ $u->name }}{{ optional($u->department)->name ? ' (' . optional($u->department)->name . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 3. MENGETAHUI / MENYETUJUI (BISA LEBIH DARI 1 ORANG) --}}
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">3. Mengetahui / Menyetujui (Opsional, bisa banyak)</label>
                        <select name="approver_ids[]" id="reportApproverSelect" class="form-select" multiple="multiple" data-placeholder="Pilih Pimpinan / Approver (bisa lebih dari 1)...">
                            @foreach($users ?? [] as $u)
                                <option value="{{ $u->id }}">
                                    {{ $u->name }}{{ optional($u->department)->name ? ' (' . optional($u->department)->name . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <div class="mt-1 form-text text-muted" style="font-size: 0.72rem;">
                            <i class="bi bi-info-circle-fill text-primary me-1"></i>Setiap nama yang dipilih akan otomatis dibuatkan kolom tanda tangan di bagian bawah laporan (otomatis terbagi rapi 4 kolom per baris di kertas Landscape).
                        </div>
                    </div>

                    {{-- 4. METODE TANDA TANGAN PADA PDF --}}
                    <div>
                        <label class="form-label small fw-bold text-dark">Metode Tanda Tangan pada PDF <span class="text-danger">*</span></label>
                        <div class="row g-2">
                            <div class="col-6">
                                <input type="radio" class="btn-check" name="signature_mode" id="repSigDigital" value="digital" checked>
                                <label class="sig-method-card h-100" for="repSigDigital">
                                    <div class="fw-bold small"><i class="bi bi-pen-fill me-1"></i> Tanda Tangan Digital</div>
                                    <div class="sig-subtext text-muted" style="font-size: 0.68rem;">Tampilkan gambar TTD dari profil user</div>
                                </label>
                            </div>
                            <div class="col-6">
                                <input type="radio" class="btn-check" name="signature_mode" id="repSigManual" value="manual">
                                <label class="sig-method-card h-100" for="repSigManual">
                                    <div class="fw-bold small"><i class="bi bi-pencil-square me-1"></i> Tanda Tangan Manual</div>
                                    <div class="sig-subtext text-muted" style="font-size: 0.68rem;">Kosongkan kolom untuk TTD basah</div>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="gap-2 py-2 bg-white modal-footer border-top">
                    <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-4 btn btn-primary rounded-pill fw-bold">
                        <i class="bi bi-printer-fill me-1"></i> Cetak Laporan PDF
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
    $(document).ready(function() {
        // Inisialisasi Select2 Modal BAST Massal
        $('#bastPihakPertamaSelect').select2({
            theme: 'bootstrap-5',
            width: '100%',
            dropdownParent: $('#modalPrintBastMassal')
        });

        $('#bastWitnessSelect').select2({
            theme: 'bootstrap-5',
            width: '100%',
            placeholder: 'Pilih Saksi / Mengetahui (bisa lebih dari 1)...',
            allowClear: true,
            dropdownParent: $('#modalPrintBastMassal')
        });

        // Inisialisasi Select2 Modal Laporan Import
        $('#reportCreatorSelect, #reportVerifierSelect').select2({
            theme: 'bootstrap-5',
            width: '100%',
            dropdownParent: $('#modalPrintImportReport')
        });

        $('#reportApproverSelect').select2({
            theme: 'bootstrap-5',
            width: '100%',
            placeholder: 'Pilih Pimpinan / Approver (bisa lebih dari 1)...',
            allowClear: true,
            dropdownParent: $('#modalPrintImportReport')
        });

        // Handler Buka Modal BAST Massal
        $(document).on('click', '.btn-open-bast-modal', function() {
            const batchNumber = $(this).data('batch-number');
            const actionUrl   = $(this).data('action-url');
            const defaultP1   = $(this).data('default-p1');

            $('#modalBastBatchTitle').text(batchNumber);
            $('#formPrintBastMassal').attr('action', actionUrl);

            if (defaultP1) {
                $('#bastPihakPertamaSelect').val(defaultP1).trigger('change');
            }
            $('#bastWitnessSelect').val(null).trigger('change');
            $('#sigModeDigital').prop('checked', true);

            const modalEl = document.getElementById('modalPrintBastMassal');
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });

        $('#formPrintBastMassal').on('submit', function() {
            const modalEl = document.getElementById('modalPrintBastMassal');
            const modal   = bootstrap.Modal.getInstance(modalEl);
            if (modal) {
                setTimeout(() => modal.hide(), 250);
            }
        });

        // Handler Buka Modal Laporan Daftar Item Import
        $(document).on('click', '.btn-open-import-report-modal', function() {
            const batchNumber    = $(this).data('batch-number');
            const actionUrl      = $(this).data('action-url');
            const defaultCreator = $(this).data('default-creator');

            $('#modalReportBatchTitle').text(batchNumber);
            $('#formPrintImportReport').attr('action', actionUrl);

            if (defaultCreator) {
                $('#reportCreatorSelect').val(defaultCreator).trigger('change');
            }
            $('#reportVerifierSelect').val('').trigger('change');
            $('#reportApproverSelect').val(null).trigger('change');
            $('#repSigDigital').prop('checked', true);

            const modalEl = document.getElementById('modalPrintImportReport');
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });

        $('#formPrintImportReport').on('submit', function() {
            const modalEl = document.getElementById('modalPrintImportReport');
            const modal   = bootstrap.Modal.getInstance(modalEl);
            if (modal) {
                setTimeout(() => modal.hide(), 250);
            }
        });
    });
</script>
@endpush




