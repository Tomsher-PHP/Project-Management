<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('project_smo_additional_requirements', function (Blueprint $table) {
            $table->string('allocation_type', 12)->default('additional');
            $table->string('billing_type', 10)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('project_smo_additional_requirements')->where('scope','date')->exists()
            || DB::table('project_smo_additional_requirements')->whereNull('billing_type')->exists()) {
            throw new \RuntimeException('Single-date requirements exist. Restore a pre-upgrade backup instead of dropping their allocation type.');
        }
        Schema::table('project_smo_additional_requirements', function (Blueprint $table) {
            $table->dropColumn('allocation_type');
            $table->string('billing_type', 10)->nullable(false)->change();
        });
    }
};
