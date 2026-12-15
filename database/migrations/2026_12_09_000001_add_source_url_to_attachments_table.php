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
        Schema::table('attachments', function (Blueprint $table) {
            $table->text('source_url')->nullable()->after('original_name');
            $table->char('source_url_hash', 64)->nullable()->after('source_url');
            $table->index(['link_id', 'link_type', 'category', 'source_url_hash'], 'attachments_external_source_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropIndex('attachments_external_source_idx');
            $table->dropColumn(['source_url', 'source_url_hash']);
        });
    }
};
