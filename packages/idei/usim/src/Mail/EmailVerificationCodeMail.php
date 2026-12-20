<?php

declare(strict_types=1);

namespace Idei\Usim\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EmailVerificationCodeMail extends UsimMailable
{
    public function __construct(
        public readonly string $code,
        public readonly int $expiresMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Código de verificación ({$this->code}) - {$this->resolveAppName()}",
        );
    }

    public function content(): Content
    {
        return $this->vendorFirstContent('verify-email-code', 'usim::emails.verify-email-code', [
            'code' => $this->code,
            'expiresMinutes' => $this->expiresMinutes,
        ]);
    }
}
