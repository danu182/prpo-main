@extends('layouts.app')

@section('content')
<div class="pb-5 container-fluid">

    {{-- HEADER --}}
    <div class="mb-4 d-flex justify-content-between align-items-center">
        <div>
            <h3 class="mb-1 fw-bold text-dark">
                <i class="bi bi-pencil-square me-2 text-warning"></i> Edit Departemen
            </h3>
            <nav aria-label="breadcrumb">
                <ol class="mb-0 breadcrumb small">
                    <li class="breadcrumb-item">
                        <a href="{{ route('departments.index') }}" class="text-decoration-none">Master Departemen</a>
                    </li>
                    <li class="breadcrumb-item">
                        <a href="{{ route('departments.show', $department) }}" class="text-decoration-none">{{ $department->code }}</a>
                    </li>
                    <li class="breadcrumb-item active fw-bold" aria-current="page">Edit</li>
                </ol>
            </nav>
        </div>
        <a href="{{ route('departments.index') }}" class="px-4 border shadow-sm btn btn-light rounded-pill">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    @if ($errors->any())
        <div class="mb-4 border-0 shadow-sm alert alert-danger rounded-4">
            <div class="mb-1 fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i>Terdapat Kesalahan:</div>
            <ul class="mb-0 small">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row">
        <div class="col-xl-6 col-lg-8">
            <div class="border-0 shadow-sm card rounded-4">
                <div class="py-3 bg-white card-header border-bottom">
                    <h6 class="mb-0 fw-bold text-dark">
                        <i class="bi bi-diagram-3 me-2 text-primary"></i> Form Perubahan Data Divisi
                    </h6>
                </div>
                <form action="{{ route('departments.update', $department) }}" method="POST">
                    @csrf
                    @method('PUT')

                    <div class="p-4 card-body">
                        <div class="mb-3">
                            <label for="code" class="form-label small fw-bold text-muted text-uppercase">
                                Kode Departemen <span class="text-danger">*</span>
                            </label>
                            <input type="text"
                                   name="code"
                                   id="code"
                                   maxlength="10"
                                   class="form-control fw-bold text-uppercase font-monospace @error('code') is-invalid @enderror"
                                   value="{{ old('code', $department->code) }}"
                                   placeholder="Contoh: IT, FIN, HRD"
                                   required>
                            @error('code')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="name" class="form-label small fw-bold text-muted text-uppercase">
                                Nama Departemen <span class="text-danger">*</span>
                            </label>
                            <input type="text"
                                   name="name"
                                   id="name"
                                   class="form-control fw-semibold @error('name') is-invalid @enderror"
                                   value="{{ old('name', $department->name) }}"
                                   placeholder="Contoh: IT & WEB"
                                   required>
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="pt-2 mb-0 form-check form-switch">
                            <input class="form-check-input"
                                   type="checkbox"
                                   role="switch"
                                   name="is_active"
                                   id="is_active"
                                   value="1"
                                   {{ old('is_active', $department->is_active) ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold text-dark" for="is_active">
                                Status Departemen Aktif
                            </label>
                        </div>
                    </div>

                    <div class="gap-2 px-4 py-3 bg-light card-footer border-top d-flex justify-content-end rounded-bottom-4">
                        <a href="{{ route('departments.index') }}" class="px-4 border btn btn-white rounded-pill">
                            Batal
                        </a>
                        <button type="submit" class="px-4 shadow-sm btn btn-warning fw-bold text-dark rounded-pill">
                            <i class="bi bi-save2 me-1"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
