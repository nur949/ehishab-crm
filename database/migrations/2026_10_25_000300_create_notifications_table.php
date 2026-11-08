<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Laravel's database notifications, kept in each person's account. Installs
 * now wait for the engineer's yes before they are theirs, so an assignment
 * still waiting under the old rule becomes an offer: the engineer comes off
 * the sale until they accept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });

        $pending = fn (array $statuses, bool $trashed = false) => DB::table('install_assignments')->where('status', 'pending')
            ->whereIn('deal_id', DB::table('deals')->select('id')->where(fn ($q) => $q->whereIn('status', $statuses)->when($trashed, fn ($q) => $q->orWhereNotNull('deleted_at'))));
        // Work already started or done: that engineer did it. Cancelled, paused or deleted: nothing to answer.
        $pending(['in_progress', 'installed'])->update(['status' => 'accepted', 'responded_at' => now()]);
        $pending(['cancelled', 'on_hold'], true)->update(['status' => 'withdrawn', 'responded_at' => now()]);

        $offers = DB::table('install_assignments')->where('status', 'pending')->select('deal_id', 'engineer_id')->get();
        foreach ($offers as $offer) {
            DB::table('deals')->where('id', $offer->deal_id)->where('engineer_id', $offer->engineer_id)
                ->whereIn('status', ['pending', 'scheduled'])->whereNull('deleted_at')->update(['engineer_id' => null]);
        }
    }

    public function down(): void
    {
        // The old rule kept a waiting engineer on the sale.
        foreach (DB::table('install_assignments')->where('status', 'pending')->select('deal_id', 'engineer_id')->get() as $offer) {
            DB::table('deals')->where('id', $offer->deal_id)->whereNull('engineer_id')->update(['engineer_id' => $offer->engineer_id]);
        }
        Schema::dropIfExists('notifications');
    }
};
