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
 * Mails an den Vermieter nach dem Rechnungsversand: Versandbericht (per E-Mail an Mieter versendete Rechnungen
 * und Kontrollabrechnungen der Pauschalmieter) oder Rechnungen zur persönlichen Übergabe,
 * jeweils als Tabelle und mit den PDFs im Anhang.
 */
class LandlordInvoicesMail extends Mailable
{
    public const REPORT = 'report';

    public const HANDOVER = 'handover';

    /** @var Collection<int, Settlement> Abrechnungen ohne Rechnung (Pauschale), nur im Versandbericht */
    public Collection $flat;

    /**
     * @param  Collection<int, Settlement>  $settlements
     * @param  array<int, array{settlement: Settlement, error: string}>  $failed  nicht versendete Rechnungen (nur Versandbericht)
     * @param  Collection<int, Settlement>|null  $flat
     */
    public function __construct(public string $kind, public Collection $settlements, public array $failed = [], ?Collection $flat = null)
    {
        $this->flat = $flat ?? new Collection;
    }

    public function envelope(): Envelope
    {
        $date = now()->format('d.m.Y');
        $count = $this->settlements->count();

        return new Envelope(subject: $this->kind === self::HANDOVER
            ? "Rechnungen zur persönlichen Übergabe vom $date ($count)"
            : "Versandbericht Rechnungen vom $date: $count per E-Mail versendet"
                .($this->failed ? ', '.count($this->failed).' fehlgeschlagen' : '')
                .($this->flat->isNotEmpty() ? ', '.$this->flat->count().' Abrechnungen ohne Rechnung' : ''));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.landlord-invoices', with: [
            'kind' => $this->kind,
            'settlements' => $this->settlements,
            'failed' => $this->failed,
            'flat' => $this->flat,
        ]);
    }

    public function attachments(): array
    {
        return $this->settlements->concat($this->flat)->map(fn (Settlement $settlement) => Attachment::fromData(
            fn () => app(PdfFactory::class)->invoices(collect([$settlement]))->content(),
            $settlement->pdfFilename(),
        )->withMime('application/pdf'))->all();
    }
}
