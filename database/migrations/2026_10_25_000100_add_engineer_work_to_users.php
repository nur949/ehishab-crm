<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Full-time engineers or area freelancers, and the districts a freelancer
 * works in. The deals index makes "is this engineer free that day" cheap.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('engineer_type', 20)->nullable()->after('area');
            $table->json('service_districts')->nullable()->after('engineer_type');
        });

        Schema::table('deals', function (Blueprint $table) {
            $table->index(['engineer_id', 'install_date']);
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropIndex(['engineer_id', 'install_date']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['engineer_type', 'service_districts']);
        });
    }
};
