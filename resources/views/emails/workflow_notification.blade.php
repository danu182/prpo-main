<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $payload['subject'] }}</title>
</head>
<body style="margin:0; padding:0; background-color:#f1f5f9; font-family:'Segoe UI', Arial, sans-serif; color:#1e293b;">
    <table width="100%" cellpadding="0" cellspacing="0" style="padding: 24px 12px;">
        <tr>
            <td align="center">
                <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px; width:100%; background:#ffffff; border-radius:14px; overflow:hidden; box-shadow:0 4px 12px rgba(15,23,42,0.06);">
                    {{-- HEADER --}}
                    <tr>
                        <td style="background:{{ $payload['header_color'] ?? '#2563eb' }}; padding:22px 28px; color:#ffffff;">
                            <div style="font-size:12px; text-transform:uppercase; letter-spacing:1px; opacity:0.85; font-weight:bold;">
                                {{ $payload['module_label'] }}
                            </div>
                            <div style="font-size:20px; font-weight:bold; margin-top:4px;">
                                {{ $payload['headline'] }}
                            </div>
                        </td>
                    </tr>

                    {{-- BODY --}}
                    <tr>
                        <td style="padding:26px 28px;">
                            <p style="margin:0 0 14px; font-size:14px;">
                                Halo <strong>{{ $payload['recipient_name'] }}</strong>,
                            </p>
                            <p style="margin:0 0 20px; font-size:14px; line-height:1.6; color:#475569;">
                                {{ $payload['message'] }}
                            </p>

                            {{-- RINGKASAN DOKUMEN --}}
                            <table width="100%" cellpadding="10" cellspacing="0" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; font-size:13px; margin-bottom:22px;">
                                <tr>
                                    <td width="38%" style="color:#64748b; border-bottom:1px solid #e2e8f0;">Nomor Dokumen</td>
                                    <td style="font-weight:bold; color:#0f172a; border-bottom:1px solid #e2e8f0;">{{ $payload['doc_number'] }}</td>
                                </tr>
                                <tr>
                                    <td style="color:#64748b; border-bottom:1px solid #e2e8f0;">Pembuat Pengajuan</td>
                                    <td style="font-weight:bold; color:#0f172a; border-bottom:1px solid #e2e8f0;">{{ $payload['requester_name'] }}</td>
                                </tr>
                                @if(!empty($payload['amount_text']))
                                <tr>
                                    <td style="color:#64748b; border-bottom:1px solid #e2e8f0;">Nilai / Keterangan</td>
                                    <td style="font-weight:bold; color:#0f172a; border-bottom:1px solid #e2e8f0;">{{ $payload['amount_text'] }}</td>
                                </tr>
                                @endif
                                <tr>
                                    <td style="color:#64748b; border-bottom:1px solid #e2e8f0;">Status Saat Ini</td>
                                    <td style="font-weight:bold; color:{{ $payload['status_color'] ?? '#2563eb' }}; border-bottom:1px solid #e2e8f0;">
                                        {{ $payload['status_label'] }}
                                    </td>
                                </tr>
                                @if(!empty($payload['current_approver']))
                                <tr>
                                    <td style="color:#64748b;">Posisi Antrean Saat Ini</td>
                                    <td style="font-weight:bold; color:#0f172a;">{{ $payload['current_approver'] }}</td>
                                </tr>
                                @endif
                            </table>

                            @if(!empty($payload['reason']))
                            <div style="background:#fef2f2; border-left:4px solid #dc2626; padding:12px 14px; border-radius:6px; margin-bottom:22px; font-size:13px; color:#991b1b;">
                                <strong>Alasan Penolakan:</strong><br>{{ $payload['reason'] }}
                            </div>
                            @endif

                            {{-- TOMBOL CTA --}}
                            <div style="text-align:center; margin:26px 0 8px;">
                                <a href="{{ $payload['action_url'] }}" style="display:inline-block; background:#2563eb; color:#ffffff; text-decoration:none; font-weight:bold; font-size:14px; padding:12px 28px; border-radius:999px;">
                                    Buka Detail Dokumen &rarr;
                                </a>
                            </div>
                        </td>
                    </tr>

                    {{-- FOOTER --}}
                    <tr>
                        <td style="background:#f8fafc; padding:16px 28px; border-top:1px solid #e2e8f0; font-size:11px; color:#94a3b8; text-align:center;">
                            Email ini dikirim otomatis oleh sistem. Anda dapat mengatur preferensi notifikasi email pada menu <strong>Profil Saya</strong>.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
