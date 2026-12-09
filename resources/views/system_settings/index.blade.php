@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid text-dark">
    <div class="gap-3 mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
        <div>
            <h4 class="mb-0 fw-bold text-dark">
                <i class="bi bi-sliders me-2 text-primary"></i> Konfigurasi Sistem (System Settings)
            </h4>
            <div class="mt-1 text-muted small">Kelola parameter global aplikasi seperti direktori penyimpanan lampiran, aturan pembulatan, dan konfigurasi teknis lainnya.</div>
        </div>
        <button type="button" class="px-4 shadow-sm btn btn-primary fw-bold rounded-pill text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddSetting">
            <i class="bi bi-plus-circle me-1"></i> Tambah Parameter
        </button>
    </div>

    @if(session('success'))
        <div class="border-0 border-4 shadow-sm alert alert-success rounded-4 fw-bold border-start border-success alert-dismissible fade show">
            <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="border-0 border-4 shadow-sm alert alert-danger rounded-4 fw-bold border-start border-danger alert-dismissible fade show">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="border-0 shadow-sm alert alert-danger rounded-4 small alert-dismissible fade show">
            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="mb-4 border-0 shadow-sm card rounded-4">
        <div class="p-3 p-md-4 card-body">
            <form action="{{ route('system-settings.index') }}" method="GET" class="row g-2 align-items-end">
                <div class="col-md-9">
                    <label class="mb-1 form-label small fw-bold text-muted">Cari Key, Nilai, atau Deskripsi Parameter</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" id="liveSearchSetting" class="form-control border-start-0 bg-light" placeholder="Contoh: rounding_default_mode, path_payment_opex..." value="{{ request('search') }}">
                    </div>
                </div>
                <div class="gap-2 col-md-3 d-flex">
                    <button type="submit" class="btn btn-primary fw-bold rounded-pill w-100"><i class="bi bi-funnel-fill me-1"></i> Cari</button>
                    @if(request('search'))
                        <a href="{{ route('system-settings.index') }}" class="border btn btn-light rounded-pill fw-bold" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="overflow-hidden border-0 border-4 shadow-sm card border-top border-primary rounded-4">
        <div class="px-4 py-3 bg-white card-header border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark">Daftar Parameter Konfigurasi</span>
            <span class="px-3 py-1 border badge bg-light text-secondary rounded-pill" id="settingCountBadge">Menampilkan {{ $settings->count() }} dari {{ $settings->total() }} Parameter</span>
        </div>
        <div class="p-0 card-body table-responsive">
            <table class="table mb-0 align-middle table-hover" id="settingTable">
                <thead class="bg-light text-muted small text-uppercase fw-bold border-bottom">
                    <tr>
                        <th class="py-3 ps-4" width="28%">Setting Key</th>
                        <th class="py-3" width="32%">Nilai (Setting Value)</th>
                        <th class="py-3" width="25%">Keterangan</th>
                        <th class="py-3 pe-4 text-end" width="15%">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($settings as $st)
                    @php
                        $modeBadgeText = null;
                        if ($st->setting_key === 'rounding_default_mode') {
                            $modeBadgeText = match(strtolower(trim($st->setting_value))) {
                                'nearest' => 'Terdekat (< 0,50 turun | >= 0,50 naik)',
                                'up'      => 'Selalu Ke Atas',
                                'down'    => 'Selalu Ke Bawah',
                                'none'    => 'Tanpa Pembulatan (Murni)',
                                default   => 'Mode Tidak Dikenal (Fallback: none)',
                            };
                        }
                    @endphp
                    <tr class="setting-row">
                        <td class="py-3 ps-4">
                            <span class="px-3 py-1 border badge bg-primary-subtle text-primary border-primary-subtle rounded-pill fw-bold font-monospace">
                                {{ $st->setting_key }}
                            </span>
                        </td>
                        <td class="py-3">
                            <code class="px-2 py-1 border rounded bg-light text-dark d-inline-block text-break fw-bold">{{ $st->setting_value }}</code>
                            @if($modeBadgeText)
                                <div class="mt-1 small text-primary fw-semibold">
                                    <i class="bi bi-info-circle me-1"></i>{{ $modeBadgeText }}
                                </div>
                            @endif
                        </td>
                        <td class="py-3 text-muted small">{{ $st->description ?: '-' }}</td>
                        <td class="py-3 pe-4 text-end text-nowrap">
                            <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-primary rounded-pill fw-bold me-1" data-bs-toggle="modal" data-bs-target="#modalEditSetting{{ $st->id }}">
                                <i class="bi bi-pencil-fill me-1"></i> Edit
                            </button>
                            <button type="button" class="px-3 shadow-sm btn btn-sm btn-outline-danger rounded-pill fw-bold btn-delete-setting"
                                data-url="{{ route('system-settings.destroy', $st->id) }}"
                                data-name="{{ $st->setting_key }}">
                                <i class="bi bi-trash-fill"></i>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="py-5 text-center text-muted">Belum ada parameter konfigurasi sistem.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($settings->hasPages())
            <div class="px-4 pt-3 pb-2 bg-white border-top">{{ $settings->links() }}</div>
        @endif
    </div>
</div>

{{-- MODAL EDIT PER ITEM --}}
@foreach($settings as $st)
@php
    $isRoundingMode = ($st->setting_key === 'rounding_default_mode');
    $isRoundingStep = in_array($st->setting_key, ['rounding_up_step', 'rounding_down_step']);
    $currentValNorm = strtolower(trim((string) $st->setting_value));
    $defaultDesc    = match($st->setting_key) {
        'rounding_default_mode' => 'Mode pembulatan default sistem (none, nearest, up, down)',
        'rounding_up_step'      => 'Kelipatan pembulatan ke atas / terdekat (contoh: 1, 100, 1000)',
        'rounding_down_step'    => 'Kelipatan pembulatan ke bawah (contoh: 1, 100, 1000)',
        default                 => '',
    };
@endphp
<div class="modal fade" id="modalEditSetting{{ $st->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('system-settings.update', $st->id) }}" method="POST">
                @csrf @method('PUT')
                <div class="py-3 text-white border-0 modal-header bg-primary">
                    <h5 class="modal-title fw-bold"><i class="bi bi-pencil-square me-2"></i>Edit Konfigurasi Sistem</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Setting Key <span class="text-danger">*</span></label>
                        <input type="text" name="setting_key" class="shadow-sm form-control font-monospace fw-bold" value="{{ $st->setting_key }}" required>
                        <div class="form-text text-warning-emphasis small"><i class="bi bi-info-circle me-1"></i>Hindari mengubah nama key bawaan agar tidak memutus referensi modul.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Setting Value <span class="text-danger">*</span></label>

                        @if($isRoundingMode)
                            <select name="setting_value" class="shadow-sm form-select fw-semibold" required>
                                <option value="none" {{ $currentValNorm === 'none' ? 'selected' : '' }}>
                                    none — Tanpa Pembulatan (Nilai Murni)
                                </option>
                                <option value="nearest" {{ $currentValNorm === 'nearest' ? 'selected' : '' }}>
                                    nearest — Pembulatan Terdekat (&lt; 0,50 turun | &ge; 0,50 naik)
                                </option>
                                <option value="up" {{ $currentValNorm === 'up' ? 'selected' : '' }}>
                                    up — Pembulatan Ke Atas (Selalu dibulatkan naik)
                                </option>
                                <option value="down" {{ $currentValNorm === 'down' ? 'selected' : '' }}>
                                    down — Pembulatan Ke Bawah (Selalu dibulatkan turun)
                                </option>
                            </select>

                            <div class="p-2 mt-2 bg-white border rounded-3 text-muted" style="font-size: 0.75rem;">
                                <strong>Panduan Pilihan Mode Pembulatan:</strong>
                                <ul class="mt-1 mb-0 ps-3">
                                    <li><code>none</code> : Tanpa pembulatan (angka sesuai hasil kalkulasi persis).</li>
                                    <li><code>nearest</code> : Standar akuntansi (&lt; 0,50 turun ke 0, &ge; 0,50 naik ke 1).</li>
                                    <li><code>up</code> : Selalu dibulatkan naik sesuai kelipatan <code>rounding_up_step</code>.</li>
                                    <li><code>down</code> : Selalu dibulatkan turun sesuai kelipatan <code>rounding_down_step</code>.</li>
                                </ul>
                            </div>
                        @elseif($isRoundingStep)
                            <input type="number"
                                   step="any"
                                   min="0.01"
                                   name="setting_value"
                                   id="editStepInput{{ $st->id }}"
                                   class="shadow-sm form-control font-monospace fw-bold"
                                   value="{{ $st->setting_value }}"
                                   required>

                            <div class="flex-wrap gap-1 mt-2 d-flex align-items-center">
                                <span class="text-muted me-1" style="font-size: 0.72rem;">Pilihan cepat:</span>
                                @foreach(['1' => '1 (Satuan)', '10' => '10', '100' => '100 (Ratusan)', '500' => '500', '1000' => '1000 (Ribuan)'] as $presetVal => $presetLabel)
                                    <button type="button"
                                            class="px-2 py-0 bg-white border btn btn-light btn-sm rounded-pill"
                                            style="font-size: 0.72rem;"
                                            onclick="document.getElementById('editStepInput{{ $st->id }}').value = '{{ $presetVal }}'">
                                        {{ $presetLabel }}
                                    </button>
                                @endforeach
                            </div>

                            <div class="p-2 mt-2 bg-white border rounded-3 text-muted" style="font-size: 0.75rem;">
                                <i class="bi bi-lightbulb text-warning me-1"></i>
                                Isi angka positif kelipatan pembulatan. Gunakan <code>1</code> untuk pembulatan satuan rupiah (menghilangkan koma), <code>100</code> untuk kelipatan ratusan, atau <code>1000</code> untuk kelipatan ribuan.
                            </div>
                        @else
                            <input type="text" name="setting_value" class="shadow-sm form-control font-monospace" value="{{ $st->setting_value }}" required>
                        @endif
                    </div>

                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted">Deskripsi / Keterangan</label>
                        <input type="text"
                               name="description"
                               class="shadow-sm form-control"
                               value="{{ $st->description ?: $defaultDesc }}"
                               placeholder="Penjelasan fungsi parameter ini...">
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
@endforeach

{{-- MODAL TAMBAH PARAMETER BARU --}}
<div class="modal fade" id="modalAddSetting" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <form action="{{ route('system-settings.store') }}" method="POST">
                @csrf
                <div class="py-3 text-white border-0 modal-header bg-dark">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2"></i>Tambah Parameter Konfigurasi</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="p-4 modal-body bg-light text-start">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Setting Key <span class="text-danger">*</span></label>
                        <input type="text" name="setting_key" id="add_setting_key" class="shadow-sm form-control font-monospace fw-bold" placeholder="Contoh: path_payment_opex" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted">Setting Value <span class="text-danger">*</span></label>
                        <input type="text" name="setting_value" id="add_setting_value_text" class="shadow-sm form-control font-monospace" placeholder="Contoh: attachments/opex_payments" required>

                        <select id="add_setting_value_rounding_mode" class="shadow-sm form-select fw-semibold d-none">
                            <option value="none">none — Tanpa Pembulatan (Nilai Murni)</option>
                            <option value="nearest" selected>nearest — Pembulatan Terdekat (&lt; 0,50 turun | &ge; 0,50 naik)</option>
                            <option value="up">up — Pembulatan Ke Atas (Selalu dibulatkan naik)</option>
                            <option value="down">down — Pembulatan Ke Bawah (Selalu dibulatkan turun)</option>
                        </select>

                        <div id="add_setting_guide" class="p-2 mt-2 bg-white border rounded-3 text-muted d-none" style="font-size: 0.75rem;"></div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold small text-muted">Deskripsi / Keterangan</label>
                        <input type="text" name="description" id="add_setting_description" class="shadow-sm form-control" placeholder="Contoh: Folder penyimpanan bukti pembayaran OPEX">
                    </div>
                </div>
                <div class="p-3 bg-white modal-footer border-top">
                    <button type="button" class="px-4 border btn btn-light rounded-pill fw-bold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-4 text-white shadow-sm btn btn-dark rounded-pill fw-bold">Simpan Parameter</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- MODAL HAPUS PARAMETER --}}
<div class="modal fade" id="deleteSettingModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="overflow-hidden border-0 shadow-lg modal-content rounded-4">
            <div class="p-4 text-center modal-body">
                <div class="mb-3 bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 56px; height: 56px;"><i class="bi bi-trash3-fill fs-4"></i></div>
                <h6 class="mb-1 fw-bold text-dark">Hapus Parameter?</h6>
                <p class="mb-2 text-muted small">Parameter konfigurasi berikut akan dihapus:</p>
                <div class="px-2 py-1 mb-3 border bg-light rounded-3 text-truncate fw-bold text-danger small font-monospace" id="deleteSettingName">-</div>
                <form id="formDeleteSetting" method="POST" class="gap-2 d-flex justify-content-center">
                    @csrf @method('DELETE')
                    <button type="button" class="px-3 border btn btn-light rounded-pill fw-semibold w-50" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="px-3 btn btn-danger rounded-pill fw-semibold w-50">Ya, Hapus</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // Pencarian langsung di tabel
    document.getElementById('liveSearchSetting')?.addEventListener('input', function () {
        const kw = this.value.toLowerCase().trim();
        let count = 0;
        document.querySelectorAll('#settingTable tbody .setting-row').forEach(r => {
            const m = r.textContent.toLowerCase().includes(kw);
            r.style.display = m ? '' : 'none';
            if (m) count++;
        });
        const b = document.getElementById('settingCountBadge');
        if (b) b.textContent = `Menampilkan ${count} Parameter`;
    });

    // Modal Konfirmasi Hapus
    document.querySelectorAll('.btn-delete-setting').forEach(btn => {
        btn.addEventListener('click', function () {
            document.getElementById('formDeleteSetting').setAttribute('action', this.getAttribute('data-url'));
            document.getElementById('deleteSettingName').textContent = this.getAttribute('data-name');
            new bootstrap.Modal(document.getElementById('deleteSettingModal')).show();
        });
    });

    // Bantuan otomatis pada Modal Tambah Parameter jika admin mengetik key rounding_*
    (function () {
        const addKeyInput   = document.getElementById('add_setting_key');
        const addTextInput  = document.getElementById('add_setting_value_text');
        const addModeSelect = document.getElementById('add_setting_value_rounding_mode');
        const addGuideBox   = document.getElementById('add_setting_guide');
        const addDescInput  = document.getElementById('add_setting_description');

        if (!addKeyInput) return;

        addKeyInput.addEventListener('input', function () {
            const key = this.value.trim().toLowerCase();

            addTextInput.classList.remove('d-none');
            addModeSelect.classList.add('d-none');
            addGuideBox.classList.add('d-none');

            if (key === 'rounding_default_mode') {
                addTextInput.classList.add('d-none');
                addModeSelect.classList.remove('d-none');
                addTextInput.value = addModeSelect.value;
                addGuideBox.innerHTML = 'Pilih mode pembulatan default: <code>none</code>, <code>nearest</code>, <code>up</code>, atau <code>down</code>.';
                addGuideBox.classList.remove('d-none');
                if (!addDescInput.value.trim()) {
                    addDescInput.value = 'Mode pembulatan default sistem (none, nearest, up, down)';
                }
            } else if (key === 'rounding_up_step' || key === 'rounding_down_step') {
                addGuideBox.innerHTML = 'Isi kelipatan pembulatan dengan angka positif, misalnya <code>1</code> (satuan), <code>100</code> (ratusan), atau <code>1000</code> (ribuan).';
                addGuideBox.classList.remove('d-none');
            }
        });

        addModeSelect?.addEventListener('change', function () {
            addTextInput.value = this.value;
        });
    })();
</script>
@endsection
