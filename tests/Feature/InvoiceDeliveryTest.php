<?php

use App\Enums\ReadingSource;
use App\Enums\SettlementType;
use App\Mail\InvoiceMail;
use App\Mail\LandlordInvoicesMail;
use App\Models\Reading;
use App\Models\Setting;
use App\Models\Settlement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InvoiceDispatcher;
use App\Services\SettlementService;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('username', 'admin')->first();
    $this->month = CarbonImmutable::parse(Settlement::max('period'));

    // Drei Mieter per E-Mail, die übrigen über den Vermieter (einer davon ganz ohne E-Mail-Adresse).
    $tenants = Tenant::orderBy('id')->get();
    $tenants->take(3)->each->update(['send_invoices_by_email' => true]);
    $tenants->last()->update(['email' => null]);
});

it('sends invoices to tenants by email, the rest to the landlord, and reports to the landlord', function () {
    Mail::fake();
    Setting::put('landlord_report_email', 'buero@example.com, chef@example.com');
    Setting::put('landlord_handover_email', 'uebergabe@example.com');

    $dispatcher = app(InvoiceDispatcher::class);
    $pending = $dispatcher->pending($this->month);
    $byEmail = $pending->filter(fn (Settlement $s) => $s->tenant->deliversByEmail())->count();
    $byLandlord = $pending->count() - $byEmail;

    expect($pending)->toHaveCount(Settlement::numbered()->count())
        ->and($byEmail)->toBeGreaterThan(0)
        ->and($byLandlord)->toBeGreaterThan(0);

    $result = $dispatcher->dispatch($this->month);

    expect($result)->toBe(['emailed' => $byEmail, 'handover' => $byLandlord, 'flat' => 0, 'errors' => []]);
    Mail::assertSent(InvoiceMail::class, $byEmail);
    Mail::assertSent(LandlordInvoicesMail::class, fn (LandlordInvoicesMail $mail) => $mail->kind === LandlordInvoicesMail::HANDOVER
        && $mail->hasTo('uebergabe@example.com') && count($mail->attachments()) === $byLandlord);
    Mail::assertSent(LandlordInvoicesMail::class, fn (LandlordInvoicesMail $mail) => $mail->kind === LandlordInvoicesMail::REPORT
        && $mail->hasTo('buero@example.com') && $mail->hasTo('chef@example.com') && count($mail->attachments()) === $byEmail);

    expect(Settlement::whereNotNull('emailed_at')->count())->toBe($byEmail)
        ->and(Settlement::whereNotNull('handover_at')->count())->toBe($byLandlord)
        ->and($dispatcher->pending($this->month))->toBeEmpty();
});

it('lists invoice number, tenant, period, amount and send time in the landlord report', function () {
    $sent = Settlement::numbered()->with('tenant')->orderBy('invoice_number')->take(2)->get();
    $sent->each->update(['emailed_at' => now(), 'emailed_to' => 'mieter@example.com']);

    $html = (new LandlordInvoicesMail(LandlordInvoicesMail::REPORT, $sent))->render();

    expect($html)->toContain($sent[0]->formattedNumber())
        ->toContain(e($sent[0]->tenant->name))
        ->toContain($sent[0]->starts_on->format('d.m.').'–'.$sent[0]->ends_on->format('d.m.Y'))
        ->toContain(number_format((float) $sent[0]->gross_amount, 2, ',', '.'))
        ->toContain(now()->format('d.m.Y H:i'))
        ->toContain('mieter@example.com');

    $handover = (new LandlordInvoicesMail(LandlordInvoicesMail::HANDOVER, $sent))->render();
    expect($handover)->toContain('persönlichen Übergabe')->toContain($sent[1]->formattedNumber());
});

it('sends the settlements of flat-rate tenants to the landlord with the report', function () {
    Mail::fake();
    Setting::put('landlord_report_email', 'buero@example.com');

    // Pauschalmieter (trotz E-Mail-Zustellung): nur Kontrollabrechnungen ohne Rechnungsnummer.
    $tenant = Tenant::orderBy('id')->first();
    $tenant->update(['issues_invoices' => false]);
    Settlement::where('tenant_id', $tenant->id)->where('type', SettlementType::Invoice)->update(['invoice_number' => null, 'invoice_date' => null]);
    $flat = Settlement::flatRate()->whereNull('cancelled_at')->count();
    expect($flat)->toBeGreaterThan(0);

    Volt::actingAs($this->admin)->test('settlements.index', ['month' => $this->month->format('Y-m')])
        ->assertSee(__('Kontrollabrechnung'))
        ->assertSee(__('nur an den Vermieter (Pauschale)'));

    $dispatcher = app(InvoiceDispatcher::class);
    expect($dispatcher->pending($this->month)->filter->isFlatRate())->toHaveCount($flat);

    $result = $dispatcher->dispatch($this->month);

    expect($result['flat'])->toBe($flat);
    Mail::assertNotSent(InvoiceMail::class, fn (InvoiceMail $mail) => $mail->hasTo($tenant->email));
    Mail::assertSent(LandlordInvoicesMail::class, fn (LandlordInvoicesMail $mail) => $mail->kind === LandlordInvoicesMail::REPORT
        && $mail->flat->count() === $flat
        && count($mail->attachments()) === $mail->settlements->count() + $flat
        && str_contains($mail->envelope()->subject, "$flat Abrechnungen ohne Rechnung"));

    expect(Settlement::flatRate()->whereNull('cancelled_at')->whereNull('handover_at')->count())->toBe(0)
        ->and($dispatcher->pending($this->month))->toBeEmpty();

    $flatSettlements = Settlement::flatRate()->with('tenant')->get();
    $html = (new LandlordInvoicesMail(LandlordInvoicesMail::REPORT, collect(), [], $flatSettlements))->render();

    expect($html)->toContain('Abrechnungen ohne Rechnung (Pauschale)')
        ->toContain('Diesmal wurden keine Rechnungen')
        ->toContain(e($tenant->name))
        ->toContain(number_format((float) $flatSettlements->sum('net_amount'), 2, ',', '.'))
        ->toContain('kWh');
});

it('sends nothing while a landlord address is missing', function () {
    Mail::fake();

    expect(fn () => app(InvoiceDispatcher::class)->dispatch($this->month))->toThrow(RuntimeException::class);

    Mail::assertNothingSent();
    expect(Settlement::whereNotNull('emailed_at')->orWhereNotNull('handover_at')->count())->toBe(0);
});

it('does not deliver cancelled invoices that were never sent', function () {
    $settlement = Settlement::numbered()->whereDate('period', $this->month->toDateString())->first();
    $cancellation = app(SettlementService::class)->cancel($settlement, $this->admin);

    $pending = app(InvoiceDispatcher::class)->pending($this->month)->modelKeys();

    expect($pending)->not->toContain($settlement->id)->not->toContain($cancellation->id);
});

it('sends the invoices from the settlement page', function () {
    Mail::fake();
    Setting::put('landlord_report_email', 'buero@example.com');

    Volt::actingAs($this->admin)->test('settlements.index', ['month' => $this->month->format('Y-m')])
        ->assertSee(__('Rechnungen versenden (:count)', ['count' => Settlement::numbered()->count()]))
        ->call('dispatchInvoices')
        ->assertHasNoErrors();

    // Ohne eigene Adresse für die Übergabe gehen diese Rechnungen an die Adresse des Versandberichts.
    Mail::assertSent(LandlordInvoicesMail::class, fn (LandlordInvoicesMail $mail) => $mail->kind === LandlordInvoicesMail::HANDOVER && $mail->hasTo('buero@example.com'));
    expect(app(InvoiceDispatcher::class)->pending($this->month))->toBeEmpty();
});

it('saves how a tenant receives invoices', function () {
    $tenant = Tenant::orderBy('id')->first();

    Volt::actingAs($this->admin)->test('tenants.index')
        ->call('edit', $tenant->id)
        ->assertSet('delivery', 'email')
        ->set('email', '')
        ->call('save')
        ->assertHasErrors('email')
        ->set('delivery', 'landlord')
        ->call('save')
        ->assertHasNoErrors();

    expect($tenant->fresh()->send_invoices_by_email)->toBeFalse();
});

it('stores one or more landlord addresses in the settings', function () {
    Volt::actingAs($this->admin)->test('admin.settings')
        ->set('values.landlord_report_email', 'kein-email')
        ->call('save')
        ->assertHasErrors('values.landlord_report_email')
        ->set('values.landlord_report_email', 'a@example.com; b@example.com')
        ->call('save')
        ->assertHasNoErrors();

    expect(Setting::get('landlord_report_email'))->toBe('a@example.com, b@example.com');
});

it('deletes all settlements and starts invoice numbers again at 1 in any month', function () {
    $first = CarbonImmutable::parse(Settlement::min('period'));
    $calculated = Reading::where('source', ReadingSource::System)->count();
    expect($calculated)->toBeGreaterThan(0);

    Volt::actingAs($this->admin)->test('settlements.index', ['month' => $first->format('Y-m')])
        ->call('openReset')
        ->assertSet('resetFrom', $first->format('Y-m'))
        ->assertSet('resetNextNumber', '1')
        ->set('resetConfirm', 'ja')
        ->call('resetSettlements')
        ->assertHasErrors('resetConfirm')
        ->set('resetConfirm', 'RESET')
        ->call('resetSettlements')
        ->assertHasNoErrors();

    expect(Settlement::count())->toBe(0)
        ->and(Reading::where('source', ReadingSource::System)->count())->toBe($calculated)
        ->and((int) Setting::get('invoice_counter'))->toBe(0);

    // Die berechneten Stände bleiben, also kann direkt der letzte Monat abgerechnet werden.
    $result = app(SettlementService::class)->settleAll($this->month, true, $this->admin);

    expect($result['settled'])->toBeGreaterThan(0)
        ->and((int) Settlement::min('invoice_number'))->toBe(1);
});

it('can also delete the calculated meter states, then months are settled again in order', function () {
    $first = CarbonImmutable::parse(Settlement::min('period'));
    $service = app(SettlementService::class);

    $service->resetFrom($first, 1, deleteCalculated: true);

    expect(Settlement::count())->toBe(0)
        ->and(Reading::where('source', ReadingSource::System)->count())->toBe(0)
        ->and($service->candidates($first)->filter->isReady())->not->toBeEmpty()
        ->and($service->candidates($this->month)->filter->isReady())->toBeEmpty();
});

it('keeps settlements before the chosen month and their invoice numbers', function () {
    $from = CarbonImmutable::parse(Settlement::query()->distinct()->orderBy('period')->pluck('period')[2]);
    $kept = Settlement::whereDate('period', '<', $from->toDateString())->count();
    $maxKept = (int) Settlement::whereDate('period', '<', $from->toDateString())->max('invoice_number');
    $service = app(SettlementService::class);

    expect(fn () => $service->resetFrom($from, $maxKept))->toThrow(RuntimeException::class);

    $service->resetFrom($from, $maxKept + 1);

    expect(Settlement::count())->toBe($kept)
        ->and($service->candidates($from)->filter->isReady())->not->toBeEmpty();

    $service->settleAll($from, true, $this->admin);

    expect((int) Settlement::whereDate('period', $from->toDateString())->min('invoice_number'))->toBe($maxKept + 1);
});
