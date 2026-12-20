<?php

declare(strict_types=1);

namespace Idei\Usim\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class EmailChangedNoticeMail extends UsimMailable
{
    public function __construct(
        public readonly string $userName,
        public readonly string $newEmail,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Cambio de dirección de correo - {$this->resolveAppName()}",
        );
    }

    public function content(): Content
    {
        return $this->vendorFirstContent('email-changed-notice', 'usim::emails.email-changed-notice', [
            'userName' => $this->userName,
            'newEmail' => $this->newEmail,
        ]);
    }
}
