@extends('layouts.app')

@section('content')
<div class="py-3 container-fluid">

    {{-- HEADER HALAMAN --}}
    <div class="mb-4">
        <h4 class="mb-1 fw-bold text-dark"><i class="bi bi-person-badge me-2 text-primary"></i>Pengaturan Profil & Notifikasi</h4>
        <p class="mb-0 text-muted small">Kelola informasi akun, tanda tangan digital, kata sandi, serta preferensi pemberitahuan email Anda.</p>
    </div>

    {{-- Alert Sukses / Error --}}
    @if(session('success'))
        <div class="mb-4 border-0 shadow-sm alert alert-success alert-dismissible fade show rounded-3" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="mb-4 border-0 shadow-sm alert alert-danger alert-dismissible fade show rounded-3" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> Terdapat kesalahan pada input Anda. Silakan periksa kembali.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row g-4 align-items-start">

        {{-- KOLOM KIRI (7 KOLOM): EDIT PROFIL, TANDA TANGAN & PASSWORD --}}
        <div class="col-lg-7">
            <div class="border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white card-header border-bottom rounded-top-4">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-person-gear me-2 text-primary"></i>Edit Profil Saya</h6>
                </div>
                <div class="p-4 card-body">

                    <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')

                        <div class="mb-4 row align-items-center">
                            {{-- FOTO PROFIL (AVATAR) --}}
                            <div class="mb-4 text-center col-md-4 mb-md-0 border-end">
                                <label class="mb-3 form-label fw-bold d-block">Foto Profil</label>

                                <div class="mb-3 position-relative d-inline-block">
                                    <img id="avatarPreview"
                                         src="{{ $user->avatar ? asset('storage/' . $user->avatar) : 'https://ui-avatars.com/api/?name='.urlencode($user->name).'&background=random&size=150' }}"
                                         class="border shadow-sm rounded-circle object-fit-cover"
                                         width="135" height="135" alt="Avatar">

                                    <div class="bottom-0 p-1 bg-white border shadow-sm position-absolute end-0 rounded-circle">
                                        <i class="bi bi-camera-fill text-secondary"></i>
                                    </div>
                                </div>

                                <input type="file" name="avatar" id="avatarInput" class="mt-2 form-control form-control-sm" accept="image/*">
                                <small class="mt-1 text-muted d-block" style="font-size: 0.72rem;">JPG, PNG (Max 2MB)</small>
                            </div>

                            {{-- DATA DIRI --}}
                            <div class="col-md-8 ps-md-4">
                                <div class="mb-3">
                                    <label class="form-label fw-bold small text-uppercase text-muted">Nama Lengkap</label>
                                    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $user->name) }}">
                                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-bold small text-uppercase text-muted">Email</label>
                                    <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user->email) }}">
                                    @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="mb-0">
                                    <label class="form-label fw-bold small text-uppercase text-muted">Jabatan / Role</label>
                                    <input type="text" class="form-control bg-light text-muted fw-semibold" value="{{ $user->roles->pluck('name')->first() ?? 'Staff' }}" readonly>
                                </div>
                            </div>
                        </div>

                        <hr class="my-4 border-secondary opacity-10">

                        {{-- SECTION TANDA TANGAN --}}
                        <div class="mb-4 row">
                            <div class="mb-3 col-12">
                                <h6 class="mb-1 fw-bold text-primary"><i class="bi bi-pen me-2"></i>Tanda Tangan Digital</h6>
                                <p class="mb-0 small text-muted">
                                    Upload scan tanda tangan (Format PNG Transparan). Wajib untuk keperluan cetak dokumen PR, PO, dan BPR.
                                </p>
                            </div>

                            <div class="mb-3 col-md-6 mb-md-0">
                                <label class="form-label fw-bold small">Upload File</label>
                                <input type="file" name="signature" id="signatureInput" class="form-control @error('signature') is-invalid @enderror" accept="image/*">
                                <small class="mt-1 text-muted d-block" style="font-size: 0.75rem;">Format: PNG (Disarankan) atau JPG. Max 2MB.</small>
                                @error('signature') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold small d-block">Preview Tanda Tangan</label>
                                <div class="p-3 border rounded-3 bg-light d-flex align-items-center justify-content-center position-relative" style="height: 110px; border-style: dashed !important;">
                                    <img id="signaturePreview"
                                         src="{{ $user->signature ? asset('storage/' . $user->signature) : '' }}"
                                         style="max-height: 90px; max-width: 100%; display: {{ $user->signature ? 'block' : 'none' }};">

                                    <span id="signaturePlaceholder" class="text-muted small fst-italic" style="display: {{ $user->signature ? 'none' : 'block' }};">
                                        Belum ada tanda tangan
                                    </span>
                                </div>
                            </div>
                        </div>

                        <hr class="my-4 border-secondary opacity-10">

                        {{-- SECTION GANTI PASSWORD --}}
                        <div class="p-3 mx-0 mb-4 border rounded-3 row bg-light">
                            <div class="mb-3 col-12">
                                <h6 class="mb-0 fw-bold text-danger"><i class="bi bi-shield-lock me-2"></i>Ganti Password</h6>
                                <small class="text-muted" style="font-size: 0.75rem;">Kosongkan jika tidak ingin mengubah password.</small>
                            </div>
                            <div class="mb-3 col-md-6 mb-md-0">
                                <label class="form-label small fw-bold">Password Baru</label>
                                <input type="password" name="password" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Konfirmasi Password</label>
                                <input type="password" name="password_confirmation" class="form-control">
                            </div>
                        </div>

                        {{-- TOMBOL ACTION --}}
                        <div class="gap-2 d-flex justify-content-end">
                            <a href="{{ route('dashboard') }}" class="px-4 border btn btn-light rounded-pill fw-semibold">Batal</a>
                            <button type="submit" class="px-4 shadow-sm btn btn-primary rounded-pill fw-bold">
                                <i class="bi bi-save me-2"></i> Simpan Perubahan Profil
                            </button>
                        </div>

                    </form>
                </div>
            </div>
        </div>

        {{-- KOLOM KANAN (5 KOLOM): PREFERENSI NOTIFIKASI EMAIL USER --}}
        <div class="col-lg-5">
            <div class="border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white card-header border-bottom rounded-top-4">
                    <h6 class="mb-0 fw-bold text-dark"><i class="bi bi-bell-fill me-2 text-primary"></i>Preferensi Notifikasi Email</h6>
                </div>
                <div class="p-4 card-body">
                    <p class="mb-3 text-muted small">
                        Atur jenis transaksi dan update persetujuan yang dikirim ke <strong class="text-dark">{{ auth()->user()->email }}</strong>.
                    </p>

                    @php
                        $uPrefs = auth()->user()->email_notif_preferences ?? [];
                        $allDocTypes = \App\Models\DocumentType::where('is_active', true)->orderBy('name')->get();
                        $selectedModules = $uPrefs['modules'] ?? $allDocTypes->pluck('model_class')->toArray();
                    @endphp

                    <form action="{{ route('profile.email-preferences.update') }}" method="POST">
                        @csrf

                        {{-- MASTER SWITCH --}}
                        <div class="p-3 mb-3 border d-flex justify-content-between align-items-center bg-light rounded-3">
                            <div class="pe-2">
                                <div class="fw-bold text-dark small">Terima Notifikasi Email</div>
                                <small class="text-muted" style="font-size: 0.75rem;">Aktifkan atau matikan seluruh email approval ke akun Anda.</small>
                            </div>
                            <div class="mb-0 form-check form-switch fs-4">
                                <input class="form-check-input" type="checkbox" name="email_notif_enabled" value="1" {{ auth()->user()->email_notif_enabled ? 'checked' : '' }}>
                            </div>
                        </div>

                        {{-- PERAN NOTIFIKASI --}}
                        <label class="mb-2 form-label small fw-bold text-muted text-uppercase">Peran Notifikasi:</label>
                        <div class="gap-2 mb-3 d-flex flex-column">
                            <div class="p-3 border rounded-3">
                                <div class="mb-0 form-check">
                                    <input class="form-check-input" type="checkbox" name="notify_as_approver" value="1" id="prefApprover"
                                        {{ ($uPrefs['notify_as_approver'] ?? true) ? 'checked' : '' }}>
                                    <label class="form-check-label fw-bold text-dark small" for="prefApprover">
                                        Sebagai Approver (Penyetuju)
                                    </label>
                                    <div class="text-muted" style="font-size: 0.75rem;">Kirim email saat ada dokumen yang menunggu persetujuan saya.</div>
                                </div>
                            </div>

                            <div class="p-3 border rounded-3">
                                <div class="mb-0 form-check">
                                    <input class="form-check-input" type="checkbox" name="notify_as_requester" value="1" id="prefRequester"
                                        {{ ($uPrefs['notify_as_requester'] ?? true) ? 'checked' : '' }}>
                                    <label class="form-check-label fw-bold text-dark small" for="prefRequester">
                                        Sebagai Pembuat Pengajuan
                                    </label>
                                    <div class="text-muted" style="font-size: 0.75rem;">Kirim email saat status dokumen saya berubah (Pending, Lanjut Tahap, Approved, atau Rejected).</div>
                                </div>
                            </div>
                        </div>

                        {{-- PILIH JENIS DOKUMEN --}}
                        <div class="mb-2 d-flex justify-content-between align-items-center">
                            <label class="mb-0 form-label small fw-bold text-muted text-uppercase">Jenis Dokumen:</label>
                            <button type="button" class="p-0 btn btn-link btn-sm text-decoration-none small fw-semibold" id="toggleAllModules">
                                Pilih / Hapus Semua
                            </button>
                        </div>

                        <div class="mb-4 row g-2">
                            @foreach($allDocTypes as $docType)
                                <div class="col-12">
                                    <div class="px-3 py-2 bg-white border rounded-3">
                                        <div class="mb-0 form-check">
                                            <input class="form-check-input module-checkbox" type="checkbox" name="modules[]" value="{{ $docType->model_class }}" id="mod_{{ $docType->id }}"
                                                {{ in_array($docType->model_class, $selectedModules) ? 'checked' : '' }}>
                                            <label class="form-check-label small fw-semibold text-dark" for="mod_{{ $docType->id }}">
                                                {{ $docType->name }}
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <div class="d-grid">
                            <button type="submit" class="py-2 shadow-sm btn btn-primary rounded-pill fw-bold">
                                <i class="bi bi-check-lg me-1"></i> Simpan Preferensi Email
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </div>
</div>
@endsection

{{-- JAVASCRIPT UNTUK PREVIEW GAMBAR & PILIH SEMUA MODUL --}}
@push('scripts')
<script>
    // 1. Preview Avatar
    document.getElementById('avatarInput')?.addEventListener('change', function(event) {
        const file = event.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                document.getElementById('avatarPreview').src = e.target.result;
            }
            reader.readAsDataURL(file);
        }
    });

    // 2. Preview Signature
    document.getElementById('signatureInput')?.addEventListener('change', function(event) {
        const file = event.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(e) {
                const img = document.getElementById('signaturePreview');
                const placeholder = document.getElementById('signaturePlaceholder');

                img.src = e.target.result;
                img.style.display = 'block';
                placeholder.style.display = 'none';
            }
            reader.readAsDataURL(file);
        }
    });

    // 3. Tombol Pilih / Hapus Semua Jenis Dokumen
    document.getElementById('toggleAllModules')?.addEventListener('click', function() {
        const checkboxes = document.querySelectorAll('.module-checkbox');
        const allChecked = Array.from(checkboxes).every(cb => cb.checked);
        checkboxes.forEach(cb => cb.checked = !allChecked);
    });
</script>
@endpush