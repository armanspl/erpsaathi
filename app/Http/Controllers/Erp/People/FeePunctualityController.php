<?php

namespace App\Http\Controllers\Erp\People;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\FeePayment;
use App\Models\Student;
use App\Services\FeeBalanceService;
use App\Services\FeeCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * People › Fee Punctuality — per student, month by month for the session so far: was the month's
 * fee paid by its due day (green), paid after it (amber), or is it still unpaid after the due day
 * (red)? Charges / paid / concessions come from FeeBalanceService (same maths as Fee Due); the
 * month counts as paid on the date of the last receipt that paid it.
 */
class FeePunctualityController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'due_day' => 'nullable|integer|min:1|max:31', // 31 = end of the month
        ]);
        $dueDay = (int) ($data['due_day'] ?? 10);

        $session = AcademicSession::fromRequest($request, true);
        if (! $session) {
            return response()->json(['session' => null, 'due_day' => $dueDay, 'months' => [], 'rows' => [], 'summary' => []]);
        }

        $students = Student::with(['schoolClass:id,name', 'section:id,name', 'father:id,name,phone'])
            ->where('status', 'Active')
            ->orderBy('school_class_id')
            ->orderBy('name')
            ->get();

        FeeCalculator::flushRuntimeCache();
        FeeCalculator::warmForStudents($students, collect([$session]));
        $balance = app(FeeBalanceService::class);

        // Session months up to (and including) the current month.
        $current = now()->format('Y-m');
        $sessionMonths = array_values(array_filter(array_column($session->months(), 'key'), fn ($k) => $k <= $current));
        $today = now()->toDateString();

        // Receipt dates per student per month, from the receipts' own fee lines.
        $payDates = $this->paymentDatesByMonth($students->pluck('id')->all(), (int) $session->id);

        $rows = [];
        foreach ($students as $student) {
            $calc = FeeCalculator::forStudent($student, $session);
            $paidInfo = $balance->paidByHead($student, $session);
            $keys = $balance->filterMonthsFromFeeStart($student, $sessionMonths);
            $result = $balance->remainingLinesForMonths($student, $session, $keys, $calc, $paidInfo);
            $firstBillable = $balance->firstBillableMonth($student, $session);

            // Charge / paid / concession / due per month (annual & one-time fees sit in the first billable month).
            $byMonth = [];
            foreach ($result['lines'] as $line) {
                $m = $line['month'] ?? $firstBillable;
                if (! $m || ! in_array($m, $keys, true)) {
                    continue; // pre-session lines (e.g. March paid on a 2026-27 receipt) are not this session's months
                }
                $byMonth[$m] ??= ['charge' => 0.0, 'paid' => 0.0, 'discount' => 0.0, 'due' => 0.0];
                foreach (['charge', 'paid', 'discount', 'due'] as $k) {
                    $byMonth[$m][$k] += (float) $line[$k];
                }
            }

            $months = [];
            $counts = ['on_time' => 0, 'late' => 0, 'overdue' => 0, 'upcoming' => 0];
            $lateDays = [];
            foreach ($sessionMonths as $m) {
                $mo = $byMonth[$m] ?? null;
                $dueDate = $dueDay >= 31
                    ? Carbon::createFromFormat('!Y-m', $m)->endOfMonth()->toDateString()
                    : Carbon::createFromFormat('Y-m-d', $m.'-'.str_pad((string) $dueDay, 2, '0', STR_PAD_LEFT))->toDateString();
                if (! $mo || $mo['charge'] <= 0.0001) {
                    $months[$m] = ['status' => 'none'];

                    continue;
                }
                $paidOn = $payDates[$student->id][$m] ?? null;
                if ($mo['due'] > 0.5) {
                    $status = $today > $dueDate ? 'overdue' : 'upcoming';
                } elseif ($mo['paid'] <= 0.0001) {
                    $status = 'on_time'; // fully covered by concession / waiver — nothing to pay
                } elseif ($paidOn && $paidOn > $dueDate) {
                    $status = 'late';
                    $lateDays[] = Carbon::parse($dueDate)->diffInDays(Carbon::parse($paidOn));
                } else {
                    $status = 'on_time';
                }
                $counts[$status]++;
                $months[$m] = [
                    'status' => $status,
                    'charge' => round($mo['charge'], 2),
                    'paid' => round($mo['paid'], 2),
                    'concession' => round($mo['discount'], 2),
                    'due' => round($mo['due'], 2),
                    'paid_on' => $paidOn,
                    'due_date' => $dueDate,
                ];
            }

            $rated = $counts['on_time'] + $counts['late'] + $counts['overdue'];
            // Colour by months left unpaid past their due day: 0 = regular (green),
            // 1–2 = irregular (amber), 3+ = defaulter (red). No fee charged = grey.
            $category = $rated === 0 ? 'no_fee'
                : ($counts['overdue'] === 0 ? 'regular' : ($counts['overdue'] <= 2 ? 'irregular' : 'defaulter'));

            $rows[] = [
                'student_id' => $student->id,
                'admission_no' => $student->admission_no,
                'name' => $student->name,
                'class' => $student->schoolClass?->name,
                'section' => $student->section?->name,
                'father' => $student->father?->name,
                'mobile' => $student->mobile ?: $student->father?->phone,
                'category' => $category,
                'on_time' => $counts['on_time'],
                'late' => $counts['late'],
                'overdue' => $counts['overdue'],
                'on_time_pct' => $rated ? (int) round($counts['on_time'] * 100 / $rated) : null,
                'avg_late_days' => $lateDays ? (int) round(array_sum($lateDays) / count($lateDays)) : 0,
                'due' => round((float) $result['due'], 2),
                'months' => $months,
            ];
        }

        $summary = ['students' => count($rows)];
        foreach (['regular', 'irregular', 'defaulter', 'no_fee'] as $c) {
            $summary[$c] = count(array_filter($rows, fn ($r) => $r['category'] === $c));
        }

        return response()->json([
            'session' => ['id' => $session->id, 'name' => $session->name],
            'due_day' => $dueDay,
            'months' => array_map(fn ($m) => ['key' => $m, 'label' => Carbon::createFromFormat('Y-m', $m)->format('M y')], $sessionMonths),
            'rows' => $rows,
            'summary' => $summary,
        ]);
    }

    /**
     * Latest receipt date per student per month — the date a month was (last) paid towards.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array<string, string>> studentId => [Y-m => Y-m-d]
     */
    private function paymentDatesByMonth(array $studentIds, int $sessionId): array
    {
        $out = [];
        $payments = FeePayment::query()
            ->whereIn('student_id', $studentIds)
            ->where('status', '!=', 'Rolled Back')
            ->touchingSessions([$sessionId])
            ->get(['id', 'student_id', 'payment_date', 'items', 'academic_session_id', 'multi_session', 'status', 'amount', 'refunded_amount']);

        foreach (FeePayment::slicesFor($payments, [$sessionId]) as $p) {
            $date = optional($p->payment_date)->format('Y-m-d');
            if (! $date) {
                continue;
            }
            foreach ((array) $p->items as $item) {
                if ((float) ($item['amount'] ?? 0) <= 0) {
                    continue;
                }
                $months = (array) (($item['months'] ?? null) ?: (($item['month'] ?? null) ? [$item['month']] : []));
                foreach ($months as $m) {
                    $m = substr((string) $m, 0, 7);
                    if (preg_match('/^\d{4}-\d{2}$/', $m) && (! isset($out[$p->student_id][$m]) || $date > $out[$p->student_id][$m])) {
                        $out[$p->student_id][$m] = $date;
                    }
                }
            }
        }

        return $out;
    }
}
