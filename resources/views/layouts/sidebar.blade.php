<aside id="sidebar">
    <div class="sidebar-header">
        <a href="{{ route('dashboard') }}" class="text-decoration-none d-flex align-items-center">
            <div class="brand-icon"><i class="bi bi-box-seam"></i></div>
            <div class="brand-text">
                <span class="fw-bolder text-primary fs-5" style="letter-spacing: -0.5px;">Procure</span><span class="text-dark fw-medium fs-5">App</span>
            </div>
        </a>
    </div>

    <div class="sidebar-nav">
        {{-- 1. OVERVIEW --}}
        <a href="{{ route('dashboard') }}" class="sidebar-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <i class="bi bi-grid-1x2-fill menu-icon text-primary"></i> <span class="menu-text">Overview</span>
        </a>

        {{-- 2. MASTER DATA (TERKELOMPOK & RINGKAS) --}}
        @can('menu_master_data')
        @php
            $itemLogistikRoutes = ['items.*', 'item-types.*', 'categories.*', 'uoms.*', 'warehouses.*', 'item-conditions.*', 'return-reasons.*'];
            $asetOrgRoutes      = ['asset-categories.*', 'acquisition-types.*', 'companies.*', 'departments.*', 'job-titles.*'];
            $keuanganRoutes     = ['vendors.*', 'banks.*', 'payment-methods.*', 'payment-terms.*', 'currencies.*', 'taxes.*', 'charge-types.*', 'discount-types.*'];

            $isItemLogistikActive = request()->routeIs(...$itemLogistikRoutes) || request()->is('categories*');
            $isAsetOrgActive      = request()->routeIs(...$asetOrgRoutes);
            $isKeuanganActive     = request()->routeIs(...$keuanganRoutes);
            $isMasterActive       = $isItemLogistikActive || $isAsetOrgActive || $isKeuanganActive;
        @endphp

        <style>
            /* Merapikan jarak sub-menu agar lebih padat & enak dipindai */
            #menuMaster .master-group-btn,
            #menuSettings .settings-group-btn {
                font-size: 0.82rem;
                font-weight: 700;
                color: #475569;
                padding: 7px 14px 7px 26px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                text-decoration: none;
                border-radius: 8px;
                margin: 2px 8px;
                transition: all 0.15s ease;
            }
            #menuMaster .master-group-btn:hover,
            #menuMaster .master-group-btn.active-group,
            #menuSettings .settings-group-btn:hover,
            #menuSettings .settings-group-btn.active-group {
                background-color: rgba(13, 110, 253, 0.08);
                color: #0d6efd;
            }
            #menuMaster .master-sub-item,
            #menuSettings .settings-sub-item {
                padding: 5px 14px 5px 40px !important;
                font-size: 0.82rem !important;
                line-height: 1.35;
                display: flex;
                align-items: center;
                gap: 8px;
            }
            #menuSettings .settings-sub-item i {
                font-size: 0.85rem;
                opacity: 0.85;
            }
        </style>

        <div class="sidebar-dropdown">
            <a href="#menuMaster" class="sidebar-link {{ $isMasterActive ? 'active' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isMasterActive ? 'true' : 'false' }}">
                <i class="bi bi-database-fill menu-icon text-info"></i> <span class="menu-text">Master Data</span> <i class="bi bi-chevron-down dropdown-chevron"></i>
            </a>

            <div class="collapse {{ $isMasterActive ? 'show' : '' }}" id="menuMaster">

                {{-- GRUP 1: BARANG & GUDANG --}}
                @canany(['view_items', 'view_inventory'])
                    <a href="#subMasterBarang" class="master-group-btn {{ $isItemLogistikActive ? 'active-group' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isItemLogistikActive ? 'true' : 'false' }}">
                        <span><i class="bi bi-box-seam me-2 text-primary"></i>Barang &amp; Gudang</span>
                        <i class="bi bi-chevron-down" style="font-size: 0.7rem;"></i>
                    </a>
                    <div class="collapse {{ $isItemLogistikActive ? 'show' : '' }}" id="subMasterBarang">
                        @can('view_items')
                            <a href="{{ route('items.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('items.*') ? 'active' : '' }}">Barang &amp; Jasa</a>
                            <a href="{{ route('item-types.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('item-types.*') ? 'active' : '' }}">Tipe Item</a>
                            <a href="{{ url('/categories') }}" class="sidebar-sublink master-sub-item {{ request()->is('categories*') ? 'active' : '' }}">Kategori Barang</a>
                        @endcan
                        @can('view_inventory')
                            <a href="{{ route('uoms.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('uoms.*') ? 'active' : '' }}">Satuan (UOM)</a>
                            <a href="{{ route('warehouses.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('warehouses.*') ? 'active' : '' }}">Gudang</a>
                            <a href="{{ route('item-conditions.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('item-conditions.*') ? 'active' : '' }}">Kondisi Barang</a>
                            <a href="{{ route('return-reasons.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('return-reasons.*') ? 'active' : '' }}">Alasan Retur</a>
                        @endcan
                    </div>
                @endcanany

                {{-- GRUP 2: ASET & ORGANISASI --}}
                @canany(['view_assets_master', 'view_companies'])
                    <a href="#subMasterOrg" class="master-group-btn {{ $isAsetOrgActive ? 'active-group' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isAsetOrgActive ? 'true' : 'false' }}">
                        <span><i class="bi bi-building me-2 text-success"></i>Aset &amp; Organisasi</span>
                        <i class="bi bi-chevron-down" style="font-size: 0.7rem;"></i>
                    </a>
                    <div class="collapse {{ $isAsetOrgActive ? 'show' : '' }}" id="subMasterOrg">
                        @can('view_assets_master')
                            <a href="{{ route('asset-categories.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('asset-categories.*') ? 'active' : '' }}">Kategori Aset</a>
                            <a href="{{ route('acquisition-types.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('acquisition-types.*') ? 'active' : '' }}">Perolehan Aset</a>
                        @endcan
                        @can('view_companies')
                            <a href="{{ route('companies.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('companies.*') ? 'active' : '' }}">Perusahaan (PT)</a>
                            <a href="{{ route('departments.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('departments.*') ? 'active' : '' }}">Departemen</a>
                            <a href="{{ route('job-titles.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('job-titles.*') ? 'active' : '' }}">Jabatan</a>
                        @endcan
                    </div>
                @endcanany

                {{-- GRUP 3: VENDOR & KEUANGAN --}}
                @canany(['view_vendors', 'view_payments', 'view_companies'])
                    <a href="#subMasterFinance" class="master-group-btn {{ $isKeuanganActive ? 'active-group' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isKeuanganActive ? 'true' : 'false' }}">
                        <span><i class="bi bi-cash-coin me-2 text-warning"></i>Vendor &amp; Keuangan</span>
                        <i class="bi bi-chevron-down" style="font-size: 0.7rem;"></i>
                    </a>
                    <div class="collapse {{ $isKeuanganActive ? 'show' : '' }}" id="subMasterFinance">
                        @can('view_vendors')
                            <a href="{{ route('vendors.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('vendors.*') ? 'active' : '' }}">Vendor / Supplier</a>
                        @endcan
                        <a href="{{ route('banks.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('banks.*') ? 'active' : '' }}">Bank</a>
                        <a href="{{ route('payment-methods.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('payment-methods.*') ? 'active' : '' }}">Metode Bayar</a>
                        <a href="{{ route('payment-terms.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('payment-terms.*') ? 'active' : '' }}">Termin (TOP)</a>
                        <a href="{{ route('currencies.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('currencies.*') ? 'active' : '' }}">Mata Uang</a>
                        <a href="{{ route('taxes.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('taxes.*') ? 'active' : '' }}">Tarif Pajak</a>
                        <a href="{{ route('charge-types.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('charge-types.*') ? 'active' : '' }}">Jenis Biaya</a>
                        <a href="{{ route('discount-types.index') }}" class="sidebar-sublink master-sub-item {{ request()->routeIs('discount-types.*') ? 'active' : '' }}">Jenis Potongan</a>
                    </div>
                @endcanany

            </div>
        </div>
        @endcan

        <div class="sidebar-heading">Procurement &amp; Logistik</div>

        {{-- 3. PURCHASING --}}
        @can('menu_purchasing')
        @php
            $isPurchasingActive = request()->routeIs('pr.*', 'po.*', 'inventory.purchase-history', 'inventory.price-analysis');
        @endphp
        <div class="sidebar-dropdown">
            <a href="#menuPurchasing" class="sidebar-link {{ $isPurchasingActive ? 'active' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isPurchasingActive ? 'true' : 'false' }}">
                <i class="bi bi-cart-fill menu-icon text-success"></i> <span class="menu-text">Purchasing</span> <i class="bi bi-chevron-down dropdown-chevron"></i>
            </a>
            <div class="collapse {{ $isPurchasingActive ? 'show' : '' }}" id="menuPurchasing">
                @can('view_pr')
                    <a href="{{ route('pr.index') }}" class="sidebar-sublink {{ request()->routeIs('pr.*') ? 'active' : '' }}">Purchase Requisitions</a>
                @endcan
                @can('view_po')
                    <a href="{{ route('po.index') }}" class="sidebar-sublink {{ request()->routeIs('po.*') ? 'active' : '' }}">Purchase Orders</a>
                @endcan
                @can('view_purchasing_reports')
                    <a href="{{ route('inventory.price-analysis') }}" class="sidebar-sublink {{ request()->routeIs('inventory.price-analysis') ? 'active' : '' }}">Analisis Harga Pembelian</a>
                    <a href="{{ route('inventory.purchase-history') }}" class="sidebar-sublink {{ request()->routeIs('inventory.purchase-history') ? 'active' : '' }}">Riwayat Harga Beli (PO)</a>
                @endcan
            </div>
        </div>
        @endcan

        {{-- 4. RECEIVING --}}
        @can('menu_receiving')
        <a href="{{ route('gr.index') }}" class="sidebar-link {{ request()->routeIs('gr.*') ? 'active' : '' }}">
            <i class="bi bi-box-seam-fill menu-icon text-primary"></i> <span class="menu-text">Receiving (GR)</span>
        </a>
        @endcan

        {{-- 5. WAREHOUSE & INVENTORY --}}
        @can('menu_warehouse')
        @php
            $isWarehouseActive = request()->routeIs('goods-issues.*', 'goods-issue-returns.*', 'stock-transfers.*', 'employee-inventories.*', 'stock-adjustments.*', 'stock-opnames.*', 'inventory.index', 'inventory.stock-as-of','inventory.dashboard', 'rtv.*');
        @endphp
        <div class="sidebar-dropdown">
            <a href="#menuWarehouse" class="sidebar-link {{ $isWarehouseActive ? 'active' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isWarehouseActive ? 'true' : 'false' }}">
                <i class="bi bi-houses-fill menu-icon text-warning"></i> <span class="menu-text">Warehouse</span> <i class="bi bi-chevron-down dropdown-chevron"></i>
            </a>
            <div class="collapse {{ $isWarehouseActive ? 'show' : '' }}" id="menuWarehouse">
                @can('view_inventory')
                    <a href="{{ route('inventory.dashboard') }}" class="sidebar-sublink {{ request()->routeIs('inventory.dashboard') ? 'active' : '' }}">Dashboard Stok Barang</a>
                    <a href="{{ route('inventory.index') }}" class="sidebar-sublink {{ request()->routeIs('inventory.index') ? 'active' : '' }}">Ringkasan Stok Barang</a>
                    <a href="{{ route('inventory.stock-as-of') }}" class="sidebar-sublink {{ request()->routeIs('inventory.stock-as-of') ? 'active' : '' }}">Laporan Mutasi Stok (Qty)</a>
                @endcan
                @can('manage_inventory')
                    <a href="{{ route('goods-issues.index') }}" class="sidebar-sublink {{ request()->routeIs('goods-issues.*') ? 'active' : '' }}">Pengeluaran Barang</a>
                    <a href="{{ route('stock-transfers.index') }}" class="sidebar-sublink {{ request()->routeIs('stock-transfers.*') ? 'active' : '' }}">Mutasi Antar Gudang</a>
                    <a href="{{ route('goods-issue-returns.index') }}" class="sidebar-sublink {{ request()->routeIs('goods-issue-returns.*') ? 'active' : '' }}">Retur Barang (Masuk)</a>
                    <a href="{{ route('rtv.index') }}" class="sidebar-sublink {{ request()->routeIs('rtv.*') ? 'active' : '' }}">Retur ke Vendor (RTV)</a>
                    <a href="{{ route('employee-inventories.index') }}" class="sidebar-sublink {{ request()->routeIs('employee-inventories.*') ? 'active' : '' }}">Inventaris Karyawan</a>
                    <a href="{{ route('stock-adjustments.index') }}" class="sidebar-sublink {{ request()->routeIs('stock-adjustments.*') ? 'active' : '' }}">Penyesuaian Stok</a>
                    <a href="{{ route('stock-opnames.index') }}" class="sidebar-sublink {{ request()->routeIs('stock-opnames.*') ? 'active' : '' }}">Audit &amp; Stock Opname</a>
                @endcan
            </div>
        </div>
        @endcan

        {{-- 6. FIXED ASSETS --}}
        @can('menu_assets')
        @php
            $isAssetsActive = request()->routeIs('fixed-assets.*', 'asset-capitalizations.*', 'assets.*');
        @endphp
        <div class="sidebar-dropdown">
            <a href="#menuAssets" class="sidebar-link {{ $isAssetsActive ? 'active' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isAssetsActive ? 'true' : 'false' }}">
                <i class="bi bi-building-fill-gear menu-icon text-danger"></i> <span class="menu-text">Fixed Assets</span> <i class="bi bi-chevron-down dropdown-chevron"></i>
            </a>
            <div class="collapse {{ $isAssetsActive ? 'show' : '' }}" id="menuAssets">
                @can('view_assets')
                    <a href="{{ route('fixed-assets.analytics') }}" class="sidebar-sublink {{ request()->routeIs('fixed-assets.analytics') ? 'active' : '' }}">Dashboard Analisa Aset</a>
                    <a href="{{ route('fixed-assets.master_list') }}" class="sidebar-sublink {{ request()->routeIs('fixed-assets.master_list') ? 'active' : '' }}">Master Data Aset Aktif</a>
                    <a href="{{ route('fixed-assets.employee_matrix') }}" class="sidebar-sublink {{ request()->routeIs('fixed-assets.employee_matrix') ? 'active' : '' }}">Matriks Aset Karyawan</a>
                    <a href="{{ route('fixed-assets.transactions') }}" class="sidebar-sublink {{ request()->routeIs('fixed-assets.transactions') ? 'active' : '' }}">Transaksi &amp; Retur Aset</a>
                    <a href="{{ route('fixed-assets.upgrades.index') }}" class="sidebar-sublink {{ request()->routeIs('fixed-assets.upgrades.*') ? 'active' : '' }}">Upgrade &amp; Part Aset</a>
                    <a href="{{ route('asset-capitalizations.index') }}" class="sidebar-sublink {{ request()->routeIs('asset-capitalizations.*') ? 'active' : '' }}">Pengakuan Aset</a>
                    <a href="{{ route('fixed-assets.index') }}" class="sidebar-sublink {{ request()->routeIs('fixed-assets.index') ? 'active' : '' }}">Registrasi / Import Aset</a>
                    <a href="{{ route('fixed-assets.import_history') }}" class="sidebar-sublink {{ request()->routeIs('fixed-assets.import_history') ? 'active' : '' }}">Riwayat Import &amp; Label QR</a>
                    <a href="{{ route('fixed-assets.hibah_history') }}" class="sidebar-sublink {{ request()->routeIs('fixed-assets.hibah_history') ? 'active' : '' }}">Riwayat Hibah Aset</a>
                @endcan
            </div>
        </div>
        @endcan

        <div class="sidebar-heading">Keuangan &amp; Sistem</div>

        {{-- 7. FINANCE --}}
        @can('menu_finance')
        @php
            $isFinanceActive = request()->routeIs('payments.*', 'vendor-invoices.*', 'bills.*', 'inventory.valuation');
        @endphp
        <div class="sidebar-dropdown">
            <a href="#menuFinance" class="sidebar-link {{ $isFinanceActive ? 'active' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isFinanceActive ? 'true' : 'false' }}">
                <i class="bi bi-wallet-fill menu-icon text-success"></i> <span class="menu-text">Finance</span> <i class="bi bi-chevron-down dropdown-chevron"></i>
            </a>
            <div class="collapse {{ $isFinanceActive ? 'show' : '' }}" id="menuFinance">
                @can('view_invoices')
                    <a href="{{ route('vendor-invoices.index') }}" class="sidebar-sublink {{ request()->routeIs('vendor-invoices.*') ? 'active' : '' }}">Tagihan Vendor (A/P)</a>
                @endcan
                @can('view_bills')
                    <a href="{{ route('bills.index') }}" class="sidebar-sublink {{ request()->routeIs('bills.index', 'bills.create', 'bills.show', 'bills.edit') ? 'active' : '' }}">Pengajuan Opex</a>
                    <a href="{{ route('bills.recurring_matrix') }}" class="sidebar-sublink {{ request()->routeIs('bills.recurring_matrix') ? 'active' : '' }}">Matriks Opex Berulang</a>
                @endcan
                @can('view_payments')
                    <a href="{{ route('payments.index') }}" class="sidebar-sublink {{ request()->routeIs('payments.*') ? 'active' : '' }}">Proses Pembayaran</a>
                @endcan
                @can('view_inventory_valuation')
                    <a href="{{ route('inventory.valuation') }}" class="sidebar-sublink {{ request()->routeIs('inventory.valuation') ? 'active' : '' }}">Valuasi Stok (Qty &amp; Rp)</a>
                @endcan
            </div>
        </div>
        @endcan

        {{-- 8. REPORT CENTER --}}
        @can('menu_reports')
        @php
            $isReportActive = request()->routeIs('reports.*');
        @endphp
        <div class="sidebar-dropdown">
            <a href="#menuReport" class="sidebar-link {{ $isReportActive ? 'active' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isReportActive ? 'true' : 'false' }}">
                <i class="bi bi-pie-chart-fill menu-icon text-primary"></i> <span class="menu-text">Laporan</span> <i class="bi bi-chevron-down dropdown-chevron"></i>
            </a>
            <div class="collapse {{ $isReportActive ? 'show' : '' }}" id="menuReport">
                @can('view_reports')
                    <a href="{{ route('reports.finance') }}" class="sidebar-sublink {{ request()->routeIs('reports.finance') ? 'active' : '' }}">Laporan Keuangan</a>
                    <a href="{{ route('reports.inventory-valuation') }}" class="sidebar-sublink {{ request()->routeIs('reports.inventory-valuation') ? 'active' : '' }}">Valuasi Rata-Rata (WACC)</a>
                    <a href="{{ route('reports.3way') }}" class="sidebar-sublink {{ request()->routeIs('reports.3way') ? 'active' : '' }}">Laporan 3-Way Matching</a>
                @endcan
            </div>
        </div>
        @endcan

        {{-- 9. SETTINGS (TERKELOMPOK & RINGKAS) --}}
        @can('menu_settings')
        @php
            $accessSettingsRoutes   = ['users.*', 'roles.*'];
            $workflowSettingsRoutes = ['workflows.*', 'document-types.*', 'statuses.*'];
            $systemSettingsRoutes   = ['system-settings.*', 'settings.mail.*', 'settings.google_sheet.*', 'admin.backups.*'];

            $isAccessSettingsActive   = request()->routeIs(...$accessSettingsRoutes);
            $isWorkflowSettingsActive = request()->routeIs(...$workflowSettingsRoutes);
            $isSystemSettingsActive   = request()->routeIs(...$systemSettingsRoutes);
            $isSettingsActive         = $isAccessSettingsActive || $isWorkflowSettingsActive || $isSystemSettingsActive;
        @endphp
        <div class="sidebar-dropdown">
            <a href="#menuSettings" class="sidebar-link {{ $isSettingsActive ? 'active' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isSettingsActive ? 'true' : 'false' }}">
                <i class="bi bi-gear-fill menu-icon text-secondary"></i> <span class="menu-text">Pengaturan</span> <i class="bi bi-chevron-down dropdown-chevron"></i>
            </a>
            <div class="collapse {{ $isSettingsActive ? 'show' : '' }}" id="menuSettings">
                @can('manage_roles')

                    {{-- GRUP 1: PENGGUNA & HAK AKSES --}}
                    <a href="#subSettingsAccess" class="settings-group-btn {{ $isAccessSettingsActive ? 'active-group' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isAccessSettingsActive ? 'true' : 'false' }}">
                        <span><i class="bi bi-person-badge me-2 text-primary"></i>Pengguna &amp; Akses</span>
                        <i class="bi bi-chevron-down" style="font-size: 0.7rem;"></i>
                    </a>
                    <div class="collapse {{ $isAccessSettingsActive ? 'show' : '' }}" id="subSettingsAccess">
                        <a href="{{ route('users.index') }}" class="sidebar-sublink settings-sub-item {{ request()->routeIs('users.*') ? 'active' : '' }}">
                            <i class="bi bi-people"></i><span>User Management</span>
                        </a>
                        <a href="{{ route('roles.index') }}" class="sidebar-sublink settings-sub-item {{ request()->routeIs('roles.*') ? 'active' : '' }}">
                            <i class="bi bi-shield-lock"></i><span>Role &amp; Permissions</span>
                        </a>
                    </div>

                    {{-- GRUP 2: ALUR & DOKUMEN --}}
                    <a href="#subSettingsWorkflow" class="settings-group-btn {{ $isWorkflowSettingsActive ? 'active-group' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isWorkflowSettingsActive ? 'true' : 'false' }}">
                        <span><i class="bi bi-diagram-3 me-2 text-success"></i>Alur &amp; Dokumen</span>
                        <i class="bi bi-chevron-down" style="font-size: 0.7rem;"></i>
                    </a>
                    <div class="collapse {{ $isWorkflowSettingsActive ? 'show' : '' }}" id="subSettingsWorkflow">
                        <a href="{{ route('workflows.index') }}" class="sidebar-sublink settings-sub-item {{ request()->routeIs('workflows.*') ? 'active' : '' }}">
                            <i class="bi bi-signpost-split"></i><span>Workflows Approval</span>
                        </a>
                        <a href="{{ route('document-types.index') }}" class="sidebar-sublink settings-sub-item {{ request()->routeIs('document-types.*') ? 'active' : '' }}">
                            <i class="bi bi-file-earmark-text"></i><span>Document Types</span>
                        </a>
                        <a href="{{ route('statuses.index') }}" class="sidebar-sublink settings-sub-item {{ request()->routeIs('statuses.*') ? 'active' : '' }}">
                            <i class="bi bi-tags"></i><span>Master Status Dokumen</span>
                        </a>
                    </div>

                    {{-- GRUP 3: SISTEM & INTEGRASI --}}
                    <a href="#subSettingsSystem" class="settings-group-btn {{ $isSystemSettingsActive ? 'active-group' : '' }}" data-bs-toggle="collapse" aria-expanded="{{ $isSystemSettingsActive ? 'true' : 'false' }}">
                        <span><i class="bi bi-sliders me-2 text-warning"></i>Sistem &amp; Integrasi</span>
                        <i class="bi bi-chevron-down" style="font-size: 0.7rem;"></i>
                    </a>
                    <div class="collapse {{ $isSystemSettingsActive ? 'show' : '' }}" id="subSettingsSystem">
                        <a href="{{ route('system-settings.index') }}" class="sidebar-sublink settings-sub-item {{ request()->routeIs('system-settings.*') ? 'active' : '' }}">
                            <i class="bi bi-cpu"></i><span>System Settings</span>
                        </a>
                        <a href="{{ route('settings.mail.edit') }}" class="sidebar-sublink settings-sub-item {{ request()->routeIs('settings.mail.*') ? 'active' : '' }}">
                            <i class="bi bi-envelope-at"></i><span>Pengaturan Email (SMTP)</span>
                        </a>
                        <a href="{{ route('settings.google_sheet.index') }}" class="sidebar-sublink settings-sub-item {{ request()->routeIs('settings.google_sheet.*') ? 'active' : '' }}">
                            <i class="bi bi-file-earmark-spreadsheet"></i><span>Pengaturan Google Sheet</span>
                        </a>
                        <a href="{{ route('admin.backups.index') }}" class="sidebar-sublink settings-sub-item {{ request()->routeIs('admin.backups.*') ? 'active' : '' }}">
                            <i class="bi bi-hdd-stack"></i><span>Monitoring Backup</span>
                        </a>
                    </div>

                @endcan
            </div>
        </div>
        @endcan

    </div>
</aside>
