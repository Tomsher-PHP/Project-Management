<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')
                ->constrained('customers')
                ->cascadeOnDelete();
            $table->string('type', 100);
            $table->string('title', 255);
            $table->text('message');
            $table->json('data')->nullable();
            $table->string('reference_type', 150)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('action_url', 500)->nullable();
            $table->string('dedupe_key', 191)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'read_at', 'created_at'], 'idx_cn_customer_read_created');
            $table->index(['customer_id', 'created_at'], 'idx_cn_customer_created');
            $table->index(['reference_type', 'reference_id'], 'idx_cn_reference');
            $table->unique(['customer_id', 'dedupe_key'], 'uniq_cn_customer_dedupe');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_notifications');
    }
};
