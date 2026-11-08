<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('logo_received')->default(false)->after('card_path');
            $table->boolean('card_received')->default(false)->after('logo_received');
        });

        Schema::table('deals', function (Blueprint $table) {
            $table->text('requirement_text')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('requirement_text');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['logo_received', 'card_received']);
        });
    }
};
