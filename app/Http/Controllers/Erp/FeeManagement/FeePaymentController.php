<?php

namespace App\Http\Controllers\Erp\FeeManagement;

use App\Http\Controllers\Controller;
use App\Mail\FeeReceiptEditOtpMail;
use App\Models\AcademicSession;
use App\Models\BankTransaction;
use App\Models\ErpFeeSetting;
use App\Models\FeeHead;
use App\Models\FeePayment;
use App\Models\FeePaymentAudit;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\StudentTransport;
use App\Services\DocumentDataBuilder;
use App\Services\DocumentRenderService;
use App\Services\FeeBalanceService;
use App\Services\FeeCalculator;
use App\Services\FeeMonthAllocator;
use App\Support\DashboardCache;
use App\Support\Tenancy\BackdateFee;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FeePaymentController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'student_id' => 'nullable|exists:students,id',
            'search' => 'nullable|string|max:100',
            'branch_id' => 'nullable|exists:branches,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'section_id' => 'nullable|exists:sections,id',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'period' => 'nullable|in:day,month,year',
            'date' => 'nullable|date',
            'min_amount' => 'nullable|numeric|min:0',
            'max_amount' => 'nullable|numeric|min:0',
            'order_by' => 'nullable|in:submitted,payment_date,amount,receipt_no',
            'order' => 'nullable|in:asc,desc',
            'with_due' => 'nullable|boolean',
            'limit' => 'nullable|integer|min:1|max:2000',
        ]);

        [$from, $to] = $this->resolveDateRange($data);

        $query = FeePayment::with([
            'student:id,name,admission_no,branch_id,school_class_id,section_id',
            'student.branch:id,name',
            'student.schoolClass:id,name',
            'student.section:id,name',
            'collectedBy:id,name',
            'editedBy:id,name',
            'rolledBackBy:id,name',
        ]);

        if (! empty($data['student_id'])) {
            $query->where('student_id', $data['student_id']);
        }

        $sessionFilterId = null;
        if (! AcademicSession::requestWantsAll($request)) {
            $session = AcademicSession::fromRequest($request);
            if ($session) {
                // A receipt that also pays another session's fees is listed under both sessions.
                $query->touchingSessions([$session->id]);
                $sessionFilterId = (int) $session->id;
            }
        }

        $inPeriod = function ($q) use ($from, $to) {
            if ($from) {
                $q->whereDate('payment_date', '>=', $from);
            }
            if ($to) {
                $q->whereDate('payment_date', '<=', $to);
            }
        };
        $search = trim((string) ($data['search'] ?? ''));

        if ($search === '') {
            $inPeriod($query);
        } else {
            // Receipt no. matches are found anywhere in the session (a receipt is looked up
            // directly); student name / admission no. matches still follow the report period.
            $term = '%' . addcslashes($search, '\\%_') . '%';
            $query->where(function ($q) use ($term, $inPeriod) {
                $q->where('receipt_no', 'like', $term)
                    ->orWhere(function ($q) use ($term, $inPeriod) {
                        $inPeriod($q);
                        $q->whereHas('student', function ($s) use ($term) {
                            $s->where('name', 'like', $term)->orWhere('admission_no', 'like', $term);
                        });
                    });
            });
        }

        if (! empty($data['min_amount'])) {
            $query->where('amount', '>=', $data['min_amount']);
        }
        if (isset($data['max_amount']) && $data['max_amount'] !== null && $data['max_amount'] !== '') {
            $query->where('amount', '<=', $data['max_amount']);
        }

        if (! empty($data['branch_id']) || ! empty($data['school_class_id']) || ! empty($data['section_id'])) {
            $query->whereHas('student', function ($q) use ($data) {
                if (! empty($data['branch_id'])) {
                    $q->forBranch((int) $data['branch_id']);
                }
                if (! empty($data['school_class_id'])) {
                    $q->where('school_class_id', $data['school_class_id']);
                }
                if (! empty($data['section_id'])) {
                    $q->where('section_id', $data['section_id']);
                }
            });
        }

        $orderBy = match ($data['order_by'] ?? 'payment_date') {
            'submitted' => 'id',
            'amount' => 'amount',
            'receipt_no' => 'receipt_no',
            default => 'payment_date',
        };
        $order = ($data['order'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($orderBy, $order)->orderByDesc('id');

        $limit = (int) ($data['limit'] ?? 400);
        $payments = $query->limit($limit)->get();
        $dues = [];
        if ($request->boolean('with_due')) {
            $session = AcademicSession::fromRequest($request, true);
            $uniqueStudents = $payments->pluck('student')->filter()->unique('id')->values();
            FeeCalculator::flushRuntimeCache();
            FeeCalculator::warmForStudents($uniqueStudents, $session ? collect([$session]) : collect());
            foreach ($uniqueStudents as $student) {
                $dues[$student->id] = FeeCalculator::forStudent($student, $session)['due'] ?? 0;
            }
        }

        return response()->json(
            $payments->map(function (FeePayment $p) use ($dues, $sessionFilterId) {
                $row = $this->presentPayment($p, $dues[$p->student_id] ?? null);
                // Multi-session receipt: the part that belongs to the selected session, for totals.
                if ($sessionFilterId && $p->multi_session && ($slice = $p->forSession($sessionFilterId))) {
                    $row['session_share'] = [
                        'amount' => (float) $slice->amount,
                        'refunded_amount' => (float) $slice->refunded_amount,
                        'discount_amount' => (float) $slice->discount_amount,
                        'fine_amount' => (float) $slice->fine_amount,
                    ];
                }

                return $row;
            })
        );
    }

    public function report(Request $request)
    {
        $data = $request->validate([
            'student_id' => 'nullable|exists:students,id',
            'search' => 'nullable|string|max:100',
            'branch_id' => 'nullable|exists:branches,id',
            'school_class_id' => 'nullable|exists:school_classes,id',
            'section_id' => 'nullable|exists:sections,id',
            'from' => 'nullable|date',
            'to' => 'nullable|date|after_or_equal:from',
            'period' => 'nullable|in:day,month,year',
            'date' => 'nullable|date',
            'min_amount' => 'nullable|numeric|min:0',
            'max_amount' => 'nullable|numeric|min:0',
            'order_by' => 'nullable|in:submitted,payment_date,amount,receipt_no',
            'order' => 'nullable|in:asc,desc',
        ]);

        $request->merge(['with_due' => false]);
        // Totals count only the selected session's share of a multi-session receipt.
        $payments = collect($this->index($request)->getData(true))
            ->map(fn (array $p) => isset($p['session_share']) ? array_merge($p, $p['session_share']) : $p);

        $groupKey = ! empty($data['section_id'])
            ? 'section'
            : (! empty($data['school_class_id']) ? 'class' : (! empty($data['branch_id']) ? 'branch' : 'branch_default'));

        $groups = $payments->groupBy(function (array $p) use ($groupKey) {
            return match ($groupKey) {
                'section' => ($p['student']['branch']['name'] ?? '—') . ' / ' . ($p['student']['school_class']['name'] ?? '—') . ' / ' . ($p['student']['section']['name'] ?? '—'),
                'class' => ($p['student']['branch']['name'] ?? '—') . ' / ' . ($p['student']['school_class']['name'] ?? '—'),
                'branch' => $p['student']['branch']['name'] ?? 'All branches',
                default => $p['student']['branch']['name'] ?? 'Unassigned',
            };
        })->map(function ($rows, $group) {
            $paid = (float) $rows->sum(fn ($r) => (float) $r['amount'] - (float) $r['refunded_amount']);
            $discount = (float) $rows->sum('discount_amount');
            $extra = (float) $rows->sum('fine_amount');
            $rollback = (float) $rows->sum('refunded_amount');

            return [
                'group' => $group,
                'receipts' => $rows->count(),
                'payable' => round($paid + $discount - $extra, 2),
                'discount' => round($discount, 2),
                'extra' => round($extra, 2),
                'paid' => round($paid, 2),
                'due' => 0,
                'rollback' => round($rollback, 2),
            ];
        })->values();

        $totalCollected = (float) $payments->sum(fn ($r) => (float) $r['amount'] - (float) $r['refunded_amount']);

        return response()->json([
            'total_collected' => round($totalCollected, 2),
            'groups' => $groups,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $payments = collect($this->index($request)->getData(true));
        $filename = 'fee-receipts-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($payments) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Receipt', 'Payment Date', 'Student', 'Admission No', 'Months', 'Fee Types', 'Paid', 'Refunded', 'Status', 'Mode']);
            foreach ($payments as $p) {
                $types = collect($p['items'] ?? [])->pluck('fee_head_name')->implode(', ');
                fputcsv($out, [
                    $p['receipt_no'] ?? '',
                    isset($p['payment_date']) ? substr((string) $p['payment_date'], 0, 10) : '',
                    $p['student']['name'] ?? '',
                    $p['student']['admission_no'] ?? '',
                    $p['months'] ?? '',
                    $types,
                    $p['amount'] ?? 0,
                    $p['refunded_amount'] ?? 0,
                    $p['status'] ?? '',
                    $p['payment_mode'] ?? '',
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Due breakdown for one student — powers the Pay Fee / Fee Receipt screens. */
    public function due(Request $request, Student $student)
    {
        $session = AcademicSession::fromRequest($request, true);
        $calc = FeeCalculator::forStudent($student, $session);
        $balance = app(FeeBalanceService::class);
        $paidByHead = $balance->paidByHead($student, $session);
        $paidMonths = $balance->paidMonths(
            $student,
            $session,
            $calc['breakdown'] ?? [],
            $paidByHead
        );
        $waivedMonths = $balance->waivedMonthKeys($student, $session);

        // Month-aware totals through current month so discount months reduce due (not fake payments).
        $monthKeys = [];
        if ($session) {
            $monthKeys = $balance->filterMonthsFromFeeStart(
                $student,
                collect($session->months())->map(fn ($m) => $m['key'] ?? null)->filter()->values()->all()
            );
            $now = now()->format('Y-m');
            $monthKeys = array_values(array_filter($monthKeys, fn ($k) => (string) $k <= $now));
            $remaining = $balance->remainingForMonths($student, $session, $monthKeys, $calc, $paidByHead);
            $calc['total_fee'] = $remaining['charge'];
            $calc['total_discount'] = $remaining['discount'];
            $calc['total_paid'] = $remaining['paid'];
            $calc['due'] = $remaining['due'];
            $calc['discount_details'] = $this->discountDetailRows($remaining['discount_details'] ?? []);
        }

        $transportHead = FeeHead::query()->firstOrCreate(
            ['name' => 'Transport'],
            ['description' => 'School transport fee']
        );

        // Concession (Fee Settings › Discounts / FEES DISCOUNT) still unused, per head and month,
        // worked out over the whole session the same way Fee Due does — so the Fee Receipt can
        // pre-fill each line's Discount for the months being paid. Annual/one-time heads: 'annual'.
        $concessionByHeadMonth = [];
        if ($session) {
            $allKeys = $balance->filterMonthsFromFeeStart($student, array_column($session->months(), 'key'));
            $whole = $balance->remainingForMonths($student, $session, $allKeys, $calc, $paidByHead);
            foreach ($whole['discount_details'] ?? [] as $d) {
                if (($d['source'] ?? '') !== 'concession') {
                    continue;
                }
                $h = (string) $d['fee_head_id'];
                $m = $d['month'] ?? 'annual';
                $concessionByHeadMonth[$h][$m] = round(($concessionByHeadMonth[$h][$m] ?? 0) + (float) $d['amount'], 2);
            }
        }

        // Fee Months / Transport Fee Months (People > Students) for every month the Fee Receipt /
        // Pay Fee month picker shows (previous, current and next session).
        $pickerKeys = collect(AcademicSession::neighbors($session))->filter()
            ->flatMap(fn (AcademicSession $s) => array_column($s->months(), 'key'))->unique()->values();
        [$fare] = $balance->transportFareAndHead($student);

        return response()->json([
            ...$calc,
            'fee_month_keys' => $pickerKeys->filter(fn ($k) => $balance->isFeeMonth($student, $k))->values(),
            'transport_month_keys' => $fare > 0
                ? $pickerKeys->filter(fn ($k) => $balance->isTransportMonth($student, $k))->values()
                : [],
            'paid_months' => $paidMonths,
            'waived_months' => $waivedMonths,
            'discount_months' => $balance->waiverMonthNumbers($student, $session),
            'paid_by_head' => $paidByHead['totals'],
            'paid_by_head_discount' => $paidByHead['discounts'],
            'paid_by_head_month' => $paidByHead['by_month'],
            'paid_by_head_month_discount' => $paidByHead['discount_by_month'],
            'concession_by_head_month' => (object) $concessionByHeadMonth,
            'transport_head_id' => $transportHead->id,
            'fee_start_month' => $balance->feeStartKey($student),
            'transport_fee_start_month' => $balance->transportFareAndHead($student)[2] ?? null,
            'is_rte' => Student::isRteIn((int) $student->id, $session),
            'payment_percentage' => Student::paymentPercentFor((int) $student->id),
            // Concessions saved for the student (Fee Discounts screen / FEES DISCOUNT import).
            'discount_records' => \App\Models\FeeDiscount::query()->where('student_id', $student->id)
                ->with('feeHead:id,name')->orderBy('id')->get()
                ->map(fn ($d) => [
                    'fee_head' => $d->feeHead->name ?? 'All heads',
                    'type' => $d->type,
                    'value' => (float) $d->value,
                    'reason' => $d->reason,
                ])->values(),
        ]);
    }

    /**
     * Discount / Waiver breakdown for the student's Fees tab: one row per source, fee head and
     * month, adding up to the due's total discount.
     *
     * @param  list<array{source: string, fee_head_id: int, month: ?string, amount: float}>  $details
     * @return list<array{source: string, fee_head: string, month: ?string, amount: float}>
     */
    private function discountDetailRows(array $details): array
    {
        $names = FeeHead::query()->whereIn('id', array_unique(array_column($details, 'fee_head_id')))->pluck('name', 'id');
        $order = ['waiver' => 0, 'concession' => 1, 'receipt' => 2];
        usort($details, fn ($a, $b) => [$order[$a['source']] ?? 9, (string) $a['month'], $a['fee_head_id']] <=> [$order[$b['source']] ?? 9, (string) $b['month'], $b['fee_head_id']]);

        return array_map(fn (array $d) => [
            'source' => $d['source'],
            'fee_head' => $names[$d['fee_head_id']] ?? 'Fee',
            'month' => $d['month'],
            'amount' => round($d['amount'], 2),
        ], $details);
    }

    private function paidByHeadForStudent(Student $student, ?AcademicSession $session = null): array
    {
        return app(FeeBalanceService::class)->paidByHead($student, $session);
    }

    private function paidMonthsForStudent(
        Student $student,
        ?AcademicSession $session = null,
        ?array $breakdown = null,
        ?array $paidInfo = null
    ): array {
        return app(FeeBalanceService::class)->paidMonths($student, $session, $breakdown, $paidInfo);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'student_id' => 'required|exists:students,id',
            'items' => 'nullable|array',
            'items.*.fee_head_id' => 'required_with:items|exists:fee_heads,id',
            // ₹0 is allowed on a line only together with a discount (a waiver line — checked below).
            'items.*.amount' => 'required_with:items|numeric|min:0',
            'items.*.charge' => 'nullable|numeric|min:0',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.months' => 'nullable|array',
            'items.*.months.*' => 'string|max:7',
            'months' => 'nullable|array',
            'months.*' => 'string|max:7',
            'fine_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'payment_mode' => ['required', Rule::in(['Cash', 'UPI', 'Card', 'Bank Transfer', 'Cheque', 'cash', 'upi', 'card', 'bank transfer', 'cheque'])],
            'bank_account_id' => 'nullable|exists:bank_accounts,id',
            'payment_date' => 'nullable|date',
            'remarks' => 'nullable|string|max:255',
            'reference_no' => 'nullable|string|max:100',
            'transport_fee' => 'nullable|numeric|min:0',
            'transport_discount' => 'nullable|numeric|min:0',
            'transport_charge' => 'nullable|numeric|min:0',
            'transport_route_id' => 'nullable|integer',
            'transport_stop_id' => 'nullable|integer',
            'backdate' => 'nullable|boolean',
            'receipt_no' => 'nullable|string|max:50',
            // Fee Receipt form totals at submission — checked against the saved lines below.
            'snapshot' => 'nullable|array',
            'snapshot.base_fee' => 'required_with:snapshot|numeric|min:0',
            'snapshot.individual_discount' => 'required_with:snapshot|numeric|min:0',
            'snapshot.overall_discount' => 'required_with:snapshot|numeric|min:0',
            'snapshot.lines' => 'nullable|array',
            'snapshot.lines.*.fee_head_id' => 'nullable',
            'snapshot.lines.*.name' => 'nullable|string|max:100',
            'snapshot.lines.*.fee' => 'numeric|min:0',
            'snapshot.lines.*.individual_discount' => 'numeric|min:0',
            'snapshot.lines.*.overall_discount' => 'numeric|min:0',
            'snapshot.lines.*.paid' => 'numeric|min:0',
            'snapshot.unpaid' => 'nullable|array',
            'snapshot.unpaid.*.fee_head_id' => 'nullable',
            'snapshot.unpaid.*.name' => 'required_with:snapshot.unpaid|string|max:100',
            'snapshot.unpaid.*.month' => 'nullable|string|max:7',
            'snapshot.unpaid.*.amount' => 'required_with:snapshot.unpaid|numeric|min:0',
        ]);

        foreach ($data['items'] ?? [] as $i => $line) {
            if ((float) ($line['amount'] ?? 0) <= 0 && (float) ($line['discount'] ?? 0) <= 0) {
                throw ValidationException::withMessages(["items.$i.amount" => 'Each fee line needs a paid amount or a discount.']);
            }
            // A discount lowers the fee owed — it can't be more than the fee itself.
            if (isset($line['charge']) && (float) ($line['discount'] ?? 0) > (float) $line['charge'] + 0.01) {
                throw ValidationException::withMessages(["items.$i.discount" => 'A discount cannot be more than the fee it is on.']);
            }
        }
        $transportFee = (float) ($data['transport_fee'] ?? 0);
        $transportDiscount = (float) ($data['transport_discount'] ?? 0);
        if ($transportDiscount > 0 && isset($data['transport_charge']) && $transportDiscount > (float) $data['transport_charge'] + 0.01) {
            throw ValidationException::withMessages(['transport_discount' => 'The transport discount cannot be more than the transport fee.']);
        }

        // Back-date entry (Super Admin → per-school switch): past payment date + own receipt no.
        // The session comes from the header picker like every other fee screen.
        $backdateAllowed = BackdateFee::allowed();
        $backdate = (bool) ($data['backdate'] ?? false);
        $manualReceiptNo = trim((string) ($data['receipt_no'] ?? ''));
        if (($backdate || $manualReceiptNo !== '') && ! $backdateAllowed) {
            throw ValidationException::withMessages(['payment_date' => 'Back-date fee entry is not enabled for this school.']);
        }
        if (! $backdateAllowed && ! empty($data['payment_date'])
            && Carbon::parse($data['payment_date'])->lt(now()->startOfDay())) {
            throw ValidationException::withMessages(['payment_date' => 'Payment date cannot be in the past — back-date fee entry is not enabled for this school.']);
        }
        if ($backdate) {
            if (empty($data['payment_date'])) {
                throw ValidationException::withMessages(['payment_date' => 'Enter the date this payment was made.']);
            }
            // +1 day: the server clock is UTC, the school's "today" can already be tomorrow.
            if (Carbon::parse($data['payment_date'])->gt(now()->addDay()->endOfDay())) {
                throw ValidationException::withMessages(['payment_date' => 'A back-dated payment cannot have a future date.']);
            }
        }
        // A typed receipt no. may repeat one already saved (receipt books restart / school's own
        // duplicates) — it is saved as entered.

        if (empty($data['items']) && $transportFee <= 0 && $transportDiscount <= 0) {
            throw ValidationException::withMessages(['items' => 'Add at least one fee item or a transport fee.']);
        }

        $session =AcademicSession::fromRequest($request, true);
        if (! $session) {
            throw ValidationException::withMessages(['student_id' => 'No academic session is selected — pick one in the header or set a current session in Settings.']);
        }

        // Normalize payment mode casing to stored enum values.
        $modeMap = [
            'cash' => 'Cash',
            'upi' => 'UPI',
            'card' => 'Card',
            'bank transfer' => 'Bank Transfer',
            'cheque' => 'Cheque',
        ];
        $paymentMode = $modeMap[strtolower($data['payment_mode'])] ?? $data['payment_mode'];

        $feeHeadNames = FeeHead::whereIn('id', collect($data['items'] ?? [])->pluck('fee_head_id'))->pluck('name', 'id');

        // RTE (Right to Education): no school fees — only the transport fee can be collected.
        if (Student::isRteIn((int) $data['student_id'], $session)) {
            foreach ($data['items'] ?? [] as $i => $line) {
                if (! Student::isTransportHeadName($feeHeadNames[$line['fee_head_id']] ?? null)) {
                    throw ValidationException::withMessages([
                        "items.$i.fee_head_id" => 'This is an RTE student — only the transport fee can be collected.',
                    ]);
                }
            }
        }
        $globalMonths = array_values(array_unique($data['months'] ?? []));

        $student = Student::findOrFail($data['student_id']);

        // Unit charges so multi-month lines can be split FIFO at save time.
        $unitByHead = [];
        $freqByHead = [];
        $monthsByHead = [];
        $calc = FeeCalculator::forStudent($student, $session);
        foreach ($calc['breakdown'] ?? [] as $row) {
            $hid = (int) ($row['fee_head_id'] ?? 0);
            if (! $hid) {
                continue;
            }
            $unitByHead[$hid] = (float) ($row['amount'] ?? 0);
            $freqByHead[$hid] = strtolower(str_replace(' ', '_', (string) ($row['frequency'] ?? 'monthly')));
            $monthsByHead[$hid] = \App\Support\FeeSchedule::chosenMonths($row);
        }

        $transportAssignment = StudentTransport::query()
            ->where('student_id', $student->id)
            ->where('status', 'Active')
            ->with('routeStop:id,fare')
            ->first();
        $transportFare = (float) ($transportAssignment?->routeStop?->fare ?? 0);
        $transportHead = null;
        if ($transportFare > 0) {
            $transportHead = FeeHead::query()->firstOrCreate(
                ['name' => 'Transport'],
                ['description' => 'School transport fee']
            );
            $unitByHead[$transportHead->id] = $transportFare;
            $freqByHead[$transportHead->id] = 'monthly';
        }

        $rawItems = collect($data['items'] ?? [])->map(function ($item) use ($feeHeadNames, $globalMonths) {
            $months = array_values(array_unique($item['months'] ?? $globalMonths));
            $amount = (float) $item['amount'];
            $charge = isset($item['charge']) ? (float) $item['charge'] : $amount;

            return array_filter([
                'fee_head_id' => (int) $item['fee_head_id'],
                'fee_head_name' => $feeHeadNames[$item['fee_head_id']] ?? 'Fee',
                'amount' => $amount,
                'charge' => max($charge, $amount),
                'discount' => isset($item['discount']) ? (float) $item['discount'] : 0.0,
                'months' => $months ?: null,
                'month' => $months[0] ?? null,
            ], fn ($v) => $v !== null);
        })->values();

        // Transport line: paid and/or discounted (a discount-only line is a transport waiver).
        if ($transportFee > 0 || $transportDiscount > 0) {
            $transportHead ??= FeeHead::query()->firstOrCreate(
                ['name' => 'Transport'],
                ['description' => 'School transport fee']
            );
            $transportCharge = (float) ($data['transport_charge'] ?? ($transportFee + $transportDiscount));
            // Only the student's Transport Fee Months (old rule: on/after transport fee start).
            $balanceService = app(FeeBalanceService::class);
            $transportMonths = array_values(array_filter(
                $globalMonths,
                fn ($m) => $balanceService->isTransportMonth($student, (string) $m)
            ));
            if ($globalMonths !== [] && $transportMonths === []) {
                throw ValidationException::withMessages([
                    'months' => 'Transport is not charged in '.implode(', ', $globalMonths).' (not in the student\'s Transport Fee Months, or before the transport Start Date).',
                ]);
            }
            $rawItems->push(array_filter([
                'fee_head_id' => $transportHead->id,
                'fee_head_name' => 'Transport',
                'amount' => $transportFee,
                'charge' => max($transportCharge, $transportFee + $transportDiscount),
                'discount' => $transportDiscount,
                'months' => $transportMonths ?: null,
                'month' => $transportMonths[0] ?? null,
                'transport_route_id' => $data['transport_route_id'] ?? null,
                'transport_stop_id' => $data['transport_stop_id'] ?? null,
            ], fn ($v) => $v !== null));
        }

        // Expand multi-month lines into one line per month (FIFO), so attribution never equal-splits.
        $items = collect();
        $runningCovered = []; // headId => month => paid+discount already allocated in this receipt
        $priorPaid = $this->paidByHeadForStudent($student, $session);
        foreach ($rawItems as $item) {
            $months = $item['months'] ?? [];
            $feeHeadId = (int) $item['fee_head_id'];
            $freq = $freqByHead[$feeHeadId] ?? 'monthly';
            $unit = (float) ($unitByHead[$feeHeadId] ?? 0);

            if (count($months) <= 1 || $unit <= 0) {
                $items->push(array_filter([
                    ...$item,
                    'discount' => ((float) ($item['discount'] ?? 0)) ?: null,
                ], fn ($v) => $v !== null));
                continue;
            }

            $already = $runningCovered[$feeHeadId] ?? [];
            $priorByMonth = $priorPaid['by_month'][(string) $feeHeadId] ?? [];
            $priorDisc = $priorPaid['discount_by_month'][(string) $feeHeadId] ?? [];
            foreach (array_unique(array_merge(array_keys($priorByMonth), array_keys($priorDisc), array_keys($already))) as $mk) {
                $already[$mk] = (float) ($already[$mk] ?? 0)
                    + (float) ($priorByMonth[$mk] ?? 0)
                    + (float) ($priorDisc[$mk] ?? 0);
            }

            $shares = FeeMonthAllocator::distribute(
                (float) $item['amount'],
                (float) ($item['discount'] ?? 0),
                $months,
                $unit,
                $already,
                $freq,
                $monthsByHead[$feeHeadId] ?? []
            );

            foreach ($shares as $monthKey => $share) {
                $paidTake = (float) $share['paid'];
                $discTake = (float) $share['discount'];
                if ($paidTake <= 0 && $discTake <= 0) {
                    continue;
                }
                $priorOnMonth = (float) ($already[$monthKey] ?? 0);
                $monthCharge = max(0.0, $unit - $priorOnMonth);
                if ($monthCharge <= 0) {
                    $monthCharge = $paidTake + $discTake;
                }

                $line = array_filter([
                    'fee_head_id' => $feeHeadId,
                    'fee_head_name' => $item['fee_head_name'] ?? 'Fee',
                    'amount' => round($paidTake, 2),
                    'charge' => round(max($monthCharge, $paidTake), 2),
                    'discount' => $discTake > 0 ? round($discTake, 2) : null,
                    'months' => [$monthKey],
                    'month' => $monthKey,
                    'transport_route_id' => $item['transport_route_id'] ?? null,
                    'transport_stop_id' => $item['transport_stop_id'] ?? null,
                ], fn ($v) => $v !== null);

                // Keep discount-only (waiver) lines too — they settle the month without income.
                if (($line['amount'] ?? 0) > 0 || ($line['discount'] ?? 0) > 0) {
                    $items->push($line);
                    $runningCovered[$feeHeadId][$monthKey] = ($runningCovered[$feeHeadId][$monthKey] ?? 0)
                        + $paidTake + $discTake;
                    $already[$monthKey] = ($already[$monthKey] ?? 0) + $paidTake + $discTake;
                }
            }
        }

        // Paid more than payable is collected in full on the line (no advance); its charge stays at the fee due.
        $items = $this->lineChargesAtDue($items, $unitByHead, $freqByHead, $priorPaid);

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Add at least one fee item or a transport fee.']);
        }

        $alreadyPaid = $this->paidMonthsForStudent($student, $session);
        $requestedMonths = collect($globalMonths)
            ->merge($items->flatMap(fn ($i) => $i['months'] ?? []))
            ->filter()
            ->unique()
            ->values();
        $overlap = $requestedMonths->intersect($alreadyPaid)->values()->all();
        if ($overlap !== []) {
            throw ValidationException::withMessages([
                'months' => 'These months are already paid: '.implode(', ', $overlap).'. Uncheck them and try again.',
            ]);
        }

        // Each line only in months the student is charged that kind of fee in (People > Students →
        // Fee Months / Transport Fee Months; unset = the old fee start rule).
        $balanceService = app(FeeBalanceService::class);
        $notCharged = $items->flatMap(function ($i) use ($balanceService, $student, $transportHead) {
            $isTransport = $transportHead && (int) $i['fee_head_id'] === (int) $transportHead->id;

            return collect($i['months'] ?? [])->filter(fn ($m) => $isTransport
                ? ! $balanceService->isTransportMonth($student, (string) $m)
                : ! $balanceService->isFeeMonth($student, (string) $m));
        })->unique()->sort()->values()->all();
        if ($notCharged !== []) {
            throw ValidationException::withMessages([
                'months' => 'These months are not in the student\'s Fee Months: '.implode(', ', $notCharged).'. Uncheck them, or tick them under People > Students.',
            ]);
        }

        // Receipt-level discount = the head-wise discounts actually saved on the lines (so it can
        // never claim a concession that no fee line carries); the posted total is only a fallback.
        $discountAmount = round((float) $items->sum(fn ($i) => (float) ($i['discount'] ?? 0)), 2);
        if ($discountAmount <= 0) {
            $discountAmount = (float) ($data['discount_amount'] ?? 0);
        }

        $amount = round((float) $items->sum('amount') + (float) ($data['fine_amount'] ?? 0), 2);
        $totalsSnapshot = isset($data['snapshot']) && FeePayment::hasTotalsSnapshot()
            ? $this->totalsSnapshot($data['snapshot'], $items, (float) ($data['fine_amount'] ?? 0))
            : null;
        $remarks = $data['remarks'] ?? null;
        if ($amount <= 0 && blank($remarks)) {
            // Nothing received: a pure waiver receipt (100% discount) — say so on the receipt.
            $remarks = 'Fee waiver — 100% discount, nothing received';
        }

        $attributes = [
            'student_id' => $data['student_id'],
            'academic_session_id' => $session->id,
            'items' => $items->values()->all(),
            'amount' => $amount,
            'discount_amount' => $discountAmount,
            ...(FeePayment::hasTotalsSnapshot() ? ['totals_snapshot' => $totalsSnapshot] : []),
            'fine_amount' => $data['fine_amount'] ?? 0,
            'payment_mode' => $paymentMode,
            'payment_date' => $data['payment_date'] ?? now()->toDateString(),
            'remarks' => $remarks,
            'reference_no' => $data['reference_no'] ?? null,
            'collected_by_id' => Auth::guard('erp')->id(),
        ];
        // Typed receipt no. (back-date entry, checked unique above) or the next number after the last receipt.
        $payment = $manualReceiptNo !== ''
            ? FeePayment::create(['receipt_no' => $manualReceiptNo] + $attributes)
            : FeePayment::createWithAutoReceiptNo($attributes, $session);

        // fee_payments has no bank_account_id column, so the link to the chosen account is a
        // BankTransaction (Deposit) instead — BankAccount::currentBalance() already sums these,
        // the same mechanism a manually-entered deposit or an imported fee payment uses.
        if (! empty($data['bank_account_id']) && FeePayment::hasBankAccountColumn()) {
            $payment->forceFill(['bank_account_id' => (int) $data['bank_account_id']])->save();
        }
        if (! empty($data['bank_account_id']) && (float) $payment->amount > 0) {
            BankTransaction::create([
                'bank_account_id' => $data['bank_account_id'],
                'type' => 'Deposit',
                'amount' => $payment->amount,
                'date' => $payment->payment_date,
                'reference_no' => $payment->receipt_no,
                'remarks' => 'Fee payment — '.$student->name,
            ]);
        }

        DashboardCache::forget();

        return response()->json($payment->load(['student:id,name,admission_no', 'collectedBy:id,name']), 201);
    }

    /**
     * Paid more than payable: the whole amount stays on the line as received (no advance, nothing
     * moved to other months), and the line's charge is set back to the fee actually due for that
     * month (the form raises it to the paid amount), so the receipt's totals still match its fees.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $items
     * @param  array{totals: array, discounts: array, by_month: array, discount_by_month: array}  $priorPaid
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function lineChargesAtDue(
        \Illuminate\Support\Collection $items,
        array $unitByHead,
        array $freqByHead,
        array $priorPaid
    ): \Illuminate\Support\Collection {
        // Already covered (paid + discount) per head / month, and per head for annual fees.
        $covered = [];
        $coveredTotal = [];
        foreach (['by_month', 'discount_by_month'] as $key) {
            foreach ($priorPaid[$key] ?? [] as $headKey => $months) {
                foreach ($months as $m => $v) {
                    $covered[(int) $headKey][$m] = ($covered[(int) $headKey][$m] ?? 0) + (float) $v;
                }
            }
        }
        foreach ($priorPaid['totals'] ?? [] as $headKey => $v) {
            $coveredTotal[(int) $headKey] = (float) $v + (float) ($priorPaid['discounts'][$headKey] ?? 0);
        }

        return $items->map(function (array $item) use ($unitByHead, $freqByHead, &$covered, &$coveredTotal) {
            $headId = (int) ($item['fee_head_id'] ?? 0);
            $unit = (float) ($unitByHead[$headId] ?? 0);
            $month = $item['months'][0] ?? ($item['month'] ?? null);
            $amount = (float) ($item['amount'] ?? 0);
            $discount = (float) ($item['discount'] ?? 0);
            if ($unit <= 0 || $month === null) {
                return $item;
            }

            $isAnnual = in_array($freqByHead[$headId] ?? 'monthly', ['annual', 'one_time'], true);
            $dueNow = $isAnnual
                ? max(0.0, $unit - (float) ($coveredTotal[$headId] ?? 0))
                : max(0.0, $unit - (float) ($covered[$headId][$month] ?? 0));
            $covered[$headId][$month] = ($covered[$headId][$month] ?? 0) + $amount + $discount;
            $coveredTotal[$headId] = ($coveredTotal[$headId] ?? 0) + $amount + $discount;

            if ($amount + $discount <= $dueNow + 0.01) {
                return $item;
            }

            return [...$item, 'charge' => round(max($dueNow, $discount), 2)];
        })->values();
    }

    /**
     * Receipt totals snapshot from the Fee Receipt form, re-derived from the lines being saved:
     * received and total discount come from the lines themselves, and the form's base fee must
     * equal the lines' fees plus the selected months left fully unpaid (which get no line). A
     * mismatch means the form and the save disagree, so nothing is saved.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $items
     */
    private function totalsSnapshot(array $snapshot, \Illuminate\Support\Collection $items, float $fine): array
    {
        $received = round((float) $items->sum(fn ($i) => (float) ($i['amount'] ?? 0)), 2);
        $totalDiscount = round((float) $items->sum(fn ($i) => (float) ($i['discount'] ?? 0)), 2);
        // A line's fee is its charge (the fee due — see lineChargesAtDue), so paying more than
        // payable doesn't inflate the fee total.
        $lineFees = (float) $items->sum(fn ($i) => isset($i['charge'])
            ? max((float) $i['charge'], (float) ($i['discount'] ?? 0))
            : (float) ($i['amount'] ?? 0) + (float) ($i['discount'] ?? 0));
        $unpaid = collect($snapshot['unpaid'] ?? [])->map(fn ($u) => [
            'fee_head_id' => isset($u['fee_head_id']) ? (int) $u['fee_head_id'] : null,
            'name' => (string) $u['name'],
            'month' => $u['month'] ?? null,
            'amount' => round((float) $u['amount'], 2),
        ])->filter(fn ($u) => $u['amount'] > 0)->values();

        $base = round((float) $snapshot['base_fee'], 2);
        $individual = round((float) $snapshot['individual_discount'], 2);
        $overall = round((float) $snapshot['overall_discount'], 2);
        $payable = round($base - $totalDiscount, 2);
        $dueAfter = round($payable - $received, 2);

        // Received above the payable is allowed: the whole amount is collected, due is ₹0.
        $mismatch = abs($base - round($lineFees + $unpaid->sum('amount'), 2)) > 0.01
            || abs($individual + $overall - $totalDiscount) > 0.01
            || $payable < -0.01;
        if ($mismatch) {
            throw ValidationException::withMessages([
                'items' => 'The receipt totals do not match its fee lines — reload the Fee Receipt page and enter the fee again.',
            ]);
        }

        return [
            'version' => 1,
            'base_fee' => $base,
            'individual_discount' => $individual,
            'overall_discount' => $overall,
            'total_discount' => $totalDiscount,
            'payable' => $payable,
            'received' => $received,
            'fine' => round($fine, 2),
            'due_after' => max(0.0, $dueAfter),
            // Fee-wise split as entered on the form (which discount box each rupee came from).
            'lines' => collect($snapshot['lines'] ?? [])->map(fn ($l) => [
                'fee_head_id' => $l['fee_head_id'] ?? null,
                'name' => (string) ($l['name'] ?? ''),
                'fee' => round((float) ($l['fee'] ?? 0), 2),
                'individual_discount' => round((float) ($l['individual_discount'] ?? 0), 2),
                'overall_discount' => round((float) ($l['overall_discount'] ?? 0), 2),
                'paid' => round((float) ($l['paid'] ?? 0), 2),
            ])->values()->all(),
            'unpaid' => $unpaid->all(),
        ];
    }

    /** Printable deposit receipt for a collected fee payment. */
    public function receipt(FeePayment $payment)
    {
        $payment->load([
            'student:id,name,admission_no,roll_no,mobile,address,address_line_2,city,branch_id,school_class_id,section_id,father_id,mother_id',
            'student.branch:id,name',
            'student.schoolClass:id,name',
            'student.section:id,name',
            'student.father:id,name',
            'student.mother:id,name',
            'academicSession:id,name',
            'collectedBy:id,name',
        ]);

        $student = $payment->student;
        $session = $payment->academicSession;
        $school = SchoolSetting::current();
        $paidNet = round((float) $payment->amount - (float) $payment->refunded_amount, 2);
        $discount = (float) $payment->discount_amount;
        $payable = round($paidNet + $discount, 2);

        $monthKeys = collect($payment->items ?? [])
            ->flatMap(function ($item) {
                if (! empty($item['months']) && is_array($item['months'])) {
                    return $item['months'];
                }
                if (! empty($item['month'])) {
                    return [$item['month']];
                }

                return [];
            })
            ->filter()
            ->unique()
            ->values();

        $monthsLabel = $monthKeys->map(function ($m) {
            try {
                return Carbon::createFromFormat('Y-m', (string) $m)->format('F Y');
            } catch (\Throwable) {
                return (string) $m;
            }
        })->implode(', ');

        if ($monthsLabel === '') {
            $monthsLabel = $payment->payment_date
                ? Carbon::parse($payment->payment_date)->format('F Y')
                : '—';
        }

        $lines = [];
        $sno = 1;
        $grossFees = 0.0;
        foreach ($payment->items ?? [] as $item) {
            $itemMonths = [];
            if (! empty($item['months']) && is_array($item['months'])) {
                $itemMonths = $item['months'];
            } elseif (! empty($item['month'])) {
                $itemMonths = [$item['month']];
            }
            $duration = collect($itemMonths)->map(function ($m) {
                try {
                    return Carbon::createFromFormat('Y-m', (string) $m)->format('F Y');
                } catch (\Throwable) {
                    return (string) $m;
                }
            })->implode(', ');
            if ($duration === '') {
                $duration = $monthsLabel;
            }

            // Same math as the receipt PDF: the line's fee (stored charge) − discount = payable;
            // payable − paid = dues left on it. Old lines without a charge fall back to paid + discount.
            $paid = (float) ($item['amount'] ?? 0);
            $itemDiscount = (float) ($item['discount'] ?? 0);
            $itemFee = max((float) ($item['charge'] ?? 0), $paid + $itemDiscount);
            $itemPayable = round($itemFee - $itemDiscount, 2);
            $grossFees += $itemFee;

            $lines[] = [
                'sno' => $sno++,
                'fee_particulars' => (string) ($item['fee_head_name'] ?? 'Fee'),
                'duration' => $duration,
                'payable' => $itemPayable,
                'paid' => $paid,
                'dues' => round(max(0, $itemPayable - $paid), 2),
            ];
        }

        if ($lines === [] && $paidNet > 0) {
            $lines[] = [
                'sno' => 1,
                'fee_particulars' => 'Fee payment',
                'duration' => $monthsLabel,
                'payable' => $payable,
                'paid' => $paidNet,
                'dues' => 0,
            ];
        }

        // Receipts with a form snapshot: selected months left fully unpaid are listed too (₹0 paid),
        // and the totals are the form's, so the receipt matches what was collected.
        $snapshot = is_array($payment->totals_snapshot) ? $payment->totals_snapshot : null;
        foreach ($snapshot['unpaid'] ?? [] as $u) {
            $lines[] = [
                'sno' => $sno++,
                'fee_particulars' => (string) $u['name'],
                'duration' => ! empty($u['month']) ? Carbon::createFromFormat('Y-m', (string) $u['month'])->format('F Y') : $monthsLabel,
                'payable' => (float) $u['amount'],
                'paid' => 0.0,
                'dues' => (float) $u['amount'],
            ];
        }

        $printedAt = $payment->created_at
            ? Carbon::parse($payment->created_at)->format('j M Y, h:i a')
            : ($payment->payment_date
                ? Carbon::parse($payment->payment_date)->format('j M Y')
                : now()->format('j M Y, h:i a'));

        return response()->json([
            'type' => 'deposit',
            'school' => [
                'name' => $school->school_name ?: 'Global Access School',
                'address' => $school->formatted_address,
                'phone' => $school->phone,
                'email' => $school->email,
                'logo_path' => $school->logo_url,
                'udise_no' => $school->udise_code,
            ],
            'receipt_no' => $payment->receipt_no,
            'printed_at' => $printedAt,
            'session' => [
                'id' => $session?->id,
                'name' => $session?->name ?? '—',
            ],
            'months_bar' => $monthsLabel,
            'student' => [
                'id' => $student?->id,
                'name' => $student?->name,
                'admission_no' => $student?->admission_no,
                'roll_no' => $student?->roll_no,
                'father' => $student?->father?->name,
                'mother' => $student?->mother?->name,
                'mobile' => $student?->mobile,
                'address' => trim(implode(', ', array_filter([$student?->address, $student?->address_line_2, $student?->city]))),
                'branch' => $student?->branch?->name,
                'class' => $student?->schoolClass?->name,
                'section' => $student?->section?->name,
                'photo_url' => null,
            ],
            'lines' => $lines,
            // Fees on this receipt before discount: the form snapshot when saved with one, else the
            // lines (paid + discount for old receipts without a charge).
            'amount_payable' => $snapshot
                ? (float) $snapshot['base_fee']
                : ($grossFees > 0 ? round(max($grossFees, $payable), 2) : $payable),
            'counter_discount' => $snapshot ? (float) $snapshot['total_discount'] : $discount,
            'amount_paid' => $paidNet,
            // Only known for snapshot receipts; refunds since then are counted (paid is net of them).
            'balance_dues' => $snapshot
                ? round(max(0, (float) $snapshot['payable'] + (float) ($snapshot['fine'] ?? 0) - $paidNet), 2)
                : null,
            'payment_mode' => strtoupper((string) $payment->payment_mode),
            'paid_at' => ErpFeeSetting::current()->receipt_paid_at ?: 'SCHOOL',
            'remarks' => $payment->remarks,
        ]);
    }

    public function downloadPdf(FeePayment $payment, DocumentRenderService $renderer, DocumentDataBuilder $dataBuilder): StreamedResponse
    {
        // Two identical copies (school + parent) on one A4 sheet with a cut line — same payment, same receipt no.
        // Imported receipts can be session-qualified ("1898/26-27"); "/" is not allowed in a download filename.
        return $renderer->streamPdfDuplicateA4('fee_receipt', $dataBuilder->feeReceipt($payment), str_replace(['/', '\\'], '-', $payment->receipt_no ?: 'fee-receipt').'.pdf');
    }

    public function refund(Request $request, FeePayment $payment)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:' . ($payment->amount - $payment->refunded_amount)],
            'reason' => 'required|string|max:255',
        ]);

        $newRefundedTotal = $payment->refunded_amount + $data['amount'];

        $payment->update([
            'refunded_amount' => $newRefundedTotal,
            'refund_reason' => $data['reason'],
            'refunded_at' => now(),
            'status' => $newRefundedTotal >= $payment->amount ? 'Refunded' : 'Partially Refunded',
        ]);

        DashboardCache::forget();

        return response()->json($payment->load(['student:id,name,admission_no', 'collectedBy:id,name']));
    }

    /** Minutes an edit-approval code stays valid, and wrong tries allowed before it is void. */
    private const EDIT_OTP_MINUTES = 10;

    private const EDIT_OTP_MAX_TRIES = 5;

    /**
     * Step 1 of an edit: check the edited receipt exactly as update() will, then email a 6-digit
     * code to the school's email (School Settings). The code approves only this exact edit, by
     * this user, for EDIT_OTP_MINUTES — a new request replaces the previous code.
     */
    public function requestEditOtp(Request $request, FeePayment $payment)
    {
        $edit = $this->prepareEdit($request, $payment);

        $settings = SchoolSetting::current();
        $email = trim((string) $settings->email);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'otp' => 'No school email is set. Add one in Settings › School Settings to approve receipt edits.',
            ]);
        }

        $otp = (string) random_int(100000, 999999);
        Cache::put($this->editOtpKey($payment), [
            'hash' => Hash::make($otp),
            'fingerprint' => $edit['fingerprint'],
            'tries' => 0,
        ], now()->addMinutes(self::EDIT_OTP_MINUTES));

        $payment->loadMissing('student:id,name,admission_no');
        try {
            Mail::to($email)->send(new FeeReceiptEditOtpMail($otp, [
                'school' => (string) ($settings->school_name ?: config('app.name')),
                'receipt_no' => (string) $payment->receipt_no,
                'student' => (string) ($payment->student?->name ?? ''),
                'admission_no' => (string) ($payment->student?->admission_no ?? ''),
                'editor' => (string) (Auth::guard('erp')->user()?->name ?? 'A user'),
                'reason' => $edit['data']['reason'],
                'before_total' => (float) $payment->amount,
                'after_total' => $edit['amount'],
                'changes' => $this->editChangeList($payment, $edit),
                'minutes' => self::EDIT_OTP_MINUTES,
            ]));
        } catch (\Throwable $e) {
            Cache::forget($this->editOtpKey($payment));
            report($e);

            throw ValidationException::withMessages(['otp' => 'The approval email could not be sent. Check the mail settings and try again.']);
        }

        return response()->json([
            'sent_to' => $this->maskEmail($email),
            'expires_in' => self::EDIT_OTP_MINUTES * 60,
        ]);
    }

    /**
     * Step 2: correct a payment that was entered wrong (amount, date, fee head, months, mode,
     * reference) once the emailed code is entered. The code must belong to this same edit.
     * Dashboard fee snapshots are invalidated below so the next load recomputes from this row.
     */
    public function update(Request $request, FeePayment $payment)
    {
        $edit = $this->prepareEdit($request, $payment);
        $this->verifyEditOtp($request, $payment, $edit['fingerprint']);

        ['data' => $data, 'items' => $items, 'amount' => $amount, 'discount_amount' => $discountAmount,
            'multi_session' => $multiSession, 'session_fines' => $sessionFines] = $edit;

        $before = $payment->only(['items', 'amount', 'discount_amount', ...(FeePayment::hasTotalsSnapshot() ? ['totals_snapshot'] : []), 'fine_amount', 'payment_mode', 'payment_date', 'reference_no', 'remarks']);

        DB::transaction(function () use ($payment, $items, $amount, $discountAmount, $data, $before, $multiSession, $sessionFines) {
            $payment->update([
                'items' => $items->values()->all(),
                'multi_session' => $multiSession,
                'session_fines' => $sessionFines,
                'amount' => $amount,
                'discount_amount' => $discountAmount,
                // The form snapshot described the receipt as first saved; after an edit the receipt
                // prints from its edited lines (the audit entry keeps the old snapshot).
                ...(FeePayment::hasTotalsSnapshot() ? ['totals_snapshot' => null] : []),
                'fine_amount' => $data['fine_amount'] ?? 0,
                'payment_mode' => $data['payment_mode'],
                'payment_date' => $data['payment_date'],
                'reference_no' => $data['reference_no'] ?? null,
                'remarks' => $data['remarks'] ?? null,
                'edited_at' => now(),
                'edited_by_id' => Auth::guard('erp')->id(),
            ]);

            FeePaymentAudit::create([
                'fee_payment_id' => $payment->id,
                'action' => 'Edit',
                'before' => $before,
                'after' => $payment->only(['items', 'amount', 'discount_amount', 'fine_amount', 'payment_mode', 'payment_date', 'reference_no', 'remarks']),
                'reason' => $data['reason'].' (approved by OTP to school email)',
                'performed_by_id' => Auth::guard('erp')->id(),
            ]);
        });

        DashboardCache::forget();

        return response()->json($this->presentPayment(
            $payment->fresh(['student', 'collectedBy', 'editedBy', 'rolledBackBy'])
        ));
    }

    /** One pending code per school database + receipt + user. */
    private function editOtpKey(FeePayment $payment): string
    {
        return 'fee-edit-otp:'.DB::connection()->getDatabaseName().':'.$payment->id.':'.Auth::guard('erp')->id();
    }

    private function verifyEditOtp(Request $request, FeePayment $payment, string $fingerprint): void
    {
        $otp = (string) $request->validate(['otp' => 'required|digits:6'], [
            'otp.required' => 'Enter the 6-digit code sent to the school email.',
            'otp.digits' => 'The code has 6 digits.',
        ])['otp'];

        $key = $this->editOtpKey($payment);
        $pending = Cache::get($key);
        if (! $pending) {
            throw ValidationException::withMessages(['otp' => 'This code has expired or was never sent. Send a new code.']);
        }
        if (! hash_equals($pending['fingerprint'], $fingerprint)) {
            throw ValidationException::withMessages(['otp' => 'The edit changed after the code was sent. Send a new code for these changes.']);
        }
        if (! Hash::check($otp, $pending['hash'])) {
            $pending['tries']++;
            if ($pending['tries'] >= self::EDIT_OTP_MAX_TRIES) {
                Cache::forget($key);

                throw ValidationException::withMessages(['otp' => 'Too many wrong codes. Send a new code.']);
            }
            Cache::put($key, $pending, now()->addMinutes(self::EDIT_OTP_MINUTES));

            throw ValidationException::withMessages(['otp' => 'Wrong code. '.(self::EDIT_OTP_MAX_TRIES - $pending['tries']).' tries left.']);
        }

        Cache::forget($key);
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = explode('@', $email, 2) + [1 => ''];

        return mb_substr($name, 0, min(2, mb_strlen($name))).str_repeat('*', max(1, mb_strlen($name) - 2)).'@'.$domain;
    }

    /**
     * Plain-language list of what an edit changes, for the approval email.
     *
     * @return list<string>
     */
    private function editChangeList(FeePayment $payment, array $edit): array
    {
        $line = fn (array $i) => ($i['fee_head_name'] ?? 'Fee')
            .(($m = (array) ($i['months'] ?? array_filter([$i['month'] ?? null]))) ? ' ('.implode(', ', array_map(
                fn ($k) => preg_match('/^\d{4}-\d{2}$/', (string) $k) ? Carbon::createFromFormat('Y-m', $k)->format('M Y') : (string) $k,
                $m
            )).')' : '')
            .': paid ₹'.number_format((float) ($i['amount'] ?? 0), 2)
            .((float) ($i['discount'] ?? 0) > 0 ? ', discount ₹'.number_format((float) $i['discount'], 2) : '');

        $old = array_map($line, $payment->items ?? []);
        $new = array_map($line, $edit['items']->all());
        $changes = [];
        foreach (array_diff($old, $new) as $l) {
            $changes[] = 'Before: '.$l;
        }
        foreach (array_diff($new, $old) as $l) {
            $changes[] = 'After: '.$l;
        }

        $data = $edit['data'];
        $fields = [
            'Payment date' => [$payment->payment_date?->format('d-m-Y'), Carbon::parse($data['payment_date'])->format('d-m-Y')],
            'Payment mode' => [$payment->payment_mode, $data['payment_mode']],
            'Fine' => ['₹'.number_format((float) $payment->fine_amount, 2), '₹'.number_format((float) ($data['fine_amount'] ?? 0), 2)],
            'Reference no.' => [(string) $payment->reference_no, (string) ($data['reference_no'] ?? '')],
            'Remarks' => [(string) $payment->remarks, (string) ($data['remarks'] ?? '')],
        ];
        foreach ($fields as $label => [$from, $to]) {
            if ((string) $from !== (string) $to) {
                $changes[] = $label.': '.($from !== '' && $from !== null ? $from : '—').' → '.($to !== '' ? $to : '—');
            }
        }

        return $changes;
    }

    /**
     * Validate an edit and work out the receipt's new lines and totals (shared by the code request
     * and the save, so a code is only sent for an edit that will save). The fingerprint ties a
     * code to these exact changes.
     *
     * @return array{data: array<string, mixed>, items: \Illuminate\Support\Collection, amount: float, discount_amount: float, multi_session: bool, session_fines: ?array, fingerprint: string}
     */
    private function prepareEdit(Request $request, FeePayment $payment): array
    {
        if ($payment->status === 'Rolled Back') {
            throw ValidationException::withMessages(['status' => 'This receipt has been rolled back and can no longer be edited.']);
        }

        $data = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.fee_head_id' => 'required|exists:fee_heads,id',
            'items.*.amount' => 'required|numeric|min:0.01',
            'items.*.discount' => 'nullable|numeric|min:0',
            'items.*.months' => 'nullable|array',
            'items.*.months.*' => 'string|max:7',
            'fine_amount' => 'nullable|numeric|min:0',
            'payment_mode' => ['required', Rule::in(['Cash', 'UPI', 'Card', 'Bank Transfer', 'Cheque'])],
            'payment_date' => 'required|date',
            'reference_no' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:255',
            'reason' => 'required|string|max:255',
        ]);

        $feeHeadNames = FeeHead::whereIn('id', collect($data['items'])->pluck('fee_head_id'))->pluck('name', 'id');

        $items = collect($data['items'])->map(function ($item) use ($feeHeadNames) {
            $months = array_values(array_unique($item['months'] ?? []));
            $amount = round((float) $item['amount'], 2);
            $discount = round((float) ($item['discount'] ?? 0), 2);

            return array_filter([
                'fee_head_id' => (int) $item['fee_head_id'],
                'fee_head_name' => $feeHeadNames[$item['fee_head_id']] ?? 'Fee',
                'amount' => $amount,
                'charge' => $amount + $discount,
                'discount' => $discount ?: null,
                'months' => $months ?: null,
                'month' => $months[0] ?? null,
            ], fn ($v) => $v !== null);
        })->values();

        // Multi-session (imported) receipt: keep each line's own academic session and source
        // details across the edit, matched by fee head + months, so the money stays in its session.
        $multiSession = false;
        if ($payment->multi_session) {
            $originals = collect($payment->items ?? []);
            $items = $items->map(function (array $item) use ($originals) {
                $sig = fn (array $i) => ($i['fee_head_id'] ?? 0).'|'.implode(',', (array) ($i['months'] ?? array_filter([$i['month'] ?? null])));
                $match = $originals->first(fn ($o) => $sig($o) === $sig($item))
                    ?? $originals->where('fee_head_id', $item['fee_head_id'])->first();

                return $match
                    ? $item + array_intersect_key($match, array_flip(['academic_session_id', 'session', 'class', 'source_receipt', 'source_head', 'remarks']))
                    : $item;
            })->values();
            $multiSession = $items->map(fn ($i) => $payment->itemSessionId($i))->unique()->count() > 1;
        }

        // Only NEWLY added (fee head, month) pairs need to be checked against other receipts —
        // months this payment already covered before the edit are status quo, not a new
        // collision, even if legacy/imported data happens to overlap them elsewhere.
        $originalHeadMonths = collect($payment->items ?? [])->flatMap(
            fn ($i) => collect($i['months'] ?? array_filter([$i['month'] ?? null]))
                ->map(fn ($m) => ($i['fee_head_id'] ?? 0) . ':' . $m)
        )->unique();
        $newHeadMonths = $items->flatMap(fn ($i) => collect($i['months'] ?? [])->map(
            fn ($m) => $i['fee_head_id'] . ':' . $m
        ))->unique()->diff($originalHeadMonths)->values();
        if ($newHeadMonths->isNotEmpty()) {
            $overlap = FeePayment::query()
                ->where('student_id', $payment->student_id)
                ->touchingSessions($items->map(fn ($i) => $payment->itemSessionId($i))->push((int) $payment->academic_session_id)->unique()->values()->all())
                ->where('id', '!=', $payment->id)
                ->where('status', '!=', 'Rolled Back')
                ->get(['items'])
                ->flatMap(fn (FeePayment $p) => collect($p->items ?? [])->flatMap(
                    fn ($i) => collect($i['months'] ?? array_filter([$i['month'] ?? null]))
                        ->map(fn ($m) => ($i['fee_head_id'] ?? 0) . ':' . $m)
                ))
                ->unique()
                ->intersect($newHeadMonths)
                ->values()
                ->map(fn ($key) => explode(':', $key, 2)[1] ?? $key)
                ->all();
            if ($overlap !== []) {
                throw ValidationException::withMessages([
                    'months' => 'These months are already paid on another receipt for the same fee head: ' . implode(', ', $overlap) . '.',
                ]);
            }
        }

        $amount = round((float) $items->sum('amount') + (float) ($data['fine_amount'] ?? 0), 2);
        if ($amount < (float) $payment->refunded_amount) {
            throw ValidationException::withMessages([
                'items' => 'The new amount (₹' . number_format($amount, 2) . ') is less than the ₹' . number_format((float) $payment->refunded_amount, 2) . ' already refunded on this receipt.',
            ]);
        }
        $discountAmount = (float) $items->sum(fn ($i) => (float) ($i['discount'] ?? 0));

        // A changed fine on a multi-session receipt can no longer be split reliably — it then
        // counts in the receipt's own session (session_fines cleared).
        $sessionFines = $multiSession && round((float) ($data['fine_amount'] ?? 0), 2) === round((float) $payment->fine_amount, 2)
            ? $payment->session_fines
            : null;

        $fingerprint = hash('sha256', json_encode([
            $items->values()->all(),
            round((float) ($data['fine_amount'] ?? 0), 2),
            $data['payment_mode'],
            Carbon::parse($data['payment_date'])->toDateString(),
            $data['reference_no'] ?? null,
            $data['remarks'] ?? null,
            trim($data['reason']),
        ]));

        return [
            'data' => $data,
            'items' => $items,
            'amount' => $amount,
            'discount_amount' => $discountAmount,
            'multi_session' => $multiSession,
            'session_fines' => $sessionFines,
            'fingerprint' => $fingerprint,
        ];
    }

    /**
     * Void an entire receipt. The row is never deleted — status flips to "Rolled Back" and
     * refunded_amount is set to the full amount so every due/paid calculation (which already
     * nets amount - refunded_amount) treats it as contributing nothing, restoring the student's
     * balance without any special-casing elsewhere.
     */
    public function rollback(Request $request, FeePayment $payment)
    {
        if ($payment->status === 'Rolled Back') {
            throw ValidationException::withMessages(['status' => 'This receipt has already been rolled back.']);
        }

        $remaining = max(0.01, (float) $payment->amount - (float) $payment->refunded_amount);
        $data = $request->validate([
            'reason' => 'required|string|max:255',
            'refund_amount' => 'nullable|numeric|min:0.01|max:' . $remaining,
            'refund_reason' => 'required_with:refund_amount|nullable|string|max:255',
        ]);

        $before = $payment->only(['status', 'refunded_amount', 'refund_reason']);

        DB::transaction(function () use ($payment, $data, $before) {
            $payment->update([
                'refunded_amount' => $payment->amount,
                'refund_reason' => $data['refund_reason'] ?? $data['reason'],
                'refunded_at' => now(),
                'status' => 'Rolled Back',
                'rollback_reason' => $data['reason'],
                'rolled_back_at' => now(),
                'rolled_back_by_id' => Auth::guard('erp')->id(),
            ]);

            // Reverse the matching bank deposit (if this payment was routed through one) so the
            // account balance stays accurate — without touching or deleting the original entry.
            // Receipt numbers can repeat, so also match the deposit's amount, date and account.
            $deposit = BankTransaction::query()
                ->where('reference_no', $payment->receipt_no)
                ->where('type', 'Deposit')
                ->where('amount', $payment->amount)
                ->whereDate('date', $payment->payment_date)
                ->when(FeePayment::hasBankAccountColumn() && $payment->bank_account_id, fn ($q) => $q->where('bank_account_id', $payment->bank_account_id))
                ->first();
            if ($deposit) {
                BankTransaction::create([
                    'bank_account_id' => $deposit->bank_account_id,
                    'type' => 'Withdrawal',
                    'amount' => $deposit->amount,
                    'date' => now()->toDateString(),
                    'reference_no' => $payment->receipt_no,
                    'remarks' => 'Rollback reversal — receipt ' . $payment->receipt_no,
                ]);
            }

            FeePaymentAudit::create([
                'fee_payment_id' => $payment->id,
                'action' => 'Rollback',
                'before' => $before,
                'after' => $payment->only(['status', 'refunded_amount', 'refund_reason']),
                'reason' => $data['reason'],
                'refund_amount' => $data['refund_amount'] ?? null,
                'refund_reason' => $data['refund_reason'] ?? null,
                'performed_by_id' => Auth::guard('erp')->id(),
            ]);
        });

        DashboardCache::forget();

        return response()->json($this->presentPayment(
            $payment->fresh(['student', 'collectedBy', 'editedBy', 'rolledBackBy'])
        ));
    }

    /** Full edit + rollback audit trail for one receipt. */
    public function audits(FeePayment $payment)
    {
        return response()->json(
            $payment->audits()->with('performedBy:id,name')->get()
        );
    }

    /** @param  array<string, mixed>  $data */
    private function resolveDateRange(array $data): array
    {
        if (! empty($data['from']) || ! empty($data['to'])) {
            return [$data['from'] ?? null, $data['to'] ?? null];
        }

        if (empty($data['period']) || empty($data['date'])) {
            return [null, null];
        }

        $date = Carbon::parse($data['date']);

        return match ($data['period']) {
            'day' => [$date->toDateString(), $date->toDateString()],
            'year' => [$date->copy()->startOfYear()->toDateString(), $date->copy()->endOfYear()->toDateString()],
            default => [$date->copy()->startOfMonth()->toDateString(), $date->copy()->endOfMonth()->toDateString()],
        };
    }

    private function presentPayment(FeePayment $p, mixed $due = null): array
    {
        $items = collect($p->items ?? []);
        $monthsFromItems = $items->flatMap(function ($item) {
            if (! empty($item['months']) && is_array($item['months'])) {
                return $item['months'];
            }
            if (! empty($item['month'])) {
                return [$item['month']];
            }

            return [];
        })->filter()->unique()->values();

        $monthLabel = $monthsFromItems->isNotEmpty()
            ? $monthsFromItems->map(function ($m) {
                try {
                    return Carbon::createFromFormat('Y-m', (string) $m)->format('M Y');
                } catch (\Throwable) {
                    return (string) $m;
                }
            })->implode(', ')
            : ($p->payment_date ? Carbon::parse($p->payment_date)->format('M Y') : '—');

        $feeTypes = $items->pluck('fee_head_name')->filter()->implode(', ');

        return [
            ...$p->toArray(),
            'months' => $monthLabel,
            'fee_types' => $feeTypes ?: '—',
            'advance' => 0,
            'paid_net' => round((float) $p->amount - (float) $p->refunded_amount, 2),
            'due_amount' => $due !== null ? (float) $due : null,
            'edited_by' => $p->relationLoaded('editedBy') && $p->editedBy ? ['id' => $p->editedBy->id, 'name' => $p->editedBy->name] : null,
            'rolled_back_by' => $p->relationLoaded('rolledBackBy') && $p->rolledBackBy ? ['id' => $p->rolledBackBy->id, 'name' => $p->rolledBackBy->name] : null,
            'student' => $p->student ? [
                'id' => $p->student->id,
                'name' => $p->student->name,
                'admission_no' => $p->student->admission_no,
                'branch' => $p->student->branch ? ['id' => $p->student->branch->id, 'name' => $p->student->branch->name] : null,
                'school_class' => $p->student->schoolClass ? ['id' => $p->student->schoolClass->id, 'name' => $p->student->schoolClass->name] : null,
                'section' => $p->student->section ? ['id' => $p->student->section->id, 'name' => $p->student->section->name] : null,
            ] : null,
        ];
    }

}
