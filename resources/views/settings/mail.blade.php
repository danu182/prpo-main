@extends('layouts.app')

@section('content')
<div class="py-4 container-fluid">
    <div class="mb-4">
        <h4 class="mb-1 fw-bold text-dark"><i class="bi bi-envelope-at-fill me-2 text-primary"></i>Pengaturan Email Notifikasi (Gmail SMTP)</h4>
        <p class="mb-0 text-muted small">Kelola akun Gmail pengirim notifikasi approval secara langsung dari sistem tanpa mengubah file <code>.env</code>.</p>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="border-0 shadow-sm card rounded-4">
                <div class="p-4 card-body">
                    <form action="{{ route('settings.mail.update') }}" method="POST">
                        @csrf
                        <div class="p-3 mb-4 border d-flex justify-content-between align-items-center bg-light rounded-3">
                            <div>
                                <div class="fw-bold text-dark">Status Pengiriman Email Global</div>
                                <small class="text-muted">Matikan sakelar ini untuk menghentikan sementara seluruh notifikasi email.</small>
                            </div>
                            <div class="mb-0 form-check form-switch fs-4">
                                <input class="form-check-input" type="checkbox" name="is_enabled" value="1" {{ $setting->is_enabled ? 'checked' : '' }}>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">SMTP Host</label>
                                <input type="text" name="host" class="form-control" value="{{ old('host', $setting->host ?? 'smtp.gmail.com') }}" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Port</label>
                                <input type="number" name="port" class="form-control" value="{{ old('port', $setting->port ?? 587) }}" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Enkripsi</label>
                                <select name="encryption" class="form-select">
                                    <option value="tls" {{ ($setting->encryption ?? 'tls') === 'tls' ? 'selected' : '' }}>TLS (587)</option>
                                    <option value="ssl" {{ ($setting->encryption ?? '') === 'ssl' ? 'selected' : '' }}>SSL (465)</option>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Alamat Email Gmail <span class="text-danger">*</span></label>
                                <input type="email" name="username" class="form-control" placeholder="notifikasi@gmail.com" value="{{ old('username', $setting->username) }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">App Password Gmail (16 Digit)</label>
                                <input type="password" name="password" class="form-control" placeholder="{{ $setting->password ? '•••••••••••••••• (Kosongkan jika tidak diubah)' : 'xxxx xxxx xxxx xxxx' }}">
                                <small class="text-muted" style="font-size:0.7rem;">Buat di Akun Google &rarr; Keamanan &rarr; Verifikasi 2 Langkah &rarr; Sandi Aplikasi.</small>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Nama Pengirim (From Name)</label>
                                <input type="text" name="from_name" class="form-control" value="{{ old('from_name', $setting->from_name ?? 'Procurement System') }}" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Email Balasan (From Address)</label>
                                <input type="email" name="from_address" class="form-control" value="{{ old('from_address', $setting->from_address) }}" placeholder="Sama dengan akun Gmail">
                            </div>
                        </div>

                        <div class="mt-4 text-end">
                            <button type="submit" class="px-4 btn btn-primary rounded-pill fw-bold">
                                <i class="bi bi-save me-1"></i> Simpan Konfigurasi Gmail
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- KARTU TEST KIRIM EMAIL --}}
        <div class="col-lg-5">
            <div class="border-0 shadow-sm card rounded-4">
                <div class="p-4 card-body">
                    <h6 class="mb-2 fw-bold text-dark"><i class="bi bi-send-check me-2 text-success"></i>Uji Coba Pengiriman Email</h6>
                    <p class="mb-3 small text-muted">Pastikan konfigurasi sudah disimpan terlebih dahulu sebelum melakukan pengetesan.</p>
                    <form action="{{ route('settings.mail.test') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Kirim Email Test Ke:</label>
                            <input type="email" name="test_email" class="form-control" value="{{ auth()->user()->email }}" required>
                        </div>
                        <button type="submit" class="btn btn-success w-100 rounded-pill fw-bold">
                            <i class="bi bi-envelope-paper me-1"></i> Kirim Email Test Sekarang
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
