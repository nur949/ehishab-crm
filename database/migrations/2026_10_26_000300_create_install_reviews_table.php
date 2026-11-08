<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The client's review of an install, given from a link sent after the
 * install (no sign in): how well they understood the software, the training
 * and the install overall, each 1 to 5 stars, plus a written comment. One
 * per sale; the row and its token exist from the moment the link is shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('install_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('engineer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('token', 40)->unique();
            $table->unsignedTinyInteger('understanding')->nullable();
            $table->unsignedTinyInteger('training')->nullable();
            $table->unsignedTinyInteger('overall')->nullable();
            $table->text('comment')->nullable();
            $table->timestamp('submitted_at')->nullable()->index();
            $table->timestamps();
            $table->index(['engineer_id', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('install_reviews');
    }
};
