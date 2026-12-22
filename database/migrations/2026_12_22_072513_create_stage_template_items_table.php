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
        Schema::create('stage_template_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('stage_template_id')->constrained('stage_templates')->cascadeOnDelete();

            $table->foreignId('project_stage_id')->constrained('project_stages')->restrictOnDelete();

            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            $table->unique(
                ['stage_template_id', 'project_stage_id'],
                'sti_template_stage_unique'
            );

            $table->unique(
                ['stage_template_id', 'sort_order'],
                'sti_template_order_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stage_template_items');
    }
};
