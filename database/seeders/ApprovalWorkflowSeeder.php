<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ApprovalWorkflow;
use App\Models\ApprovalWorkflowStep;
use App\Models\User;
use Spatie\Permission\Models\Role;

class ApprovalWorkflowSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // ===================================================================
        // 1. PASTIKAN ROLE SUDAH ADA DI DATABASE
        // ===================================================================
        $roleSupervisor = Role::firstOrCreate(['name' => 'Supervisor', 'guard_name' => 'web']);
        $roleManager    = Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'web']);
        $roleDirektur   = Role::firstOrCreate(['name' => 'Direktur', 'guard_name' => 'web']);

        // ===================================================================
        // 2. CARI USER SPESIFIK BERDASARKAN NAMA
        // ===================================================================
        $danu     = User::where('name', 'like', '%Danu Marwanto%')->first();
        $arie     = User::where('name', 'like', '%Arie Kusumastuti%')->first();
        $resliana = User::where('name', 'like', '%Resliana Yosephine%')->first()
                    ?? User::where('name', 'like', '%Resliana%')->first();

        // Bersihkan matriks lama PO & OPEX yang masih memakai nama lama agar tidak dobel
        ApprovalWorkflow::whereIn('name', [
            'Matriks Persetujuan PO (Umum)',
            'Matriks Persetujuan PO (Danu - Arie - Resliana)',
            'Matriks OPEX (Umum)',
            'Matriks OPEX (Danu - Arie - Resliana)',
        ])->each(function ($wf) {
            $wf->steps()->delete();
            $wf->delete();
        });

        // ===================================================================
        // 3. MATRIKS PURCHASE REQUEST (PR) -> BERLAKU SEMUA DEVISI (DANU)
        // ===================================================================
        $workflowPR = ApprovalWorkflow::updateOrCreate(
            [
                'document_type' => 'App\Models\PurchaseRequest',
                'department_id' => null,
                'name'          => 'Matriks Persetujuan PR (Umum)',
            ],
            [
                'is_active' => true,
            ]
        );
        $workflowPR->steps()->delete();

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowPR->id,
            'step_order'           => 1,
            'role_id'              => $roleManager->id,
            'user_id'              => $danu ? $danu->id : null,
            'min_amount'           => 0,
        ]);

        // ===================================================================
        // 4A. MATRIKS PURCHASE ORDER (PO) - JALUR 1 (2 LAPIS)
        //     Urutan: Danu Marwanto -> Resliana Yosephine
        // ===================================================================
        $workflowPO1 = ApprovalWorkflow::updateOrCreate(
            [
                'document_type' => 'App\Models\PurchaseOrder',
                'department_id' => null,
                'name'          => 'Matriks Persetujuan PO (Danu - Resliana)',
            ],
            [
                'is_active' => true,
            ]
        );
        $workflowPO1->steps()->delete();

        // Lapis 1: Danu Marwanto
        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowPO1->id,
            'step_order'           => 1,
            'role_id'              => $roleManager->id,
            'user_id'              => $danu ? $danu->id : null,
            'min_amount'           => 0,
        ]);

        // Lapis 2: Resliana Yosephine
        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowPO1->id,
            'step_order'           => 2,
            'role_id'              => $roleDirektur->id,
            'user_id'              => $resliana ? $resliana->id : null,
            'min_amount'           => 0,
        ]);

        // ===================================================================
        // 4B. MATRIKS PURCHASE ORDER (PO) - JALUR 2 (2 LAPIS)
        //     Urutan: Arie Kusumastuti -> Resliana Yosephine
        // ===================================================================
        $workflowPO2 = ApprovalWorkflow::updateOrCreate(
            [
                'document_type' => 'App\Models\PurchaseOrder',
                'department_id' => null,
                'name'          => 'Matriks Persetujuan PO (Arie - Resliana)',
            ],
            [
                'is_active' => true,
            ]
        );
        $workflowPO2->steps()->delete();

        // Lapis 1: Arie Kusumastuti
        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowPO2->id,
            'step_order'           => 1,
            'role_id'              => $roleManager->id,
            'user_id'              => $arie ? $arie->id : null,
            'min_amount'           => 0,
        ]);

        // Lapis 2: Resliana Yosephine
        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowPO2->id,
            'step_order'           => 2,
            'role_id'              => $roleDirektur->id,
            'user_id'              => $resliana ? $resliana->id : null,
            'min_amount'           => 0,
        ]);

        // ===================================================================
        // 5A. MATRIKS BILLS OPEX - JALUR 1 (2 LAPIS)
        //     Urutan: Danu Marwanto -> Resliana Yosephine
        // ===================================================================
        $workflowOpex1 = ApprovalWorkflow::updateOrCreate(
            [
                'document_type' => 'App\Models\BillRequest',
                'department_id' => null,
                'name'          => 'Matriks OPEX (Danu - Resliana)',
            ],
            [
                'is_active' => true,
            ]
        );
        $workflowOpex1->steps()->delete();

        // Lapis 1: Danu Marwanto
        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowOpex1->id,
            'step_order'           => 1,
            'role_id'              => $roleManager->id,
            'user_id'              => $danu ? $danu->id : null,
            'min_amount'           => 0,
        ]);

        // Lapis 2: Resliana Yosephine
        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowOpex1->id,
            'step_order'           => 2,
            'role_id'              => $roleDirektur->id,
            'user_id'              => $resliana ? $resliana->id : null,
            'min_amount'           => 0,
        ]);

        // ===================================================================
        // 5B. MATRIKS BILLS OPEX - JALUR 2 (2 LAPIS)
        //     Urutan: Arie Kusumastuti -> Resliana Yosephine
        // ===================================================================
        $workflowOpex2 = ApprovalWorkflow::updateOrCreate(
            [
                'document_type' => 'App\Models\BillRequest',
                'department_id' => null,
                'name'          => 'Matriks OPEX (Arie - Resliana)',
            ],
            [
                'is_active' => true,
            ]
        );
        $workflowOpex2->steps()->delete();

        // Lapis 1: Arie Kusumastuti
        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowOpex2->id,
            'step_order'           => 1,
            'role_id'              => $roleManager->id,
            'user_id'              => $arie ? $arie->id : null,
            'min_amount'           => 0,
        ]);

        // Lapis 2: Resliana Yosephine
        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowOpex2->id,
            'step_order'           => 2,
            'role_id'              => $roleDirektur->id,
            'user_id'              => $resliana ? $resliana->id : null,
            'min_amount'           => 0,
        ]);

        // ===================================================================
        // 6. MATRIKS IMPORT MASTER ITEM (Katalog Barang)
        // ===================================================================
        $workflowItemImport = ApprovalWorkflow::updateOrCreate(
            ['document_type' => 'App\Models\ItemImportBatch', 'department_id' => null],
            ['name' => 'Persetujuan Master Item', 'is_active' => true]
        );
        $workflowItemImport->steps()->delete();

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowItemImport->id,
            'step_order'           => 1,
            'role_id'              => $roleManager->id,
            'min_amount'           => 0,
        ]);

        // ===================================================================
        // 7. MATRIKS IMPORT FIXED ASSET (Buku Aset)
        // ===================================================================
        $workflowAssetImport = ApprovalWorkflow::updateOrCreate(
            ['document_type' => 'App\Models\FixedAssetImportBatch', 'department_id' => null],
            ['name' => 'Persetujuan Import Aset', 'is_active' => true]
        );
        $workflowAssetImport->steps()->delete();

        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowAssetImport->id,
            'step_order'           => 1,
            'role_id'              => $roleManager->id,
            'min_amount'           => 0,
        ]);

        // ===================================================================
        // 8. MATRIKS STOCK OPNAME (Penyesuaian Saldo Fisik Gudang)
        // ===================================================================
        $workflowOpname = ApprovalWorkflow::updateOrCreate(
            [
                'document_type' => 'App\Models\StockOpname',
                'department_id' => null,
            ],
            [
                'name'      => 'Matriks Persetujuan Stock Opname',
                'is_active' => true,
            ]
        );
        $workflowOpname->steps()->delete();

        // Lapis 1: SPV Gudang wajib periksa (Berapapun nominal selisihnya)
        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowOpname->id,
            'step_order'           => 1,
            'role_id'              => $roleSupervisor->id,
            'min_amount'           => 0,
        ]);

        // Lapis 2: Manager baru akan dimintai approval jika selisihnya di atas Rp 5.000.000
        ApprovalWorkflowStep::create([
            'approval_workflow_id' => $workflowOpname->id,
            'step_order'           => 2,
            'role_id'              => $roleManager->id,
            'min_amount'           => 5000000,
        ]);

        if (!$danu)     $this->command->warn('⚠️ User "Danu Marwanto" tidak ditemukan di database.');
        if (!$arie)     $this->command->warn('⚠️ User "Arie Kusumastuti" tidak ditemukan di database.');
        if (!$resliana) $this->command->warn('⚠️ User "Resliana Yosephine" tidak ditemukan di database.');

        $this->command->info('✅ Matriks 2 Lapis (Danu -> Resliana & Arie -> Resliana) untuk PO dan Bills OPEX berhasil di-deploy!');
    }
}
