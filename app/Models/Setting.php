<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** Standardwerte, solange in der Datenbank nichts gespeichert ist. */
    public const DEFAULTS = [
        'price_factor' => '1.1',
        'vat_rate' => '19',
        'invoice_prefix' => 'E-',
        'invoice_digits' => '4',
        'invoice_counter' => '0',
        // Präfix für die Dateinamen der PDF-Rechnungen, z. B. KuB_E-0001.pdf
        'pdf_file_prefix' => 'KuB',
        'reading_deadline_day' => '10',
        'reminder_day' => '3',
        'plausibility_multiplier' => '3',
        'landlord_name' => 'Kisin & Bhatti Immobilien GmbH',
        'landlord_street' => 'Kopperpahler Allee 130a',
        'landlord_city' => '24119 Kronshagen',
        'landlord_vat_id' => 'DE353468347',
        'site_address' => "Wrangelstraße\n24539 Neumünster",
        // Empfänger des Versandberichts und der Rechnungen zur persönlichen Übergabe (mehrere mit Komma getrennt)
        'landlord_report_email' => '',
        'landlord_handover_email' => '',
        'caretaker_email' => '',
        // Geheimer Link zum Ablesestatus ohne Anmeldung; leer = deaktiviert
        'status_token' => '',
        'datev_revenue_account' => '8400',
        'datev_tax_key' => '',
        // E-Mail-Versand (überschreibt MAIL_* aus der .env, sobald ein Host eingetragen ist)
        'mail_host' => '',
        'mail_port' => '465',
        'mail_encryption' => 'ssl',
        'mail_username' => '',
        'mail_password' => '',
        'mail_from_address' => '',
        'mail_from_name' => '',
        'mail_invoice_subject' => 'Stromabrechnung {monat} – Rechnung {rechnungsnummer}',
        'mail_invoice_body' => "Guten Tag {mieter},\n\nanbei erhalten Sie die Stromverbrauchsabrechnung für den Zeitraum {zeitraum}.\nRechnung {rechnungsnummer} über {betrag_brutto} (brutto).\n\nMit freundlichen Grüßen\n{vermieter}",
    ];

    public static function get(string $key, mixed $default = null): mixed
    {
        $values = Cache::rememberForever('settings', fn () => static::query()->pluck('value', 'key')->all());

        return $values[$key] ?? $default ?? static::DEFAULTS[$key] ?? null;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        static::forgetCache();
    }

    public static function forgetCache(): void
    {
        Cache::forget('settings');
    }
}
