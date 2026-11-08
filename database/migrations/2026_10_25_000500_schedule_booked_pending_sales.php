<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pending sales that already have an install date and an engineer (or an
 * offer waiting on one) were booked through the edit form, which used to
 * leave them Pending, so they were missing from the install schedule.
 */
return new class extends Migration
{
    public function up(): void
    {
        $offered = DB::table('install_assignments')->where('status', 'pending')->select('deal_id');
        $ids = DB::table('deals')->where('status', 'pending')->whereNull('deleted_at')->whereNotNull('install_date')
            ->where(fn ($q) => $q->whereNotNull('engineer_id')->orWhereIn('id', $offered))->pluck('id');

        foreach ($ids as $id) {
            DB::table('deals')->where('id', $id)->update(['status' => 'scheduled', 'planned_on' => DB::raw('COALESCE(planned_on, install_date)'), 'updated_at' => now()]);
            DB::table('follow_ups')->insert([
                'deal_id' => $id, 'user_id' => null, 'kind' => 'system',
                'body' => 'Moved from Pending to Scheduled: it has an install date and an engineer.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Data only: the schedule stays as it is.
    }
};
