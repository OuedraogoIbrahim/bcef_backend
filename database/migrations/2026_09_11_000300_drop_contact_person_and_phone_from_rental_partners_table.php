<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supprime contact_person et phone de la table rental_partners
     * (remplacés définitivement par contact_1 et contact_2).
     */
    public function up(): void
    {
        Schema::table('rental_partners', function (Blueprint $table) {
            $dropCols = [];
            if (Schema::hasColumn('rental_partners', 'contact_person')) {
                $dropCols[] = 'contact_person';
            }
            if (Schema::hasColumn('rental_partners', 'phone')) {
                $dropCols[] = 'phone';
            }
            if (! empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }

    public function down(): void
    {
        Schema::table('rental_partners', function (Blueprint $table) {
            $table->string('contact_person', 100)->nullable();
            $table->string('phone', 50)->nullable();
        });
    }
};
