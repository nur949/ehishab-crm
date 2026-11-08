<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * More install questions for the client to rate, and the review's average kept
 * on the row so ratings can be added up in SQL whichever questions were asked
 * (reviews given before this have only the first three).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('install_reviews', function (Blueprint $table) {
            $table->unsignedTinyInteger('setup')->nullable()->after('training');
            $table->unsignedTinyInteger('punctuality')->nullable()->after('setup');
            $table->unsignedTinyInteger('behaviour')->nullable()->after('punctuality');
            $table->unsignedTinyInteger('support')->nullable()->after('behaviour');
            $table->decimal('stars', 3, 2)->nullable()->after('overall');
        });

        DB::table('install_reviews')->whereNotNull('submitted_at')
            ->update(['stars' => DB::raw('ROUND((understanding + training + overall) / 3.0, 2)')]);
    }

    public function down(): void
    {
        Schema::table('install_reviews', function (Blueprint $table) {
            $table->dropColumn(['setup', 'punctuality', 'behaviour', 'support', 'stars']);
        });
    }
};
