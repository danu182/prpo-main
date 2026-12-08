@extends('layouts.app')

@push('css')
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" />
    <style>
        .select2-container { width: 100% !important; }
    </style>
@endpush

@section('content')
@php
    $allDocTypes = \App\Models\DocumentType::where('is_active', true)->orderBy('name')->get();
    $allDocClasses = $allDocTypes->pluck('model_class')->toArray();
@endphp

<div class="pb-5 container-fluid text-dark">

    {{-- HEADER --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-people me-2 text-primary"></i> Manajemen Pengguna
            </h4>
            <div class="mt-1 text-muted small">Kelola data karyawan, departemen, dan hak akses sistem (Role).</div>
        </div>

        <div class="flex-wrap gap-2 d-flex">
            <a href="{{ route('users.import_form') }}" class="px-4 shadow-sm btn btn-outline-success fw-bold rounded-pill text-nowrap" title="Manajemen Data Excel">
                <i class="bi bi-file-earmark-spreadsheet me-1"></i> Import / Export
            </a>
            <button type="button" class="px-4 shadow-sm btn btn-dark fw-bold rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAdd">
                <i class="bi bi-person-plus me-1"></i> Tambah Karyawan
            </button>
        </div>
    </div>

    {{-- ALERT NOTIFIKASI --}}
    @if(session('error'))
        <div class="border-0 shadow-sm alert alert-danger rounded-4 fw-bold">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close float-end" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('success'))
        <div class="border-0 shadow-sm alert alert-success rounded-4 fw-bold">
            <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close float-end" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="border-0 shadow-sm alert alert-danger rounded-4 small">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- BAR PENCARIAN & FILTER --}}
    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ route('users.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-lg-3 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Karyawan</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchUser" class="form-control border-start-0 bg-light"
                               placeholder="Nama, email, atau jabatan..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="mb-1 form-label small fw-bold text-muted">Perusahaan (PT)</label>
                    <select name="company_id" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua PT</option>
                        <option value="none" {{ request('company_id') === 'none' ? 'selected' : '' }}>Pusat (Tanpa PT)</option>
                        @foreach($companies as $cmp)
                            <option value="{{ $cmp->id }}" {{ request('company_id') == $cmp->id ? 'selected' : '' }}>
                                {{ $cmp->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-2 col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted">Departemen</label>
                    <select name="department_id" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Dept</option>
                        <option value="none" {{ request('department_id') === 'none' ? 'selected' : '' }}>Belum Ada Dept</option>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->id }}" {{ request('department_id') == $dept->id ? 'selected' : '' }}>
                                {{ $dept->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-2 col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted">Hak Akses (Role)</label>
                    <select name="role" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Role</option>
                        <option value="none" {{ request('role') === 'none' ? 'selected' : '' }}>Belum Ada Role</option>
                        @foreach($roles as $r)
                            <option value="{{ $r->name }}" {{ request('role') === $r->name ? 'selected' : '' }}>
                                {{ $r->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-lg-1 col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted">Status</label>
                    <select name="status" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua</option>
                        <option value="1" {{ request('status') === '1' ? 'selected' : '' }}>Aktif</option>
                        <option value="0" {{ request('status') === '0' ? 'selected' : '' }}>Nonaktif</option>
                    </select>
                </div>

                <div class="gap-2 col-lg-2 col-md-12 d-flex">
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill w-100">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                    @if(request()->hasAny(['search', 'company_id', 'department_id', 'role', 'status']))
                        <a href="{{ route('users.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL USER --}}
    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-primary rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Pengguna Sistem</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="userCountBadge">
                Menampilkan {{ $users->count() }} dari {{ $users->total() }} Pengguna
            </span>
        </div>

        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="userTable">
                <thead class="bg-light fw-bold text-muted border-bottom small text-uppercase">
                    <tr>
                        <th class="py-3 ps-4" width="25%">Profil Karyawan</th>
                        <th class="py-3" width="25%">PT &amp; Departemen</th>
                        <th class="py-3" width="20%">Hak Akses (Roles)</th>
                        <th class="py-3 text-center" width="10%">Status</th>
                        <th class="py-3 pe-4 text-end" width="20%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                    <tr class="user-row">
                        <td class="py-3 ps-4">
                            <div class="d-flex align-items-center">
                                @if($user->avatar)
                                    <img src="{{ asset('storage/' . $user->avatar) }}" class="shadow-sm rounded-circle me-3 object-fit-cover" width="45" height="45">
                                @else
                                    <div class="text-white shadow-sm rounded-circle bg-primary d-flex justify-content-center align-items-center me-3 fw-bold" style="width: 45px; height: 45px;">
                                        {{ strtoupper(substr($user->name, 0, 2)) }}
                                    </div>
                                @endif
                                <div>
                                    <div class="fw-bold text-dark">{{ $user->name }}</div>
                                    <div class="small text-muted">{{ $user->email }}</div>
                                    @if($user->email_notif_enabled)
                                        <span class="mt-1 border badge bg-primary-subtle text-primary border-primary-subtle" style="font-size: 0.65rem;">
                                            <i class="bi bi-envelope-check me-1"></i>Notif Email Aktif
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="py-3">
                            <div class="fw-bold text-primary"><i class="bi bi-building me-1"></i> {{ optional($user->company)->name ?? 'Pusat (Tanpa PT)' }}</div>
                            <div class="mt-1 small text-dark"><i class="bi bi-diagram-3 me-1"></i> {{ optional($user->department)->name ?? 'Belum ada Dept' }}</div>
                            <div class="mt-1 small text-muted"><i class="bi bi-person-badge me-1"></i> {{ $user->job_title ?? 'Staf' }}</div>
                        </td>
                        <td class="py-3">
                            <div class="flex-wrap gap-1 mb-1 d-flex">
                                @forelse($user->roles as $role)
                                    <span class="badge {{ $role->name == 'Super Admin' ? 'bg-danger' : 'bg-dark' }} rounded-pill shadow-sm"><i class="bi bi-shield-lock me-1"></i> {{ $role->name }}</span>
                                @empty
                                    <span class="border badge bg-light text-muted fst-italic">Belum ada role</span>
                                @endforelse
                            </div>
                            @if($user->warehouses->count() > 0)
                                <div class="mt-1" style="font-size: 0.7rem;">
                                    <span class="text-info fw-bold">Gudang:</span>
                                    {{ $user->warehouses->pluck('name')->implode(', ') }}
                                </div>
                            @endif
                        </td>
                        <td class="py-3 text-center">
                            @if($user->is_active)
                                <span class="px-3 border badge bg-success-subtle text-success border-success-subtle rounded-pill">Aktif</span>
                            @else
                                <span class="px-3 border badge bg-danger-subtle text-danger border-danger-subtle rounded-pill">Nonaktif</span>
                            @endif
                        </td>
                        <td class="py-3 pe-4 text-end text-nowrap">
                            <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-primary rounded-pill fw-bold me-1" data-bs-toggle="modal" data-bs-target="#modalEdit{{ $user->id }}">
                                <i class="bi bi-gear-fill me-1"></i> Atur
                            </button>
                            <button type="button"
                                class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold btn-delete-user"
                                data-url="{{ route('users.destroy', $user->id) }}"
                                data-username="{{ $user->name }} ({{ $user->email }})"
                                {{ auth()->id() == $user->id ? 'disabled' : '' }}
                                title="Hapus Pengguna">
                                <i class="bi bi-trash"></i>
                            </button>
                        </td>
                    </tr>

                    {{-- MODAL EDIT USER --}}
                    <div class="modal fade" id="modalEdit{{ $user->id }}" tabindex="-1">
                        <div class="modal-dialog modal-dialog-centered modal-lg">
                            <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
                                <form action="{{ route('users.update', $user->id) }}" method="POST" enctype="multipart/form-data">
                                    @csrf
                                    @method('PUT')
                                    <div class="py-3 text-white border-0 modal-header bg-primary">
                                        <h5 class="modal-title fw-bold"><i class="bi bi-person-gear me-2"></i>Edit Pengguna: {{ $user->name }}</h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="p-4 modal-body bg-light text-start">

                                        <div class="mb-3 row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold small text-muted">Nama Lengkap</label>
                                                <input type="text" name="name" class="shadow-sm form-control" value="{{ $user->name }}" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold small text-muted">Email Perusahaan</label>
                                                <input type="email" name="email" class="shadow-sm form-control" value="{{ $user->email }}" required>
                                            </div>
                                        </div>

                                        <div class="mb-3 row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold small text-muted">Password Baru <span class="fw-normal text-danger" style="font-size:0.7rem;">(Kosongkan jika tidak diubah)</span></label>
                                                <input type="password" name="password" class="shadow-sm form-control" placeholder="Minimal 6 karakter">
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold small text-muted">Konfirmasi Password</label>
                                                <input type="password" name="password_confirmation" class="shadow-sm form-control" placeholder="Ketik ulang password">
                                            </div>
                                        </div>

                                        <hr class="border-dashed text-muted">

                                        <div class="mb-3 row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold small text-muted">Perusahaan (PT)</label>
                                                <select name="company_id" class="shadow-sm form-select">
                                                    <option value="">-- Pusat (Tanpa PT) --</option>
                                                    @foreach($companies as $cmp)
                                                        <option value="{{ $cmp->id }}" {{ $user->company_id == $cmp->id ? 'selected' : '' }}>{{ $cmp->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold small text-muted">Departemen</label>
                                                <select name="department_id" class="shadow-sm form-select">
                                                    <option value="">-- Pilih Departemen --</option>
                                                    @foreach($departments as $dept)
                                                        <option value="{{ $dept->id }}" {{ $user->department_id == $dept->id ? 'selected' : '' }}>{{ $dept->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>

                                        <div class="mb-4 row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold small text-muted">Jabatan</label>
                                                <select name="job_title" class="shadow-sm form-select" required>
                                                    <option value="">-- Pilih Jabatan --</option>
                                                    @foreach($jobTitles as $jt)
                                                        <option value="{{ $jt->name }}" {{ $user->job_title == $jt->name ? 'selected' : '' }}>
                                                            {{ $jt->name }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold small text-muted">Status Akun</label>
                                                <select name="is_active" class="shadow-sm form-select">
                                                    <option value="1" {{ $user->is_active ? 'selected' : '' }}>🟢 Aktif</option>
                                                    <option value="0" {{ !$user->is_active ? 'selected' : '' }}>🔴 Nonaktif</option>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="p-3 mb-4 bg-white border shadow-sm border-secondary-subtle rounded-3">
                                            <div class="row g-3">
                                                {{-- FOTO PROFIL (AVATAR) --}}
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold small text-dark"><i class="bi bi-image text-primary me-1"></i> Foto Profil (Avatar)</label>
                                                    <div class="gap-3 p-2 mb-2 border d-flex align-items-center bg-light rounded-3">
                                                        @if($user->avatar)
                                                            <img src="{{ asset('storage/' . $user->avatar) }}" id="preview_avatar_{{ $user->id }}" class="border shadow-sm rounded-circle object-fit-cover" width="52" height="52" alt="Avatar">
                                                        @else
                                                            <div id="placeholder_avatar_{{ $user->id }}" class="flex-shrink-0 text-white shadow-sm rounded-circle bg-primary d-flex justify-content-center align-items-center fw-bold" style="width: 52px; height: 52px;">
                                                                {{ strtoupper(substr($user->name, 0, 2)) }}
                                                            </div>
                                                            <img src="" id="preview_avatar_{{ $user->id }}" class="border shadow-sm rounded-circle object-fit-cover d-none" width="52" height="52" alt="Avatar">
                                                        @endif
                                                        <div class="small text-muted" style="font-size: 0.72rem;">
                                                            @if($user->avatar)
                                                                <span class="text-success fw-semibold d-block"><i class="bi bi-check-circle me-1"></i>Avatar tersimpan</span>
                                                                Upload file baru jika ingin mengganti.
                                                            @else
                                                                <span class="fst-italic d-block">Belum ada foto profil</span>
                                                                Menggunakan inisial nama.
                                                            @endif
                                                        </div>
                                                    </div>
                                                    <input type="file" name="avatar" class="form-control form-control-sm input-preview-img"
                                                           data-preview="#preview_avatar_{{ $user->id }}"
                                                           data-placeholder="#placeholder_avatar_{{ $user->id }}"
                                                           accept="image/png, image/jpeg, image/jpg">
                                                    <div class="mt-1 form-text" style="font-size: 0.7rem;">Maks 2MB. Format: JPG/PNG.</div>
                                                </div>

                                                {{-- TANDA TANGAN DIGITAL --}}
                                                <div class="col-md-6">
                                                    <label class="form-label fw-bold small text-dark"><i class="bi bi-pen text-primary me-1"></i> Tanda Tangan Digital</label>
                                                    <div class="p-2 mb-2 text-center border d-flex flex-column justify-content-center align-items-center bg-light rounded-3" style="min-height: 68px;">
                                                        @if($user->signature)
                                                            <img src="{{ asset('storage/' . $user->signature) }}" id="preview_sig_{{ $user->id }}" class="img-fluid" style="max-height: 52px; object-fit: contain;" alt="Tanda Tangan">
                                                        @else
                                                            <span id="placeholder_sig_{{ $user->id }}" class="text-muted fst-italic" style="font-size: 0.72rem;">
                                                                <i class="bi bi-slash-circle me-1"></i>Belum ada tanda tangan
                                                            </span>
                                                            <img src="" id="preview_sig_{{ $user->id }}" class="img-fluid d-none" style="max-height: 52px; object-fit: contain;" alt="Tanda Tangan">
                                                        @endif
                                                    </div>
                                                    <input type="file" name="signature" class="form-control form-control-sm input-preview-img"
                                                           data-preview="#preview_sig_{{ $user->id }}"
                                                           data-placeholder="#placeholder_sig_{{ $user->id }}"
                                                           accept="image/png">
                                                    <div class="mt-1 form-text" style="font-size: 0.7rem;">Wajib format PNG (Tanpa Background). Maks 2MB.</div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="p-3 mb-4 bg-white border shadow-sm border-info-subtle rounded-3">
                                            <label class="mb-1 form-label fw-bold small text-info-emphasis">
                                                <i class="bi bi-box-seam text-info me-1"></i> Isolasi Akses Gudang <span class="fw-normal text-muted">(Opsional)</span>
                                            </label>
                                            <select name="warehouse_ids[]" class="form-select select2-multiple" multiple="multiple">
                                                @php $userWhs = $user->warehouses->pluck('id')->toArray(); @endphp
                                                @foreach($warehouses as $wh)
                                                    <option value="{{ $wh->id }}" {{ in_array($wh->id, $userWhs) ? 'selected' : '' }}>{{ $wh->name }}</option>
                                                @endforeach
                                            </select>
                                            <div class="mt-2 form-text" style="font-size: 0.75rem;">
                                                Biarkan kosong jika user ini adalah <strong>Super Admin/Manager/Finance</strong>.
                                            </div>
                                        </div>

                                        <div class="p-3 mb-4 bg-white border rounded shadow-sm">
                                            <label class="mb-1 form-label fw-bold small text-dark">
                                                <i class="bi bi-shield-lock-fill text-warning me-1"></i> Otoritas Hak Akses (Role)
                                            </label>
                                            <div class="mt-0 mb-3 form-text" style="font-size: 0.75rem;">Centang departemen/sistem yang boleh diakses.</div>
                                            <div class="row g-2">
                                                @foreach($roles as $role)
                                                <div class="col-md-4 col-sm-6">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->name }}" id="role_{{ $user->id }}_{{ $role->id }}" {{ $user->hasRole($role->name) ? 'checked' : '' }}>
                                                        <label class="mt-1 form-check-label small fw-bold text-secondary" for="role_{{ $user->id }}_{{ $role->id }}">
                                                            {{ $role->name }}
                                                        </label>
                                                    </div>
                                                </div>
                                                @endforeach
                                            </div>
                                        </div>

                                        {{-- PREFERENSI NOTIFIKASI EMAIL --}}
                                        @php
                                            $uPrefs = $user->email_notif_preferences ?? [];
                                            $selectedModules = $uPrefs['modules'] ?? $allDocClasses;
                                        @endphp
                                        <div class="p-3 bg-white border rounded shadow-sm border-primary-subtle">
                                            <div class="mb-2 d-flex justify-content-between align-items-center">
                                                <label class="mb-0 form-label fw-bold small text-dark">
                                                    <i class="bi bi-bell-fill text-primary me-1"></i> Preferensi Notifikasi Email
                                                </label>
                                                <div class="mb-0 form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" name="email_notif_enabled" value="1" id="notif_en_{{ $user->id }}" {{ $user->email_notif_enabled ? 'checked' : '' }}>
                                                    <label class="form-check-label small fw-bold text-primary" for="notif_en_{{ $user->id }}">Aktif</label>
                                                </div>
                                            </div>
                                            <div class="mb-3 form-text" style="font-size: 0.75rem;">
                                                Atur jenis transaksi dan update persetujuan yang dikirim ke <strong>{{ $user->email }}</strong>.
                                            </div>

                                            <div class="mb-3 row g-2">
                                                <div class="col-md-6">
                                                    <div class="p-2 border rounded-3 bg-light">
                                                        <div class="mb-0 form-check">
                                                            <input class="form-check-input" type="checkbox" name="notify_as_approver" value="1" id="prefApprover_{{ $user->id }}"
                                                                {{ ($uPrefs['notify_as_approver'] ?? true) ? 'checked' : '' }}>
                                                            <label class="form-check-label fw-bold text-dark small" for="prefApprover_{{ $user->id }}">
                                                                Sebagai Approver
                                                            </label>
                                                            <div class="text-muted" style="font-size: 0.7rem;">Email saat ada dokumen menunggu persetujuan.</div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="p-2 border rounded-3 bg-light">
                                                        <div class="mb-0 form-check">
                                                            <input class="form-check-input" type="checkbox" name="notify_as_requester" value="1" id="prefRequester_{{ $user->id }}"
                                                                {{ ($uPrefs['notify_as_requester'] ?? true) ? 'checked' : '' }}>
                                                            <label class="form-check-label fw-bold text-dark small" for="prefRequester_{{ $user->id }}">
                                                                Sebagai Pembuat Pengajuan
                                                            </label>
                                                            <div class="text-muted" style="font-size: 0.7rem;">Email saat status dokumen berubah (Approved/Rejected).</div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mb-2 d-flex justify-content-between align-items-center">
                                                <span class="small fw-bold text-muted text-uppercase" style="font-size: 0.7rem;">Jenis Dokumen:</span>
                                                <button type="button" class="p-0 btn btn-link btn-sm text-decoration-none small fw-semibold btn-toggle-modules" data-target="#modalEdit{{ $user->id }}" style="font-size: 0.75rem;">
                                                    Pilih / Hapus Semua
                                                </button>
                                            </div>

                                            <div class="row g-2">
                                                @foreach($allDocTypes as $docType)
                                                    <div class="col-md-4 col-sm-6">
                                                        <div class="px-2 py-1 border rounded-3 bg-light">
                                                            <div class="mb-0 form-check">
                                                                <input class="form-check-input module-checkbox" type="checkbox" name="notif_modules[]" value="{{ $docType->model_class }}" id="mod_{{ $user->id }}_{{ $docType->id }}"
                                                                    {{ in_array($docType->model_class, $selectedModules) ? 'checked' : '' }}>
                                                                <label class="form-check-label small fw-semibold text-dark" for="mod_{{ $user->id }}_{{ $docType->id }}" style="font-size: 0.75rem;">
                                                                    {{ $docType->name }}
                                                                </label>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>

                                    </div>
                                    <div class="p-3 bg-white modal-footer border-top">
                                        <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                                        <button type="submit" class="px-4 text-white shadow-sm btn btn-primary rounded-pill fw-bold">Simpan Perubahan</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    @empty
                    <tr>
                        <td colspan="5" class="py-5 text-center text-muted">
                            <i class="mb-2 opacity-50 bi bi-search fs-2 d-block"></i>
                            Tidak ada data pengguna yang cocok dengan filter Anda.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if(isset($users) && $users->hasPages())
            <div class="px-4 pt-3 pb-2 bg-white border-top">{{ $users->links() }}</div>
        @endif
    </div>
</div>

{{-- MODAL TAMBAH USER BARU --}}
<div class="modal fade" id="modalAdd" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('users.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="py-3 text-white border-0 modal-header bg-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-person-plus-fill me-2"></i>Pendaftaran Karyawan Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">

                    <div class="mb-3 row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="shadow-sm form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Email Perusahaan <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="shadow-sm form-control" required>
                        </div>
                    </div>

                    <div class="mb-3 row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Buat Password <span class="text-danger">*</span></label>
                            <input type="password" name="password" class="shadow-sm form-control" placeholder="Minimal 6 karakter" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Konfirmasi Password <span class="text-danger">*</span></label>
                            <input type="password" name="password_confirmation" class="shadow-sm form-control" required>
                        </div>
                    </div>

                    <hr class="border-dashed text-muted">

                    <div class="mb-3 row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Perusahaan (PT)</label>
                            <select name="company_id" class="shadow-sm form-select">
                                <option value="">-- Pusat (Tanpa PT) --</option>
                                @foreach($companies as $cmp)
                                    <option value="{{ $cmp->id }}">{{ $cmp->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Departemen</label>
                            <select name="department_id" class="shadow-sm form-select">
                                <option value="">-- Pilih Departemen --</option>
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}">{{ $dept->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mb-4 row g-3">
                        <div class="col-md-12">
                            <label class="form-label fw-bold small text-muted">Jabatan</label>
                            <select name="job_title" class="shadow-sm form-select" required>
                                <option value="">-- Pilih Jabatan --</option>
                                @foreach($jobTitles as $jt)
                                    <option value="{{ $jt->name }}">{{ $jt->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="p-3 mb-4 bg-white border shadow-sm border-secondary-subtle rounded-3">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-dark"><i class="bi bi-image text-primary me-1"></i> Foto Profil (Avatar)</label>
                                <input type="file" name="avatar" class="form-control form-control-sm" accept="image/png, image/jpeg, image/jpg">
                                <div class="mt-1 form-text" style="font-size: 0.7rem;">Maks 2MB. Format: JPG/PNG.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-dark"><i class="bi bi-pen text-primary me-1"></i> Tanda Tangan Digital</label>
                                <input type="file" name="signature" class="form-control form-control-sm" accept="image/png">
                                <div class="mt-1 form-text" style="font-size: 0.7rem;">Wajib format PNG (Tanpa Background). Maks 2MB.</div>
                            </div>
                        </div>
                    </div>

                    <div class="p-3 mb-4 bg-white border shadow-sm border-info-subtle rounded-3">
                        <label class="mb-1 form-label fw-bold small text-info-emphasis">
                            <i class="bi bi-box-seam text-info me-1"></i> Isolasi Akses Gudang <span class="fw-normal text-muted">(Opsional)</span>
                        </label>
                        <select name="warehouse_ids[]" class="form-select select2-multiple" multiple="multiple">
                            @foreach($warehouses as $wh)
                                <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                            @endforeach
                        </select>
                        <div class="mt-2 form-text" style="font-size: 0.75rem;">
                            Bisa pilih > 1 gudang. Biarkan kosong jika user ini adalah <strong>Super Admin/Manager/Finance</strong>.
                        </div>
                    </div>

                    <div class="p-3 mb-4 bg-white border rounded shadow-sm">
                        <label class="mb-1 form-label fw-bold small text-dark">
                            <i class="bi bi-shield-lock-fill text-danger me-1"></i> Otoritas Awal (Role)
                        </label>
                        <div class="mt-2 row g-2">
                            @foreach($roles as $role)
                            <div class="col-md-4 col-sm-6">
                                <div class="form-check">
                                    <input class="cursor-pointer form-check-input" type="checkbox" name="roles[]" value="{{ $role->name }}" id="role_new_{{ $role->id }}">
                                    <label class="mt-1 form-check-label small fw-bold text-secondary" for="role_new_{{ $role->id }}">
                                        {{ $role->name }}
                                    </label>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- PREFERENSI NOTIFIKASI EMAIL AWAL --}}
                    <div class="p-3 bg-white border rounded shadow-sm border-primary-subtle">
                        <div class="mb-2 d-flex justify-content-between align-items-center">
                            <label class="mb-0 form-label fw-bold small text-dark">
                                <i class="bi bi-bell-fill text-primary me-1"></i> Preferensi Notifikasi Email
                            </label>
                            <div class="mb-0 form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="email_notif_enabled" value="1" id="notif_en_new" checked>
                                <label class="form-check-label small fw-bold text-primary" for="notif_en_new">Aktif</label>
                            </div>
                        </div>

                        <div class="mb-3 row g-2">
                            <div class="col-md-6">
                                <div class="p-2 border rounded-3 bg-light">
                                    <div class="mb-0 form-check">
                                        <input class="form-check-input" type="checkbox" name="notify_as_approver" value="1" id="prefApprover_new" checked>
                                        <label class="form-check-label fw-bold text-dark small" for="prefApprover_new">
                                            Sebagai Approver
                                        </label>
                                        <div class="text-muted" style="font-size: 0.7rem;">Email saat ada dokumen menunggu persetujuan.</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="p-2 border rounded-3 bg-light">
                                    <div class="mb-0 form-check">
                                        <input class="form-check-input" type="checkbox" name="notify_as_requester" value="1" id="prefRequester_new" checked>
                                        <label class="form-check-label fw-bold text-dark small" for="prefRequester_new">
                                            Sebagai Pembuat Pengajuan
                                        </label>
                                        <div class="text-muted" style="font-size: 0.7rem;">Email saat status dokumen berubah (Approved/Rejected).</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-2 d-flex justify-content-between align-items-center">
                            <span class="small fw-bold text-muted text-uppercase" style="font-size: 0.7rem;">Jenis Dokumen:</span>
                            <button type="button" class="p-0 btn btn-link btn-sm text-decoration-none small fw-semibold btn-toggle-modules" data-target="#modalAdd" style="font-size: 0.75rem;">
                                Pilih / Hapus Semua
                            </button>
                        </div>

                        <div class="row g-2">
                            @foreach($allDocTypes as $docType)
                                <div class="col-md-4 col-sm-6">
                                    <div class="px-2 py-1 border rounded-3 bg-light">
                                        <div class="mb-0 form-check">
                                            <input class="form-check-input module-checkbox" type="checkbox" name="notif_modules[]" value="{{ $docType->model_class }}" id="mod_new_{{ $docType->id }}" checked>
                                            <label class="form-check-label small fw-semibold text-dark" for="mod_new_{{ $docType->id }}" style="font-size: 0.75rem;">
                                                {{ $docType->name }}
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                </div>
                <div class="p-3 bg-white modal-footer border-top">
                    <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-4 text-white shadow-sm btn btn-dark rounded-pill fw-bold">Simpan Karyawan</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL KONFIRMASI HAPUS PENGGUNA MODERN --}}
<div class="modal fade" id="deleteUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                    <i class="bi bi-person-x-fill fs-4"></i>
                </div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Akun Pengguna?</h6>
                <p class="mb-2 text-muted small">Akun berikut akan dihapus permanen dari sistem:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-bold text-danger small" id="deleteUserName">
                    -
                </div>

                <form id="formDeleteUser" method="POST" class="gap-2 d-flex justify-content-center">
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

@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
    $(document).ready(function() {
        $('.modal').on('shown.bs.modal', function () {
            $(this).find('.select2-multiple').select2({
                theme: 'bootstrap-5',
                placeholder: "-- Cari & Pilih Gudang --",
                width: '100%',
                dropdownParent: $(this)
            });
        });
    });


    // Live Preview Gambar Avatar & Tanda Tangan di Modal Edit User
    document.querySelectorAll('.input-preview-img').forEach(input => {
        input.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) return;

            const previewEl = document.querySelector(this.getAttribute('data-preview'));
            const placeholderEl = document.querySelector(this.getAttribute('data-placeholder'));

            if (previewEl) {
                previewEl.src = URL.createObjectURL(file);
                previewEl.classList.remove('d-none');
            }
            if (placeholderEl) {
                placeholderEl.classList.add('d-none');
            }
        });
    });

    // Live Search Instan pada tabel halaman aktif
    document.getElementById('liveSearchUser')?.addEventListener('input', function () {
        const keyword = this.value.toLowerCase().trim();
        let visibleCount = 0;

        document.querySelectorAll('#userTable tbody .user-row').forEach(row => {
            const match = row.textContent.toLowerCase().includes(keyword);
            row.style.display = match ? '' : 'none';
            if (match) visibleCount++;
        });

        const badge = document.getElementById('userCountBadge');
        if (badge) badge.textContent = `Menampilkan ${visibleCount} Pengguna`;
    });

    // Modal Konfirmasi Hapus Pengguna
    document.querySelectorAll('.btn-delete-user').forEach(button => {
        button.addEventListener('click', function () {
            document.getElementById('formDeleteUser').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deleteUserName').textContent = this.getAttribute('data-username');
            new bootstrap.Modal(document.getElementById('deleteUserModal')).show();
        });
    });

    // Toggle Pilih / Hapus Semua Jenis Dokumen per Modal
    document.querySelectorAll('.btn-toggle-modules').forEach(btn => {
        btn.addEventListener('click', function () {
            const modal = document.querySelector(this.getAttribute('data-target'));
            if (!modal) return;
            const checkboxes = modal.querySelectorAll('.module-checkbox');
            const allChecked = Array.from(checkboxes).every(cb => cb.checked);
            checkboxes.forEach(cb => cb.checked = !allChecked);
        });
    });
</script>
@endpush