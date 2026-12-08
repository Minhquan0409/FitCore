<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Gói PT, Combo có số buổi; gói lớp bộ môn gắn với một lớp; loại khác thì không. */
    private const RULE = "(category in ('pt', 'combo')) = (pt_sessions is not null) and (pt_sessions is null or pt_sessions > 0) and (category = 'class') = (gym_class_id is not null)";

    public function up(): void
    {
        Schema::table('membership_plans', function (Blueprint $table) {
            $table->string('code', 20)->nullable()->unique()->after('id');
            $table->string('category', 10)->default('gym')->after('name');
            $table->unsignedSmallInteger('pt_sessions')->nullable()->after('duration_days');
            $table->foreignId('gym_class_id')->nullable()->after('pt_sessions')->constrained()->restrictOnDelete();
        });

        // Bản chụp cùng tên, giá, thời hạn: sửa gói không làm đổi quyền lợi đã mua.
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->string('category', 10)->default('gym')->after('plan_name');
            $table->unsignedSmallInteger('pt_sessions')->nullable()->after('duration_days');
            $table->foreignId('gym_class_id')->nullable()->after('pt_sessions')->constrained()->restrictOnDelete();
        });

        DB::statement('ALTER TABLE membership_plans ADD CONSTRAINT chk_plans_category CHECK ('.self::RULE.')');
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT chk_subscriptions_category CHECK ('.self::RULE.')');

        // Mỗi dòng là một buổi PT đã tập; ghi nhầm thì đánh dấu hoàn lại, không xóa.
        Schema::create('pt_session_records', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('subscription_id');
            $table->unsignedBigInteger('member_id');
            $table->foreignId('trainer_id')->nullable()->constrained()->restrictOnDelete();
            $table->dateTime('performed_at');
            $table->string('note')->nullable();
            $table->string('idempotency_key', 64)->unique();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->foreign(['subscription_id', 'member_id'])
                ->references(['id', 'member_id'])->on('subscriptions')->restrictOnDelete();
            $table->foreign('member_id')->references('id')->on('members')->restrictOnDelete();
            $table->index(['member_id', 'performed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pt_session_records');

        foreach (['membership_plans' => 'chk_plans_category', 'subscriptions' => 'chk_subscriptions_category'] as $name => $constraint) {
            DB::statement("ALTER TABLE {$name} DROP CONSTRAINT {$constraint}");

            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('gym_class_id');
                $table->dropColumn(['category', 'pt_sessions']);
            });
        }

        Schema::table('membership_plans', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};
