<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fee Settings › Discounts: monthly heads (Tuition, Transport) can be discounted month by month —
 * {"2026-04": 500, "2026-05": 500}. NULL = old behaviour (one pool for the session).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fee_discounts') && ! Schema::hasColumn('fee_discounts', 'month_amounts')) {
            Schema::table('fee_discounts', function (Blueprint $table) {
                $table->json('month_amounts')->nullable()->after('value');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('fee_discounts') && Schema::hasColumn('fee_discounts', 'month_amounts')) {
            Schema::table('fee_discounts', function (Blueprint $table) {
                $table->dropColumn('month_amounts');
            });
        }
    }
};
