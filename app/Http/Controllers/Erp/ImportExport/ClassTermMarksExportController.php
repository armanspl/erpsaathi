<?php

namespace App\Http\Controllers\Erp\ImportExport;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\AcademicTerm;
use App\Models\CoScholasticGrade;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\ImportExportLog;
use App\Models\Mark;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentSessionHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Exports marks in the same "wide" marksheet shape that ClassTermMarksImportController's
 * new-format import reads: one MARKSHEET sheet covering every class, with Adm. No./Name/
 * Class/Roll No + a per-subject block of PT1/NB1/SEA1/TOT(20)/HY-or-ANNU(80)/TOT(100)
 * columns, plus a GRADE sheet for co-scholastic grades. exam_ids[] limits it to the chosen
 * exams: only their columns are written (the import reads whichever columns are there).
 */
class ClassTermMarksExportController extends Controller
{
    /** School class name → filename/sheet token. */
    private const CLASS_TOKEN_MAP = [
        'nursery' => 'NUR',
        'nur' => 'NUR',
        'lkg' => 'LKG',
        'ukg' => 'UKG',
        '1' => '1st',
        '2' => '2nd',
        '3' => '3rd',
        '4' => '4th',
        '5' => '5th',
        '6' => '6th',
        '7' => '7th',
        '8' => '8th',
    ];

    /** Exams (by term, with how many marks each has) and classes to choose from on the export screen. */
    public function options(Request $request)
    {
        $session = $this->resolveSession($request, null);
        if (! $session) {
            return response()->json(['session' => null, 'terms' => [], 'classes' => []]);
        }

        $exams = Exam::query()->where('academic_session_id', $session->id)->orderBy('sort_order')->orderBy('id')->get();
        $counts = Mark::query()
            ->join('exam_schedules', 'exam_schedules.id', '=', 'marks.exam_schedule_id')
            ->whereIn('exam_schedules.exam_id', $exams->pluck('id'))
            ->groupBy('exam_schedules.exam_id')
            ->selectRaw('exam_schedules.exam_id, COUNT(*) as total')
            ->pluck('total', 'exam_id');

        $terms = [];
        foreach ([1, 2] as $termNo) {
            $list = collect($this->termComponents($session, $termNo, $exams->pluck('id')->all()))
                ->map(fn (array $c) => [
                    'id' => $c['exam']->id,
                    'name' => $c['exam']->name,
                    'marks' => (int) ($counts[$c['exam']->id] ?? 0),
                ])->values();
            if ($list->isNotEmpty()) {
                $terms[] = ['term' => $termNo, 'exams' => $list];
            }
        }

        return response()->json([
            'session' => ['id' => $session->id, 'name' => $session->name],
            'terms' => $terms,
            'classes' => SchoolClass::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function download(Request $request): StreamedResponse
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        $data = $request->validate([
            'academic_session_id' => 'nullable|integer|exists:academic_sessions,id',
            'school_class_id' => 'nullable|integer|exists:school_classes,id',
            'term' => 'nullable|integer|in:1,2',
            'exam_ids' => 'nullable|array',
            'exam_ids.*' => 'integer',
            'grades' => 'nullable|boolean',
        ]);

        $session = $this->resolveSession($request, $data['academic_session_id'] ?? null);

        if (! $session) {
            abort(422, 'No academic session found.');
        }

        $classes = isset($data['school_class_id'])
            ? SchoolClass::query()->where('id', $data['school_class_id'])->get()
            : SchoolClass::query()->orderBy('sort_order')->orderBy('id')->get();

        if ($classes->isEmpty()) {
            abort(422, 'No classes found to export.');
        }

        $terms = isset($data['term']) ? [(int) $data['term']] : [1, 2];
        $sessionLabel = $this->sessionShortLabel($session);
        $classToken = isset($data['school_class_id']) ? $this->classToken($classes->first()->name) : 'ALL-CLASSES';

        // No exams chosen = the full marksheet of every term.
        $examIds = isset($data['exam_ids']) ? array_map('intval', $data['exam_ids']) : null;
        $withGrades = (bool) ($data['grades'] ?? true);

        $files = [];
        foreach ($terms as $termNo) {
            $components = $this->termComponents($session, $termNo, $examIds);
            if ($examIds !== null && $components === []) {
                continue;
            }
            $spreadsheet = $this->buildWideMarksheetWorkbook($session, $classes, $termNo, $classToken, $components, $examIds !== null, $withGrades);
            if ($spreadsheet === null) {
                continue;
            }
            // "TERM-n" and the session are read back by the import; a part export also names its exams.
            $all = count(array_intersect(['pt', 'nb', 'sea', 'board'], array_keys($components))) === 4;
            $part = $examIds === null || $all ? '' : '_'.mb_substr(implode('_', array_column($components, 'token')), 0, 60);
            $filename = sprintf('MARKSHEET_%s_TERM-%d%s_%s.xlsx', $classToken, $termNo, $part, $sessionLabel);
            $tmp = tempnam(sys_get_temp_dir(), 'marks_exp_');
            \App\Support\ExcelBorders::applyThinGrid($spreadsheet);
            (new Xlsx($spreadsheet))->save($tmp);
            $spreadsheet->disconnectWorksheets();
            $files[$filename] = $tmp;
        }

        if ($files === []) {
            abort(422, 'Nothing to export — no students in this class, or the chosen exams are not in this session.');
        }

        $userId = Auth::guard('erp')->id();

        if (count($files) === 1) {
            $filename = array_key_first($files);
            $path = $files[$filename];
            ImportExportLog::query()->create([
                'direction' => 'Export',
                'entity' => 'exam-marks',
                'filename' => $filename,
                'total_rows' => 1,
                'success_count' => 1,
                'failed_count' => 0,
                'performed_by_id' => $userId,
            ]);

            return response()->streamDownload(function () use ($path) {
                echo file_get_contents($path);
                @unlink($path);
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        $zipName = 'exam-marks-export-'.$this->sessionShortLabel($session).'-'.now()->format('Ymd-His').'.zip';
        $zipPath = tempnam(sys_get_temp_dir(), 'marks_zip_');
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        foreach ($files as $name => $path) {
            $zip->addFile($path, $name);
        }
        $zip->close();
        foreach ($files as $path) {
            @unlink($path);
        }

        ImportExportLog::query()->create([
            'direction' => 'Export',
            'entity' => 'exam-marks',
            'filename' => $zipName,
            'total_rows' => count($files),
            'success_count' => count($files),
            'failed_count' => 0,
            'performed_by_id' => $userId,
        ]);

        return response()->streamDownload(function () use ($zipPath) {
            echo file_get_contents($zipPath);
            @unlink($zipPath);
        }, $zipName, [
            'Content-Type' => 'application/zip',
        ]);
    }

    /** The given session, else the one picked in the header ("All Sessions" → current session). */
    private function resolveSession(Request $request, ?int $id): ?AcademicSession
    {
        return $id
            ? AcademicSession::query()->findOrFail($id)
            : AcademicSession::fromRequest($request, true) ?? AcademicSession::query()->orderByDesc('id')->first();
    }

    /**
     * The exams that make up a term's marksheet, in column order: PT, NB, SEA, HY/ANNU and — only
     * when asked for by id — any other exam of that term (no term set = Term 1).
     *
     * @param  list<int>|null  $examIds  null = the standard exams
     * @return array<string, array{exam: Exam, label: string, max: float, token: string}>
     */
    private function termComponents(AcademicSession $session, int $termNo, ?array $examIds): array
    {
        $board = $termNo === 2 ? 'ANNU' : 'HY';
        $standard = fn (int $n) => [
            'pt' => $this->findExam($session, 'pt', $n, 'PT-'.$n),
            'nb' => $this->findExam($session, 'nb', $n, 'NB-'.$n),
            'sea' => $this->findExam($session, 'sea', $n, 'SEA-'.$n),
            'board' => $this->findExam($session, $n === 2 ? 'annual' : 'hy', $n, $n === 2 ? 'ANNU' : 'HY'),
        ];
        $meta = [
            'pt' => ['PT'.$termNo, 10.0, 'PT-'.$termNo],
            'nb' => ['NB'.$termNo, 5.0, 'NB-'.$termNo],
            'sea' => ['SEA'.$termNo, 5.0, 'SEA-'.$termNo],
            'board' => [$board, 80.0, $board],
        ];

        $out = [];
        foreach ($standard($termNo) as $key => $exam) {
            if ($exam && ($examIds === null || in_array((int) $exam->id, $examIds, true))) {
                [$label, $max, $token] = $meta[$key];
                $out[$key] = compact('exam', 'label', 'max', 'token');
            }
        }
        if ($examIds === null) {
            return $out;
        }

        $known = collect($standard(1))->merge(collect($standard(2))->values())->filter()->pluck('id')->all();
        $others = Exam::query()->with('academicTerm:id,name,sort_order')
            ->where('academic_session_id', $session->id)
            ->whereIn('id', $examIds)->whereNotIn('id', $known)
            ->orderBy('sort_order')->orderBy('id')->get();
        foreach ($others as $exam) {
            $term = $exam->academicTerm;
            $isTerm2 = $term && (preg_match('/^\s*t(?:erm)?[\s-]*(?:2|ii)\b/i', (string) $term->name) || (int) $term->sort_order === 2);
            if (($isTerm2 ? 2 : 1) === $termNo) {
                $out['exam-'.$exam->id] = [
                    'exam' => $exam,
                    'label' => (string) $exam->name,
                    'max' => (float) ($exam->max_marks ?: $exam->total_marks ?: 100),
                    'token' => trim(preg_replace('/[^A-Za-z0-9]+/', '-', (string) $exam->name) ?? '', '-') ?: 'EXAM',
                ];
            }
        }

        return $out;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SchoolClass>  $classes
     * @param  array<string, array{exam: Exam, label: string, max: float, token: string}>  $components
     * @param  bool  $chosenOnly  write only $components' columns (else the full PT/NB/SEA/HY block)
     */
    private function buildWideMarksheetWorkbook(AcademicSession $session, $classes, int $termNo, string $classToken, array $components, bool $chosenOnly, bool $withGrades): ?Spreadsheet
    {
        $boardLabel = $termNo === 2 ? 'ANNU' : 'HY';
        if (! $chosenOnly) {
            // Full layout keeps a column for every part, even one whose exam isn't created yet.
            $blank = ['pt' => ['PT'.$termNo, 10.0], 'nb' => ['NB'.$termNo, 5.0], 'sea' => ['SEA'.$termNo, 5.0], 'board' => [$boardLabel, 80.0]];
            $components = array_map(fn ($k) => $components[$k] ?? ['exam' => null, 'label' => $blank[$k][0], 'max' => $blank[$k][1]], array_combine(array_keys($blank), array_keys($blank)));
        }
        // A total is written only when every part of it is in the sheet.
        $hasTot20 = isset($components['pt'], $components['nb'], $components['sea']);
        $hasTot100 = $hasTot20 && isset($components['board']);

        $examIds = array_values(array_filter(array_map(fn ($c) => $c['exam']?->id, $components)));
        $classIds = $classes->pluck('id')->all();

        $scheduleIndex = [];
        $maxIndex = [];
        $subjectsById = [];
        // Every exam of the session: one not set up yet for a class borrows another exam's subjects.
        $schedules = ExamSchedule::query()
            ->with('subject:id,name')
            ->whereHas('exam', fn ($q) => $q->where('academic_session_id', $session->id))
            ->whereIn('school_class_id', $classIds)
            ->get();
        foreach ($schedules as $sc) {
            if (! $sc->subject) {
                continue;
            }
            if (in_array($sc->exam_id, $examIds)) {
                $scheduleIndex[$sc->exam_id][$sc->school_class_id][$sc->subject_id] = $sc->id;
            }
            $maxIndex[$sc->exam_id][$sc->school_class_id][$sc->subject_id] = (float) $sc->max_marks;
            $subjectsById[$sc->subject_id] = $sc->subject;
        }
        $otherTerm = $this->termComponents($session, $termNo === 2 ? 1 : 2, null);

        $allStudents = $this->studentsInSession($session, $classes);

        if ($allStudents->isEmpty()) {
            return null;
        }

        $marksByStudent = [];
        if ($subjectsById !== []) {
            $scheduleIds = [];
            foreach ($scheduleIndex as $byClass) {
                foreach ($byClass as $bySubject) {
                    $scheduleIds = array_merge($scheduleIds, array_values($bySubject));
                }
            }
            if ($scheduleIds !== []) {
                $rows = Mark::query()
                    ->whereIn('exam_schedule_id', array_unique($scheduleIds))
                    ->whereIn('student_id', $allStudents->pluck('id'))
                    ->get(['exam_schedule_id', 'student_id', 'marks_obtained', 'is_absent']);
                foreach ($rows as $mark) {
                    $marksByStudent[$mark->student_id][$mark->exam_schedule_id] = $mark;
                }
            }
        }

        $sessionLabel = $this->sessionShortLabel($session);
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        $sheetIndex = 0;
        $orderedStudents = collect();
        foreach ($classes as $class) {
            $classStudents = $allStudents->where('school_class_id', $class->id)
                ->sortBy(fn ($s) => $s->name)
                ->sortBy(fn ($s) => is_numeric($s->roll_no) ? (int) $s->roll_no : PHP_INT_MAX)
                ->values();
            if ($classStudents->isEmpty()) {
                continue;
            }

            // Each class has its own subjects (Nursery's Arab-Deen/Drawing differ from Class 6's
            // Science/S. St), matching how the source workbook gives each class tab its own columns.
            $plan = [];
            foreach ($components as $key => ['exam' => $exam]) {
                $plan[$key] = $this->examSubjects($class, $exam, $otherTerm[$key]['exam'] ?? null, $maxIndex, $subjectsById);
            }
            $classSubjects = collect($plan)->flatMap(fn (array $p) => array_keys($p))->unique()
                ->map(fn ($id) => $subjectsById[$id])->sortBy('id')->values();
            $orderedStudents = $orderedStudents->concat($classStudents);

            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($this->classSheetTitle($class->name));
            $sheetIndex++;

            $sheet->setCellValue('A1', 'Adm. No.');
            $sheet->setCellValue('B1', 'Name');
            $sheet->setCellValue('C1', 'Class');
            $sheet->setCellValue('D1', 'Roll No');
            $sheet->mergeCells('A1:A2');
            $sheet->mergeCells('B1:B2');
            $sheet->mergeCells('C1:C2');
            $sheet->mergeCells('D1:D2');

            $col = 5;
            foreach ($classSubjects as $subject) {
                // Each subject's own maximum (Drawing's HY is out of 50, not 80) — the import saves it back.
                $max = [];
                foreach ($components as $key => $component) {
                    $max[$key] = ($plan[$key][$subject->id] ?? 0) ?: $component['max'];
                }
                $labels = $this->blockValues(
                    array_map(fn ($c, $m) => $c['label'].' ('.$this->maxLabel($m).')', $components, $max),
                    array_keys($components),
                    $hasTot20 ? 'TOT ('.$this->maxLabel($max['pt'] + $max['nb'] + $max['sea']).')' : null,
                    $hasTot100 ? 'TOT ('.$this->maxLabel($max['pt'] + $max['nb'] + $max['sea'] + $max['board']).')' : null,
                    $hasTot20, $hasTot100
                );
                $startLetter = Coordinate::stringFromColumnIndex($col);
                $endLetter = Coordinate::stringFromColumnIndex($col + count($labels) - 1);
                $sheet->setCellValue($startLetter.'1', $subject->name);
                $sheet->mergeCells("{$startLetter}1:{$endLetter}1");
                $c = $col;
                foreach ($labels as $label) {
                    $sheet->setCellValue(Coordinate::stringFromColumnIndex($c).'2', $label);
                    $c++;
                }
                $col += count($labels);
            }
            $lastCol = Coordinate::stringFromColumnIndex(max($col - 1, 4));
            $sheet->getStyle("A1:{$lastCol}2")->getFont()->setBold(true);
            $sheet->getStyle("A1:{$lastCol}2")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');

            $row = 3;
            foreach ($classStudents as $student) {
                $values = [$student->admission_no, $student->name, $student->schoolClass?->name, $student->roll_no ?: null];

                foreach ($classSubjects as $subject) {
                    $marks = array_map(
                        fn ($c) => $this->markCellValue($marksByStudent, $student->id, $scheduleIndex[$c['exam']?->id][$class->id][$subject->id] ?? null),
                        $components
                    );
                    $tot20 = $hasTot20 ? $this->sumNumeric([$marks['pt'], $marks['nb'], $marks['sea']]) : null;
                    $tot100 = $hasTot100 ? $this->sumNumeric([$tot20, $marks['board']]) : null;

                    array_push($values, ...$this->blockValues(array_values($marks), array_keys($components), $tot20, $tot100, $hasTot20, $hasTot100));
                }

                $sheet->fromArray($values, null, "A{$row}", true);
                $row++;
            }
        }

        if ($sheetIndex === 0) {
            return null;
        }
        if (! $withGrades) {
            $spreadsheet->setActiveSheetIndex(0);

            return $spreadsheet;
        }

        $term = AcademicTerm::query()
            ->where('academic_session_id', $session->id)
            ->where(function ($q) use ($termNo) {
                $q->where('name', 'like', '%Term-'.$termNo.'%')
                    ->orWhere('name', 'like', '%Term '.$termNo.'%')
                    ->orWhere('name', 'like', 'T'.$termNo.'%');
            })
            ->orderBy('id')
            ->first();

        $banner = sprintf('MARKSHEET_%s_TERM-%d_%s', $classToken, $termNo, $sessionLabel);
        $gradeSheet = $spreadsheet->createSheet();
        $gradeSheet->setTitle('GRADE');
        $this->writeGradeSheet($gradeSheet, $banner, $sessionLabel, $orderedStudents, $term);

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * Students enrolled in $session (student_session_history), placed in the class and roll
     * they had in that session — not their current class — so a past-session export lists
     * that year's students only. History rows whose class doesn't map to one of $classes
     * (e.g. "0" for students who left) are skipped. A student with no history at all falls
     * back to their current class, but only for the current session.
     *
     * @param  \Illuminate\Support\Collection<int, SchoolClass>  $classes
     * @return \Illuminate\Support\Collection<int, Student>
     */
    private function studentsInSession(AcademicSession $session, $classes)
    {
        $classByToken = [];
        foreach ($classes as $class) {
            $classByToken[$this->classToken($class->name)] = $class;
        }

        $histories = StudentSessionHistory::query()
            ->whereIn('session', AcademicSession::nameAliases((string) $session->name))
            ->orderBy('id')
            ->get(['student_id', 'class_name', 'roll_no'])
            ->keyBy('student_id');

        $students = Student::query()
            ->whereIn('id', $histories->keys())
            ->get(['id', 'admission_no', 'roll_no', 'name', 'school_class_id']);

        if ($session->is_current) {
            $students = $students->concat(Student::query()
                ->whereIn('school_class_id', $classes->pluck('id'))
                ->whereDoesntHave('sessionHistories')
                ->with('schoolClass:id,name,sort_order')
                ->get(['id', 'admission_no', 'roll_no', 'name', 'school_class_id']));
        }

        return $students->map(function (Student $student) use ($histories, $classByToken) {
            $history = $histories->get($student->id);
            if (! $history) {
                return $student;
            }
            $class = $classByToken[$this->classToken((string) $history->class_name)] ?? null;
            if (! $class) {
                return null;
            }
            // In-memory only: the export reads class/roll from these attributes.
            $student->school_class_id = $class->id;
            $student->roll_no = $history->roll_no ?? $student->roll_no;
            $student->setRelation('schoolClass', $class);

            return $student;
        })->filter()->values();
    }

    /**
     * Subjects (id → maximum, 0 = the exam's usual one) an exam has for a class. Not set up yet:
     * those of the same exam in the other term (PT-2 ← PT-1, Annual ← Half Yearly), else of any
     * exam this session, else the class's own subjects — so the sheet is ready to fill in.
     *
     * @param  array<int, array<int, array<int, float>>>  $maxIndex  exam → class → subject → maximum
     * @param  array<int, \App\Models\Subject>  $subjectsById
     * @return array<int, float>
     */
    private function examSubjects(SchoolClass $class, ?Exam $exam, ?Exam $counterpart, array $maxIndex, array &$subjectsById): array
    {
        foreach ([$exam, $counterpart] as $source) {
            if ($source && ! empty($maxIndex[$source->id][$class->id])) {
                return $maxIndex[$source->id][$class->id];
            }
        }

        $ids = collect($maxIndex)->flatMap(fn (array $byClass) => array_keys($byClass[$class->id] ?? []))->unique();
        if ($ids->isEmpty()) {
            foreach ($class->subjects as $subject) {
                $subjectsById[$subject->id] ??= $subject;
                $ids->push($subject->id);
            }
        }

        return $ids->mapWithKeys(fn ($id) => [$id => 0.0])->all();
    }

    /**
     * One subject's cells in column order: PT, NB, SEA, TOT (20), HY/ANNU, TOT (100), other exams.
     *
     * @param  list<mixed>  $cells  one per component
     * @param  list<string>  $keys  component keys, same order
     * @return list<mixed>
     */
    private function blockValues(array $cells, array $keys, $tot20, $tot100, bool $hasTot20, bool $hasTot100): array
    {
        $out = [];
        foreach ($keys as $i => $key) {
            $out[] = $cells[$i];
            if ($key === 'sea' && $hasTot20) {
                $out[] = $tot20;
            }
            if ($key === 'board' && $hasTot100) {
                $out[] = $tot100;
            }
        }

        return $out;
    }

    /** 5 → "05", 80 → "80", 12.5 → "12.5" (how the school's marksheet writes maximums). */
    private function maxLabel(float $max): string
    {
        return floor($max) === $max ? sprintf('%02d', $max) : rtrim(rtrim(number_format($max, 2, '.', ''), '0'), '.');
    }

    /** "Nursery" -> "NUR" (matching the client's per-class sheet tabs); other classes keep their own name (LKG/UKG/1-8). */
    private function classSheetTitle(string $className): string
    {
        $key = strtolower(trim($className));

        return match ($key) {
            'nursery', 'nur' => 'NUR',
            default => $className,
        };
    }

    /** @return float|string|null */
    private function markCellValue(array $marksByStudent, int $studentId, ?int $scheduleId)
    {
        if (! $scheduleId) {
            return null;
        }
        $mark = $marksByStudent[$studentId][$scheduleId] ?? null;
        if (! $mark) {
            return null;
        }
        if ($mark->is_absent) {
            return 'Ab';
        }

        return $mark->marks_obtained !== null ? (float) $mark->marks_obtained : null;
    }

    /** @param  list<float|string|null>  $values */
    private function sumNumeric(array $values): ?float
    {
        $sum = 0.0;
        $any = false;
        foreach ($values as $v) {
            if (is_numeric($v)) {
                $sum += (float) $v;
                $any = true;
            }
        }

        return $any ? round($sum, 2) : null;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Student>  $students
     */
    private function writeGradeSheet($sheet, string $banner, string $sessionLabel, $students, ?AcademicTerm $term): void
    {
        $sheet->setCellValue('A1', $banner);
        $sheet->setCellValue('A2', 'Co-scholastic grades (A/B/C)');
        $sheet->setCellValue('A3', 'Session: '.$sessionLabel);

        $areas = CoScholasticGrade::AREAS;
        $headers = array_merge(['Adm. No.', 'Roll', 'Name'], array_values($areas));
        $sheet->fromArray($headers, null, 'A4');
        $sheet->getStyle('A4:F4')->getFont()->setBold(true);
        $sheet->getStyle('A4:F4')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E2E8F0');

        $gradesByStudent = [];
        if ($term) {
            $rows = CoScholasticGrade::query()
                ->where('academic_term_id', $term->id)
                ->whereIn('student_id', $students->pluck('id'))
                ->get(['student_id', 'area', 'grade']);
            foreach ($rows as $g) {
                $gradesByStudent[$g->student_id][$g->area] = $g->grade;
            }
        }

        $row = 5;
        foreach ($students as $student) {
            $values = [$student->admission_no, $student->roll_no, $student->name];
            foreach (array_keys($areas) as $area) {
                $values[] = $gradesByStudent[$student->id][$area] ?? null;
            }
            $sheet->fromArray($values, null, "A{$row}");
            $row++;
        }
    }

    private function findExam(AcademicSession $session, string $kind, int $termNo, string $sheetTitle): ?Exam
    {
        $query = Exam::query()->where('academic_session_id', $session->id);

        if ($kind === 'hy') {
            return (clone $query)->where(function ($q) {
                $q->where('name', 'like', '%Half Year%')
                    ->orWhere('name', 'like', '%Half-Year%')
                    ->orWhere('name', 'like', '%Mid Term%')
                    ->orWhere('name', 'like', '%HY%');
            })->orderBy('id')->first();
        }

        if ($kind === 'annual') {
            return (clone $query)->where(function ($q) {
                $q->where('name', 'like', '%Annual%')
                    ->orWhere('name', 'like', '%ANNU%');
            })->orderBy('id')->first();
        }

        $canonical = match ($kind) {
            'pt' => 'PT-'.$termNo,
            'nb' => 'NB-'.$termNo,
            'sea' => 'SEA-'.$termNo,
            default => $sheetTitle,
        };

        return (clone $query)->where('name', $canonical)->orderBy('id')->first()
            ?? (clone $query)->where('name', 'like', $canonical.'%')->orderBy('id')->first();
    }

    private function classToken(string $className): string
    {
        $key = strtolower(trim($className));
        $key = preg_replace('/\s+/', '', $key) ?? $key;

        return self::CLASS_TOKEN_MAP[$key] ?? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $className) ?: 'CLASS');
    }

    private function sessionShortLabel(AcademicSession $session): string
    {
        $name = (string) $session->name;
        if (preg_match('/(20\d{2})\s*[-–\/]\s*(\d{4}|\d{2})/', $name, $m)) {
            $end = strlen($m[2]) === 2 ? $m[2] : substr($m[2], -2);

            return $m[1].'-'.$end;
        }

        return preg_replace('/\s+/', '', $name) ?: (string) $session->id;
    }
}
