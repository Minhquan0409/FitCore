<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('membership_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedSmallInteger('duration_days');
            $table->decimal('price', 12, 2);
            $table->text('benefits')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE membership_plans ADD CONSTRAINT chk_plans_values CHECK (price >= 0 AND duration_days > 0)');

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('membership_plan_id')->constrained()->restrictOnDelete();
            // Bản chụp tại thời điểm đăng ký: đổi giá gói không làm sai lịch sử.
            $table->string('plan_name');
            $table->decimal('price', 12, 2);
            $table->unsignedSmallInteger('duration_days');
            $table->string('type', 20);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('pending');
            $table->dateTime('expired_notified_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['member_id', 'status', 'end_date']);
            // Làm đích cho khóa ngoại kép của payments.
            $table->unique(['id', 'member_id']);
        });
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT chk_subscriptions_values CHECK (price >= 0 AND duration_days > 0 AND (end_date IS NULL OR start_date IS NULL OR end_date >= start_date))');

        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->string('action', 20);
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('performed_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('idempotency_key', 64)->unique();
            $table->unsignedBigInteger('subscription_id');
            $table->unsignedBigInteger('member_id');
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);
            $table->string('status', 20)->default('pending');
            $table->string('reference', 100)->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();

            // Giao dịch phải thuộc đúng hội viên của gói đăng ký.
            $table->foreign(['subscription_id', 'member_id'])
                ->references(['id', 'member_id'])->on('subscriptions')->restrictOnDelete();
            $table->foreign('member_id')->references('id')->on('members')->restrictOnDelete();
            $table->index(['status', 'paid_at']);
            $table->index(['member_id', 'created_at']);
        });
        DB::statement('ALTER TABLE payments ADD CONSTRAINT chk_payments_amount CHECK (amount >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('membership_plans');
    }
};
