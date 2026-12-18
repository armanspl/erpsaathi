<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeDiscount extends Model
{
    protected $fillable = [
        'student_id',
        'fee_head_id',
        'type',
        'value',
        'month_amounts',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'month_amounts' => 'array',
        ];
    }

    /** Per-month discount ("YYYY-MM" => amount) for monthly heads; empty = session-level pool. */
    public function monthAmounts(): array
    {
        $out = [];
        foreach ((array) ($this->month_amounts ?? []) as $month => $amount) {
            if (preg_match('/^\d{4}-\d{2}$/', (string) $month) && (float) $amount > 0) {
                $out[(string) $month] = round((float) $amount, 2);
            }
        }

        return $out;
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function feeHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class);
    }
}
