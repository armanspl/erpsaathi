<?php

namespace App\Http\Controllers\Erp\FeeManagement;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\FeeHead;
use App\Models\FeePayment;
use App\Models\Student;
use App\Models\StudentTransport;
use App\Services\FeeBalanceService;
use App\Services\FeeCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Fee History › Vehicle-wise — transport fee collected per vehicle in a period (day / month /
 * year / session / custom range, with a month-wise split) and the transport fee still pending
 * per vehicle (same maths as Fee Due).
 *
 * A receipt's transport line counts for the vehicle of the route written on it; older lines
 * without a route count for the student's vehicle (UDISE vehicle, else their transport route's
 * vehicle — the same rule as Stud_Rec_Sum's VEHICLE column).
 */
class VehicleIncomeController extends Controller
{
    private const NO_VEHICLE = 'No vehicle';

    public function index(Request $request)
    {
        $data = $request->validate([
            'period' => 'nullable|in:day,month,year,session,range',
            'date' => 'nullable|date_format:Y-m-d',
            'month' => 'nullable|date_format:Y-m',
            'year' => 'nullable|integer|min:2000|max:2100',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
        ]);

        $session = AcademicSession::fromRequest($request, true);
        [$from, $to, $label] = $this->periodRange($data, $session);

        $transportHeadId = (int) (FeeHead::query()->where('name', 'Transport')->value('id') ?? 0);
        $vehicleByStudent = $this->vehicleByStudent();
        $vehicleByRoute = DB::table('routes')
            ->leftJoin('vehicles', 'vehicles.id', '=', 'routes.vehicle_id')
            ->pluck('vehicles.vehicle_no', 'routes.id');

        // Month columns for the split (only when the period spans more than one month).
        $monthKeys = [];
        for ($c = Carbon::parse($from)->startOfMonth(); $c->lte(Carbon::parse($to)); $c->addMonth()) {
            $monthKeys[] = $c->format('Y-m');
        }

        // ---- Collected in the period ----
        $vehicles = [];
        $touch = function (string $v) use (&$vehicles, $monthKeys) {
            $vehicles[$v] ??= ['vehicle' => $v, 'collected' => 0.0, 'receipts' => [], 'students' => [], 'by_month' => array_fill_keys($monthKeys, 0.0), 'pending' => 0.0, 'pending_students' => 0, 'transport_students' => 0];
        };

        $payments = FeePayment::query()
            ->where('status', '!=', 'Rolled Back')
            ->whereBetween('payment_date', [$from, $to])
            ->get(['id', 'student_id', 'payment_date', 'amount', 'refunded_amount', 'items']);
        foreach ($payments as $p) {
            $gross = (float) $p->amount;
            $keep = $gross > 0 ? max(0.0, ($gross - (float) $p->refunded_amount) / $gross) : 1.0; // net of refunds
            foreach ((array) $p->items as $item) {
                if ((int) ($item['fee_head_id'] ?? 0) !== $transportHeadId || (float) ($item['amount'] ?? 0) <= 0) {
                    continue;
                }
                $routeVehicle = ! empty($item['transport_route_id']) ? trim((string) ($vehicleByRoute[$item['transport_route_id']] ?? '')) : '';
                $v = $routeVehicle !== '' ? $routeVehicle : ($vehicleByStudent[$p->student_id] ?? self::NO_VEHICLE);
                $amt = round((float) $item['amount'] * $keep, 2);
                $touch($v);
                $vehicles[$v]['collected'] += $amt;
                $vehicles[$v]['receipts'][$p->id] = true;
                $vehicles[$v]['students'][$p->student_id] = true;
                $mk = $p->payment_date->format('Y-m');
                if (isset($vehicles[$v]['by_month'][$mk])) {
                    $vehicles[$v]['by_month'][$mk] += $amt;
                }
            }
        }

        // ---- Pending transport fee (session months till the current month), per student's vehicle ----
        if ($session && $transportHeadId) {
            $balance = app(FeeBalanceService::class);
            $students = Student::query()->where('status', 'Active')->get();
            FeeCalculator::flushRuntimeCache();
            FeeCalculator::warmForStudents($students, collect([$session]));
            $balance->warmForStudents($students, collect([$session]));
            $current = now()->format('Y-m');
            $sessionMonths = array_values(array_filter(array_column($session->months(), 'key'), fn ($k) => $k <= $current));
            foreach ($students as $s) {
                [$fare] = $balance->transportFareAndHead($s);
                if ($fare <= 0) {
                    continue;
                }
                $v = $vehicleByStudent[$s->id] ?? self::NO_VEHICLE;
                $touch($v);
                $vehicles[$v]['transport_students']++;
                $due = (float) $balance->remainingForMonths($s, $session, $balance->filterMonthsFromFeeStart($s, $sessionMonths), null, null, [$transportHeadId])['due'];
                if ($due > 0.0001) {
                    $vehicles[$v]['pending'] += $due;
                    $vehicles[$v]['pending_students']++;
                }
            }
        }

        $rows = collect($vehicles)->map(fn ($v) => [
            'vehicle' => $v['vehicle'],
            'collected' => round($v['collected'], 2),
            'receipts' => count($v['receipts']),
            'paying_students' => count($v['students']),
            'transport_students' => $v['transport_students'],
            'pending' => round($v['pending'], 2),
            'pending_students' => $v['pending_students'],
            'by_month' => array_map(fn ($x) => round($x, 2), $v['by_month']),
        ])->sortBy(fn ($r) => [$r['vehicle'] === self::NO_VEHICLE ? 1 : 0, -$r['collected']])->values();

        return response()->json([
            'period' => ['from' => $from, 'to' => $to, 'label' => $label],
            'session' => $session ? ['id' => $session->id, 'name' => $session->name] : null,
            'months' => count($monthKeys) > 1
                ? array_map(fn ($k) => ['key' => $k, 'label' => Carbon::createFromFormat('Y-m', $k)->format('M Y')], $monthKeys)
                : [],
            'rows' => $rows,
            'totals' => [
                'collected' => round($rows->sum('collected'), 2),
                'receipts' => $rows->sum('receipts'),
                'pending' => round($rows->sum('pending'), 2),
                'pending_students' => $rows->sum('pending_students'),
                'transport_students' => $rows->sum('transport_students'),
                'by_month' => collect($monthKeys)->mapWithKeys(fn ($k) => [$k => round($rows->sum(fn ($r) => $r['by_month'][$k] ?? 0), 2)]),
            ],
        ]);
    }

    /** @return array{0: string, 1: string, 2: string} from, to (Y-m-d), label */
    private function periodRange(array $data, ?AcademicSession $session): array
    {
        $period = $data['period'] ?? 'session';
        switch ($period) {
            case 'day':
                $d = Carbon::parse($data['date'] ?? now()->toDateString());

                return [$d->toDateString(), $d->toDateString(), $d->format('d M Y')];
            case 'month':
                $m = Carbon::createFromFormat('!Y-m', $data['month'] ?? now()->format('Y-m'));

                return [$m->copy()->startOfMonth()->toDateString(), $m->copy()->endOfMonth()->toDateString(), $m->format('F Y')];
            case 'year':
                $y = (int) ($data['year'] ?? now()->year);

                return ["{$y}-01-01", "{$y}-12-31", "Year {$y}"];
            case 'range':
                $from = Carbon::parse($data['from'] ?? now()->startOfMonth()->toDateString());
                $to = Carbon::parse($data['to'] ?? now()->toDateString());
                if ($to->lt($from)) {
                    [$from, $to] = [$to, $from];
                }

                return [$from->toDateString(), $to->toDateString(), $from->format('d M Y').' – '.$to->format('d M Y')];
            default:
                if ($session?->start_date && $session?->end_date) {
                    return [$session->start_date->toDateString(), $session->end_date->toDateString(), 'Session '.$session->name];
                }

                return [now()->startOfYear()->toDateString(), now()->toDateString(), 'This year'];
        }
    }

    /**
     * Student id → vehicle no. (UDISE vehicle first, else the active transport route's vehicle),
     * the same rule as Stud_Rec_Sum's VEHICLE column.
     *
     * @return array<int, string>
     */
    private function vehicleByStudent(): array
    {
        $out = [];
        foreach (StudentTransport::query()->where('status', 'Active')->with('route.vehicle:id,vehicle_no')->get(['id', 'student_id', 'route_id']) as $t) {
            $v = trim((string) ($t->route?->vehicle?->vehicle_no ?? ''));
            if ($v !== '') {
                $out[(int) $t->student_id] = $v;
            }
        }
        foreach (DB::table('student_udise_details')->whereNotNull('vehicle')->where('vehicle', '!=', '')->pluck('vehicle', 'student_id') as $sid => $v) {
            $v = trim((string) $v);
            if ($v !== '' && strcasecmp($v, 'None') !== 0) {
                $out[(int) $sid] = $v;
            }
        }

        return $out;
    }
}
