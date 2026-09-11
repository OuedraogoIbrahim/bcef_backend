<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute le champ is_system à la table categories et marque les 4 catégories
     * initiales comme catégories système non modifiables et non supprimables.
     */
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            if (! Schema::hasColumn('categories', 'is_system')) {
                $table->boolean('is_system')->default(false)->after('is_active');
            }
        });

        // Marquer les 4 catégories de base comme système
        DB::table('categories')
            ->whereIn('slug', [
                'vehicules',
                'electromenager',
                'transport-marchandises',
                'location-vehicules',
            ])
            ->update(['is_system' => true]);
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            if (Schema::hasColumn('categories', 'is_system')) {
                $table->dropColumn('is_system');
            }
        });
    }
};
