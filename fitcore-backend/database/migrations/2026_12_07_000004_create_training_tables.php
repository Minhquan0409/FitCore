<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercises', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('muscle_group', 50)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });

        foreach (['workout_plans', 'nutrition_plans'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('member_id')->constrained()->restrictOnDelete();
                // Rỗng khi Admin lập kế hoạch.
                $table->foreignId('trainer_id')->nullable()->constrained()->restrictOnDelete();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->string('title');
                $table->string('goal')->nullable();
                $table->date('start_date');
                $table->date('end_date')->nullable();
                $table->string('status', 20)->default('draft');
                $table->timestamps();

                $table->index(['member_id', 'status']);
            });
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT chk_{$name}_dates CHECK (end_date IS NULL OR end_date >= start_date)");
        }

        Schema::create('workout_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('day_no')->default(1);
            $table->unsignedSmallInteger('position')->default(1);
            $table->unsignedSmallInteger('sets')->nullable();
            $table->unsignedSmallInteger('reps')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('note')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nutrition_plan_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->time('meal_time')->nullable();
            $table->text('foods');
            $table->unsignedInteger('calories')->nullable();
            $table->decimal('protein_g', 6, 1)->nullable();
            $table->decimal('carb_g', 6, 1)->nullable();
            $table->decimal('fat_g', 6, 1)->nullable();
            $table->timestamps();
        });

        Schema::create('progress_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->date('recorded_on');
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->decimal('height_cm', 5, 1)->nullable();
            $table->decimal('body_fat_pct', 4, 1)->nullable();
            $table->decimal('muscle_mass_kg', 5, 2)->nullable();
            $table->decimal('chest_cm', 5, 1)->nullable();
            $table->decimal('waist_cm', 5, 1)->nullable();
            $table->decimal('hip_cm', 5, 1)->nullable();
            $table->text('training_result')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['member_id', 'recorded_on']);
        });
    }

    public function down(): void
    {
        foreach (['progress_records', 'meals', 'workout_plan_items', 'nutrition_plans', 'workout_plans', 'exercises'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
