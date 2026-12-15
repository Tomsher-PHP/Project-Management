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
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_number', 30)->unique();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('ticket_categories')->restrictOnDelete();
            $table->foreignId('status_id')->constrained('ticket_statuses')->restrictOnDelete();

            $table->string('subject');
            $table->longText('description');
            $table->string('priority', 20)->default('medium');
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();

            $table->string('created_by_type', 100);
            $table->unsignedBigInteger('created_by_id');

            $table->boolean('is_read')->default(false);
            $table->dateTime('read_at')->nullable();

            $table->dateTime('first_staff_response_at')->nullable();
            $table->dateTime('last_customer_reply_at')->nullable();
            $table->dateTime('last_staff_reply_at')->nullable();
            $table->dateTime('last_public_activity_at')->nullable();
            $table->dateTime('last_internal_activity_at')->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_id', 'status_id'], 'tickets_customer_status_index');
            $table->index(['customer_id', 'last_public_activity_at'], 'tickets_customer_public_activity_index');
            $table->index(['customer_id', 'is_read'], 'tickets_customer_is_read_index');
            $table->index(['project_id', 'status_id'], 'tickets_project_status_index');
            $table->index(['assigned_to', 'status_id'], 'tickets_assigned_status_index');
            $table->index(['created_by_type', 'created_by_id'], 'tickets_created_by_index');
            $table->index('category_id');
            $table->index('status_id');
            $table->index('priority');
            $table->index('last_internal_activity_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
