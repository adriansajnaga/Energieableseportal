@php
    $money = fn ($v) => '<span style="white-space:nowrap;">'.number_format((float) $v, 2, ',', '.').' €</span>';
    $kwh = fn ($v) => '<span style="white-space:nowrap;">'.number_format((float) $v, 0, ',', '.').' kWh</span>';
    // Senkrechte Striche würden die Markdown-Tabelle zerlegen.
    $cell = fn ($v) => e(str_replace('|', '/', (string) $v));
    $small = fn ($v) => '<br><span style="color:#718096;font-size:13px;">'.$cell($v).'</span>';
    $number = fn ($s) => '<span style="white-space:nowrap;">'.e($s->formattedNumber()).'</span>'.($s->type === \App\Enums\SettlementType::Cancellation ? ' (Storno)' : '');
    $period = fn ($s) => $s->starts_on->year === $s->ends_on->year
        ? $s->starts_on->format('d.m.').'–'.$s->ends_on->format('d.m.Y')
        : $s->starts_on->format('d.m.Y').'–'.$s->ends_on->format('d.m.Y');
@endphp
<x-mail::message>
@if ($kind === \App\Mail\LandlordInvoicesMail::HANDOVER)
# Rechnungen zur persönlichen Übergabe

Diese Mieter erhalten ihre Rechnung nicht per E-Mail. Bitte die angehängten Rechnungen ausdrucken und persönlich übergeben.

<x-mail::table>
| Mieter | Rechnungsnr. | Zeitraum | Betrag brutto |
|:--|:--|:--|--:|
@foreach ($settlements as $s)
| {!! $cell($s->tenant->name) !!}{!! $s->tenant->street ? $small($s->tenant->street) : '' !!} | {!! $number($s) !!} | {{ $period($s) }} | {!! $money($s->gross_amount) !!} |
@endforeach
| **Summe** | | | **{!! $money($settlements->sum('gross_amount')) !!}** |
</x-mail::table>
@else
# Versandbericht

@if ($settlements->isNotEmpty())
Folgende Rechnungen wurden per E-Mail an die Mieter versendet. Die Rechnungen sind angehängt.

<x-mail::table>
| Mieter / E-Mail | Versendet am | Rechnungsnr. | Zeitraum | Betrag brutto |
|:--|:--|:--|:--|--:|
@foreach ($settlements as $s)
| {!! $cell($s->tenant->name) !!}{!! $small($s->emailed_to) !!} | {{ $s->emailed_at?->format('d.m.Y H:i') }} | {!! $number($s) !!} | {{ $period($s) }} | {!! $money($s->gross_amount) !!} |
@endforeach
| **Summe** | | | | **{!! $money($settlements->sum('gross_amount')) !!}** |
</x-mail::table>
@elseif (! $failed)
Diesmal wurden keine Rechnungen per E-Mail an Mieter versendet.
@endif
@if ($failed)

**Nicht versendet** – diese Rechnungen bleiben offen und werden beim nächsten Versand erneut verschickt:

<x-mail::table>
| Mieter / E-Mail | Rechnungsnr. | Fehler |
|:--|:--|:--|
@foreach ($failed as $row)
| {!! $cell($row['settlement']->tenant->name) !!}{!! $small($row['settlement']->tenant->email) !!} | {!! $number($row['settlement']) !!} | {!! $cell(\Illuminate\Support\Str::limit($row['error'], 120)) !!} |
@endforeach
</x-mail::table>
@endif
@if ($flat->isNotEmpty())

**Abrechnungen ohne Rechnung (Pauschale)** – diese Mieter erhalten keine Rechnung. Zur Kontrolle sind die Kontrollabrechnungen angehängt.

<x-mail::table>
| Mieter / Zähler | Zeitraum | Verbrauch | Netto | Brutto |
|:--|:--|--:|--:|--:|
@foreach ($flat as $s)
| {!! $cell($s->tenant->name) !!}{!! $small($s->meterNumbers()) !!} | {{ $period($s) }} | {!! $kwh($s->billed_kwh) !!} | {!! $money($s->net_amount) !!} | {!! $money($s->gross_amount) !!} |
@endforeach
| **Summe** | | **{!! $kwh($flat->sum('billed_kwh')) !!}** | **{!! $money($flat->sum('net_amount')) !!}** | **{!! $money($flat->sum('gross_amount')) !!}** |
</x-mail::table>
@endif
@endif
</x-mail::message>
