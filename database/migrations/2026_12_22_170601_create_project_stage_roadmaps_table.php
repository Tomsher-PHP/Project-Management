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
        Schema::create('project_stage_roadmaps', function (Blueprint $table) {
            $table->id();

            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('project_stage_id')->constrained('project_stages')->restrictOnDelete();

            $table->string('stage_name', 150);
            $table->string('stage_color', 20)->nullable();
            $table->unsignedInteger('sort_order');

            $table->timestamps();

            $table->unique(
                ['project_id', 'project_stage_id'],
                'psr_project_stage_unique'
            );

            $table->unique(
                ['project_id', 'sort_order'],
                'psr_project_order_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_stage_roadmaps');
    }
};
