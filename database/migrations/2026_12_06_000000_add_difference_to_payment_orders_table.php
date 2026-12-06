<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('payment_orders', 'difference')) {
            Schema::table('payment_orders', function (Blueprint $table) {
                $table->decimal('difference', 15, 2)->nullable()->after('amount_after_review');
            });
        }

        // Backfill existing rows using the same rule:
        // difference = amount_after_review - amount (collected)
        DB::table('payment_orders')->update([
            'difference' => DB::raw('ROUND(COALESCE(amount_after_review, 0) - COALESCE(amount, 0), 2)'),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_orders', 'difference')) {
            Schema::table('payment_orders', function (Blueprint $table) {
                $table->dropColumn('difference');
            });
        }
    }
};
