<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('reimbursements');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('cheques');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('expense_service_providers');
        Schema::dropIfExists('expense_payment_modes');
    }

    public function down(): void
    {
        // Tables are permanently removed.
    }
};
