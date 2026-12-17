@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="fw-bold mb-0">Pengaturan Integrasi Google Sheet</h4>
            <div class="text-muted small">Kelola Spreadsheet ID dan nama tab PO/OPEX langsung dari aplikasi.</div>
        </div>
        <form action="{{ route('settings.google_sheet.test') }}" method="POST">
            @csrf
            <button type="submit" class="btn btn-outline-dark btn-sm rounded-pill px-3">
                <i class="bi bi-plug me-1"></i> Tes Koneksi Sheet
            </button>
        </form>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle me-1"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle me-1"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row g-4">
        {{-- KOLOM KIRI: FORM KONFIGURASI --}}
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-white py-3 border-bottom">
                    <h6 class="fw-bold mb-0"><i class="bi bi-sliders me-2"></i>Konfigurasi Aktif</h6>
                </div>
                <div class="card-body p-4">

                    {{-- INFO FILE GOOGLE SHEET AKTIF --}}
                    @if(!empty($sheetInfo['ok']) && $sheetInfo['ok'])
                        <div class="alert alert-light border d-flex justify-content-between align-items-center mb-4">
                            <div>
                                <div class="small text-muted text-uppercase fw-bold">File Google Sheet Aktif</div>
                                <div class="fw-bold text-dark fs-6">
                                    <i class="bi bi-file-earmark-spreadsheet-fill text-success me-1"></i>
                                    {{ $sheetInfo['title'] }}
                                </div>
                                @if(!empty($sheetLabel))
                                    <div class="small text-secondary fst-italic">{{ $sheetLabel }}</div>
                                @endif
                                <div class="small text-muted mt-1">
                                    Tab tersedia:
                                    @foreach($sheetInfo['tabs'] as $tab)
                                        <span class="badge bg-secondary-subtle text-dark border me-1">{{ $tab }}</span>
                                    @endforeach
                                </div>
                            </div>
                            <a href="{{ $sheetInfo['url'] }}" target="_blank" class="btn btn-outline-success btn-sm rounded-pill text-nowrap">
                                <i class="bi bi-box-arrow-up-right me-1"></i> Buka Sheet
                            </a>
                        </div>
                    @elseif(!empty($spreadsheetId))
                        <div class="alert alert-warning small mb-4">
                            <i class="bi bi-exclamation-circle me-1"></i>
                            Tidak dapat membaca nama file Google Sheet. Pastikan <strong>Spreadsheet ID</strong> benar dan file sudah di-share ke Service Account sebagai <strong>Editor</strong>.
                        </div>
                    @endif

                    <form action="{{ route('settings.google_sheet.update') }}" method="POST">
                        @csrf

                        <div class="mb-3">
                            <label class="form-label fw-bold small text-uppercase">Spreadsheet ID (OPEX &amp; PO) <span class="text-danger">*</span></label>
                            <input type="text"
                                   name="google_sheet_opex_id"
                                   class="form-control @error('google_sheet_opex_id') is-invalid @enderror"
                                   value="{{ old('google_sheet_opex_id', $spreadsheetId) }}"
                                   placeholder="Contoh: 1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgvE2upms"
                                   required>
                            <div class="form-text">
                                Ambil kode acak di antara <code>/d/</code> dan <code>/edit</code> pada URL Google Sheet Anda.
                            </div>
                            @error('google_sheet_opex_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-uppercase">Label / Catatan Internal</label>
                                <input type="text"
                                       name="google_sheet_label"
                                       class="form-control @error('google_sheet_label') is-invalid @enderror"
                                       value="{{ old('google_sheet_label', $sheetLabel ?? '') }}"
                                       placeholder="Contoh: Rekap Finance 2026">
                                <div class="form-text">Hanya tampil di aplikasi sebagai penanda file ini.</div>
                                @error('google_sheet_label')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-uppercase">Ubah Nama File Google Drive</label>
                                <input type="text"
                                       name="new_spreadsheet_title"
                                       class="form-control @error('new_spreadsheet_title') is-invalid @enderror"
                                       value="{{ old('new_spreadsheet_title') }}"
                                       placeholder="Kosongkan jika tidak ingin ganti nama">
                                <div class="form-text">Jika diisi, nama file asli di Google Drive akan ikut berubah.</div>
                                @error('new_spreadsheet_title')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-uppercase">Nama Tab PO <span class="text-danger">*</span></label>
                                <input type="text"
                                       name="google_sheet_po_tab_name"
                                       class="form-control @error('google_sheet_po_tab_name') is-invalid @enderror"
                                       value="{{ old('google_sheet_po_tab_name', $poTabName) }}"
                                       placeholder="Contoh: PO"
                                       required>
                                <div class="form-text">Harus sama persis (besar/kecil huruf) dengan nama sheet di bawah.</div>
                                @error('google_sheet_po_tab_name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-uppercase">Nama Tab OPEX <span class="text-danger">*</span></label>
                                <input type="text"
                                       name="google_sheet_opex_tab_name"
                                       class="form-control @error('google_sheet_opex_tab_name') is-invalid @enderror"
                                       value="{{ old('google_sheet_opex_tab_name', $opexTabName) }}"
                                       placeholder="Contoh: OPEX"
                                       required>
                                <div class="form-text">Harus sama persis (besar/kecil huruf) dengan nama sheet di bawah.</div>
                                @error('google_sheet_opex_tab_name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary fw-bold px-4 rounded-pill">
                            <i class="bi bi-save me-1"></i> Simpan Konfigurasi
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- KOLOM KANAN: PANDUAN PENGISIAN --}}
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 bg-light">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3"><i class="bi bi-info-circle me-2"></i>Langkah-Langkah Pengisian</h6>
                    <ol class="small text-secondary ps-3 mb-3 lh-lg">
                        <li>Buka file Google Sheet tujuan di browser Anda.</li>
                        <li>
                            Salin <strong>Spreadsheet ID</strong> dari URL browser:<br>
                            <code class="d-block bg-white border rounded p-2 mt-1 text-dark" style="font-size: 0.72rem;">
                                https://docs.google.com/spreadsheets/d/<strong>[ID_DISINI]</strong>/edit
                            </code>
                        </li>
                        <li>
                            Pastikan file Google Sheet tersebut sudah di-<strong>Share</strong> sebagai <strong>Editor</strong> ke email Service Account berikut:
                            @if($serviceAccountEmail)
                                <code class="d-block bg-white border rounded p-2 mt-1 text-dark user-select-all" style="font-size: 0.72rem;">
                                    {{ $serviceAccountEmail }}
                                </code>
                            @else
                                <span class="text-danger d-block mt-1">File <code>storage/app/google-service-account.json</code> tidak ditemukan.</span>
                            @endif
                        </li>
                        <li>Masukkan <strong>Nama Tab PO</strong> dan <strong>Nama Tab OPEX</strong> sesuai nama tab di bagian bawah Google Sheet (perhatikan huruf besar/kecil &amp; spasi).</li>
                        <li>Klik <strong>Simpan Konfigurasi</strong>, lalu klik tombol <strong>Tes Koneksi Sheet</strong> di pojok kanan atas untuk memastikan sistem sudah terhubung.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection