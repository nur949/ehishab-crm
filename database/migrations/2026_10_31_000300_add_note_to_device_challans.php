<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The instruction written to the supplier when sending a device list. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_challans', function (Blueprint $table) {
            $table->string('note', 1000)->nullable()->after('lines');
        });
    }

    public function down(): void
    {
        Schema::table('device_challans', function (Blueprint $table) {
            $table->dropColumn('note');
        });
    }
};
