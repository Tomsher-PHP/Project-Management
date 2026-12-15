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
        Schema::table('project_notification_setting_users', function (Blueprint $table) {
            if (!Schema::hasColumn('project_notification_setting_users', 'recipient_type')) {
                $table->string('recipient_type', 10)->default('to')->after('email');
                $table->index(['project_notification_setting_id', 'recipient_type'], 'pnsu_setting_recipient_type_idx');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('project_notification_setting_users', function (Blueprint $table) {
            if (Schema::hasColumn('project_notification_setting_users', 'recipient_type')) {
                $table->dropIndex('pnsu_setting_recipient_type_idx');
                $table->dropColumn('recipient_type');
            }
        });
    }
};
