<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A day kept for an engineer before the client is known ("Arman, 28 Oct,
 * Rajshahi client"). The first install given to that engineer on that day
 * uses it (deal_id), so the hold and the job never take the day twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('engineer_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('engineer_id')->constrained('users')->cascadeOnDelete();
            $table->date('day');
            $table->string('note', 160)->nullable();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['engineer_id', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('engineer_holds');
    }
};
