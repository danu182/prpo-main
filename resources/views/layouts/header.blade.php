{{-- HEADER ATAS (TOPBAR) --}}
<header class="topbar">
    <div class="d-flex align-items-center">
        <button class="border-0 btn btn-light rounded-circle me-2 d-flex align-items-center justify-content-center text-secondary" id="sidebarToggle" style="width: 38px; height: 38px;" title="Sembunyikan/Tampilkan Menu">
            <i class="bi bi-list fs-4"></i>
        </button>
        <h5 class="mb-0 fw-bold text-dark fs-6 d-none d-sm-block">Procurement System</h5>
    </div>

    <div class="gap-2 d-flex align-items-center">

        {{-- TOMBOL CARI --}}
        <a href="#" class="border-0 btn btn-light rounded-circle d-flex align-items-center justify-content-center text-secondary" style="width: 38px; height: 38px;" title="Cari...">
            <i class="bi bi-search"></i>
        </a>

        {{-- PUSAT NOTIFIKASI TERPADU (6 MODUL MATRIKS PERSETUJUAN) --}}
        @php
            $countOpex   = 0;
            $countPR     = 0;
            $countPO     = 0;
            $countSO     = 0;
            $countImport = 0; // Import Fixed Asset + Import Master Item
            $totalNotif  = 0;

            $listOpex   = collect();
            $listPR     = collect();
            $listPO     = collect();
            $listSO     = collect();
            $listImport = collect();
            $allNotifItems = collect();

            if (auth()->check()) {
                $user       = auth()->user();
                $userId     = $user->id;
                $userDeptId = $user->department_id;
                $userRoles  = $user->roles->pluck('id')->toArray();

                // Filter Hirarki Murni (User Spesifik + Role & Departemen)
                $approvalFilter = function ($q) use ($userRoles, $userId, $userDeptId) {
                    $q->whereIn('status', ['PENDING', 'pending'])
                      ->where(function ($subQ) use ($userRoles, $userId, $userDeptId) {
                          // A. Cocok dengan User Spesifik (user_id)
                          $subQ->where('user_id', $userId);

                          // B. Atau cocok dengan Role & Departemen (jika user_id kosong)
                          if (!empty($userRoles)) {
                              $subQ->orWhere(function ($roleQ) use ($userRoles, $userDeptId) {
                                  $roleQ->whereNull('user_id')
                                        ->whereIn('role_id', $userRoles)
                                        ->where(function ($deptQ) use ($userDeptId) {
                                            $deptQ->whereNull('target_department_id')
                                                  ->orWhere('target_department_id', 0)
                                                  ->orWhere('target_department_id', 'all')
                                                  ->orWhere('target_department_id', $userDeptId);
                                        });
                              });
                          }
                      });
                };

                // 1. BILLS OPEX (App\Models\BillRequest)
                if (class_exists('\App\Models\BillRequest') && class_exists('\App\Models\DocumentApproval')) {
                    $opexIds = \App\Models\DocumentApproval::whereIn('document_type', [
                            \App\Models\BillRequest::class,
                            'App\Models\BillRequest',
                            'OPEX',
                            'BillRequest'
                        ])
                        ->where($approvalFilter)
                        ->pluck('document_id')
                        ->unique();

                    if ($opexIds->isNotEmpty()) {
                        $opexQuery = \App\Models\BillRequest::whereIn('id', $opexIds)
                            ->whereHas('status', function ($s) {
                                $s->whereIn('slug', ['pending', 'partial_approved']);
                            });

                        $countOpex = (clone $opexQuery)->count();
                        $listOpex = (clone $opexQuery)->latest()->take(6)->get()->map(function ($bill) {
                            $curr = strtoupper($bill->currency ?? 'IDR');
                            $dec  = in_array($curr, ['IDR', 'JPY']) ? 0 : 2;
                            return [
                                'module'     => 'opex',
                                'badge_text' => 'Bills Opex',
                                'badge_cls'  => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                                'title'      => $bill->bill_number,
                                'subtitle'   => ($bill->vendor_name ?? '-') . ' • ' . $curr . ' ' . number_format($bill->amount ?? 0, $dec, ',', '.'),
                                'url'        => route('bills.show', $bill->bill_number),
                                'created_at' => $bill->created_at,
                            ];
                        });
                    }
                }

                // 2. PURCHASE REQUEST (App\Models\PurchaseRequest)
                if (class_exists('\App\Models\PurchaseRequest')) {
                    $prQuery = \App\Models\PurchaseRequest::with(['user', 'department'])
                        ->whereHas('approvals', $approvalFilter);

                    $countPR = (clone $prQuery)->count();
                    $listPR = (clone $prQuery)->latest()->take(6)->get()->map(function ($pr) {
                        $maker = optional($pr->user)->name ?? 'Requester';
                        $dept  = optional($pr->department)->name ?? 'Umum';
                        return [
                            'module'     => 'pr',
                            'badge_text' => 'Purchase Request',
                            'badge_cls'  => 'bg-primary-subtle text-primary border border-primary-subtle',
                            'title'      => $pr->pr_number,
                            'subtitle'   => "{$maker} ({$dept}) • Butuh persetujuan",
                            'url'        => route('pr.show', $pr->pr_number),
                            'created_at' => $pr->created_at,
                        ];
                    });
                }

                // 3. PURCHASE ORDER (App\Models\PurchaseOrder)
                if (class_exists('\App\Models\PurchaseOrder')) {
                    $poQuery = \App\Models\PurchaseOrder::with('vendor')
                        ->whereHas('approvals', $approvalFilter);

                    $countPO = (clone $poQuery)->count();
                    $listPO = (clone $poQuery)->latest()->take(6)->get()->map(function ($po) {
                        $curr   = strtoupper($po->currency ?? 'IDR');
                        $dec    = in_array($curr, ['IDR', 'JPY']) ? 0 : 2;
                        $vendor = optional($po->vendor)->name ?? 'Vendor';
                        return [
                            'module'     => 'po',
                            'badge_text' => 'Purchase Order',
                            'badge_cls'  => 'bg-success-subtle text-success border border-success-subtle',
                            'title'      => $po->po_number,
                            'subtitle'   => "{$vendor} • {$curr} " . number_format($po->grand_total ?? 0, $dec, ',', '.'),
                            'url'        => route('po.show', $po->po_number),
                            'created_at' => $po->created_at,
                        ];
                    });
                }

                // 4. PERSETUJUAN STOK OPNAME (App\Models\StockOpname)
                if (class_exists('\App\Models\StockOpname')) {
                    $soQuery = \App\Models\StockOpname::whereHas('approvals', $approvalFilter);

                    $countSO = (clone $soQuery)->count();
                    $listSO = (clone $soQuery)->latest()->take(6)->get()->map(function ($so) {
                        return [
                            'module'     => 'so',
                            'badge_text' => 'Stok Opname',
                            'badge_cls'  => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                            'title'      => $so->document_number ?? ('SO #' . $so->id),
                            'subtitle'   => 'Validasi selisih stok gudang',
                            'url'        => route('stock-opnames.show', $so->document_number ?? $so->id),
                            'created_at' => $so->created_at,
                        ];
                    });
                }

                // 5. IMPORT FIXED ASSET (App\Models\FixedAssetImportBatch)
                $listAssetImport = collect();
                $countAssetImport = 0;
                if (class_exists('\App\Models\FixedAssetImportBatch') && class_exists('\App\Models\DocumentApproval')) {
                    $assetBatchIds = \App\Models\DocumentApproval::where('document_type', \App\Models\FixedAssetImportBatch::class)
                        ->where($approvalFilter)
                        ->pluck('document_id')
                        ->unique();

                    if ($assetBatchIds->isNotEmpty()) {
                        $assetBatchQuery = \App\Models\FixedAssetImportBatch::whereIn('id', $assetBatchIds);
                        $countAssetImport = (clone $assetBatchQuery)->count();
                        $listAssetImport = (clone $assetBatchQuery)->latest()->take(4)->get()->map(function ($batch) {
                            $batchCode = $batch->batch_number ?? $batch->code ?? ('Batch #' . $batch->id);
                            $totalRows = $batch->total_rows ?? $batch->total_items ?? null;
                            return [
                                'module'     => 'import',
                                'badge_text' => 'Import Fixed Asset',
                                'badge_cls'  => 'bg-secondary-subtle text-dark border border-secondary-subtle',
                                'title'      => $batchCode,
                                'subtitle'   => ($totalRows ? "{$totalRows} item aset • " : '') . 'Menunggu approval import aset',
                                'url'        => \Illuminate\Support\Facades\Route::has('fixed-assets.import_history') ? route('fixed-assets.import_history') : '#',
                                'created_at' => $batch->created_at,
                            ];
                        });
                    }
                }

                // 6. IMPORT MASTER ITEM (App\Models\ItemImportBatch)
                $listItemImport = collect();
                $countItemImport = 0;
                if (class_exists('\App\Models\ItemImportBatch') && class_exists('\App\Models\DocumentApproval')) {
                    $itemBatchIds = \App\Models\DocumentApproval::where('document_type', \App\Models\ItemImportBatch::class)
                        ->where($approvalFilter)
                        ->pluck('document_id')
                        ->unique();

                    if ($itemBatchIds->isNotEmpty()) {
                        $itemBatchQuery = \App\Models\ItemImportBatch::whereIn('id', $itemBatchIds);
                        $countItemImport = (clone $itemBatchQuery)->count();
                        $listItemImport = (clone $itemBatchQuery)->latest()->take(4)->get()->map(function ($batch) {
                            $batchCode = $batch->batch_number ?? $batch->code ?? ('Batch #' . $batch->id);
                            $totalRows = $batch->total_rows ?? $batch->total_items ?? null;
                            return [
                                'module'     => 'import',
                                'badge_text' => 'Import Master Item',
                                'badge_cls'  => 'bg-dark-subtle text-dark border border-dark-subtle',
                                'title'      => $batchCode,
                                'subtitle'   => ($totalRows ? "{$totalRows} barang/jasa • " : '') . 'Menunggu approval master item',
                                'url'        => \Illuminate\Support\Facades\Route::has('items.index') ? route('items.index') : '#',
                                'created_at' => $batch->created_at,
                            ];
                        });
                    }
                }

                $countImport = $countAssetImport + $countItemImport;
                $listImport  = $listAssetImport->concat($listItemImport)->sortByDesc('created_at')->values();

                $totalNotif = $countOpex + $countPR + $countPO + $countSO + $countImport;

                // Gabungkan semua 6 modul ke tab "Semua" & urutkan dari yang terbaru
                $allNotifItems = $listOpex
                    ->concat($listPR)
                    ->concat($listPO)
                    ->concat($listSO)
                    ->concat($listImport)
                    ->sortByDesc('created_at')
                    ->take(12)
                    ->values();
            }
        @endphp

        <style>
            .notif-filter-bar {
                display: flex;
                gap: 4px;
                padding: 8px 12px;
                background-color: #f8fafc;
                border-bottom: 1px solid #e2e8f0;
                overflow-x: auto;
                scrollbar-width: none;
            }
            .notif-filter-bar::-webkit-scrollbar { display: none; }
            .notif-tab-btn {
                border: 1px solid #e2e8f0;
                background: #ffffff;
                color: #64748b;
                font-size: 0.72rem;
                font-weight: 600;
                padding: 4px 10px;
                border-radius: 999px;
                white-space: nowrap;
                cursor: pointer;
                transition: all 0.15s ease;
            }
            .notif-tab-btn:hover {
                background: #f1f5f9;
                color: #0f172a;
            }
            .notif-tab-btn.active {
                background: #2563eb;
                color: #ffffff;
                border-color: #2563eb;
            }
            .notif-tab-btn .tab-count {
                font-size: 0.62rem;
                padding: 1px 5px;
                border-radius: 999px;
                margin-left: 3px;
                background: rgba(15, 23, 42, 0.08);
            }
            .notif-tab-btn.active .tab-count {
                background: rgba(255, 255, 255, 0.25);
                color: #ffffff;
            }
        </style>

        <div class="dropdown">
            <a href="#" class="border-0 btn btn-light rounded-circle d-flex align-items-center justify-content-center text-secondary position-relative" data-bs-toggle="dropdown" data-bs-auto-close="outside" style="width: 38px; height: 38px;">
                <i class="bi bi-bell"></i>
                @if($totalNotif > 0)
                    <span class="top-0 border position-absolute start-100 translate-middle badge rounded-pill bg-danger border-light" style="font-size: 0.6rem;">
                        {{ $totalNotif > 99 ? '99+' : $totalNotif }}
                    </span>
                @endif
            </a>

            <div class="p-0 mt-2 border-0 shadow-lg dropdown-menu dropdown-menu-end rounded-4" style="width: 375px; z-index: 1050;">
                {{-- HEADER BIRU --}}
                <div class="p-3 text-white bg-primary rounded-top-4 d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 fw-bold"><i class="bi bi-bell-fill me-2"></i> Notifikasi Approval</h6>
                    <span class="bg-white badge text-primary rounded-pill">{{ $totalNotif }} Antrean</span>
                </div>

                {{-- TAB FILTER PER MODUL --}}
                <div class="notif-filter-bar" id="notifFilterBar">
                    <button type="button" class="notif-tab-btn active" data-target="all">
                        Semua <span class="tab-count">{{ $totalNotif }}</span>
                    </button>
                    <button type="button" class="notif-tab-btn" data-target="opex">
                        OPEX <span class="tab-count">{{ $countOpex }}</span>
                    </button>
                    <button type="button" class="notif-tab-btn" data-target="pr">
                        PR <span class="tab-count">{{ $countPR }}</span>
                    </button>
                    <button type="button" class="notif-tab-btn" data-target="po">
                        PO <span class="tab-count">{{ $countPO }}</span>
                    </button>
                    @if($countSO > 0)
                        <button type="button" class="notif-tab-btn" data-target="so">
                            SO <span class="tab-count">{{ $countSO }}</span>
                        </button>
                    @endif
                    @if($countImport > 0)
                        <button type="button" class="notif-tab-btn" data-target="import">
                            Import <span class="tab-count">{{ $countImport }}</span>
                        </button>
                    @endif
                </div>

                {{-- ISI DAFTAR NOTIFIKASI --}}
                <div class="p-0 overflow-auto" style="max-height: 360px;">

                    {{-- PANE: SEMUA --}}
                    <div class="notif-pane" data-pane="all">
                        @if($allNotifItems->isNotEmpty())
                            <div class="list-group list-group-flush">
                                @foreach($allNotifItems as $item)
                                    <a href="{{ $item['url'] }}" class="py-3 list-group-item list-group-item-action border-bottom">
                                        <div class="mb-1 d-flex justify-content-between align-items-center">
                                            <span class="badge {{ $item['badge_cls'] }} small px-2">{{ $item['badge_text'] }}</span>
                                            <small class="text-muted" style="font-size: 0.65rem;">{{ \Carbon\Carbon::parse($item['created_at'])->diffForHumans() }}</small>
                                        </div>
                                        <div class="small fw-bold text-dark text-truncate">{{ $item['title'] }}</div>
                                        <div class="text-muted small text-truncate" style="font-size: 0.75rem;">{{ $item['subtitle'] }}</div>
                                    </a>
                                @endforeach
                            </div>
                        @else
                            <div class="py-5 text-center">
                                <i class="mb-2 opacity-50 bi bi-check2-circle text-success d-block" style="font-size: 2.5rem;"></i>
                                <span class="text-muted small fw-medium">Yeay! Tidak ada dokumen yang menunggu persetujuan Anda.</span>
                            </div>
                        @endif
                    </div>

                    {{-- PANE: OPEX --}}
                    <div class="notif-pane d-none" data-pane="opex">
                        @if($listOpex->isNotEmpty())
                            <div class="list-group list-group-flush">
                                @foreach($listOpex as $item)
                                    <a href="{{ $item['url'] }}" class="py-3 list-group-item list-group-item-action border-bottom">
                                        <div class="mb-1 d-flex justify-content-between align-items-center">
                                            <span class="badge {{ $item['badge_cls'] }} small px-2">{{ $item['badge_text'] }}</span>
                                            <small class="text-muted" style="font-size: 0.65rem;">{{ \Carbon\Carbon::parse($item['created_at'])->diffForHumans() }}</small>
                                        </div>
                                        <div class="small fw-bold text-dark text-truncate">{{ $item['title'] }}</div>
                                        <div class="text-muted small text-truncate" style="font-size: 0.75rem;">{{ $item['subtitle'] }}</div>
                                    </a>
                                @endforeach
                            </div>
                            <div class="p-2 text-center bg-light border-top">
                                <a href="{{ route('bills.index', ['status' => 'pending']) }}" class="text-decoration-none small fw-bold text-primary">Lihat Semua OPEX <i class="bi bi-arrow-right"></i></a>
                            </div>
                        @else
                            <div class="py-4 text-center text-muted small">Tidak ada antrean Bills Opex.</div>
                        @endif
                    </div>

                    {{-- PANE: PR --}}
                    <div class="notif-pane d-none" data-pane="pr">
                        @if($listPR->isNotEmpty())
                            <div class="list-group list-group-flush">
                                @foreach($listPR as $item)
                                    <a href="{{ $item['url'] }}" class="py-3 list-group-item list-group-item-action border-bottom">
                                        <div class="mb-1 d-flex justify-content-between align-items-center">
                                            <span class="badge {{ $item['badge_cls'] }} small px-2">{{ $item['badge_text'] }}</span>
                                            <small class="text-muted" style="font-size: 0.65rem;">{{ \Carbon\Carbon::parse($item['created_at'])->diffForHumans() }}</small>
                                        </div>
                                        <div class="small fw-bold text-dark text-truncate">{{ $item['title'] }}</div>
                                        <div class="text-muted small text-truncate" style="font-size: 0.75rem;">{{ $item['subtitle'] }}</div>
                                    </a>
                                @endforeach
                            </div>
                            <div class="p-2 text-center bg-light border-top">
                                <a href="{{ route('pr.index') }}" class="text-decoration-none small fw-bold text-primary">Lihat Semua PR <i class="bi bi-arrow-right"></i></a>
                            </div>
                        @else
                            <div class="py-4 text-center text-muted small">Tidak ada antrean Purchase Request.</div>
                        @endif
                    </div>

                    {{-- PANE: PO --}}
                    <div class="notif-pane d-none" data-pane="po">
                        @if($listPO->isNotEmpty())
                            <div class="list-group list-group-flush">
                                @foreach($listPO as $item)
                                    <a href="{{ $item['url'] }}" class="py-3 list-group-item list-group-item-action border-bottom">
                                        <div class="mb-1 d-flex justify-content-between align-items-center">
                                            <span class="badge {{ $item['badge_cls'] }} small px-2">{{ $item['badge_text'] }}</span>
                                            <small class="text-muted" style="font-size: 0.65rem;">{{ \Carbon\Carbon::parse($item['created_at'])->diffForHumans() }}</small>
                                        </div>
                                        <div class="small fw-bold text-dark text-truncate">{{ $item['title'] }}</div>
                                        <div class="text-muted small text-truncate" style="font-size: 0.75rem;">{{ $item['subtitle'] }}</div>
                                    </a>
                                @endforeach
                            </div>
                            <div class="p-2 text-center bg-light border-top">
                                <a href="{{ route('po.index') }}" class="text-decoration-none small fw-bold text-success">Lihat Semua PO <i class="bi bi-arrow-right"></i></a>
                            </div>
                        @else
                            <div class="py-4 text-center text-muted small">Tidak ada antrean Purchase Order.</div>
                        @endif
                    </div>

                    {{-- PANE: SO --}}
                    @if($countSO > 0)
                        <div class="notif-pane d-none" data-pane="so">
                            <div class="list-group list-group-flush">
                                @foreach($listSO as $item)
                                    <a href="{{ $item['url'] }}" class="py-3 list-group-item list-group-item-action border-bottom">
                                        <div class="mb-1 d-flex justify-content-between align-items-center">
                                            <span class="badge {{ $item['badge_cls'] }} small px-2">{{ $item['badge_text'] }}</span>
                                            <small class="text-muted" style="font-size: 0.65rem;">{{ \Carbon\Carbon::parse($item['created_at'])->diffForHumans() }}</small>
                                        </div>
                                        <div class="small fw-bold text-dark text-truncate">{{ $item['title'] }}</div>
                                        <div class="text-muted small text-truncate" style="font-size: 0.75rem;">{{ $item['subtitle'] }}</div>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- PANE: IMPORT (FIXED ASSET & MASTER ITEM) --}}
                    @if($countImport > 0)
                        <div class="notif-pane d-none" data-pane="import">
                            <div class="list-group list-group-flush">
                                @foreach($listImport as $item)
                                    <a href="{{ $item['url'] }}" class="py-3 list-group-item list-group-item-action border-bottom">
                                        <div class="mb-1 d-flex justify-content-between align-items-center">
                                            <span class="badge {{ $item['badge_cls'] }} small px-2">{{ $item['badge_text'] }}</span>
                                            <small class="text-muted" style="font-size: 0.65rem;">{{ \Carbon\Carbon::parse($item['created_at'])->diffForHumans() }}</small>
                                        </div>
                                        <div class="small fw-bold text-dark text-truncate">{{ $item['title'] }}</div>
                                        <div class="text-muted small text-truncate" style="font-size: 0.75rem;">{{ $item['subtitle'] }}</div>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                </div>
            </div>
        </div>
        {{-- END PUSAT NOTIFIKASI --}}

        {{-- PROFIL USER --}}
        @auth
        <div class="dropdown">
            <a href="#" class="p-1 bg-white border shadow-sm border-light-subtle text-decoration-none d-flex align-items-center rounded-pill" data-bs-toggle="dropdown">
                @if(Auth::user()->avatar)
                    <img src="{{ asset('storage/' . Auth::user()->avatar) }}" class="rounded-circle object-fit-cover" style="width: 32px; height: 32px;">
                @else
                    <div class="text-white bg-primary rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 32px; height: 32px; font-size: 0.8rem;">
                        {{ strtoupper(substr(Auth::user()->name, 0, 2)) }}
                    </div>
                @endif
                <span class="ms-2 me-2 fw-bold text-dark small d-none d-md-block">{{ explode(' ', Auth::user()->name)[0] }}</span>
                <i class="bi bi-chevron-down text-muted me-1 small d-none d-md-block" style="font-size: 0.65rem;"></i>
            </a>

            <ul class="p-2 mt-2 border-0 shadow-lg dropdown-menu dropdown-menu-end rounded-4" style="min-width: 220px;">
                <li class="px-3 py-2 mb-2 bg-light rounded-3">
                    <div class="small text-muted fw-bold text-uppercase" style="font-size: 0.6rem;">Signed in as</div>
                    <div class="fw-bold text-dark text-truncate">{{ Auth::user()->name }}</div>
                    <div class="small text-primary fw-semibold">{{ Auth::user()->roles->pluck('name')->first() ?? 'Staff' }}</div>
                </li>
                <li>
                    <a class="py-2 dropdown-item rounded-3 text-secondary small" href="{{ route('profile.edit') }}">
                        <i class="bi bi-person-circle me-2 text-info"></i> Profil Saya
                    </a>
                </li>
                <li><hr class="my-2 dropdown-divider"></li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="py-2 dropdown-item text-danger small fw-bold rounded-3 bg-danger-subtle">
                            <i class="bi bi-box-arrow-right me-2"></i> Keluar / Sign Out
                        </button>
                    </form>
                </li>
            </ul>
        </div>
        @endauth
    </div>
</header>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const filterBar = document.getElementById('notifFilterBar');
        if (!filterBar) return;

        const tabButtons = filterBar.querySelectorAll('.notif-tab-btn');
        const panes = document.querySelectorAll('.notif-pane');

        tabButtons.forEach(btn => {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                const target = this.getAttribute('data-target');

                tabButtons.forEach(b => b.classList.remove('active'));
                this.classList.add('active');

                panes.forEach(pane => {
                    if (pane.getAttribute('data-pane') === target) {
                        pane.classList.remove('d-none');
                    } else {
                        pane.classList.add('d-none');
                    }
                });
            });
        });
    });
</script>
