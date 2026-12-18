<?php

namespace App\Http\Controllers\Erp\FeeManagement;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\FeeDiscount;
use App\Models\FeeHead;
use App\Models\Student;
use App\Services\FeeBalanceService;
use App\Services\FeeCalculator;
use App\Support\FeeCache;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FeeDiscountController extends Controller
{
    public function index()
    {
        return response()->json(
            FeeDiscount::with(['student:id,name,admission_no', 'feeHead:id,name'])->orderByDesc('created_at')->get()
        );
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $discount = FeeDiscount::create($data);
        FeeCache::forget();

        return response()->json($discount->load(['student:id,name,admission_no', 'feeHead:id,name']), 201);
    }

    public function update(Request $request, FeeDiscount $feeDiscount)
    {
        $data = $this->validated($request);

        $feeDiscount->update($data);
        FeeCache::forget();

        return response()->json($feeDiscount->load(['student:id,name,admission_no', 'feeHead:id,name']));
    }

    public function destroy(FeeDiscount $feeDiscount)
    {
        $feeDiscount->delete();
        FeeCache::forget();

        return response()->json(['success' => true]);
    }

    /**
     * The student's fee in the current session, per head: one-time/annual heads give an amount,
     * monthly heads (Tuition, Transport) give each month's fee — for the Add Discount drawer.
     */
    public function studentFees(Request $request, Student $student)
    {
        $session = AcademicSession::fromRequest($request, true);
        if (! $session) {
            return response()->json(['session' => null, 'heads' => []]);
        }
        $months = $session->months();
        // School counts the session Mar → Feb (as on Fee Receipt): add the March before an April
        // start and drop the closing March.
        if ($months !== [] && str_ends_with($months[0]['key'], '-04')) {
            $march = \Carbon\Carbon::createFromFormat('Y-m-d', $months[0]['key'].'-01')->subMonthNoOverflow();
            array_unshift($months, ['key' => $march->format('Y-m'), 'label' => $march->format('M Y')]);
            array_pop($months);
        }
        $labels = collect($months)->pluck('label', 'key');
        $lines = app(FeeBalanceService::class)
            ->remainingLinesForMonths($student, $session, array_column($months, 'key'))['lines'] ?? [];

        $headNames = FeeHead::query()->pluck('name', 'id');
        // Annual / one-time heads from the fee structure stay single-amount even when a receipt
        // line dated to a month (e.g. pre-session March) carries them. Transport isn't in the
        // structure, so any head not listed as annual counts as monthly.
        $oneTimeHeads = [];
        foreach (FeeCalculator::forStudent($student, $session)['breakdown'] ?? [] as $row) {
            $freq = strtolower(str_replace(' ', '_', (string) ($row['frequency'] ?? 'monthly')));
            if (! in_array($freq, ['monthly', 'quarterly'], true)) {
                $oneTimeHeads[(int) ($row['fee_head_id'] ?? 0)] = true;
            }
        }
        $heads = [];
        foreach ($lines as $line) {
            $hid = (int) $line['fee_head_id'];
            $heads[$hid] ??= ['fee_head_id' => $hid, 'name' => (string) ($headNames[$hid] ?? 'Fee'), 'monthly' => false, 'amount' => 0.0, 'months' => []];
            $heads[$hid]['amount'] += (float) $line['charge'];
            $heads[$hid]['paid'] = ($heads[$hid]['paid'] ?? 0.0) + (float) $line['paid'];
            $heads[$hid]['discount'] = ($heads[$hid]['discount'] ?? 0.0) + (float) $line['discount'];
            if ($line['month'] !== null && ! isset($oneTimeHeads[$hid])) {
                $heads[$hid]['monthly'] = true;
                $m = (string) $line['month'];
                $heads[$hid]['months'][$m] ??= ['key' => $m, 'label' => (string) ($labels[$m] ?? $m), 'amount' => 0.0, 'paid' => 0.0, 'discount' => 0.0, 'charged' => true];
                $heads[$hid]['months'][$m]['amount'] += (float) $line['charge'];
                $heads[$hid]['months'][$m]['paid'] += (float) $line['paid'];
                $heads[$hid]['months'][$m]['discount'] += (float) $line['discount'];
            }
        }
        foreach ($heads as &$h) {
            // Every month of the session; months this student isn't billed show as not charged.
            if ($h['monthly']) {
                foreach ($months as $sm) {
                    $h['months'][$sm['key']] ??= ['key' => $sm['key'], 'label' => $sm['label'], 'amount' => 0.0, 'paid' => 0.0, 'discount' => 0.0, 'charged' => false];
                }
            }
            ksort($h['months']);
            $h['months'] = array_values($h['months']);
            $h['amount'] = round($h['amount'], 2);
            $h['paid'] = round($h['paid'] ?? 0, 2);
            $h['discount'] = round($h['discount'] ?? 0, 2);
        }
        unset($h);

        return response()->json([
            'session' => ['id' => $session->id, 'name' => $session->name],
            'heads' => array_values($heads),
        ]);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'student_id' => 'required|exists:students,id',
            'fee_head_id' => 'nullable|exists:fee_heads,id',
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'value' => 'required|numeric|min:0',
            'month_amounts' => 'nullable|array',
            'month_amounts.*' => 'nullable|numeric|min:0',
            'reason' => 'nullable|string|max:255',
        ]);

        $months = [];
        foreach ((array) ($data['month_amounts'] ?? []) as $month => $amount) {
            if (preg_match('/^\d{4}-\d{2}$/', (string) $month) && (float) $amount > 0) {
                $months[(string) $month] = round((float) $amount, 2);
            }
        }
        ksort($months);
        // Month-wise discounts need a head; the total is stored in value for lists/reports.
        if ($months !== [] && ! empty($data['fee_head_id'])) {
            $data['month_amounts'] = $months;
            $data['type'] = 'fixed';
            $data['value'] = array_sum($months);
        } else {
            $data['month_amounts'] = null;
        }

        return $data;
    }
}
