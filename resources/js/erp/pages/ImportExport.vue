<template>
    <div class="space-y-5">
        <div>
            <h1 class="text-xl font-bold text-slate-800 dark:text-slate-100">Import / Export</h1>
            <Breadcrumb :items="['Dashboard', 'Import & Export', 'Import / Export']" class="mt-1" />
        </div>

        <div class="inline-flex rounded-lg border border-slate-200 bg-white p-1 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <button type="button" class="rounded-md px-4 py-1.5 text-sm font-medium transition" :class="activeTab === 'import' ? 'bg-primary-600 text-white shadow-sm' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'" @click="activeTab = 'import'">Import</button>
            <button type="button" class="rounded-md px-4 py-1.5 text-sm font-medium transition" :class="activeTab === 'export' ? 'bg-primary-600 text-white shadow-sm' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'" @click="activeTab = 'export'">Export</button>
            <button type="button" class="rounded-md px-4 py-1.5 text-sm font-medium transition" :class="activeTab === 'logs' ? 'bg-primary-600 text-white shadow-sm' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'" @click="activeTab = 'logs'">Logs</button>
        </div>

        <!-- Import tab -->
        <div v-if="activeTab === 'import'" class="space-y-5">
            <div v-if="activeEntity === 'global' || activeEntity === 'attendance' || activeEntity === 'exam-marks' || activeEntity === 'academic-calendar'" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">Upload — {{ uploadTitle }}</h3>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" class="btn-outline !py-1.5 !text-xs" :disabled="downloadingTemplate" @click="downloadTemplate">
                            {{ downloadingTemplate ? 'Downloading...' : 'Download Template' }}
                        </button>
                        <button v-if="activeEntity === 'global'" type="button" class="btn-primary !py-1.5 !text-xs" :disabled="!selectedFile || importing || !incomeLayout" :title="selectedFile && !incomeLayout ? 'Choose how your INCOME sheet is laid out first' : ''" @click="submitImport('preview')">
                            {{ importing && importMode === 'preview' ? 'Checking...' : 'Preview' }}
                        </button>
                        <button v-else type="button" class="btn-primary !py-1.5 !text-xs" :disabled="!selectedFile || importing" @click="submitImport()">
                            {{ importing ? 'Importing...' : 'Import' }}
                        </button>
                    </div>
                </div>
                <div v-if="activeEntity === 'academic-calendar'" class="mb-3 space-y-2 text-xs text-slate-400">
                    <p>Upload the school <strong class="text-slate-600 dark:text-slate-300">Academic Calendar … At A Glance</strong> workbook (.xlsx). Columns imported:</p>
                    <ul class="list-disc space-y-1 pl-4">
                        <li><strong class="text-slate-600 dark:text-slate-300">SCHOOL HOLIDAYS</strong> — Occasion / Month / Date</li>
                        <li><strong class="text-slate-600 dark:text-slate-300">EXAMINATIONS</strong> — Test / Date</li>
                        <li><strong class="text-slate-600 dark:text-slate-300">PROGRAMME</strong> — Events / Month / Date</li>
                        <li><strong class="text-slate-600 dark:text-slate-300">DEADLINES</strong> block under holidays</li>
                    </ul>
                    <p>Import replaces existing calendar entries for the current session, then you can view/edit them under Academics → Academic Calendar.</p>
                </div>
                <div v-else-if="activeEntity === 'exam-marks'" class="mb-3 space-y-2 text-xs text-slate-400">
                    <p>Upload the school's marksheet workbook — one sheet covering <strong class="text-slate-600 dark:text-slate-300">every class</strong>, with <strong class="text-slate-600 dark:text-slate-300">Adm. No. / Name / Class / Roll No</strong> plus a per-subject block of <strong class="text-slate-600 dark:text-slate-300">PT1 / NB1 / SEA1 / TOT(20) / HY-or-ANNU(80) / TOT(100)</strong> columns (matched by header content, whatever the sheet is titled). Other sheets in the same file (e.g. a plain Oral/Written/Total view, or a non-subject-wise totals sheet) are duplicate views and are ignored automatically.</p>
                    <ul class="list-disc space-y-1 pl-4">
                        <li>Students matched by Adm. No. — must already exist. Class is read per-row, so one file covers Nursery through Class 8</li>
                        <li>Subjects in a class's sheet are added to that class and its exams automatically, even before marks are filled in</li>
                        <li>Blank cells are skipped (no empty marks rows); TOT columns are computed sums and are never read — only PT1/NB1/SEA1/HY(or ANNU) are imported</li>
                        <li>PT1, NB1, SEA1 and HY(or ANNU) each become their own exam. Default max: PT=10, NB=5, SEA=5, HY/ANNU=80</li>
                        <li>Session/term are read from the filename (e.g. "…HY 2026-27.xlsx" → Half Yearly, Term-1); "…ANNU…" → Annual, Term-2</li>
                        <li>Re-import overwrites the same exam+subject+student marks. Older CLASS_&lt;name&gt;_TERM-1_&lt;session&gt;.xlsx per-class files (PT-1/NB-1/SEA-1/HY/GRADE sheets) are still supported</li>
                    </ul>
                </div>
                <div v-else-if="activeEntity === 'attendance'" class="mb-3 space-y-2 text-xs text-slate-400">
                    <p>Upload the per-class attendance workbook — one sheet per class named <strong class="text-slate-600 dark:text-slate-300">NUR, LKG, UKG, 1st–8th</strong>. Each sheet's row 3 is the header, student rows start at row 4 (read until ENROL is blank). Only the raw "days present" month columns are imported — TOT/% formula columns are ignored.</p>
                    <ul class="list-disc space-y-1 pl-4">
                        <li>Students matched by ENROL (admission no.) — must already exist</li>
                        <li>Each filled month cell is stored as a monthly summary (working days from row 2, days present, %) — no daily Present/Absent rows are invented</li>
                        <li>Blank month cells are skipped (month not filled yet); a literal 0 is stored as 0 present</li>
                        <li>Re-import upserts the same student+month+year row instead of duplicating</li>
                    </ul>
                </div>
                <div v-else class="mb-3 space-y-2 text-xs text-slate-400">
                    <p>Upload the full school Excel workbook (.xlsx). Only <strong class="text-slate-600 dark:text-slate-300">INCOME</strong>, <strong class="text-slate-600 dark:text-slate-300">EXPENSES</strong>, <strong class="text-slate-600 dark:text-slate-300">TRANSPORT-*</strong>, <strong class="text-slate-600 dark:text-slate-300">Student Master*</strong>, and <strong class="text-slate-600 dark:text-slate-300">SALARY … Bank</strong> sheets are imported.</p>
                    <ul class="list-disc space-y-1 pl-4">
                        <li>Student Master* (e.g. "Student Master 22-26") → runs first so new admissions in this sheet exist before INCOME rows try to match them</li>
                        <li>INCOME with Adm No. → Fee Receipts (students must already exist)</li>
                        <li>INCOME without Adm No. → Finance Income</li>
                        <li>EXPENSES → Finance Expenses (PART 1 becomes category; RCPT identifies each expense, so an edited row updates it)</li>
                        <li>TRANSPORT-NN (S.NO / STOPPAGE / FARE only) → updates fare on the matching route stop (Fee Structure → Transport); creates a new route+stop only for a stoppage with no existing match</li>
                        <li>SALARY … Bank (NAME / DESIG / BASIC / APR–MAR) → auto-creates Teachers &amp; Staff from designation, writes monthly salary slips with inferred present/absent, so you can manage them under People</li>
                        <li>Skipped sheets: SUMMARY, STUD_REC*, pivots, BANK* statements, CHQ*, FUEL*, WORKING DAYS</li>
                        <li>Skipped columns: numeric headers (pasted totals), TOT_INCOME, and #REF! / INCOME / BALANCE junk columns</li>
                        <li>Safe to upload again: click <strong class="text-slate-600 dark:text-slate-300">Preview</strong> first — nothing is saved until you confirm. Records already saved are skipped, only new rows are added. A row that differs from what was saved earlier is listed for review and left unchanged unless you choose to apply corrections. A payment/expense already edited, refunded, or reviewed in the app is never overwritten</li>
                    </ul>
                </div>
                <label
                    class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed p-10 text-center transition"
                    :class="dragOver ? 'border-primary-400 bg-primary-50 dark:bg-primary-500/10' : 'border-slate-200 hover:border-primary-300 dark:border-slate-700'"
                    @dragover.prevent="dragOver = true"
                    @dragleave.prevent="dragOver = false"
                    @drop.prevent="onDrop"
                >
                    <span class="text-3xl">📤</span>
                    <p class="text-sm font-medium text-slate-600 dark:text-slate-300">Select / Upload Excel File</p>
                    <p class="text-xs text-slate-400">Drag a file here or click to browse</p>
                    <p class="text-xs text-slate-400">{{ activeEntity === 'global' || activeEntity === 'attendance' || activeEntity === 'exam-marks' || activeEntity === 'academic-calendar' ? 'Supports .xlsx / .xls up to 40MB' : 'Supports .xlsx, .xls, .csv up to 10MB' }}</p>
                    <input type="file" :accept="activeEntity === 'global' || activeEntity === 'attendance' || activeEntity === 'exam-marks' || activeEntity === 'academic-calendar' ? '.xlsx,.xls' : '.xlsx,.xls,.csv'" class="hidden" @change="onFileSelect" />
                </label>

                <div v-if="selectedFile" class="mt-3 space-y-2">
                    <div class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800">
                        <span class="flex items-center gap-2"><span>📄</span><span class="font-medium text-slate-700 dark:text-slate-200">{{ selectedFile.name }}</span></span>
                        <button type="button" class="text-xs text-slate-400 hover:text-rose-500" :disabled="importing" @click="resetUpload">Clear</button>
                    </div>

                    <!-- Global Workbook: ask how the INCOME sheet is laid out before importing -->
                    <fieldset v-if="activeEntity === 'global'" class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                        <legend class="px-1 text-xs font-semibold text-slate-600 dark:text-slate-300">How is your INCOME sheet? <span class="text-rose-500">*</span></legend>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <label
                                v-for="opt in INCOME_LAYOUTS"
                                :key="opt.value"
                                class="flex cursor-pointer gap-2 rounded-lg border p-2.5 text-xs transition"
                                :class="incomeLayout === opt.value ? 'border-primary-400 bg-primary-50 dark:border-primary-500/60 dark:bg-primary-500/10' : 'border-slate-200 hover:border-primary-300 dark:border-slate-700'"
                            >
                                <input v-model="incomeLayout" type="radio" name="income_layout" :value="opt.value" class="mt-0.5" :disabled="importing" />
                                <span class="min-w-0">
                                    <span class="block font-semibold text-slate-700 dark:text-slate-200">{{ opt.label }}</span>
                                    <span class="mt-1 block overflow-x-auto whitespace-nowrap font-mono text-[10px] text-slate-500 dark:text-slate-400">{{ opt.columns }}</span>
                                    <span class="mt-1 block text-slate-400">{{ opt.hint }}</span>
                                </span>
                            </label>
                        </div>
                    </fieldset>

                    <div v-if="importing" class="space-y-1">
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                            <div
                                class="h-full rounded-full bg-primary-600 transition-[width] duration-150"
                                :class="importPhase === 'processing' ? 'w-full animate-pulse' : ''"
                                :style="importPhase === 'uploading' ? { width: uploadProgress + '%' } : {}"
                            />
                        </div>
                        <p class="text-[11px] text-slate-400">
                            {{ importPhase === 'uploading' ? `Uploading... ${uploadProgress}%` : 'Uploaded — processing on server (large files can take a minute)...' }}
                        </p>
                    </div>
                </div>

                <div v-if="importResult?.report" class="mt-4 space-y-3">
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 rounded-lg border px-3 py-2.5"
                        :class="importResult.preview ? 'border-sky-200 bg-sky-50 dark:border-sky-900/50 dark:bg-sky-900/20' : 'border-emerald-200 bg-emerald-50 dark:border-emerald-900/50 dark:bg-emerald-900/20'"
                    >
                        <p class="text-sm font-semibold" :class="importResult.preview ? 'text-sky-800 dark:text-sky-200' : 'text-emerald-800 dark:text-emerald-200'">
                            {{ importResult.preview ? 'Preview — nothing has been saved yet' : (importResult.corrections_applied ? 'Imported, with corrections applied' : 'Imported') }}
                        </p>
                        <div v-if="importResult.preview" class="flex flex-wrap items-center gap-3">
                            <label v-if="correctableCount > 0" class="flex items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300">
                                <input v-model="applyCorrections" type="checkbox" class="rounded border-slate-300" />
                                Also apply {{ correctableCount }} correction(s) listed below
                            </label>
                            <button type="button" class="btn-primary !py-1.5 !text-xs" :disabled="importing" @click="submitImport('import')">
                                {{ importing ? 'Importing...' : 'Confirm import' }}
                            </button>
                        </div>
                    </div>

                    <!-- Headings check: sheets whose headings don't match are not imported -->
                    <div v-if="blockedSheets.length" class="overflow-hidden rounded-lg border border-rose-300 dark:border-rose-900/60">
                        <p class="bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-800 dark:bg-rose-900/30 dark:text-rose-200">
                            ⚠ {{ blockedSheets.length }} sheet(s) {{ importResult.preview ? 'will NOT be imported' : 'were NOT imported' }} — their headings don't match.
                            Fix the headings in Excel and import again; the other sheets are not affected.
                        </p>
                        <ul class="divide-y divide-rose-100 text-xs dark:divide-rose-900/40">
                            <li v-for="c in blockedSheets" :key="c.sheet" class="px-3 py-2">
                                <p class="font-semibold text-slate-800 dark:text-slate-100">{{ c.sheet }} <span class="font-normal text-slate-400">({{ c.kind }} sheet)</span></p>
                                <p class="mt-0.5 text-rose-700 dark:text-rose-300">Missing / wrong: {{ c.missing.join(' · ') }}</p>
                                <p v-if="c.unknown.length" class="mt-0.5 text-slate-500">Not recognised: {{ c.unknown.join(', ') }}</p>
                                <p class="mt-0.5 text-slate-500">Expected headings: {{ c.expected }}</p>
                            </li>
                        </ul>
                    </div>
                    <div v-if="unreadColumnSheets.length" class="overflow-hidden rounded-lg border border-amber-200 dark:border-amber-900/50">
                        <p class="bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
                            Columns not imported — these headings aren't recognised, so their data is ignored (the rest of the sheet {{ importResult.preview ? 'will be' : 'was' }} imported).
                        </p>
                        <ul class="divide-y divide-amber-100 text-xs dark:divide-amber-900/40">
                            <li v-for="c in unreadColumnSheets" :key="c.sheet" class="px-3 py-1.5 text-slate-600 dark:text-slate-300">
                                <span class="font-semibold text-slate-800 dark:text-slate-100">{{ c.sheet }}:</span> {{ c.unknown.join(', ') }}
                            </li>
                        </ul>
                    </div>

                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                        <div v-for="card in reportCards" :key="card.label" class="rounded-lg border border-slate-100 px-3 py-2 dark:border-slate-800">
                            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">{{ card.label }}</p>
                            <p class="mt-0.5 text-sm text-slate-700 dark:text-slate-200">{{ card.value }}</p>
                        </div>
                    </div>

                    <div v-if="importResult.report.flagged_total" class="overflow-hidden rounded-lg border border-amber-200 dark:border-amber-900/50">
                        <p class="bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
                            Needs review: {{ importResult.report.flagged_total }} record(s) differ between this Excel and what is already saved — they are left as they are{{ correctableCount ? ' unless you apply corrections' : '' }}.
                        </p>
                        <div class="max-h-80 overflow-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="sticky top-0 bg-white text-slate-500 dark:bg-slate-900">
                                    <tr><th class="px-3 py-1.5">Type</th><th class="px-3 py-1.5">Record</th><th class="px-3 py-1.5">Saved</th><th class="px-3 py-1.5">In Excel / note</th></tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(f, i) in importResult.report.flagged" :key="i" class="border-t border-slate-100 align-top dark:border-slate-800">
                                        <td class="px-3 py-1.5 font-medium text-slate-700 dark:text-slate-200">{{ FLAG_LABELS[f.type] || f.type }}</td>
                                        <td class="px-3 py-1.5 text-slate-600 dark:text-slate-300">{{ [f.receipt_no || f.voucher_no, f.admission_no, f.name || f.title, f.date].filter(Boolean).join(' · ') }}</td>
                                        <td class="px-3 py-1.5 text-slate-500">{{ describeFlag(f.saved) ?? (f.amount != null ? `₹${f.amount}` : '—') }}</td>
                                        <td class="px-3 py-1.5 text-slate-500">{{ describeFlag(f.excel) ?? f.note }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div v-if="importResult?.log" class="mt-4 space-y-3">
                    <div class="grid grid-cols-3 gap-3">
                        <div class="rounded-lg bg-slate-50 p-3 text-center dark:bg-slate-800"><p class="text-lg font-bold text-slate-800 dark:text-slate-100">{{ importResult.log.total_rows }}</p><p class="text-[11px] text-slate-500">Rows</p></div>
                        <div class="rounded-lg bg-emerald-50 p-3 text-center dark:bg-emerald-500/10"><p class="text-lg font-bold text-emerald-600 dark:text-emerald-400">{{ importResult.log.success_count }}</p><p class="text-[11px] text-slate-500">Imported</p></div>
                        <div class="rounded-lg bg-rose-50 p-3 text-center dark:bg-rose-500/10"><p class="text-lg font-bold text-rose-600 dark:text-rose-400">{{ importResult.log.failed_count }}</p><p class="text-[11px] text-slate-500">Failed</p></div>
                    </div>
                    <p v-if="importResult.message" class="rounded-lg border border-slate-100 bg-slate-50 px-3 py-2 text-xs leading-relaxed text-slate-600 dark:border-slate-800 dark:bg-slate-800/60 dark:text-slate-300">{{ importResult.message }}</p>
                    <div v-if="resultBreakdown" class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                        <div v-for="item in resultBreakdown" :key="item.label" class="rounded-lg border border-slate-100 px-2.5 py-2 dark:border-slate-800">
                            <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ item.value }}</p>
                            <p class="text-[10px] text-slate-500">{{ item.label }}</p>
                        </div>
                    </div>
                    <div v-if="importResult.stats" class="rounded-lg border border-slate-100 p-3 text-xs text-slate-500 dark:border-slate-800">
                        <p v-if="importResult.stats.income_fee_payments != null">Fee payments: <strong class="text-slate-700 dark:text-slate-200">{{ importResult.stats.income_fee_payments }}</strong></p>
                        <p v-if="importResult.stats.income_misc != null">Misc income: <strong class="text-slate-700 dark:text-slate-200">{{ importResult.stats.income_misc }}</strong></p>
                        <p v-if="importResult.stats.expenses != null">Expenses: <strong class="text-slate-700 dark:text-slate-200">{{ importResult.stats.expenses }}</strong></p>
                        <p v-if="importResult.log.ignored_columns?.length" class="mt-1">Skipped columns: {{ importResult.log.ignored_columns.join(', ') }}</p>
                        <p v-if="importResult.stats.sheets_ignored?.length" class="mt-1">Skipped sheets: {{ importResult.stats.sheets_ignored.join(', ') }}</p>
                        <p v-if="importResult.stats.attendance_records_written != null">Attendance day-records written: <strong class="text-slate-700 dark:text-slate-200">{{ importResult.stats.attendance_records_written }}</strong></p>
                        <p v-if="importResult.stats.session">Session: <strong class="text-slate-700 dark:text-slate-200">{{ importResult.stats.session }}</strong></p>
                        <p v-if="importResult.stats.term">Term: <strong class="text-slate-700 dark:text-slate-200">{{ importResult.stats.term }}</strong></p>
                        <p v-if="importResult.stats.class">Class: <strong class="text-slate-700 dark:text-slate-200">{{ importResult.stats.class }}</strong></p>
                        <p v-if="importResult.stats.exams?.length" class="mt-1">Exams updated: <strong class="text-slate-700 dark:text-slate-200">{{ importResult.stats.exams.join(', ') }}</strong></p>
                        <p v-if="importResult.stats.marks_written != null">Marks cells written: <strong class="text-slate-700 dark:text-slate-200">{{ importResult.stats.marks_written }}</strong></p>
                        <div v-if="Object.keys(importResult.stats.subjects_added || {}).length" class="mt-1">
                            Subjects added to classes:
                            <p v-for="(list, cls) in importResult.stats.subjects_added" :key="cls"><strong class="text-slate-700 dark:text-slate-200">{{ cls }}</strong> — {{ list.join(', ') }}</p>
                        </div>
                        <div v-if="importResult.stats.notes?.length" class="my-2 rounded-lg border border-amber-200 bg-amber-50 p-2.5 text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
                            <p class="font-semibold">Check these headings in your Excel</p>
                            <ul class="mt-1 list-disc space-y-0.5 pl-4"><li v-for="n in importResult.stats.notes" :key="n">{{ n }}</li></ul>
                        </div>
                        <p v-if="importResult.stats.grades_written">Co-scholastic grades written: <strong class="text-slate-700 dark:text-slate-200">{{ importResult.stats.grades_written }}</strong></p>
                        <p v-if="importResult.stats.sheets_skipped_no_class?.length" class="mt-1 text-amber-600">No matching class: {{ importResult.stats.sheets_skipped_no_class.join('; ') }}</p>
                    </div>
                    <div v-if="importResult.failed_rows?.length" class="overflow-hidden rounded-lg border border-slate-100 dark:border-slate-800">
                        <div class="border-b border-slate-100 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-600 dark:border-slate-800 dark:bg-slate-800/50 dark:text-slate-300">Failed records (with reason)</div>
                        <table class="w-full text-left text-xs">
                            <thead class="bg-white dark:bg-slate-900">
                                <tr>
                                    <th class="px-3 py-2 font-semibold uppercase text-slate-500">Sheet</th>
                                    <th class="px-3 py-2 font-semibold uppercase text-slate-500">Row</th>
                                    <th class="px-3 py-2 font-semibold uppercase text-slate-500">Error</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                <tr v-for="r in importResult.failed_rows" :key="r.id">
                                    <td class="px-3 py-2 text-slate-500">{{ r.sheet || '—' }}</td>
                                    <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ r.row_number }}</td>
                                    <td class="px-3 py-2 text-rose-600 dark:text-rose-400">{{ r.error_message }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div v-else class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-400">
                Import isn't available yet for {{ activeEntityLabel }} — Student, Global Workbook, Attendance, and Exam Marks Import are currently supported. Export is available for every data type from the Export tab.
            </div>
        </div>

        <!-- Export tab -->
        <div v-else-if="activeTab === 'export'" class="space-y-4">
            <div v-if="!isExportEntityVisible(activeExportEntity)" class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-700 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-400">
                This export isn't available for your school.
            </div>

            <div v-else-if="activeExportEntity === 'student'" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">Student Export</h3>
                <p class="mb-4 text-xs text-slate-400">Full session history in Master Import format. Filter by student status and academic sessions, then download.</p>
                <div class="max-w-md rounded-xl border border-slate-100 p-3 dark:border-slate-800">
                    <StudentExportPanel :exporting="!!exportingKey" @export="onStudentExport" />
                </div>
            </div>

            <div v-else-if="activeExportEntity === 'student-udise'" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">Student UDISE Export</h3>
                <p class="mb-4 text-xs text-slate-400">Only students marked In UDISE. Pick status, sessions, and columns — Excel includes checked columns in the order listed.</p>
                <div class="max-w-md rounded-xl border border-slate-100 p-3 dark:border-slate-800">
                    <StudentUdiseExportPanel :exporting="!!exportingKey" @export="onStudentUdiseExport" />
                </div>
            </div>

            <div v-else-if="activeExportEntity === 'exam-cross-list'" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">Exam Cross List Export</h3>
                <p class="mb-4 text-xs text-slate-400">Consolidated class result sheet — one row per student with subject-wise marks, total, %age, rank and attendance.</p>
                <div class="max-w-xl rounded-xl border border-slate-100 p-3 dark:border-slate-800">
                    <ExamCrossListExportPanel :exporting="!!exportingKey" @export="onExamCrossListExport" />
                </div>
            </div>

            <div v-else-if="activeExportEntity === 'exam-marks'" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h3 class="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-200">Exam Marks Export</h3>
                <p class="mb-4 text-xs text-slate-400">Choose the exams and class to export. One sheet per class, same layout as the Exam Marks import.</p>
                <div class="max-w-2xl rounded-xl border border-slate-100 p-4 dark:border-slate-800">
                    <ExamMarksExportPanel :exporting="!!exportingKey" @export="onExamMarksExport" />
                </div>
            </div>

            <div v-else-if="exportEntityMeta" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <span class="text-lg">{{ exportEntityMeta.icon }}</span>
                        <div>
                            <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ exportEntityMeta.label }} Export</p>
                            <p v-if="exportEntityMeta.key === 'global'" class="text-xs text-slate-400">Includes SALARY … Bank sheet (same layout as import)</p>
                            <p v-else-if="exportEntityMeta.key === 'academic-calendar'" class="text-xs text-slate-400">Same At A Glance layout as import</p>
                        </div>
                    </div>
                    <button type="button" class="btn-outline !py-1.5 !text-xs" :disabled="exportingKey === exportEntityMeta.key" @click="exportEntity(exportEntityMeta)">{{ exportingKey === exportEntityMeta.key ? 'Exporting...' : 'Export' }}</button>
                </div>
            </div>
        </div>

        <!-- Logs tab -->
        <div v-else class="space-y-4">
            <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-700 dark:text-slate-200">Import / Export History</h3>
                        <p class="text-xs text-slate-400">Every run is kept here — click one to see exactly which rows failed and why.</p>
                    </div>
                    <div class="inline-flex rounded-lg border border-slate-200 p-0.5 dark:border-slate-700">
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-medium transition" :class="logsDirectionFilter === null ? 'bg-slate-800 text-white dark:bg-slate-100 dark:text-slate-900' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'" @click="setLogsDirectionFilter(null)">All</button>
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-medium transition" :class="logsDirectionFilter === 'import' ? 'bg-slate-800 text-white dark:bg-slate-100 dark:text-slate-900' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'" @click="setLogsDirectionFilter('import')">Import</button>
                        <button type="button" class="rounded-md px-2.5 py-1 text-xs font-medium transition" :class="logsDirectionFilter === 'export' ? 'bg-slate-800 text-white dark:bg-slate-100 dark:text-slate-900' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'" @click="setLogsDirectionFilter('export')">Export</button>
                    </div>
                </div>

                <div v-if="logsLoading" class="py-10 text-center text-sm text-slate-400">Loading...</div>
                <div v-else-if="!logs.length" class="py-10 text-center text-sm text-slate-400">No import/export runs yet.</div>
                <div v-else class="overflow-x-auto rounded-lg border border-slate-100 dark:border-slate-800">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/50">
                            <tr>
                                <th class="px-3 py-2 font-semibold uppercase text-slate-500">Date</th>
                                <th class="px-3 py-2 font-semibold uppercase text-slate-500">Type</th>
                                <th class="px-3 py-2 font-semibold uppercase text-slate-500">File</th>
                                <th class="px-3 py-2 font-semibold uppercase text-slate-500">By</th>
                                <th class="px-3 py-2 text-right font-semibold uppercase text-slate-500">Rows</th>
                                <th class="px-3 py-2 text-right font-semibold uppercase text-slate-500">Success</th>
                                <th class="px-3 py-2 text-right font-semibold uppercase text-slate-500">Failed</th>
                                <th class="px-3 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <template v-for="log in logs" :key="log.id">
                                <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40" @click="toggleLogDetail(log)">
                                    <td class="whitespace-nowrap px-3 py-2 text-slate-500">{{ formatDate(log.created_at) }}</td>
                                    <td class="px-3 py-2 text-slate-600 dark:text-slate-300"><span class="capitalize">{{ log.direction }}</span> · {{ entityLabel(log.entity) }}</td>
                                    <td class="max-w-[220px] truncate px-3 py-2 text-slate-500" :title="log.filename">{{ log.filename || '—' }}</td>
                                    <td class="px-3 py-2 text-slate-500">{{ log.performed_by?.name || '—' }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums text-slate-600 dark:text-slate-300">{{ log.total_rows }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums text-emerald-600 dark:text-emerald-400">{{ log.success_count }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums" :class="log.failed_count ? 'font-semibold text-rose-600 dark:text-rose-400' : 'text-slate-400'">{{ log.failed_count }}</td>
                                    <td class="px-3 py-2 text-right text-slate-400">{{ expandedLogId === log.id ? '▲' : '▼' }}</td>
                                </tr>
                                <tr v-if="expandedLogId === log.id">
                                    <td colspan="8" class="bg-slate-50 px-3 py-3 dark:bg-slate-800/30">
                                        <div v-if="logRowsLoading" class="py-4 text-center text-xs text-slate-400">Loading details...</div>
                                        <div v-else>
                                            <p v-if="log.ignored_columns?.length" class="mb-2 text-xs text-slate-500">Skipped columns: {{ log.ignored_columns.join(', ') }}</p>
                                            <div v-if="!logFailedRows.length" class="py-3 text-center text-xs text-slate-400">No failed rows for this run.</div>
                                            <div v-else class="overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                                                <table class="w-full text-left text-xs">
                                                    <thead class="bg-white dark:bg-slate-900">
                                                        <tr>
                                                            <th class="px-3 py-2 font-semibold uppercase text-slate-500">Row</th>
                                                            <th class="px-3 py-2 font-semibold uppercase text-slate-500">Identifier</th>
                                                            <th class="px-3 py-2 font-semibold uppercase text-slate-500">Why it failed</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                                        <tr v-for="r in logFailedRows" :key="r.id">
                                                            <td class="px-3 py-2 text-slate-500">{{ r.row_number }}</td>
                                                            <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ r.identifier || '—' }}</td>
                                                            <td class="px-3 py-2 text-rose-600 dark:text-rose-400">{{ r.error_message }}</td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Breadcrumb from '../components/common/Breadcrumb.vue';
import StudentExportPanel from '../components/export/StudentExportPanel.vue';
import StudentUdiseExportPanel from '../components/export/StudentUdiseExportPanel.vue';
import ExamCrossListExportPanel from '../components/export/ExamCrossListExportPanel.vue';
import ExamMarksExportPanel from '../components/export/ExamMarksExportPanel.vue';
import client from '../api/client';
import { erpStore } from '../store';
import { pushToast } from '../utils/toast';
import { downloadExport, downloadImportTemplate } from '../utils/downloadExport';
import { triggerBlobDownload } from '../utils/documentPdf';

const ENTITIES = [
    { key: 'global', label: 'Global Workbook', icon: '📊', slug: 'global-workbook' },
    { key: 'student', label: 'Students', icon: '🎓', slug: 'student' },
    { key: 'attendance', label: 'Attendance', icon: '📅', slug: 'attendance' },
    { key: 'exam-marks', label: 'Exam Marks', icon: '📝', slug: 'exam-marks' },
    { key: 'academic-calendar', label: 'Academic Calendar', icon: '🗓️', slug: 'academic-calendar' },
];

// Import-only — no export counterpart, so kept out of ENTITIES (which also drives the Export tab).
const EXTRA_IMPORT_ENTITIES = [];

// Export-only entities (not shown on the Import tab entity picker).
const EXTRA_EXPORT_ENTITIES = [
    { key: 'student-udise', label: 'Student UDISE', icon: '📋', slug: 'student-udise' },
    { key: 'exam-cross-list', label: 'Exam Cross List', icon: '📋', slug: 'exam-cross-list' },
];

// Dedicated Student Master import removed — use Global Workbook (Student Master sheet) instead.
const IMPORT_PICKER_ENTITIES = [
    ...ENTITIES.filter((e) => e.key !== 'student'),
    ...EXTRA_IMPORT_ENTITIES,
];

const ALL_ROUTE_ENTITIES = [...ENTITIES, ...EXTRA_IMPORT_ENTITIES, ...EXTRA_EXPORT_ENTITIES];

const IMPORT_ENTITY_TO_MENU_KEY = {
    global: 'global-workbook-import',
    attendance: 'attendance-import',
    'exam-marks': 'exam-marks-import',
    'academic-calendar': 'academic-calendar-import',
};

const EXPORT_ENTITY_TO_MENU_KEY = {
    global: 'global-workbook-export',
    attendance: 'attendance-export',
    'exam-marks': 'exam-marks-export',
    'exam-cross-list': 'exam-cross-list-export',
    'academic-calendar': 'academic-calendar-export',
};

function canUseIeKey(menuKey) {
    if (!erpStore.isDemoSchool) return true;
    return !(erpStore.demoHiddenImportExport || []).includes(menuKey);
}

const visibleImportEntities = computed(() =>
    IMPORT_PICKER_ENTITIES.filter((e) => {
        const key = IMPORT_ENTITY_TO_MENU_KEY[e.key];
        return !key || canUseIeKey(key);
    }),
);

function isExportEntityVisible(key) {
    if (key === 'student') return canUseIeKey('student-export');
    if (key === 'student-udise') return canUseIeKey('student-udise-export');
    const menuKey = EXPORT_ENTITY_TO_MENU_KEY[key];
    return !menuKey || canUseIeKey(menuKey);
}

const route = useRoute();
const router = useRouter();
const typeParam = computed(() => route.query.type?.toString() || '');

const parsedType = computed(() => {
    const direction = typeParam.value.endsWith('-import') ? 'import' : typeParam.value.endsWith('-export') ? 'export' : null;
    const slug = direction ? typeParam.value.replace(/-(import|export)$/, '') : null;
    const entity = ALL_ROUTE_ENTITIES.find((e) => e.slug === slug);
    return { direction, entity };
});

const activeTab = ref(parsedType.value.direction || 'import');
const activeEntity = ref(
    parsedType.value.entity?.key === 'student' && parsedType.value.direction === 'import'
        ? 'global'
        : (parsedType.value.entity?.key || 'global'),
);
const activeEntityLabel = computed(() => ALL_ROUTE_ENTITIES.find((e) => e.key === activeEntity.value)?.label || '');

const activeExportEntity = ref(
    parsedType.value.direction === 'export' ? (parsedType.value.entity?.key || 'global') : 'global',
);
const exportEntityMeta = computed(() => ENTITIES.find((e) => e.key === activeExportEntity.value));
const uploadTitle = computed(() => {
    if (activeEntity.value === 'student') return 'Students';
    if (activeEntity.value === 'global') return 'Global Workbook';
    if (activeEntity.value === 'attendance') return 'Attendance';
    if (activeEntity.value === 'exam-marks') return 'Exam Marks (Class Term)';
    if (activeEntity.value === 'academic-calendar') return 'Academic Calendar';
    return activeEntityLabel.value;
});

const IMPORT_ENDPOINTS = {
    student: '/import-export/import/student-master',
    global: '/import-export/import/global-workbook',
    attendance: '/import-export/import/attendance',
    'exam-marks': '/import-export/import/class-term-marks',
    'academic-calendar': '/import-export/import/academic-calendar',
};

const TEMPLATE_TYPES = {
    global: 'global-workbook',
    attendance: 'attendance',
    'exam-marks': 'exam-marks',
    'academic-calendar': 'academic-calendar',
};

const downloadingTemplate = ref(false);

async function downloadTemplate() {
    const type = TEMPLATE_TYPES[activeEntity.value];
    if (!type) {
        pushToast('No template available for this import.', 'error');
        return;
    }
    downloadingTemplate.value = true;
    try {
        await downloadImportTemplate(type);
        pushToast('Template downloaded.', 'success');
    } catch (e) {
        pushToast(e?.response?.data?.message || 'Could not download template.', 'error');
    } finally {
        downloadingTemplate.value = false;
    }
}

// Redirect legacy Student Import bookmark to Global Workbook Import.
watch(
    typeParam,
    (type) => {
        if (type === 'student-import') {
            router.replace({ path: route.path, query: { type: 'global-workbook-import' } });
        }
    },
    { immediate: true },
);

// Class Routine's import needs a session/branch picked and a review grid before saving, and its
// export is per-routine (not a single "export everything" dump) — both live on their own page
// (Academics → Class Routine), not the generic one-shot upload/download flow here. This card is
// just a discovery shortcut into that page's own Import/Export controls.
watch(
    typeParam,
    (type) => {
        if (type === 'class-routine-import') {
            router.replace({ path: '/academics/class-routine', query: { action: 'import' } });
        } else if (type === 'class-routine-export') {
            router.replace({ path: '/academics/class-routine', query: { action: 'export' } });
        }
    },
    { immediate: true },
);

// The whole Import & Export sidebar group shares this one route (only `type` in the
// query differs), so Vue Router reuses this component instance across navigations —
// re-sync local state from the query on every change instead of only at setup.
watch(
    parsedType,
    ({ direction, entity }) => {
        if (direction) activeTab.value = direction;
        if (entity) {
            if (direction === 'import') {
                activeEntity.value = entity.key === 'student' ? 'global' : entity.key;
            } else if (direction === 'export') {
                activeExportEntity.value = entity.key;
            }
        }
        resetUpload();
    },
);

const dragOver = ref(false);
const selectedFile = ref(null);
const importing = ref(false);
const importResult = ref(null);
const importPhase = ref('idle'); // idle | uploading | processing
const uploadProgress = ref(0);
const importMode = ref('import'); // Global Workbook: preview first, then import
const applyCorrections = ref(false);
// Global Workbook headings check (server: header_check) — blocked sheets aren't imported.
const blockedSheets = computed(() => (importResult.value?.header_check || []).filter((c) => !c.imported));
const unreadColumnSheets = computed(() => (importResult.value?.header_check || []).filter((c) => c.imported && c.unknown?.length));

const FLAG_LABELS = {
    fee_payment_changed: 'Payment differs',
    fee_payment_superseded: 'Old split receipt',
    fee_payment_cancelled: 'Cancelled in sheet',
    fee_payment_not_in_excel: 'Payment not in this Excel',
    fee_payment_renumbered: 'Saved under another receipt no.',
    income_changed: 'Income differs',
    expense_changed: 'Expense differs',
    expense_not_in_excel: 'Expense not in this Excel',
};
// Flags that "apply corrections" acts on (the "not in this Excel" ones are only reported).
const CORRECTABLE = ['fee_payment_changed', 'fee_payment_superseded', 'fee_payment_cancelled', 'income_changed', 'expense_changed'];
const correctableCount = computed(() => {
    const byType = importResult.value?.report?.flagged_by_type || {};
    return CORRECTABLE.reduce((n, t) => n + (byType[t] || 0), 0);
});

function describeFlag(v) {
    if (!v) return null;
    if (v.lines) return `₹${v.amount}${v.fine ? ` + fine ₹${v.fine}` : ''} · ${v.date} · ${v.lines.join('; ')}`;
    return Object.entries(v).map(([k, val]) => `${k}: ${val}`).join(', ');
}

const reportCards = computed(() => {
    const r = importResult.value?.report;
    if (!r) return [];
    const fp = r.fee_payments || {};
    const ex = r.expenses || {};
    const cards = [
        { label: 'Fee receipts', value: `${fp.inserted} new · ${fp.updated} corrected · ${fp.changed_flagged} to review` },
        { label: 'Expenses', value: `${ex.inserted} new · ${ex.updated} corrected · ${ex.changed_flagged} to review` },
        { label: 'Rows already saved', value: `${r.rows_unchanged} skipped (unchanged)` },
        { label: 'Rejected rows', value: `${r.rejected_rows}` },
    ];
    if (r.students) cards.push({ label: 'Students', value: `${r.students.created} new · ${r.students.existing_updated} existing updated` });
    if (r.transport) cards.push({ label: 'Transport stops', value: `${r.transport.stops_created} new · ${r.transport.stops_updated} fare changed · ${r.transport.stops_unchanged} same` });
    if (r.bank) cards.push({ label: 'Bank rows', value: `${r.bank.inserted} new · ${r.bank.rows_skipped} skipped` });
    if (fp.rolled_back || fp.superseded_removed) cards.push({ label: 'Corrections done', value: `${fp.rolled_back} rolled back · ${fp.superseded_removed} old copies removed` });
    return cards;
});

const resultBreakdown = computed(() => {
    const b = importResult.value?.breakdown || importResult.value?.stats?.breakdown;
    if (!b) return null;
    const items = [
        { label: 'Updated (existing record changed)', value: b.updated_existing },
        { label: 'Skipped (header artifact)', value: b.skipped_header_artifact },
        { label: 'Skipped (duplicate)', value: b.skipped_duplicate },
        { label: 'Skipped (already edited/refunded/reviewed in app)', value: b.skipped_manually_edited },
        { label: 'Failed (student not found)', value: b.failed_student_not_found },
        { label: 'Failed (missing field)', value: b.failed_missing_field },
        { label: 'Failed (broken formula)', value: b.failed_broken_formula },
        { label: 'Failed (zero/negative amount)', value: b.failed_zero_amount },
        { label: 'Failed (invalid date)', value: b.failed_invalid_date },
        { label: 'Failed (other)', value: b.failed_other },
    ];
    return items.filter((i) => (i.value ?? 0) > 0);
});

function handleFile(file) {
    if (!file) return;
    dragOver.value = false;
    // An exam marklist dropped on Global Workbook: show Exam Marks Import instead
    // (in place — changing the address would reload the page and lose the file).
    if (activeEntity.value === 'global' && /mark\s*-?_?(list|sheet)/i.test(file.name) && visibleImportEntities.value.some((e) => e.key === 'exam-marks')) {
        activeEntity.value = 'exam-marks';
        pushToast('This is an exam marklist — switched to Exam Marks Import. Click Import to continue.', 'info');
    }
    selectedFile.value = file;
    importResult.value = null;
}
function onDrop(e) {
    handleFile(e.dataTransfer.files[0]);
}
function onFileSelect(e) {
    handleFile(e.target.files[0]);
}
// Global Workbook import asks which INCOME layout the file uses (the server checks it matches).
const INCOME_LAYOUTS = [
    {
        value: 'long',
        label: 'One row per fee head',
        columns: 'YEAR · MONTH · DATE · ADM NO · NAME · ADDRESS · CLASS · HEAD · FEE · SESSION · RECEIPT · REMARKS · PMNT MODE',
        hint: 'The school\'s own sheet — e.g. a receipt with TUI and TRA is two rows (HEAD = TUI, then TRA).',
    },
    {
        value: 'wide',
        label: 'One column per fee head',
        columns: 'YEAR · MONTH · DATE · ADM NO · NAME · ADDRESS · CLASS · REG · ADM · ANN · TUI · TRA · FINE · DIARY · TC · OTHER · GRAND TOTAL · SESSION · RECEIPT · REMARKS · PMNT MODE',
        hint: 'Like the ERP\'s Global Workbook export — one row per receipt.',
    },
];
const incomeLayout = ref(null);

function resetUpload() {
    selectedFile.value = null;
    importResult.value = null;
    applyCorrections.value = false;
    incomeLayout.value = null;
    importPhase.value = 'idle';
    uploadProgress.value = 0;
}

watch(
    visibleImportEntities,
    (list) => {
        if (activeTab.value !== 'import') return;
        if (!list.length) return;
        if (!list.some((e) => e.key === activeEntity.value)) {
            activeEntity.value = list[0].key;
            resetUpload();
        }
    },
    { immediate: true },
);

async function submitImport(mode = null) {
    const endpoint = IMPORT_ENDPOINTS[activeEntity.value];
    if (!endpoint || !selectedFile.value) return;
    importing.value = true;
    importMode.value = mode || 'import';
    importPhase.value = 'uploading';
    uploadProgress.value = 0;
    try {
        const formData = new FormData();
        formData.append('file', selectedFile.value);
        if (mode) {
            formData.append('mode', mode);
            formData.append('apply_corrections', mode === 'import' && applyCorrections.value ? '1' : '0');
        }
        if (activeEntity.value === 'global' && incomeLayout.value) {
            formData.append('income_layout', incomeLayout.value);
        }
        const { data } = await client.post(endpoint, formData, {
            // Large Master / PEN / workbook files need a long client timeout.
            timeout: 600000,
            onUploadProgress: (event) => {
                if (!event.total) return;
                uploadProgress.value = Math.round((event.loaded / event.total) * 100);
                // Upload done, server is now parsing/writing rows — no further progress
                // events arrive (the app has no background-job/polling mechanism for that),
                // so the bar switches to an indeterminate "processing" state instead of
                // sitting frozen at 100%.
                if (uploadProgress.value >= 100) importPhase.value = 'processing';
            },
        });
        importResult.value = data;
        if (data.preview) {
            applyCorrections.value = false;
            pushToast('Preview ready — review the counts, then confirm the import.', 'success');
            return;
        }
        const failed = data.log?.failed_count || 0;
        pushToast(data.message || `Imported ${data.log.success_count} of ${data.log.total_rows} row(s).`, failed ? 'error' : 'success');
    } finally {
        importing.value = false;
        importPhase.value = 'idle';
    }
}

const exportingKey = ref(null);
async function exportEntity(entity, format = 'xlsx') {
    exportingKey.value = entity.key;
    try {
        await downloadExport(entity.key === 'global' ? 'global' : entity.key, format);
        pushToast(`${entity.label} exported.`, 'success');
    } finally {
        exportingKey.value = null;
    }
}

async function onStudentExport({ format, status, sessions, columns }) {
    exportingKey.value = `student-${format}`;
    try {
        await downloadExport('student', format, { status, sessions, columns });
        pushToast(`Students exported as ${format.toUpperCase()}.`, 'success');
    } finally {
        exportingKey.value = null;
    }
}

async function onStudentUdiseExport({ format, status, sessions, columns }) {
    exportingKey.value = `student-udise-${format}`;
    try {
        await downloadExport('student-udise', format, { status, sessions, columns });
        pushToast(`Student UDISE exported as ${format.toUpperCase()}.`, 'success');
    } finally {
        exportingKey.value = null;
    }
}

async function onExamMarksExport(params) {
    exportingKey.value = 'exam-marks';
    try {
        const response = await client.get('/import-export/export/exam-marks', { params, responseType: 'blob' });
        const match = (response.headers['content-disposition'] || '').match(/filename="?([^";]+)"?/i);
        triggerBlobDownload(new Blob([response.data], { type: response.headers['content-type'] }), match ? match[1] : 'exam-marks.xlsx');
        pushToast('Exam marks exported.', 'success');
    } catch {
        // The API client already shows the server's message.
    } finally {
        exportingKey.value = null;
    }
}

async function onExamCrossListExport({ school_class_id, section_id, academic_term_id }) {
    exportingKey.value = 'exam-cross-list';
    try {
        const response = await client.get('/import-export/export/exam-cross-list', {
            params: { school_class_id, section_id, academic_term_id },
            responseType: 'blob',
        });
        const disposition = response.headers['content-disposition'] || '';
        const match = disposition.match(/filename="?([^";]+)"?/i);
        triggerBlobDownload(new Blob([response.data], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), match ? match[1] : 'exam-cross-list.xlsx');
        pushToast('Exam Cross List exported.', 'success');
    } catch (e) {
        pushToast('Could not export the Exam Cross List — check that the class/term have results.', 'error');
    } finally {
        exportingKey.value = null;
    }
}

// --- Logs tab ---
const logs = ref([]);
const logsLoading = ref(false);
const logsDirectionFilter = ref('import');
const expandedLogId = ref(null);
const logRowsLoading = ref(false);
const logFailedRows = ref([]);

const ENTITY_LABELS = {
    'student-master': 'Students',
    'student-pen': 'Student PEN',
    'global-workbook': 'Global Workbook',
    'academic-calendar': 'Academic Calendar',
    student: 'Students',
    'student-udise': 'Student UDISE',
    global: 'Global Workbook',
    attendance: 'Attendance',
    'exam-marks': 'Exam Marks',
    'class-term-marks': 'Exam Marks',
    'exam-cross-list': 'Exam Cross List',
};
function entityLabel(entityKey) {
    return ENTITY_LABELS[entityKey] || entityKey;
}

function formatDate(value) {
    if (!value) return '—';
    return new Date(value).toLocaleString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

async function loadLogs() {
    logsLoading.value = true;
    try {
        const { data } = await client.get('/import-export/logs', {
            params: logsDirectionFilter.value ? { direction: logsDirectionFilter.value } : {},
        });
        logs.value = Array.isArray(data) ? data : [];
    } finally {
        logsLoading.value = false;
    }
}

function setLogsDirectionFilter(direction) {
    logsDirectionFilter.value = direction;
    expandedLogId.value = null;
    loadLogs();
}

async function toggleLogDetail(log) {
    if (expandedLogId.value === log.id) {
        expandedLogId.value = null;
        return;
    }
    expandedLogId.value = log.id;
    logFailedRows.value = [];
    if (!log.failed_count) return;
    logRowsLoading.value = true;
    try {
        const { data } = await client.get(`/import-export/logs/${log.id}/rows`);
        logFailedRows.value = (Array.isArray(data) ? data : []).filter((r) => r.status === 'Failed');
    } finally {
        logRowsLoading.value = false;
    }
}

watch(activeTab, (tab) => {
    if (tab === 'logs' && !logs.value.length) loadLogs();
});
</script>
