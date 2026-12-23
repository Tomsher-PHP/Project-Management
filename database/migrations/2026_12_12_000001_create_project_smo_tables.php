<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('project_smo_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained('projects')->cascadeOnDelete();
            $table->boolean('is_enabled')->default(false);
            $table->timestamps();
        });
        Schema::create('project_smo_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_smo_setting_id')->constrained('project_smo_settings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('role', ['posting', 'verification']);
            $table->timestamps();
            $table->unique(['project_smo_setting_id', 'user_id', 'role'], 'project_smo_user_role_unique');
        });
        Schema::create('project_smo_content_configurations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('smo_content_type_id')->constrained('smo_content_types')->restrictOnDelete();
            $table->foreignId('smo_platform_id')->constrained('smo_platforms')->restrictOnDelete();
            $table->unsignedSmallInteger('monthly_target');
            $table->enum('schedule_type', ['fixed_dates', 'recurring_weekdays'])->default('fixed_dates');
            $table->json('schedule_rules');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['project_id', 'smo_content_type_id', 'smo_platform_id'], 'project_smo_content_platform_unique');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('project_smo_content_configurations');
        Schema::dropIfExists('project_smo_users');
        Schema::dropIfExists('project_smo_settings');
    }
};
