<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Patch KYC — rend front_file_path nullable.
 *
 * Le flux est en deux étapes :
 *   1. POST /v1/provider/kyc       → déclarer type + numéro (sans fichier)
 *   2. POST /v1/provider/kyc/file  → uploader le scan
 *
 * La colonne ne peut donc pas être NOT NULL à la création de la ligne.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identity_documents', function (Blueprint $table) {
            $table->string('front_file_path')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('identity_documents', function (Blueprint $table) {
            $table->string('front_file_path')->nullable(false)->change();
        });
    }
};
