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
        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('stage_template_id')
                ->nullable()
                ->after('project_stage_id')
                ->constrained('stage_templates')
                ->nullOnDelete();

            $table->string('stage_template_name', 150)
                ->nullable()
                ->after('stage_template_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stage_template_id');
            $table->dropColumn('stage_template_name');
        });
    }
};
