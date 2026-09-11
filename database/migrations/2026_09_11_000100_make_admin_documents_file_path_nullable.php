<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `admin_documents.file_path` doit être nullable.
 *
 * La création d'un document se fait en deux temps (cf. AdminDocumentController) :
 * `POST /v1/admin/documents` enregistre d'abord les métadonnées, puis
 * `POST /v1/admin/documents/{id}/file` attache le fichier. La colonne était
 * déclarée NOT NULL sans valeur par défaut, donc le premier INSERT échouait
 * avec « Field 'file_path' doesn't have a default value ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_documents', function (Blueprint $table) {
            $table->string('file_path')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Les lignes sans fichier doivent être comblées avant de reposer la
        // contrainte NOT NULL, sinon le change() échoue.
        Schema::table('admin_documents', function (Blueprint $table) {
            $table->string('file_path')->nullable(false)->default('')->change();
        });
    }
};
