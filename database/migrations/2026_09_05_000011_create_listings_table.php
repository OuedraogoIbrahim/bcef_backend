<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('category_id')->constrained('categories');
            $table->foreignId('rental_partner_id')->nullable()->constrained('rental_partners')->nullOnDelete();
            $table->enum('owner_type', ['bcef', 'partner'])->nullable();
            
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description');
            $table->decimal('price', 12, 2);
            $table->enum('price_period', ['fixed', 'per_day', 'per_trip', 'estimate'])->default('fixed');
            
            // Cycle de validation et publication
            $table->enum('status', [
                'draft',
                'pending_validation',
                'awaiting_payment',
                'published',
                'rejected',
                'archived'
            ])->default('pending_validation');
            
            $table->text('rejection_reason')->nullable();
            $table->decimal('publication_fee', 10, 2)->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('published_at')->nullable();
            
            // Transport
            $table->string('origin')->nullable();
            $table->string('destination')->nullable();
            $table->string('cargo_type')->nullable();
            
            // Attributs dynamiques
            $table->json('attributes')->nullable();
            
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
