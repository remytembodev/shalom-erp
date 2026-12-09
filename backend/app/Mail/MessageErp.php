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
    /** Auteur de l'action (pour l'historique « Pour vous ») : rempli par Notifier::prevenir, jamais envoyé. */
    public ?int $auteurId = null;

    public function __construct(
        public string $sujet,
        public string $intro,
        public array $blocs = [],
        public ?string $lien = null,
        public ?string $texteLien = null,
        public ?string $pdf = null,
        public ?string $nomPdf = null,
    ) {}

    /** Objet de l'e-mail, suivi du nom de l'entreprise. */
    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->sujet.' — '.Erp::param('entreprise'));
    }

    /** Gabarits HTML et texte du message. */
    public function content(): Content
    {
        return new Content(view: 'emails.message', text: 'emails.message-texte');
    }

    /** PDF joint éventuel (devis, facture). */
    public function attachments(): array
    {
        return $this->pdf ? [Attachment::fromData(fn () => $this->pdf, $this->nomPdf)->withMime('application/pdf')] : [];
    }
}
