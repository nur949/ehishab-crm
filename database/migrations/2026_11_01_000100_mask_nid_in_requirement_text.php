<?php

use App\Actions\SaveDeal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Pasted requirements kept the client's NID number readable; it lives encrypted on the client only. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('deals')->whereNotNull('requirement_text')->orderBy('id')->select(['id', 'requirement_text'])
            ->chunkById(200, function ($deals) {
                foreach ($deals as $deal) {
                    $masked = SaveDeal::maskNid($deal->requirement_text);
                    if ($masked !== $deal->requirement_text) {
                        DB::table('deals')->where('id', $deal->id)->update(['requirement_text' => $masked]);
                    }
                }
            });
    }

    public function down(): void
    {
        // The digits are gone for good; nothing to bring back.
    }
};
