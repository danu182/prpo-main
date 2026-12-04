@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid">

    <div class="flex-wrap gap-3 mb-4 d-flex justify-content-between align-items-center">
        <div>
            <h4 class="mb-1 fw-bold text-dark"><i class="bi bi-diagram-3-fill me-2 text-primary"></i>Pengaturan Matriks Persetujuan</h4>
            <p class="mb-0 text-muted">Atur jumlah lapis persetujuan untuk setiap jenis dokumen.</p>
        </div>
        <div>
            <a href="{{ route('workflows.create') }}" class="px-4 shadow-sm btn btn-primary rounded-pill fw-bold">
                <i class="bi bi-plus-circle me-1"></i> Buat Matriks Baru
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="border-0 shadow-sm alert alert-success rounded-4"><i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}</div>
    @endif

    {{-- BAR PENCARIAN & FILTER --}}
    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ route('workflows.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Matriks / Penyetuju</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchInput" class="form-control border-start-0 bg-light"
                               placeholder="Nama aturan, nama user, atau jabatan..." value="{{ request('search') }}">
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="mb-1 form-label small fw-bold text-muted">Jenis Dokumen</label>
                    <select name="document_type" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Jenis Dokumen</option>
                        @foreach($supportedModels as $namespace => $label)
                            <option value="{{ $namespace }}" {{ request('document_type') == $namespace ? 'selected' : '' }}>
                                {{ $label }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="mb-1 form-label small fw-bold text-muted">Berlaku Untuk</label>
                    <select name="department_id" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua Departemen</option>
                        <option value="general" {{ request('department_id') === 'general' ? 'selected' : '' }}>Umum / Default</option>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->id }}" {{ request('department_id') == $dept->id ? 'selected' : '' }}>
                                {{ $dept->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-1">
                    <label class="mb-1 form-label small fw-bold text-muted">Status</label>
                    <select name="status" class="form-select bg-light" onchange="this.form.submit()">
                        <option value="">Semua</option>
                        <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Aktif</option>
                        <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Non-Aktif</option>
                    </select>
                </div>

                <div class="gap-2 col-md-2 d-flex">
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill w-100">
                        <i class="bi bi-funnel-fill me-1"></i> Filter
                    </button>
                    @if(request()->hasAny(['search', 'document_type', 'department_id', 'status']))
                        <a href="{{ route('workflows.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- TABEL MATRIKS --}}
    <div class="overflow-hidden border-0 shadow-sm card rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Matriks Persetujuan</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="workflowCountBadge">
                Menampilkan {{ $workflows->count() }} Matriks
            </span>
        </div>

        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="workflowTable">
                <thead class="bg-light text-muted small text-uppercase">
                    <tr>
                        <th class="py-3 ps-4" width="35%">Jenis Dokumen</th>
                        <th class="py-3" width="38%">Formasi Persetujuan</th>
                        <th class="py-3" width="12%">Status</th>
                        <th class="py-3 text-center pe-4" width="15%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($workflows as $wf)
                    <tr class="workflow-row">
                        <td class="py-3 ps-4">
                            <span class="fw-bold text-dark">{{ $wf->name }}</span><br>
                            <span class="small text-muted">{{ $supportedModels[$wf->document_type] ?? $wf->document_type }}</span>
                            <div class="mt-2">
                                @if($wf->department_id)
                                    <span class="badge bg-info text-dark"><i class="bi bi-tag-fill me-1"></i>Spesifik: {{ $wf->department->name }}</span>
                                @else
                                    <span class="badge bg-secondary"><i class="bi bi-globe me-1"></i>Berlaku Umum / Default</span>
                                @endif
                            </div>
                        </td>
                        <td class="py-3">
                            <div class="mb-2"><span class="badge bg-primary rounded-pill">{{ $wf->steps_count }} Lapis Persetujuan</span></div>

                            @if($wf->steps && $wf->steps->isNotEmpty())
                                <div class="gap-1 mt-2 d-flex flex-column">
                                    @foreach($wf->steps->sortBy('step_order') as $step)
                                        <div class="flex-wrap gap-1 small d-flex align-items-center">
                                            <span class="text-center border badge bg-light text-dark border-secondary rounded-circle me-1" style="display:inline-block; width: 22px; height: 22px; padding-top: 4px;">{{ $step->step_order }}</span>

                                            @if($step->user_id && $step->user)
                                                <span class="text-primary fw-bold" title="User Spesifik">
                                                    <i class="bi bi-person-check-fill me-1"></i> {{ $step->user->name }}
                                                </span>
                                            @else
                                                <span class="text-muted fw-semibold" title="Berdasarkan Jabatan">
                                                    <i class="bi bi-diagram-2-fill me-1"></i> {{ strtoupper($step->role->name ?? 'Role') }}
                                                </span>
                                            @endif

                                            @if($step->min_amount > 0)
                                                <span class="bg-opacity-25 border badge bg-warning text-dark border-warning ms-1" title="Minimal Nominal Persetujuan">
                                                    &ge; Rp {{ number_format($step->min_amount, 0, ',', '.') }}
                                                </span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </td>
                        <td class="py-3">
                            @if($wf->is_active)
                                <span class="badge bg-success">Aktif</span>
                            @else
                                <span class="badge bg-secondary">Non-Aktif</span>
                            @endif
                        </td>
                        <td class="py-3 text-center pe-4">
                            <a href="{{ route('workflows.edit', $wf->id) }}" class="px-3 btn btn-sm btn-warning fw-bold text-dark rounded-pill">
                                <i class="bi bi-gear-fill me-1"></i> Atur Formasi
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="4" class="py-5 text-center text-muted">
                            <i class="mb-2 opacity-50 bi bi-search fs-2 d-block"></i>
                            Tidak ada matriks persetujuan yang cocok dengan filter Anda.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Instant Filter Saat Mengetik di Kolom Pencarian --}}
<script>
    document.getElementById('liveSearchInput')?.addEventListener('input', function () {
        const keyword = this.value.toLowerCase().trim();
        let visibleCount = 0;

        document.querySelectorAll('#workflowTable tbody .workflow-row').forEach(row => {
            const match = row.textContent.toLowerCase().includes(keyword);
            row.style.display = match ? '' : 'none';
            if (match) visibleCount++;
        });

        const badge = document.getElementById('workflowCountBadge');
        if (badge) badge.textContent = `Menampilkan ${visibleCount} Matriks`;
    });
</script>
@endsection
