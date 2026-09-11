<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supprime category_id et is_active de la table publication_rates.
     */
    public function up(): void
    {
        Schema::table('publication_rates', function (Blueprint $table) {
            if (Schema::hasColumn('publication_rates', 'category_id')) {
                // Drop foreign key if exists
                try {
                    $table->dropForeign(['category_id']);
                } catch (\Throwable $e) {
                    // Ignore if foreign key was already dropped or has different name
                }
                $table->dropColumn('category_id');
            }

            if (Schema::hasColumn('publication_rates', 'is_active')) {
                $table->dropColumn('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('publication_rates', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->boolean('is_active')->default(true);
        });
    }
};
