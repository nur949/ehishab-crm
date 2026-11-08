<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When the devices a challan asked for arrived, and who said so. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('device_challans', function (Blueprint $table) {
            $table->timestamp('received_at')->nullable()->after('note')->index();
            $table->foreignId('received_by')->nullable()->after('received_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('device_challans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('received_by');
            $table->dropColumn('received_at');
        });
    }
};
