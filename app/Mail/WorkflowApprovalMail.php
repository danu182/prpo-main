<?php

namespace App\Mail;

use App\Models\MailSetting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class WorkflowApprovalMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public array $payload;
    public int $tries = 3;
    public int $backoff = 10;

    public function __construct(array $payload)
    {
        $this->payload = $payload;
    }

    public function build()
    {
        // Wajib dipanggil di sini karena queue worker melewati __construct() saat unserialize
        MailSetting::applyRuntimeConfig();

        return $this->mailer('smtp')
                    ->subject($this->payload['subject'])
                    ->view('emails.workflow_notification');
    }
}