<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->decimal('price', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('owner_name', 150)->nullable();
            $table->string('business_name', 190)->nullable();
            $table->string('phone', 20)->nullable()->index();
            $table->string('alt_phone', 120)->nullable();
            $table->string('email', 190)->nullable();
            $table->text('nid_number')->nullable();
            $table->boolean('nid_received')->default(false);
            $table->string('emergency_contact', 60)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('district', 80)->nullable()->index();
            $table->string('business_type', 80)->nullable();
            $table->string('website', 190)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('card_path')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->nullable()->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('sold_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('engineer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('sale_date');
            $table->decimal('software_price', 12, 2)->default(0);
            $table->decimal('hardware_total', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->decimal('paid_total', 12, 2)->default(0);
            $table->decimal('maintenance_fee', 10, 2)->default(0);
            $table->string('billing_cycle', 10)->default('monthly');
            $table->unsignedSmallInteger('branches')->default(1);
            $table->date('maintenance_due_on')->nullable()->index();
            $table->string('status', 20)->default('pending');
            $table->date('install_date')->nullable()->index();
            $table->string('install_note', 500)->nullable();
            $table->date('installed_at')->nullable()->index();
            $table->date('next_follow_up_on')->nullable()->index();
            $table->string('cancel_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'sale_date']);
            $table->index(['sold_by', 'sale_date']);
            $table->index(['engineer_id', 'status']);
        });

        Schema::create('deal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('method', 20);
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->unsignedTinyInteger('periods')->nullable();
            $table->string('reference', 100)->nullable();
            $table->string('note')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['type', 'paid_on']);
            $table->index('paid_on');
        });

        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 12)->default('call');
            $table->string('outcome', 20)->nullable();
            $table->text('body');
            $table->date('next_follow_up_on')->nullable();
            $table->timestamps();

            $table->index(['deal_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('deal_items');
        Schema::dropIfExists('deals');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('settings');
    }
};
