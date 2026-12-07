<?php

namespace App\Mail;

use App\Models\Settlement;
use App\Pdf\PdfFactory;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/**
 * Mails an den Vermieter nach dem Rechnungsversand: Versandbericht (per E-Mail an Mieter versendete Rechnungen)
 * oder Rechnungen zur persönlichen Übergabe, jeweils als Tabelle und mit den Rechnungen als PDF im Anhang.
 */
class LandlordInvoicesMail extends Mailable
{
    public const REPORT = 'report';

    public const HANDOVER = 'handover';

    /**
     * @param  Collection<int, Settlement>  $settlements
     * @param  array<int, array{settlement: Settlement, error: string}>  $failed  nicht versendete Rechnungen (nur Versandbericht)
     */
    public function __construct(public string $kind, public Collection $settlements, public array $failed = []) {}

    public function envelope(): Envelope
    {
        $date = now()->format('d.m.Y');
        $count = $this->settlements->count();

        return new Envelope(subject: $this->kind === self::HANDOVER
            ? "Rechnungen zur persönlichen Übergabe vom $date ($count)"
            : "Versandbericht Rechnungen vom $date: $count per E-Mail versendet".($this->failed ? ', '.count($this->failed).' fehlgeschlagen' : ''));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.landlord-invoices', with: [
            'kind' => $this->kind,
            'settlements' => $this->settlements,
            'failed' => $this->failed,
        ]);
    }

    public function attachments(): array
    {
        return $this->settlements->map(fn (Settlement $settlement) => Attachment::fromData(
            fn () => app(PdfFactory::class)->invoices(collect([$settlement]))->content(),
            $settlement->pdfFilename(),
        )->withMime('application/pdf'))->all();
    }
}
