<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_smo_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_smo_content_configuration_id')
                ->constrained('project_smo_content_configurations', indexName: 'smo_posts_configuration_fk')
                ->cascadeOnDelete();
            $table->date('allocated_date');
            $table->date('scheduled_date')->index();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('prepared_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['project_smo_content_configuration_id', 'allocated_date'], 'smo_posts_allocation_unique');
        });

        Schema::create('project_smo_post_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_smo_post_id')->constrained('project_smo_posts')->cascadeOnDelete();
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_smo_post_attachments');
        Schema::dropIfExists('project_smo_posts');
    }
};
