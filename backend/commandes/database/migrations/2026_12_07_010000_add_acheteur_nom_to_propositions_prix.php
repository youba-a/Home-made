<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('propositions_prix', 'acheteur_nom')) {
            Schema::table('propositions_prix', function (Blueprint $table): void {
                $table->string('acheteur_nom', 120)->nullable()->after('acheteur_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('propositions_prix', 'acheteur_nom')) {
            Schema::table('propositions_prix', function (Blueprint $table): void {
                $table->dropColumn('acheteur_nom');
            });
        }
    }
};
