@props([
    'module',
    'slug',
    'label' => 'Cetak BPR',
])

<div class="shadow-sm btn-group">
    <button class="btn btn-dark fw-bold rounded-start-pill" type="button" style="pointer-events: none;">
        <i class="bi bi-printer me-1"></i> {{ $label }}
    </button>
    <button type="button" class="px-3 btn btn-dark dropdown-toggle dropdown-toggle-split rounded-end-pill" data-bs-toggle="dropdown" aria-expanded="false">
        <span class="visually-hidden">Toggle Dropdown</span>
    </button>

    <ul class="mt-2 border-0 shadow-lg dropdown-menu dropdown-menu-end" style="width: 430px; max-height: 80vh; overflow-y: auto;">
        {{-- OPSI 1: DIGITAL --}}
        <li><h6 class="py-2 dropdown-header text-primary fw-bold fs-6 bg-primary-subtle"><i class="bi bi-laptop me-1"></i> VERSI DIGITAL (TTD/Stempel Otomatis)</h6></li>
        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'digital', 'format' => 'standar']) }}" target="_blank"><i class="bi bi-grid-1x2 text-primary me-2"></i> Cetak BPR Standar (Global)</a></li>
        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'digital', 'format' => 'standar', 'attachments' => 1]) }}" target="_blank"><i class="bi bi-grid-1x2-fill text-primary me-2"></i> Cetak BPR Standar + Lampiran</a></li>
        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'digital', 'format' => 'detail']) }}" target="_blank"><i class="bi bi-list-columns-reverse text-warning-emphasis me-2"></i> Cetak BPR Detail (Pajak, Diskon &amp; Biaya)</a></li>
        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'digital', 'format' => 'detail', 'attachments' => 1]) }}" target="_blank"><i class="bi bi-collection text-warning-emphasis me-2"></i> Cetak BPR Detail + Lampiran</a></li>

        <li><hr class="my-2 border-3 opacity-10 dropdown-divider border-dark"></li>

        {{-- OPSI 2: MANUAL --}}
        <li><h6 class="py-2 mt-2 dropdown-header text-danger fw-bold fs-6 bg-danger-subtle"><i class="bi bi-pen me-1"></i> VERSI MANUAL (TTD Basah Penuh)</h6></li>
        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'manual', 'format' => 'standar']) }}" target="_blank"><i class="bi bi-grid-1x2 text-danger me-2"></i> Cetak BPR Standar (Global)</a></li>
        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'manual', 'format' => 'standar', 'attachments' => 1]) }}" target="_blank"><i class="bi bi-grid-1x2-fill text-danger me-2"></i> Cetak BPR Standar + Lampiran</a></li>
        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'manual', 'format' => 'detail']) }}" target="_blank"><i class="bi bi-list-columns-reverse text-danger me-2"></i> Cetak BPR Detail (Pajak, Diskon &amp; Biaya)</a></li>
        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'manual', 'format' => 'detail', 'attachments' => 1]) }}" target="_blank"><i class="bi bi-collection text-danger me-2"></i> Cetak BPR Detail + Lampiran</a></li>

        <li><hr class="my-2 border-3 opacity-10 dropdown-divider border-dark"></li>

        {{-- OPSI 3: HYBRID --}}
        <li><h6 class="py-2 mt-2 dropdown-header text-success fw-bold fs-6 bg-success-subtle"><i class="bi bi-magic me-1"></i> VERSI HYBRID (Gambar Jika Ada)</h6></li>
        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'hybrid', 'format' => 'standar']) }}" target="_blank"><i class="bi bi-grid-1x2 text-success me-2"></i> Cetak BPR Standar (Global)</a></li>
        <li><a class="py-2 dropdown-item fw-medium" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'hybrid', 'format' => 'standar', 'attachments' => 1]) }}" target="_blank"><i class="bi bi-grid-1x2-fill text-success me-2"></i> Cetak BPR Standar + Lampiran</a></li>
        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'hybrid', 'format' => 'detail']) }}" target="_blank"><i class="bi bi-list-columns-reverse text-success me-2"></i> Cetak BPR Detail (Pajak, Diskon &amp; Biaya)</a></li>
        <li><a class="py-2 dropdown-item fw-medium text-wrap lh-sm" href="{{ route('prints.bpr', ['module' => $module, 'slug' => $slug, 'type' => 'hybrid', 'format' => 'detail', 'attachments' => 1]) }}" target="_blank"><i class="bi bi-collection text-success me-2"></i> Cetak BPR Detail + Lampiran</a></li>
    </ul>
</div>