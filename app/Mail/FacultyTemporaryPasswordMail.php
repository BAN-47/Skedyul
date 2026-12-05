<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class FacultyTemporaryPasswordMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $name,
        public string $email,
        public string $temporaryPassword,
        public string $loginUrl,
        public bool $isPreview = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->isPreview
            ? 'SKEDYUL — Temporary Password Email Preview'
            : 'Your SKEDYUL faculty account is ready — sign-in details inside');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.faculty_temporary_password');
    }
}
