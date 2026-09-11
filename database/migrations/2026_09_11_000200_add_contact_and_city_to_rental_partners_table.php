<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute les colonnes manquantes utilisées par le frontend d'administration :
     * - city : ville du partenaire
     * - contact_1 : téléphone principal
     * - contact_2 : second téléphone
     * - commission_rate : taux de commission (%)
     * Rend également phone nullable pour compatibilité bidirectionnelle avec contact_1.
     */
    public function up(): void
    {
        Schema::table('rental_partners', function (Blueprint $table) {
            if (! Schema::hasColumn('rental_partners', 'city')) {
                $table->string('city', 100)->nullable()->after('name');
            }
            if (! Schema::hasColumn('rental_partners', 'contact_1')) {
                $table->string('contact_1', 50)->nullable()->after('contact_person');
            }
            if (! Schema::hasColumn('rental_partners', 'contact_2')) {
                $table->string('contact_2', 50)->nullable()->after('contact_1');
            }
            if (! Schema::hasColumn('rental_partners', 'commission_rate')) {
                $table->decimal('commission_rate', 5, 2)->nullable()->after('address');
            }
            if (Schema::hasColumn('rental_partners', 'phone')) {
                $table->string('phone', 50)->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        Schema::table('rental_partners', function (Blueprint $table) {
            $dropCols = [];
            foreach (['city', 'contact_1', 'contact_2', 'commission_rate'] as $col) {
                if (Schema::hasColumn('rental_partners', $col)) {
                    $dropCols[] = $col;
                }
            }
            if (! empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
            if (Schema::hasColumn('rental_partners', 'phone')) {
                $table->string('phone', 20)->nullable(false)->change();
            }
        });
    }
};
