<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day an install was planned for, kept apart from install_date (which
 * moves when work starts early), so an engineer's "on the planned day" rate
 * only counts installs that really had a plan. Imported installs stay empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->date('planned_on')->nullable()->after('install_date');
        });

        DB::table('deals')->whereIn('status', ['pending', 'scheduled', 'in_progress'])->whereNotNull('install_date')
            ->update(['planned_on' => DB::raw('install_date')]);
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('planned_on');
        });
    }
};
