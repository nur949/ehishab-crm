<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('area', 120)->nullable()->after('phone');
            $table->string('address', 500)->nullable()->after('area');
            $table->string('emergency_contact', 60)->nullable()->after('address');
            $table->string('bkash_number', 20)->nullable()->after('emergency_contact');
            $table->text('nid_number')->nullable()->after('bkash_number');
            $table->date('joined_on')->nullable()->after('nid_number');
        });

        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('spent_on');
            $table->decimal('total', 10, 2)->default(0);
            $table->decimal('approved_amount', 10, 2)->nullable();
            $table->string('status', 12)->default('submitted');
            $table->string('note', 500)->nullable();
            $table->json('receipts')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 255)->nullable();
            $table->date('paid_on')->nullable();
            $table->string('paid_method', 20)->nullable();
            $table->string('paid_reference', 100)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'spent_on']);
        });

        Schema::create('expense_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_claim_id')->constrained()->cascadeOnDelete();
            $table->string('category', 20);
            $table->decimal('amount', 10, 2);
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_items');
        Schema::dropIfExists('expense_claims');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['area', 'address', 'emergency_contact', 'bkash_number', 'nid_number', 'joined_on']);
        });
    }
};
