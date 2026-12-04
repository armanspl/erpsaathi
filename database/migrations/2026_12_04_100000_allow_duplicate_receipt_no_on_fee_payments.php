<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fee Receipt: a receipt no. typed by hand may repeat one already saved (receipt books restart,
 * duplicates in the school's own records). Swap the unique index for a plain one so lookups stay fast.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fee_payments')) {
            return;
        }
        $indexes = collect(DB::select('SHOW INDEX FROM fee_payments'))->pluck('Key_name')->unique();

        Schema::table('fee_payments', function (Blueprint $table) use ($indexes) {
            if ($indexes->contains('fee_payments_receipt_no_unique')) {
                $table->dropUnique('fee_payments_receipt_no_unique');
            }
            if (! $indexes->contains('fee_payments_receipt_no_index')) {
                $table->index('receipt_no', 'fee_payments_receipt_no_index');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('fee_payments')) {
            return;
        }
        // Only restore uniqueness when no duplicate receipt numbers exist (it would fail otherwise).
        $dupes = DB::table('fee_payments')->select('receipt_no')->whereNotNull('receipt_no')
            ->groupBy('receipt_no')->havingRaw('COUNT(*) > 1')->exists();
        if ($dupes) {
            return;
        }
        $indexes = collect(DB::select('SHOW INDEX FROM fee_payments'))->pluck('Key_name')->unique();

        Schema::table('fee_payments', function (Blueprint $table) use ($indexes) {
            if ($indexes->contains('fee_payments_receipt_no_index')) {
                $table->dropIndex('fee_payments_receipt_no_index');
            }
            if (! $indexes->contains('fee_payments_receipt_no_unique')) {
                $table->unique('receipt_no', 'fee_payments_receipt_no_unique');
            }
        });
    }
};
