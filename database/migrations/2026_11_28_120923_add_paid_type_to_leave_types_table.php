
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->string('paid_type', 20)->default('full_paid')->after('is_paid');
        });

        DB::table('leave_types')
            ->where('is_paid', false)
            ->update(['paid_type' => 'unpaid']);
    }

    public function down(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn('paid_type');
        });
    }
};
