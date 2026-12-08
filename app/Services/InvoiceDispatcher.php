<?php

namespace App\Services;

use App\Enums\SettlementType;
use App\Mail\LandlordInvoicesMail;
use App\Models\Settlement;
use App\Support\MailSettings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

/**
 * Versand aller noch nicht zugestellten Rechnungen: per E-Mail an Mieter mit E-Mail-Zustellung,
 * die übrigen an den Vermieter zur persönlichen Übergabe. Danach erhält der Vermieter einen
 * Versandbericht mit den per E-Mail versendeten Rechnungen und den Kontrollabrechnungen
 * der Pauschalmieter (Abrechnungen ohne Rechnung).
 */
class InvoiceDispatcher
{
    /** Zustellwege, siehe route(). */
    public const EMAIL = 'email';

    public const HANDOVER = 'handover';

    public const FLAT = 'flat';

    public function __construct(private InvoiceMailer $mailer) {}

    /**
     * Rechnungen mit Nummer und Abrechnungen von Pauschalmietern bis einschließlich des Monats,
     * die weder per E-Mail versendet noch dem Vermieter geschickt wurden.
     *
     * @return Collection<int, Settlement>
     */
    public function pending(CarbonInterface $upTo): Collection
    {
        return Settlement::query()
            ->where(fn (Builder $q) => $q->numbered()->orWhere(fn (Builder $q) => $q->flatRate()))
            ->whereNull('emailed_at')
            ->whereNull('handover_at')
            ->whereDate('period', '<=', CarbonImmutable::parse($upTo)->endOfMonth()->toDateString())
            ->with(['tenant', 'cancels'])
            // Rechnungen nach Nummer, danach die Abrechnungen ohne Rechnung nach Monat.
            ->orderByRaw('invoice_number is null')
            ->orderBy('invoice_number')
            ->orderBy('period')
            ->orderBy('tenant_id')
            ->get()
            // Stornierte Rechnungen nicht mehr zustellen, Stornorechnungen nur zu bereits zugestellten Rechnungen.
            ->reject(fn (Settlement $s) => $s->isCancelled())
            ->reject(fn (Settlement $s) => $s->type === SettlementType::Cancellation && ! $s->cancels?->isDelivered())
            ->values();
    }

    /** Zustellweg: E-Mail an den Mieter, persönliche Übergabe durch den Vermieter oder nur Versandbericht (Pauschale). */
    public function route(Settlement $settlement): string
    {
        return match (true) {
            $settlement->isFlatRate() => self::FLAT,
            $settlement->tenant->deliversByEmail() => self::EMAIL,
            default => self::HANDOVER,
        };
    }

    /**
     * Fehlende Empfängeradressen des Vermieters für die anstehenden Rechnungen (leer = alles bereit).
     *
     * @param  Collection<int, Settlement>  $pending
     * @return array<int, string>
     */
    public function problems(Collection $pending): array
    {
        $problems = [];

        if ($pending->contains(fn (Settlement $s) => $this->route($s) !== self::HANDOVER) && ! MailSettings::addresses('landlord_report_email')) {
            $problems[] = __('In den Einstellungen fehlt die E-Mail-Adresse des Vermieters für den Versandbericht.');
        }

        if ($pending->contains(fn (Settlement $s) => $this->route($s) === self::HANDOVER) && ! $this->handoverAddresses()) {
            $problems[] = __('In den Einstellungen fehlt die E-Mail-Adresse des Vermieters für Rechnungen zur persönlichen Übergabe.');
        }

        return $problems;
    }

    /** @return array<int, string> */
    public function handoverAddresses(): array
    {
        return MailSettings::addresses('landlord_handover_email') ?: MailSettings::addresses('landlord_report_email');
    }

    /**
     * @return array{emailed: int, handover: int, flat: int, errors: array<int, string>}
     */
    public function dispatch(CarbonInterface $upTo): array
    {
        $pending = $this->pending($upTo);

        if ($problems = $this->problems($pending)) {
            throw new RuntimeException(implode(' ', $problems));
        }

        $byRoute = $pending->groupBy(fn (Settlement $s) => $this->route($s));
        $byEmail = $byRoute->get(self::EMAIL, collect());
        $byLandlord = $byRoute->get(self::HANDOVER, collect());
        $flat = $byRoute->get(self::FLAT, collect());
        $sent = collect();
        $failed = [];
        $errors = [];

        foreach ($byEmail as $settlement) {
            try {
                $this->mailer->send($settlement, $settlement->tenant->email);
                $sent->push($settlement);
            } catch (Throwable $e) {
                report($e);
                $failed[] = ['settlement' => $settlement, 'error' => $e->getMessage()];
                $errors[] = __('Rechnung :number an :email: :message', [
                    'number' => $settlement->formattedNumber(), 'email' => $settlement->tenant->email, 'message' => $e->getMessage(),
                ]);
            }
        }

        $handedOver = 0;

        if ($byLandlord->isNotEmpty()) {
            try {
                Mail::to($this->handoverAddresses())->sendNow(new LandlordInvoicesMail(LandlordInvoicesMail::HANDOVER, $byLandlord->values()));
                $byLandlord->each->update(['handover_at' => now()]);
                $handedOver = $byLandlord->count();
            } catch (Throwable $e) {
                report($e);
                $errors[] = __('Rechnungen zur Übergabe an den Vermieter: :message', ['message' => $e->getMessage()]);
            }
        }

        $reported = 0;

        if ($sent->isNotEmpty() || $failed || $flat->isNotEmpty()) {
            try {
                Mail::to(MailSettings::addresses('landlord_report_email'))
                    ->sendNow(new LandlordInvoicesMail(LandlordInvoicesMail::REPORT, $sent, $failed, $flat->values()));
                // Kontrollabrechnungen gelten mit dem Versandbericht als an den Vermieter gesendet.
                $flat->each->update(['handover_at' => now()]);
                $reported = $flat->count();
            } catch (Throwable $e) {
                report($e);
                $errors[] = __('Versandbericht an den Vermieter: :message', ['message' => $e->getMessage()]);
            }
        }

        return ['emailed' => $sent->count(), 'handover' => $handedOver, 'flat' => $reported, 'errors' => $errors];
    }
}
