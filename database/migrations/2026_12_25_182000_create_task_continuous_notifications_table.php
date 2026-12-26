<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('task_continuous_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('notification_type', 64)->default('task_continuous_running_alert');
            $table->string('session_key', 64);
            $table->timestamp('session_started_at');
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->foreignId('task_time_log_id')->nullable()->constrained('task_time_logs')->nullOnDelete();
            $table->unsignedInteger('continuous_seconds')->default(0);
            $table->unsignedInteger('threshold_minutes')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'notification_type', 'session_key'], 'task_continuous_notif_unique');
            $table->index(['user_id', 'sent_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('task_continuous_notifications');
    }
};
