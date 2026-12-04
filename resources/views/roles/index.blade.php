@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid text-dark">

    {{-- Header --}}
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-shield-lock me-2 text-danger"></i> Manajemen Hak Akses (Role)
            </h4>
            <div class="mt-1 text-muted small">Buat grup jabatan dan atur menu apa saja yang boleh mereka akses.</div>
        </div>

        <button type="button" class="px-4 shadow-sm btn btn-dark fw-bold rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddRole">
            <i class="bi bi-plus-circle me-1"></i> Buat Role Baru
        </button>
    </div>

    {{-- BAR PENCARIAN & FILTER --}}
    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ route('roles.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Role atau Izin Menu</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchRole" class="form-control border-start-0 bg-light"
                               placeholder="Nama jabatan (mis: Finance) atau izin..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted">Filter Berdasarkan Izin Spesifik</label>
                    <select name="permission" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Izin (Permissions)</option>
                        @foreach($permissions as $perm)
                            <option value="{{ $perm->name }}" {{ request('permission') === $perm->name ? 'selected' : '' }}>
                                {{ str_replace('_', ' ', strtoupper($perm->name)) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="mb-1 form-label small fw-bold text-muted">Status Otoritas</label>
                    <select name="status" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        <option value="assigned" {{ request('status') === 'assigned' ? 'selected' : '' }}>Sudah Ada Izin</option>
                        <option value="empty" {{ request('status') === 'empty' ? 'selected' : '' }}>Belum Ada Izin</option>
                    </select>
                </div>

                <div class="gap-2 col-md-2 d-flex">
                    <button type="submit" class="btn btn-danger fw-bold rounded-pill w-100">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                    @if(request()->hasAny(['search', 'permission', 'status']))
                        <a href="{{ route('roles.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL ROLE --}}
    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-danger rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Grup Jabatan</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="roleCountBadge">
                Menampilkan {{ $roles->count() }} dari {{ $roles->total() }} Role
            </span>
        </div>

        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="roleTable">
                <thead class="bg-light fw-bold text-muted border-bottom small text-uppercase">
                    <tr>
                        <th class="py-3 ps-4" width="20%">Nama Role / Jabatan</th>
                        <th class="py-3" width="60%">Daftar Izin Menu (Permissions)</th>
                        <th class="py-3 pe-4 text-end" width="20%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($roles as $role)
                    <tr class="role-row">
                        <td class="py-3 ps-4 fw-bold text-dark fs-6">
                            @if($role->name === 'Super Admin')
                                <span class="text-danger"><i class="bi bi-star-fill me-1"></i> {{ $role->name }}</span>
                            @else
                                <div><i class="bi bi-shield-check text-secondary me-1"></i> {{ $role->name }}</div>
                                <span class="mt-1 border badge bg-light text-muted fw-normal" style="font-size: 0.7rem;">
                                    {{ $role->permissions->count() }} Izin Aktif
                                </span>
                            @endif
                        </td>
                        <td class="py-3">
                            <div class="flex-wrap gap-1 d-flex">
                                @if($role->name === 'Super Admin')
                                    <span class="px-3 border badge bg-danger-subtle text-danger border-danger-subtle rounded-pill">Bypass Semua Akses (Full Power)</span>
                                @else
                                    @forelse($role->permissions as $perm)
                                        <span class="px-2 border rounded shadow-sm badge {{ request('permission') === $perm->name ? 'bg-danger text-white border-danger' : 'bg-light text-dark border-secondary-subtle' }}">
                                            {{ str_replace('_', ' ', strtoupper($perm->name)) }}
                                        </span>
                                    @empty
                                        <span class="text-muted small fst-italic">Belum diberikan izin apapun.</span>
                                    @endforelse
                                @endif
                            </div>
                        </td>
                        <td class="py-3 pe-4 text-end text-nowrap">
                            @if($role->name !== 'Super Admin')
                                <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold me-1" data-bs-toggle="modal" data-bs-target="#modalEditRole{{ $role->id }}">
                                    <i class="bi bi-gear-fill me-1"></i> Atur Izin
                                </button>
                                <button type="button"
                                    class="px-3 shadow-sm btn btn-sm btn-outline-secondary rounded-pill fw-bold btn-delete-role"
                                    data-url="{{ route('roles.destroy', $role->id) }}"
                                    data-rolename="{{ $role->name }}"
                                    title="Hapus Role">
                                    <i class="bi bi-trash"></i>
                                </button>
                            @else
                                <span class="px-3 py-2 badge bg-secondary rounded-pill"><i class="bi bi-lock-fill"></i> Terkunci</span>
                            @endif
                        </td>
                    </tr>

                    {{-- MODAL EDIT ROLE --}}
                    @if($role->name !== 'Super Admin')
                    <div class="modal fade" id="modalEditRole{{ $role->id }}" tabindex="-1">
                        <div class="modal-dialog modal-dialog-centered modal-lg">
                            <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
                                <form action="{{ route('roles.update', $role->id) }}" method="POST">
                                    @csrf
                                    @method('PUT')
                                    <div class="py-3 text-white border-0 modal-header bg-danger">
                                        <h5 class="modal-title fw-bold"><i class="bi bi-shield-lock me-2"></i>Edit Role: {{ $role->name }}</h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="p-4 modal-body bg-light text-start">
                                        <div class="mb-3">
                                            <label class="form-label fw-bold small text-muted">Nama Jabatan / Role</label>
                                            <input type="text" name="name" class="shadow-sm form-control fw-bold" value="{{ $role->name }}" required>
                                        </div>

                                        <div class="mt-3 mb-2 d-flex justify-content-between align-items-center">
                                            <label class="mb-0 form-label fw-bold small text-dark">
                                                <i class="bi bi-ui-checks-grid text-danger me-1"></i> Centang Izin Menu (Permissions)
                                            </label>
                                            <div class="gap-2 d-flex">
                                                <button type="button" class="py-0 btn btn-sm btn-outline-primary rounded-pill toggle-all-perms" data-target="#permGridEdit{{ $role->id }}" data-state="true">Pilih Semua</button>
                                                <button type="button" class="py-0 btn btn-sm btn-outline-secondary rounded-pill toggle-all-perms" data-target="#permGridEdit{{ $role->id }}" data-state="false">Kosongkan</button>
                                            </div>
                                        </div>

                                        <div class="p-3 bg-white border rounded shadow-sm" id="permGridEdit{{ $role->id }}">
                                            <div class="row g-3">
                                                @foreach($permissions as $perm)
                                                <div class="col-md-4 col-sm-6">
                                                    <div class="form-check form-switch">
                                                        <input class="cursor-pointer form-check-input" type="checkbox" name="permissions[]" value="{{ $perm->name }}" id="perm_{{ $role->id }}_{{ $perm->id }}" {{ $role->hasPermissionTo($perm->name) ? 'checked' : '' }}>
                                                        <label class="form-check-label small fw-semibold" style="cursor:pointer;" for="perm_{{ $role->id }}_{{ $perm->id }}">
                                                            {{ str_replace('_', ' ', strtoupper($perm->name)) }}
                                                        </label>
                                                    </div>
                                                </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                    <div class="p-3 bg-white modal-footer border-top">
                                        <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                                        <button type="submit" class="px-4 text-white shadow-sm btn btn-danger rounded-pill fw-bold">Update Role</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    @endif

                    @empty
                    <tr>
                        <td colspan="3" class="py-5 text-center text-muted">
                            <i class="mb-2 opacity-50 bi bi-search fs-2 d-block"></i>
                            Tidak ada data Role yang cocok dengan filter Anda.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if(isset($roles) && $roles->hasPages())
            <div class="px-4 pt-3 pb-2 bg-white border-top">{{ $roles->links() }}</div>
        @endif
    </div>
</div>

{{-- MODAL TAMBAH ROLE BARU --}}
<div class="modal fade" id="modalAddRole" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('roles.store') }}" method="POST">
                @csrf
                <div class="py-3 text-white border-0 modal-header bg-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2"></i>Buat Grup Role Baru</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Nama Jabatan / Grup <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="shadow-sm form-control" placeholder="Cth: Staff HRD, Auditor, Manager Gudang..." required>
                    </div>

                    <div class="mt-3 mb-2 d-flex justify-content-between align-items-center">
                        <label class="mb-0 form-label fw-bold small text-dark">
                            <i class="bi bi-ui-checks-grid text-danger me-1"></i> Otoritas Izin Awal (Bisa dikosongkan)
                        </label>
                        <div class="gap-2 d-flex">
                            <button type="button" class="py-0 btn btn-sm btn-outline-primary rounded-pill toggle-all-perms" data-target="#permGridNew" data-state="true">Pilih Semua</button>
                            <button type="button" class="py-0 btn btn-sm btn-outline-secondary rounded-pill toggle-all-perms" data-target="#permGridNew" data-state="false">Kosongkan</button>
                        </div>
                    </div>

                    <div class="p-3 bg-white border rounded shadow-sm" id="permGridNew">
                        <div class="row g-3">
                            @foreach($permissions as $perm)
                            <div class="col-md-4 col-sm-6">
                                <div class="form-check form-switch">
                                    <input class="cursor-pointer form-check-input" type="checkbox" name="permissions[]" value="{{ $perm->name }}" id="perm_new_{{ $perm->id }}">
                                    <label class="form-check-label small fw-semibold text-muted" style="cursor:pointer;" for="perm_new_{{ $perm->id }}">
                                        {{ str_replace('_', ' ', strtoupper($perm->name)) }}
                                    </label>
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="p-3 bg-white modal-footer border-top">
                    <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-4 text-white shadow-sm btn btn-dark rounded-pill fw-bold">Simpan Role Baru</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL KONFIRMASI HAPUS ROLE MODERN --}}
<div class="modal fade" id="deleteRoleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;">
                    <i class="bi bi-shield-x fs-4"></i>
                </div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Grup Role?</h6>
                <p class="mb-2 text-muted small">Pengguna yang memakai role ini akan kehilangan hak akses terkait:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-bold text-danger small" id="deleteRoleName">
                    -
                </div>

                <form id="formDeleteRole" method="POST" class="gap-2 d-flex justify-content-center">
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
    // 1. Live Search Instan saat mengetik di tabel halaman aktif
    document.getElementById('liveSearchRole')?.addEventListener('input', function () {
        const keyword = this.value.toLowerCase().trim();
        let visibleCount = 0;

        document.querySelectorAll('#roleTable tbody .role-row').forEach(row => {
            const match = row.textContent.toLowerCase().includes(keyword);
            row.style.display = match ? '' : 'none';
            if (match) visibleCount++;
        });

        const badge = document.getElementById('roleCountBadge');
        if (badge) badge.textContent = `Menampilkan ${visibleCount} Role`;
    });

    // 2. Modal Konfirmasi Hapus Role
    document.querySelectorAll('.btn-delete-role').forEach(button => {
        button.addEventListener('click', function () {
            document.getElementById('formDeleteRole').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deleteRoleName').textContent = this.getAttribute('data-rolename');
            new bootstrap.Modal(document.getElementById('deleteRoleModal')).show();
        });
    });

    // 3. Tombol Pilih Semua / Kosongkan Izin di Modal
    document.querySelectorAll('.toggle-all-perms').forEach(btn => {
        btn.addEventListener('click', function () {
            const target = document.querySelector(this.getAttribute('data-target'));
            const checked = this.getAttribute('data-state') === 'true';
            target?.querySelectorAll('input[type="checkbox"]').forEach(cb => cb.checked = checked);
        });
    });
</script>
@endsection
