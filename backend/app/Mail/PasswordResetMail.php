<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $userName,
        public string $resetToken,
        public string $resetUrl
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Pemulihan Kata Sandi Akun AwakAi Anda'
        );
    }

    public function content(): Content
    {
        $escapedName = e($this->userName);
        $escapedToken = e($this->resetToken);
        $escapedUrl = e($this->resetUrl);

        return new Content(
            htmlString: <<<HTML
<div style="font-family:sans-serif;max-width:560px;margin:0 auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px;">
  <h2 style="color:#15803d;margin-top:0;">Pemulihan Kata Sandi AwakAi</h2>
  <p>Halo <strong>{$escapedName}</strong>,</p>
  <p>Kami menerima permintaan untuk mengatur ulang kata sandi akun AwakAi Anda. Gunakan tautan atau token di bawah ini (berlaku 60 menit):</p>
  <p style="margin:20px 0;">
    <a href="{$escapedUrl}" style="background:#16a34a;color:#ffffff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">Reset Kata Sandi</a>
  </p>
  <p style="font-size:13px;color:#475569;">Token Reset: <code style="background:#f1f5f9;padding:4px 8px;border-radius:4px;">{$escapedToken}</code></p>
  <p style="font-size:12px;color:#94a3b8;">Jika Anda tidak meminta pemulihan kata sandi, abaikan email ini.</p>
</div>
HTML
        );
    }
}
