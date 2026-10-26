<?php

use App\Http\Controllers\Api\AnalyzerController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\LabelController;
use App\Http\Controllers\LegacyQrController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\ReadingPhotoController;
use App\Http\Controllers\SitePlanController;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::redirect('/', 'dashboard')->name('home');

// Öffentliche Zählerablesung über den QR-Code am Zähler.
Volt::route('r/{token}', 'public.reading')
    ->middleware('throttle:30,1')
    ->name('public.reading');

// Ablesestatus für den Hausmeister ohne Anmeldung über einen geheimen Link (Einstellungen).
Volt::route('status/{token}', 'public.status')
    ->middleware('throttle:30,1')
    ->name('public.status');

// Alte QR-Codes (reading.php?meter=<md5>) auf die neue Adresse umleiten.
Route::get('reading.php', LegacyQrController::class)->name('legacy.reading');

Route::post('locale/{locale}', LocaleController::class)->name('locale');

Route::middleware(['auth'])->group(function () {
    Volt::route('dashboard', 'dashboard')->name('dashboard');

    Volt::route('tenants', 'tenants.index')->name('tenants.index');
    Volt::route('meters', 'meters.index')->name('meters.index');
    Volt::route('meters/{meter}', 'meters.show')->name('meters.show');
    Volt::route('readings', 'readings.index')->name('readings.index');
    Volt::route('readings/status', 'readings.status')->name('readings.status');
    Route::get('readings/{reading}/photo', ReadingPhotoController::class)->name('readings.photo');

    Volt::route('settlements', 'settlements.index')->middleware('can:view-finance')->name('settlements.index');
    Volt::route('settlements/verteilung', 'settlements.distribution')->middleware('can:view-finance')->name('settlements.distribution');
    Volt::route('settlements/{meter}/{tenant}', 'settlements.create')->middleware('can:manage')->name('settlements.create');
    Volt::route('prices', 'prices.index')->middleware('can:view-finance')->name('prices.index');
    Volt::route('reports', 'reports.index')->name('reports.index');

    Route::prefix('pdf')->name('pdf.')->controller(PdfController::class)->group(function () {
        Route::get('invoice/{settlement}', 'invoice')->name('invoice');
        Route::get('invoices/{month}', 'invoices')->name('invoices');
        Route::get('overview/{month}', 'overview')->name('overview');
        Route::get('year/{meter}/{tenant}/{year}', 'year')->name('year');
        Route::get('tenant-year/{tenant}/{year}', 'tenantYear')->name('tenant-year');
        Route::get('qr-list', 'qrList')->name('qr-list');
        Route::get('qr-labels', 'qrLabels')->name('qr-labels');
        Route::get('main-meters/{month}', 'mainMeters')->name('main-meters');
        Route::get('consumption/{year}', 'consumption')->name('consumption');
        Route::get('difference/{year}', 'difference')->name('difference');
        Route::get('annual/{year}', 'annual')->whereNumber('year')->name('annual');
    });

    // Analysator: Leitungsschema mit Messpunkten und mobile Analysatoren.
    Volt::route('analyzer', 'analyzer.schema')->name('analyzer.schema');
    Volt::route('analyzer/devices', 'analyzer.devices')->name('analyzer.devices');
    Route::get('analyzer/plans/{plan}', SitePlanController::class)->name('analyzer.plans.show');

    // Lesende Analysator-API (Sitzung). Das Gerät selbst sendet an routes/api.php.
    Route::prefix('api/analyzer')->name('analyzer.api.')->controller(AnalyzerController::class)->group(function () {
        Route::get('devices', 'devices')->name('devices');
        Route::get('devices/{device}/readings', 'readings')->name('readings');
        Route::get('devices/{device}/consumption', 'consumption')->name('consumption');
        Route::get('devices/{device}/export.csv', 'export')->name('export');
    });

    Route::get('labels/zip/{format}', [LabelController::class, 'zip'])->whereIn('format', ['png', 'jpg'])->name('labels.zip');
    Route::get('labels/{meter}/{format}', [LabelController::class, 'image'])->whereIn('format', ['png', 'jpg'])->name('labels.image');

    Route::get('export/tenants', [ExportController::class, 'tenants'])->middleware('can:view-finance')->name('export.tenants');

    Route::middleware('can:manage')->group(function () {
        Route::get('export/settlements/{month}', [ExportController::class, 'settlements'])->name('export.settlements');
        Route::get('export/datev/{month}', [ExportController::class, 'datev'])->name('export.datev');

        Volt::route('admin/users', 'admin.users')->name('admin.users');
        Volt::route('admin/settings', 'admin.settings')->name('admin.settings');
        Volt::route('admin/activity', 'admin.activity')->name('admin.activity');
    });

    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
