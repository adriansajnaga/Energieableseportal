@php
    $money = fn ($v) => round((float) $v, 2) != 0 ? number_format((float) $v, 2, ',', '.') : '–';
    $kwh = fn ($v) => (int) $v !== 0 ? number_format((int) $v, 0, ',', '.') : '–';
    $monthName = fn (string $key) => \Carbon\Carbon::createFromFormat('!Y-m', $key)->locale('de')->isoFormat('MMMM');
    $place = trim((string) preg_replace('/^\d{4,5}\s*/', '', (string) $landlord['city']));
    // Spalte "noch nicht in Rechnung gestellt" nur, wenn es im Jahr solche Monate gibt.
    $hasOpen = $total['open']['kwh'] !== 0 || round($total['open']['net'], 2) != 0;
    $w = $hasOpen
        ? ['month' => 10, 'kwh' => 8, 'net' => 10, 'gross' => 10, 'flat_net' => 13, 'all_kwh' => 9, 'all_net' => 14]
        : ['month' => 14, 'kwh' => 10, 'net' => 13, 'gross' => 13, 'flat_net' => 13, 'all_kwh' => 12, 'all_net' => 15];
    // Vergleich mit dem Versorger nur für Monate, in denen eine Versorgerrechnung erfasst ist.
    $covered = $months->filter(fn (array $m) => $m['supplier']['kwh'] > 0);
    $supplierKwh = (int) $covered->sum('supplier.kwh');
    $uncovered = $supplierKwh - (int) $covered->sum('all.kwh');
@endphp
<table cellspacing="0" cellpadding="0" border="0">
    <tr><td align="right">{{ $place !== '' ? $place.', ' : '' }}{{ $date->format('d.m.Y') }}</td></tr>
</table>
<br>
<span style="font-size:14pt;font-weight:bold;">Jahresauswertung Stromabrechnung {{ $year }}</span>
<br><br>
<table cellspacing="0" cellpadding="1" border="0">
    <tr><td width="22%">Zeitraum:</td><td width="78%">01.01.{{ $year }} – 31.12.{{ $year }}</td></tr>
    @if (trim((string) $site) !== '')
        <tr><td>Verbrauchsstelle:</td><td>{{ str_replace("\n", ', ', trim((string) $site)) }}</td></tr>
    @endif
</table>
<br><br>
<table cellspacing="0" cellpadding="3" border="0.5" style="font-size:8pt;">
    <tr style="background-color:#e8f5e9;">
        <td rowspan="2" width="{{ $w['month'] }}%"><b>Monat</b></td>
        <td colspan="3" width="{{ $w['kwh'] + $w['net'] + $w['gross'] }}%" align="center"><b>In Rechnung gestellt</b></td>
        <td colspan="2" width="{{ $w['kwh'] + $w['flat_net'] }}%" align="center"><b>Verbrauch ohne Rechnung</b></td>
        @if ($hasOpen)
            <td colspan="2" width="{{ $w['kwh'] + $w['net'] }}%" align="center"><b>noch nicht berechnet</b></td>
        @endif
        <td colspan="2" width="{{ $w['all_kwh'] + $w['all_net'] }}%" align="center"><b>Gesamt</b></td>
    </tr>
    <tr style="background-color:#e8f5e9;">
        <td width="{{ $w['kwh'] }}%" align="right">kWh</td>
        <td width="{{ $w['net'] }}%" align="right">netto €</td>
        <td width="{{ $w['gross'] }}%" align="right">brutto €</td>
        <td width="{{ $w['kwh'] }}%" align="right">kWh</td>
        <td width="{{ $w['flat_net'] }}%" align="right">Kosten netto €</td>
        @if ($hasOpen)
            <td width="{{ $w['kwh'] }}%" align="right">kWh</td>
            <td width="{{ $w['net'] }}%" align="right">netto €</td>
        @endif
        <td width="{{ $w['all_kwh'] }}%" align="right">kWh</td>
        <td width="{{ $w['all_net'] }}%" align="right">netto €</td>
    </tr>
    @foreach ($months as $key => $m)
        <tr>
            <td width="{{ $w['month'] }}%">{{ $monthName($key) }}</td>
            <td width="{{ $w['kwh'] }}%" align="right">{{ $kwh($m['invoiced']['kwh']) }}</td>
            <td width="{{ $w['net'] }}%" align="right">{{ $money($m['invoiced']['net']) }}</td>
            <td width="{{ $w['gross'] }}%" align="right">{{ $money($m['invoiced']['gross']) }}</td>
            <td width="{{ $w['kwh'] }}%" align="right">{{ $kwh($m['flat']['kwh']) }}</td>
            <td width="{{ $w['flat_net'] }}%" align="right">{{ $money($m['flat']['net']) }}</td>
            @if ($hasOpen)
                <td width="{{ $w['kwh'] }}%" align="right">{{ $kwh($m['open']['kwh']) }}</td>
                <td width="{{ $w['net'] }}%" align="right">{{ $money($m['open']['net']) }}</td>
            @endif
            <td width="{{ $w['all_kwh'] }}%" align="right">{{ $kwh($m['all']['kwh']) }}</td>
            <td width="{{ $w['all_net'] }}%" align="right">{{ $money($m['all']['net']) }}</td>
        </tr>
    @endforeach
    <tr style="background-color:#e8f5e9;">
        <td width="{{ $w['month'] }}%"><b>Summe</b></td>
        <td width="{{ $w['kwh'] }}%" align="right"><b>{{ $kwh($total['invoiced']['kwh']) }}</b></td>
        <td width="{{ $w['net'] }}%" align="right"><b>{{ $money($total['invoiced']['net']) }}</b></td>
        <td width="{{ $w['gross'] }}%" align="right"><b>{{ $money($total['invoiced']['gross']) }}</b></td>
        <td width="{{ $w['kwh'] }}%" align="right"><b>{{ $kwh($total['flat']['kwh']) }}</b></td>
        <td width="{{ $w['flat_net'] }}%" align="right"><b>{{ $money($total['flat']['net']) }}</b></td>
        @if ($hasOpen)
            <td width="{{ $w['kwh'] }}%" align="right"><b>{{ $kwh($total['open']['kwh']) }}</b></td>
            <td width="{{ $w['net'] }}%" align="right"><b>{{ $money($total['open']['net']) }}</b></td>
        @endif
        <td width="{{ $w['all_kwh'] }}%" align="right"><b>{{ $kwh($total['all']['kwh']) }}</b></td>
        <td width="{{ $w['all_net'] }}%" align="right"><b>{{ $money($total['all']['net']) }}</b></td>
    </tr>
</table>
<br><br>
<span style="font-size:11pt;font-weight:bold;">Jahreswerte {{ $year }}</span>
<br><br>
<table cellspacing="0" cellpadding="4" border="0.5" style="font-size:9pt;">
    <tr style="background-color:#e8f5e9;">
        <td width="52%"></td>
        <td width="14%" align="right"><b>kWh</b></td>
        <td width="17%" align="right"><b>netto €</b></td>
        <td width="17%" align="right"><b>brutto €</b></td>
    </tr>
    <tr>
        <td width="52%">In Rechnung gestellt</td>
        <td width="14%" align="right">{{ $kwh($total['invoiced']['kwh']) }}</td>
        <td width="17%" align="right">{{ $money($total['invoiced']['net']) }}</td>
        <td width="17%" align="right">{{ $money($total['invoiced']['gross']) }}</td>
    </tr>
    <tr>
        <td width="52%">Verbrauch ohne Rechnung (Pauschale), Kosten</td>
        <td width="14%" align="right">{{ $kwh($total['flat']['kwh']) }}</td>
        <td width="17%" align="right">{{ $money($total['flat']['net']) }}</td>
        <td width="17%" align="right">–</td>
    </tr>
    @if ($hasOpen)
        <tr>
            <td width="52%">Abgerechnet, noch nicht in Rechnung gestellt</td>
            <td width="14%" align="right">{{ $kwh($total['open']['kwh']) }}</td>
            <td width="17%" align="right">{{ $money($total['open']['net']) }}</td>
            <td width="17%" align="right">{{ $money($total['open']['gross']) }}</td>
        </tr>
    @endif
    <tr style="background-color:#f5f5f5;">
        <td width="52%"><b>Gesamt</b></td>
        <td width="14%" align="right"><b>{{ $kwh($total['all']['kwh']) }}</b></td>
        <td width="17%" align="right"><b>{{ $money($total['all']['net']) }}</b></td>
        <td width="17%" align="right">–</td>
    </tr>
    @if ($supplierKwh > 0)
        <tr>
            <td width="52%">Versorgerrechnungen Hauptzähler ({{ $covered->count() }} {{ $covered->count() === 1 ? 'Monat' : 'Monate' }})</td>
            <td width="14%" align="right">{{ $kwh($total['supplier']['kwh']) }}</td>
            <td width="17%" align="right">{{ $money($total['supplier']['net']) }}</td>
            <td width="17%" align="right">–</td>
        </tr>
        <tr>
            <td width="52%">Nicht über Unterzähler abgerechnet ({{ number_format($uncovered / $supplierKwh * 100, 1, ',', '.') }} % des Versorgerverbrauchs)</td>
            <td width="14%" align="right">{{ $kwh($uncovered) }}</td>
            <td width="17%" align="right">–</td>
            <td width="17%" align="right">–</td>
        </tr>
    @endif
</table>
<br><br>
<span style="font-size:7.5pt;color:#555555;">In Rechnung gestellt: Einzel- und Sammelrechnungen sowie extern abgerechnete Monate, ohne stornierte Rechnungen.
    Verbrauch ohne Rechnung: Mieter mit Pauschale, Kosten laut Kontrollabrechnung (Verbrauch × Mieterpreis, netto).
    @if ($hasOpen) Noch nicht berechnet: abgerechnete Monate, die noch in keiner Rechnung stehen. @endif
    Zuordnung nach Abrechnungsmonat; – = keine Abrechnung.
    @if ($supplierKwh > 0) Vergleich mit dem Versorger nur für Monate mit erfasster Versorgerrechnung. @endif
</span>
