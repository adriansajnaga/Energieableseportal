<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settlements', function (Blueprint $table) {
            // Mieter ohne E-Mail-Zustellung: Rechnung ging an den Vermieter zur persönlichen Übergabe.
            $table->timestamp('handover_at')->nullable()->after('emailed_to');
        });
    }

    public function down(): void
    {
        Schema::table('settlements', function (Blueprint $table) {
            $table->dropColumn('handover_at');
        });
    }
};
