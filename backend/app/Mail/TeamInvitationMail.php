<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TeamInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $inviteeName,
        public string $companyName,
        public string $roleDisplay,
        public string $loginUrl
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Undangan Bergabung ke Workspace {$this->companyName} di AwakAi"
        );
    }

    public function content(): Content
    {
        $name = e($this->inviteeName);
        $company = e($this->companyName);
        $role = e($this->roleDisplay);
        $url = e($this->loginUrl);

        return new Content(
            htmlString: <<<HTML
<div style="font-family:sans-serif;max-width:560px;margin:0 auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px;">
  <h2 style="color:#15803d;margin-top:0;">Selamat Bergabung di AwakAi</h2>
  <p>Halo <strong>{$name}</strong>,</p>
  <p>Anda telah ditambahkan ke workspace <strong>{$company}</strong> dengan peran <strong>{$role}</strong>.</p>
  <p style="margin:20px 0;">
    <a href="{$url}" style="background:#16a34a;color:#ffffff;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:bold;">Masuk ke AwakAi</a>
  </p>
  <p style="font-size:12px;color:#64748b;">Jika ini akun baru, gunakan fitur Lupa Kata Sandi pada halaman login untuk mengatur kata sandi pribadi Anda.</p>
</div>
HTML
        );
    }
}
