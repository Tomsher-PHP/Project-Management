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
        Schema::create('ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('tickets')->restrictOnDelete();

            $table->string('author_type', 100);
            $table->unsignedBigInteger('author_id');
            $table->string('message_type', 30);
            $table->longText('body');

            $table->boolean('is_internal')->default(false);
            $table->boolean('is_read')->default(false);
            $table->dateTime('read_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['ticket_id', 'is_internal', 'created_at'], 'ticket_messages_ticket_internal_created_index');
            $table->index(['ticket_id', 'message_type', 'is_read'], 'ticket_messages_ticket_type_read_index');
            $table->index(['author_type', 'author_id'], 'ticket_messages_author_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ticket_messages');
    }
};
