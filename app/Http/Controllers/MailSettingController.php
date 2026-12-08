<?php

namespace App\Http\Controllers;

use App\Models\MailSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class MailSettingController extends Controller
{
    public function edit()
    {
        $setting = MailSetting::first() ?? new MailSetting([
            'host'       => 'smtp.gmail.com',
            'port'       => 587,
            'encryption' => 'tls',
            'from_name'  => 'Procurement System',
        ]);

        return view('settings.mail', compact('setting'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'host'         => 'required|string',
            'port'         => 'required|integer',
            'encryption'   => 'required|in:tls,ssl',
            'username'     => 'required|email',
            'password'     => 'nullable|string',
            'from_address' => 'nullable|email',
            'from_name'    => 'required|string|max:100',
        ]);

        $setting = MailSetting::first() ?? new MailSetting();
        $setting->is_enabled   = $request->boolean('is_enabled');
        $setting->host         = $request->host;
        $setting->port         = $request->port;
        $setting->encryption   = $request->encryption;
        $setting->username     = $request->username;
        $setting->from_address = $request->from_address ?: $request->username;
        $setting->from_name    = $request->from_name;

        if ($request->filled('password')) {
            $setting->password = $request->password;
        }

        $setting->save();

        return back()->with('success', 'Konfigurasi Email Gmail berhasil disimpan.');
    }

    public function sendTest(Request $request)
    {
        $request->validate(['test_email' => 'required|email']);

        if (!MailSetting::applyRuntimeConfig()) {
            return back()->with('error', 'Aktifkan notifikasi dan lengkapi akun Gmail & App Password terlebih dahulu.');
        }

        try {
            $payload = [
                'subject'        => '[Test Koneksi] Konfigurasi Email Gmail Berhasil',
                'module_label'   => 'SYSTEM TEST',
                'headline'       => 'Koneksi SMTP Gmail Berhasil Terhubung',
                'header_color'   => '#16a34a',
                'recipient_name' => auth()->user()->name,
                'message'        => 'Selamat! Sistem Procurement sudah terhubung dengan akun Gmail Anda tanpa konfigurasi .env.',
                'doc_number'     => 'TEST-SMTP-001',
                'requester_name' => auth()->user()->name,
                'status_label'   => 'CONNECTED',
                'status_color'   => '#16a34a',
                'action_url'     => route('dashboard'),
            ];

            // Kirim langsung (synchronous) tanpa melewati ShouldQueue agar langsung menguji koneksi Gmail
            Mail::send('emails.workflow_notification', ['payload' => $payload], function ($message) use ($request, $payload) {
                $message->to($request->test_email)
                        ->subject($payload['subject']);
            });

            return back()->with('success', "Email uji coba berhasil dikirim langsung ke {$request->test_email}.");
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal mengirim email uji coba: ' . $e->getMessage());
        }
    }
}