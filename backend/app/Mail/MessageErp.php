<?php

namespace App\Mail;

use App\Support\Erp;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** E-mail de l'ERP : un titre, des blocs de lignes, un lien et éventuellement une pièce jointe PDF. */
class MessageErp extends Mailable
{
    /**
     * @param  array<string, array<int, string>>  $blocs  titre de section => lignes
     */
    public function __construct(
        public string $sujet,
        public string $intro,
        public array $blocs = [],
        public ?string $lien = null,
        public ?string $texteLien = null,
        public ?string $pdf = null,
        public ?string $nomPdf = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->sujet.' — '.Erp::param('entreprise'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.message', text: 'emails.message-texte');
    }

    public function attachments(): array
    {
        return $this->pdf ? [Attachment::fromData(fn () => $this->pdf, $this->nomPdf)->withMime('application/pdf')] : [];
    }
}
