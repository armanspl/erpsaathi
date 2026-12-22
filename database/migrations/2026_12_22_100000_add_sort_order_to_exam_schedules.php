<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marks Management: subject columns can be dragged left / right; the order is kept per exam + class. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('exam_schedules') && ! Schema::hasColumn('exam_schedules', 'sort_order')) {
            Schema::table('exam_schedules', function (Blueprint $table) {
                $table->unsignedInteger('sort_order')->default(0)->after('max_marks');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('exam_schedules') && Schema::hasColumn('exam_schedules', 'sort_order')) {
            Schema::table('exam_schedules', function (Blueprint $table) {
                $table->dropColumn('sort_order');
            });
        }
    }
};
