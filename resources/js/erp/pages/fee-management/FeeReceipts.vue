<template>
    <div class="space-y-5">
        <nav class="flex gap-6 border-b border-slate-200 dark:border-slate-800">
            <button
                v-for="tab in tabs"
                :key="tab.id"
                type="button"
                class="relative -mb-px pb-3 text-sm font-medium transition"
                :class="activeTab === tab.id ? 'text-slate-900 dark:text-slate-100' : 'text-slate-400 hover:text-slate-600'"
                @click="activeTab = tab.id"
            >
                {{ tab.label }}
                <span v-if="activeTab === tab.id" class="absolute inset-x-0 bottom-0 h-0.5 rounded-full bg-primary-600" />
            </button>
        </nav>

        <!-- RECEIPT TAB -->
        <template v-if="activeTab === 'receipt'">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">Fee Receipt</h1>
                    <p class="mt-1 text-sm text-slate-500">Collect fees and print receipts.</p>
                </div>
            </div>

            <!-- Back-date entry (Super Admin switch per school) -->
            <div
                v-if="backdateAllowed"
                class="rounded-2xl border p-4 shadow-sm"
                :class="backdate.on ? 'border-amber-300 bg-amber-50/60 dark:border-amber-500/40 dark:bg-amber-500/10' : 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900'"
            >
                <label class="inline-flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-slate-100">
                    <input v-model="backdate.on" type="checkbox" class="rounded border-slate-300 text-primary-600" />
                    Back-date entry
                </label>
                <p class="mt-1 text-xs text-slate-500">
                    Enter an old payment: pick its session, the date it was paid and the receipt no. Then select the student (Browse → class / section),
                    tick the months it paid for and choose the payment mode — fee heads and transport are filled from the class fee structure and the student's transport, like a normal receipt.
                </p>
                <div v-if="backdate.on" class="mt-3 grid gap-3 sm:grid-cols-3">
                    <div>
                        <label class="form-label">Session</label>
                        <select v-model="backdateSession" class="form-input">
                            <option v-for="s in erpStore.sessionRecords" :key="s.id" :value="s.name">{{ s.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Payment date (when it was paid)</label>
                        <input v-model="paymentDate" type="date" class="form-input" :max="todayLocal()" />
                    </div>
                    <div>
                        <label class="form-label">Receipt no.</label>
                        <input v-model="manualReceiptNo" type="text" maxlength="50" class="form-input" placeholder="Auto-generated if blank" />
                    </div>
                </div>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Student</h2>
                    <div class="flex flex-wrap items-center gap-2">
                        <div class="relative">
                            <input
                                v-model="quickSearch"
                                type="search"
                                class="form-input !w-56"
                                placeholder="Search name / admission ID"
                                @focus="showQuickResults = true; ensureStudentsLoaded()"
                                @blur="hideQuickResultsSoon"
                            />
                            <div v-if="showQuickResults && quickSearch && quickFilteredStudents.length" class="absolute right-0 z-20 mt-1 max-h-96 w-[min(36rem,calc(100vw-2rem))] overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900">
                                <button
                                    v-for="s in quickFilteredStudents"
                                    :key="s.id"
                                    type="button"
                                    class="flex w-full items-start justify-between gap-4 border-b border-slate-100 px-4 py-2.5 text-left text-sm last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800"
                                    @mousedown.prevent="quickSelectStudent(s)"
                                >
                                    <span class="min-w-0 flex-1">
                                        <span class="block break-words font-medium text-slate-800 dark:text-slate-100">{{ s.name }}</span>
                                        <span class="block break-words text-xs text-slate-500">Father: {{ s.father?.name || '—' }}</span>
                                    </span>
                                    <span class="max-w-[45%] shrink-0 break-words text-right text-xs text-slate-500">
                                        <span class="block font-medium text-slate-600 dark:text-slate-300">{{ s.admission_no }}</span>
                                        <span class="block">{{ studentClassLabel(s) }}</span>
                                    </span>
                                </button>
                            </div>
                        </div>
                        <button type="button" class="btn-primary inline-flex items-center gap-1.5" @click="openStudentModal(quickSearch)">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M12 11a4 4 0 100-8 4 4 0 000 8zM19 8v6M22 11h-6"/></svg>
                            Browse
                        </button>
                    </div>
                </div>

                <div v-if="!student" class="mt-4 rounded-xl border border-dashed border-slate-200 px-6 py-16 text-sm text-slate-400 dark:border-slate-700">
                    Select a student to collect fees.
                </div>

                <div v-else class="mt-4 space-y-4">
                    <div class="flex flex-col gap-2 rounded-xl border border-primary-100 bg-primary-50/50 px-4 py-3 text-sm dark:border-primary-500/20 dark:bg-primary-500/10 sm:flex-row sm:items-center sm:justify-between">
                        <p class="font-semibold text-slate-900 dark:text-slate-100">{{ student.name }} <span class="font-normal text-slate-500">- {{ student.admission_no }}</span></p>
                        <p class="text-slate-600 dark:text-slate-300">{{ studentPlaceLabel }}</p>
                        <p class="text-slate-500">{{ transportStatusLabel }}</p>
                    </div>

                    <div v-if="!loadingDue && due?.is_rte" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900/40 dark:bg-amber-900/20 dark:text-amber-200">
                        <span class="font-semibold">RTE student</span> (Right to Education) — no school fee is charged. Only the transport fee can be collected, if the student uses transport.
                    </div>
                    <div v-if="loadingDue" class="py-10 text-center text-sm text-slate-400">Loading fee details...</div>
                    <template v-else>
                        <!-- Months -->
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <h3 class="mb-3 text-sm font-bold text-slate-900 dark:text-slate-100">Months</h3>
                            <div class="space-y-3">
                                <div
                                    v-for="block in monthBlocks"
                                    :key="block.key"
                                    class="rounded-xl border p-3"
                                    :class="block.key === 'curr' ? 'border-primary-200 bg-primary-50/40 dark:border-primary-500/30 dark:bg-primary-500/10' : 'border-slate-100 dark:border-slate-800'"
                                >
                                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ block.label }}</p>
                                    <div class="flex flex-wrap gap-x-4 gap-y-2">
                                        <label
                                            v-for="m in block.months"
                                            :key="m.key"
                                            class="inline-flex items-center gap-1.5 text-sm"
                                            :class="monthLabelClass(m.key)"
                                        >
                                            <input
                                                type="checkbox"
                                                class="rounded border-slate-300 text-primary-600 disabled:opacity-60"
                                                :value="m.key"
                                                :checked="selectedMonths.includes(m.key)"
                                                :disabled="isMonthLocked(m.key)"
                                                @change="toggleMonth(m.key, $event.target.checked)"
                                            />
                                            <span>{{ m.label }}</span>
                                            <span v-if="isMonthWaived(m.key)" class="rounded bg-sky-100 px-1 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-sky-700 dark:bg-sky-500/20 dark:text-sky-300">(Discount)</span>
                                            <span v-else-if="isMonthPaid(m.key)" class="text-[10px] font-semibold uppercase tracking-wide text-emerald-600">(Paid)</span>
                                            <span v-else-if="isMonthBeforeFeeStart(m.key)" class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">(Not charged)</span>
                                        </label>
                                    </div>
                                </div>
                                <p v-if="!monthBlocks.length" class="text-sm text-slate-400">No session months available. Set academic sessions in Settings.</p>
                            </div>
                        </div>

                        <!-- Transport -->
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <h3 class="mb-3 text-sm font-bold text-slate-900 dark:text-slate-100">Transport</h3>
                            <label class="mb-3 inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                                <input v-model="transport.apply" type="checkbox" class="rounded border-slate-300 text-primary-600" />
                                Apply school transport for this receipt
                            </label>
                            <div v-if="transport.apply" class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="form-label">Route</label>
                                    <select v-model="transport.route_id" class="form-input" @change="onTransportRouteChange">
                                        <option :value="null">Select route</option>
                                        <option v-for="r in transportRoutes" :key="r.id" :value="r.id">{{ r.name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Address</label>
                                    <select v-model="transport.stop_id" class="form-input" :disabled="!transport.route_id" @change="onTransportStopChange">
                                        <option :value="null">Select address</option>
                                        <option v-for="s in transportStops" :key="s.id" :value="s.id">{{ s.stop_name }}{{ s.fare != null ? ` (₹${money(s.fare)})` : '' }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Amount</label>
                                    <input :value="money(transportDue)" type="text" class="form-input bg-slate-50 dark:bg-slate-800" readonly />
                                    <p v-if="transportFare" class="mt-1 text-xs text-slate-400">₹{{ money(transportFare) }}/month</p>
                                </div>
                                <div>
                                    <label class="form-label">Discount</label>
                                    <input v-model.number="transport.discount" type="number" min="0" step="0.01" class="form-input" placeholder="0" @input="onTransportDiscountInput" />
                                </div>
                                <div>
                                    <label class="form-label">Paid</label>
                                    <input v-model.number="transport.fee" type="number" min="0" step="0.01" class="form-input" placeholder="0" @input="onTransportPaidInput" />
                                </div>
                                <p v-if="transportDue > 0" class="text-xs sm:col-span-2" :class="lineNote(transportLine).cls">{{ lineNote(transportLine).text }}</p>
                                <p v-if="transportConcession > 0" class="text-xs text-sky-600 sm:col-span-2 dark:text-sky-400">Includes concession ₹{{ money(transportConcession) }} from Fee Settings › Discounts</p>
                            </div>
                        </div>

                        <!-- Fee entry -->
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Fee entry</h3>
                                <label class="inline-flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                                    <input v-model="applyAllMonths" type="checkbox" class="rounded border-slate-300 text-primary-600" />
                                    Apply one fee-type selection to all selected months
                                </label>
                            </div>

                            <div v-if="!due?.breakdown?.length" class="rounded-xl border border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-400 dark:border-slate-700">
                                No fee structure for this student/session. Set one up in Fee Structure first.
                            </div>
                            <div v-else-if="!chargeableBreakdown.length" class="rounded-xl border border-dashed border-slate-200 px-4 py-8 text-center text-sm text-slate-400 dark:border-slate-700">
                                All fee types for the selected months are settled. Pick unpaid months to collect remaining dues.
                            </div>
                            <div v-else class="space-y-2">
                                <div
                                    v-for="item in chargeableBreakdown"
                                    :key="item.fee_head_id"
                                    class="flex flex-col gap-3 rounded-xl border border-slate-100 p-3 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <label class="flex min-w-0 flex-1 items-start gap-3">
                                        <input v-model="selectedHeadIds" type="checkbox" class="mt-1 rounded border-slate-300 text-primary-600" :value="item.fee_head_id" @change="resyncAllPaid" />
                                        <span>
                                            <span class="block text-sm font-medium text-slate-800 dark:text-slate-100">{{ item.fee_head_name }}</span>
                                            <span class="text-xs text-slate-400">{{ frequencyLabel(item.frequency) }}<template v-if="item.months?.length"> ({{ monthsLabel(item.months) }})</template> · ₹{{ money(item.amount) }}</span>
                                            <span class="mt-0.5 block text-xs" :class="feeStatusClass(item)">{{ feeStatusLabel(item) }}</span>
                                        </span>
                                    </label>
                                    <div class="flex flex-col items-start gap-1 sm:items-end">
                                        <div class="flex flex-wrap items-end gap-3">
                                            <div>
                                                <label class="form-label !mb-1">Discount</label>
                                                <input
                                                    v-model.number="discounts[item.fee_head_id]"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    class="form-input w-28"
                                                    :disabled="!selectedHeadIds.includes(item.fee_head_id)"
                                                    @input="onDiscountInput(item)"
                                                />
                                            </div>
                                            <div>
                                                <label class="form-label !mb-1">Paid</label>
                                                <input
                                                    v-model.number="amounts[item.fee_head_id]"
                                                    type="number"
                                                    min="0"
                                                    step="0.01"
                                                    class="form-input w-28"
                                                    :disabled="!selectedHeadIds.includes(item.fee_head_id)"
                                                    @input="onPaidInput(item)"
                                                />
                                            </div>
                                        </div>
                                        <p v-if="selectedHeadIds.includes(item.fee_head_id)" class="text-xs" :class="lineNote(headLine(item)).cls">{{ lineNote(headLine(item)).text }}</p>
                                        <p v-if="selectedHeadIds.includes(item.fee_head_id) && headConcession(item) > 0" class="text-xs text-sky-600 dark:text-sky-400">Includes concession ₹{{ money(headConcession(item)) }} from Fee Settings › Discounts</p>
                                    </div>
                                </div>
                            </div>

                            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                                <div v-if="!backdate.on">
                                    <label class="form-label">Payment date</label>
                                    <input v-model="paymentDate" type="date" class="form-input" :min="backdateAllowed ? null : todayLocal()" />
                                </div>
                                <div>
                                    <label class="form-label">Payment mode</label>
                                    <select v-model="paymentMode" class="form-input">
                                        <option>Cash</option>
                                        <option>UPI</option>
                                        <option>Card</option>
                                        <option>Bank Transfer</option>
                                        <option>Cheque</option>
                                    </select>
                                </div>
                                <div v-if="paymentMode === 'Bank Transfer'">
                                    <label class="form-label">Bank account</label>
                                    <select v-model.number="bankAccountId" class="form-input">
                                        <option :value="null">Select bank account</option>
                                        <option v-for="a in bankAccounts" :key="a.id" :value="a.id">{{ a.account_name }} — {{ a.bank_name }}</option>
                                    </select>
                                    <p v-if="!bankAccounts.length" class="mt-1 text-xs text-slate-400">
                                        No bank accounts yet — add one under Finance &amp; Payroll → Bank Accounts.
                                    </p>
                                </div>
                                <div>
                                    <label class="form-label">Reference / transaction no.</label>
                                    <input v-model="referenceNo" type="text" class="form-input" placeholder="Cheque / UTR / txn no." />
                                </div>
                                <div>
                                    <label class="form-label">Remarks</label>
                                    <input v-model="remarks" type="text" class="form-input" placeholder="Optional notes" />
                                </div>
                            </div>
                        </div>

                        <!-- Payment summary -->
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                                <div>
                                    <p class="text-sm text-slate-500">Total payable (fee - discount)</p>
                                    <p class="text-3xl font-bold text-primary-600">₹{{ money(summary.payable) }}</p>
                                    <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-500">
                                        <span>Base fee: ₹{{ money(summary.base) }}</span>
                                        <span class="text-emerald-600">Discount: -₹{{ money(summary.discount) }}</span>
                                        <span>Payable after discount: ₹{{ money(summary.payable) }}</span>
                                        <span class="text-primary-600">Received now: ₹{{ money(summary.applied) }}</span>
                                        <span>Total received: ₹{{ money(summary.received) }}</span>
                                        <span v-if="summary.fine > 0" class="text-amber-700 dark:text-amber-400">Fine: +₹{{ money(summary.fine) }}</span>
                                    </div>
                                    <p v-if="summary.fine > 0" class="mt-1 text-sm font-semibold text-slate-800 dark:text-slate-100">
                                        Total to collect now (fee + fine): ₹{{ money(summary.collectNow) }}
                                    </p>
                                    <!-- Whole-receipt entry: one discount and the amount actually collected, split onto the fee lines. -->
                                    <div class="mt-3 flex flex-wrap items-end gap-3">
                                        <div>
                                            <label class="form-label !mb-1">Overall discount</label>
                                            <input
                                                v-model.number="overallDiscount"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                class="form-input w-32"
                                                placeholder="0"
                                                :disabled="!summary.base"
                                                @input="onOverallDiscountInput"
                                            />
                                        </div>
                                        <div>
                                            <label class="form-label !mb-1">Received now</label>
                                            <input
                                                :value="summary.applied"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                class="form-input w-32"
                                                :disabled="!summary.base"
                                                @input="onReceivedNowInput"
                                            />
                                        </div>
                                        <div>
                                            <label class="form-label !mb-1">Fine / late fee</label>
                                            <input
                                                v-model.number="fineAmount"
                                                type="number"
                                                min="0"
                                                step="1"
                                                class="form-input w-32"
                                                placeholder="0"
                                                :disabled="!summary.base"
                                                @input="onFineInput"
                                            />
                                        </div>
                                    </div>
                                    <p class="mt-1 text-xs text-slate-400">
                                        Overall discount is shared across the selected fees in proportion to what each owes; Received now fills the fees in the order listed; anything above the payable is collected on the last fee.
                                        Fine is charged on top of the fee (e.g. a late fee) and printed on the receipt.
                                    </p>
                                    <p class="mt-2 text-sm font-medium text-rose-600">Due after payment: ₹{{ money(summary.dueAfter) }}</p>
                                    <p v-if="summary.overallTooBig" class="mt-1 text-xs font-medium text-rose-600">
                                        Overall discount is more than the payable after the fee-wise discounts (₹{{ money(summary.overallRoom) }}).
                                    </p>
                                    <p v-if="summary.overpaid" class="mt-1 text-xs font-medium text-rose-600">
                                        A discount is more than the fee it is on — lower it before submitting.
                                    </p>
                                    <ul v-if="unpaidPreview.length" class="mt-2 space-y-0.5 text-xs text-amber-700 dark:text-amber-400">
                                        <li v-for="u in unpaidPreview" :key="`${u.fee_head_id}-${u.month}`">{{ unpaidWarning(u) }}</li>
                                    </ul>
                                </div>
                                <button type="button" class="btn-primary shrink-0" :disabled="!canSubmit || collecting" @click="collect">
                                    {{ collecting ? 'Submitting...' : 'Submit fee' }}
                                </button>
                            </div>
                        </div>

                        <!-- Submitted fees for this student -->
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Submitted fees</h3>
                                <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                    <button type="button" class="btn-outline !py-1 !text-xs" :class="multiPrint === 2 ? '!border-primary-500 !text-primary-600' : ''" @click="multiPrint = 2">2 in 1</button>
                                    <button type="button" class="btn-outline !py-1 !text-xs" :class="multiPrint === 4 ? '!border-primary-500 !text-primary-600' : ''" @click="multiPrint = 4">4 in 1</button>
                                    <span>Select {{ multiPrint }} receipts for multi-up print</span>
                                    <button v-if="studentReceiptSelected.length === multiPrint" type="button" class="btn-primary !py-1 !text-xs" @click="printStudentSelected">Print selected</button>
                                </div>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full min-w-[720px] text-left text-sm">
                                    <thead class="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                                        <tr>
                                            <th class="px-3 py-2"><input type="checkbox" class="rounded" :checked="studentReceiptsAllSelected" @change="toggleStudentReceiptsAll" /></th>
                                            <th class="cursor-pointer px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('receipt_no')">Receipt {{ sortArrow('receipt_no') }}</th>
                                            <th class="cursor-pointer px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('payment_date')">Payment Date {{ sortArrow('payment_date') }}</th>
                                            <th class="cursor-pointer px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('months')">Months {{ sortArrow('months') }}</th>
                                            <th class="cursor-pointer px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('advance')">Advance {{ sortArrow('advance') }}</th>
                                            <th class="cursor-pointer px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('paid')">Paid {{ sortArrow('paid') }}</th>
                                            <th class="px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Due</th>
                                            <th class="px-3 py-2 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                        <tr v-if="studentReceiptsLoading">
                                            <td colspan="8" class="px-4 py-10 text-center text-slate-400">Loading...</td>
                                        </tr>
                                        <tr v-else-if="!studentReceipts.length">
                                            <td colspan="8" class="px-4 py-10 text-center text-slate-400">No receipts for this student yet.</td>
                                        </tr>
                                        <tr v-for="p in sortedStudentReceipts" :key="p.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                            <td class="px-3 py-3"><input v-model="studentReceiptSelected" type="checkbox" class="rounded" :value="p.id" /></td>
                                            <td class="px-3 py-3 font-mono text-xs text-slate-600">{{ p.receipt_no }}</td>
                                            <td class="px-3 py-3 text-slate-500">{{ formatDateTime(p.payment_date || p.created_at) }}</td>
                                            <td class="px-3 py-3 text-slate-500">{{ p.months || '—' }}</td>
                                            <td class="px-3 py-3 text-amber-600">₹{{ money(p.advance) }}</td>
                                            <td class="px-3 py-3 font-semibold text-primary-600">₹{{ money(p.paid_net ?? p.amount) }}</td>
                                            <td class="px-3 py-3 text-rose-600">{{ formatStudentDue() }}</td>
                                            <td class="px-3 py-3 text-right">
                                                <div class="inline-flex gap-1">
                                                    <button type="button" class="btn-outline !px-2 !py-1" title="Print" @click="openDepositReceipt(p.id)">
                                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
                                                    </button>
                                                    <button type="button" class="btn-outline !px-2 !py-1" title="Download" @click="downloadDepositReceipt(p.id)">
                                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>

        <!-- HISTORY / REPORT shared filters -->
        <template v-else>
            <div class="space-y-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="grid gap-3 lg:grid-cols-[1fr_auto_140px_160px]">
                    <div>
                        <label class="form-label">Search Student / Receipt</label>
                        <div class="flex gap-2">
                            <div class="relative flex-1">
                                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 18a7 7 0 100-14 7 7 0 000 14z"/></svg>
                                <input v-model="filters.search" type="search" class="form-input !pl-9" placeholder="Search by student name, admission ID or receipt no." @keyup.enter="applyFilters" />
                            </div>
                            <button type="button" class="btn-outline" @click="applyFilters">Search</button>
                        </div>
                    </div>
                    <div>
                        <label class="form-label">Report Period</label>
                        <select v-model="filters.period" class="form-input">
                            <option value="day">day</option>
                            <option value="month">month</option>
                            <option value="year">year</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Select Date</label>
                        <input v-model="filters.date" type="date" class="form-input" />
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label class="form-label">Branch</label>
                        <select v-model="filters.branch_id" class="form-input" @change="filters.school_class_id = null; filters.section_id = null">
                            <option :value="null">All branches</option>
                            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Class</label>
                        <select v-model="filters.school_class_id" class="form-input" :disabled="!filters.branch_id && branches.length > 0" @change="filters.section_id = null">
                            <option :value="null">{{ filters.branch_id || !branches.length ? 'All classes' : 'Select branch first' }}</option>
                            <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Section</label>
                        <select v-model="filters.section_id" class="form-input" :disabled="!filters.branch_id && branches.length > 0">
                            <option :value="null">All sections</option>
                            <option v-for="s in filterSections" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">{{ activeTab === 'report' ? 'Sort By' : 'Order By' }}</label>
                        <select v-model="filters.order_by" class="form-input">
                            <option value="submitted">submitted</option>
                            <option value="payment_date">payment_date</option>
                            <option value="amount">amount</option>
                            <option value="receipt_no">receipt_no</option>
                        </select>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_120px_1.2fr_auto]">
                    <div>
                        <label class="form-label">Min Amount (₹)</label>
                        <input v-model.number="filters.min_amount" type="number" min="0" class="form-input" />
                    </div>
                    <div>
                        <label class="form-label">Max Amount (₹)</label>
                        <input v-model="filters.max_amount" type="number" min="0" class="form-input" placeholder="No limit" />
                    </div>
                    <div>
                        <label class="form-label">Order</label>
                        <select v-model="filters.order" class="form-input">
                            <option value="desc">desc</option>
                            <option value="asc">asc</option>
                        </select>
                    </div>
                    <div class="flex items-end">
                        <button type="button" class="btn-primary inline-flex w-full items-center justify-center gap-1.5" :disabled="historyLoading" @click="applyFilters">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 18a7 7 0 100-14 7 7 0 000 14z"/></svg>
                            Apply
                        </button>
                    </div>
                    <div class="flex items-end">
                        <button type="button" class="btn-outline inline-flex w-full items-center justify-center gap-1.5" @click="exportCsv">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                            Export
                        </button>
                    </div>
                </div>
            </div>

            <!-- HISTORY -->
            <template v-if="activeTab === 'history'">
                <div class="flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    <button type="button" class="btn-outline !py-1 !text-xs" :class="multiPrint === 2 ? '!border-primary-500 !text-primary-600' : ''" @click="multiPrint = 2">2 in 1</button>
                    <button type="button" class="btn-outline !py-1 !text-xs" :class="multiPrint === 4 ? '!border-primary-500 !text-primary-600' : ''" @click="multiPrint = 4">4 in 1</button>
                    <span>Select {{ multiPrint }} receipts for multi-up print</span>
                    <button v-if="selectedIds.length === multiPrint" type="button" class="btn-primary !py-1 !text-xs" @click="printSelected">Print selected</button>
                </div>

                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div v-if="historyLoading" class="px-6 py-16 text-center text-sm text-slate-400">Loading...</div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full min-w-[980px] text-left text-sm">
                            <thead class="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                                <tr>
                                    <th class="px-3 py-3"><input type="checkbox" class="rounded" :checked="allSelected" @change="toggleSelectAll" /></th>
                                    <th class="cursor-pointer px-3 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('receipt_no')">Receipt {{ sortArrow2('receipt_no') }}</th>
                                    <th class="cursor-pointer px-3 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('payment_date')">Payment Date {{ sortArrow2('payment_date') }}</th>
                                    <th class="cursor-pointer px-3 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('student_name')">Student {{ sortArrow2('student_name') }}</th>
                                    <th class="cursor-pointer px-3 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('months')">Months {{ sortArrow2('months') }}</th>
                                    <th class="cursor-pointer px-3 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('fee_types')">Fee types {{ sortArrow2('fee_types') }}</th>
                                    <th class="cursor-pointer px-3 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('advance')">Advance {{ sortArrow2('advance') }}</th>
                                    <th class="cursor-pointer px-3 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('paid')">Paid {{ sortArrow2('paid') }}</th>
                                    <th class="cursor-pointer px-3 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('due')">Due {{ sortArrow2('due') }}</th>
                                    <th class="cursor-pointer px-3 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('status')">Status {{ sortArrow2('status') }}</th>
                                    <th class="px-3 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                <tr v-if="!historyRows.length">
                                    <td colspan="11" class="px-4 py-12 text-center text-slate-400">No receipts match these filters.</td>
                                </tr>
                                <tr v-for="p in sortedHistoryRows" :key="p.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                    <td class="px-3 py-3"><input v-model="selectedIds" type="checkbox" class="rounded" :value="p.id" /></td>
                                    <td class="px-3 py-3 font-mono text-xs text-slate-700">{{ p.receipt_no }}</td>
                                    <td class="px-3 py-3 whitespace-nowrap text-slate-500">{{ formatDate(p.payment_date || p.created_at) }}</td>
                                    <td class="px-3 py-3">
                                        <div class="font-semibold uppercase text-slate-800 dark:text-slate-100">{{ p.student?.name }}</div>
                                        <div class="text-xs text-slate-400">{{ p.student?.admission_no }}</div>
                                    </td>
                                    <td class="px-3 py-3 text-slate-500">{{ historyMonths(p) }}</td>
                                    <td class="max-w-[140px] truncate px-3 py-3 text-xs lowercase text-slate-500" :title="p.fee_types">{{ p.fee_types }}</td>
                                    <td class="px-3 py-3 font-medium text-amber-600">₹{{ money(p.advance) }}</td>
                                    <td class="px-3 py-3 font-semibold text-primary-600">₹{{ money(p.paid_net ?? p.amount) }}</td>
                                    <td class="px-3 py-3 font-medium text-rose-600">{{ p.due_amount != null ? `₹${money(p.due_amount)}` : '₹0' }}</td>
                                    <td class="px-3 py-3">
                                        <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-semibold capitalize ring-1 ring-inset" :class="historyStatusClass(p)">{{ historyStatusLabel(p) }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button type="button" class="btn-outline inline-flex items-center gap-1 !px-2.5 !py-1 !text-xs" title="Print" @click="openDepositReceipt(p.id)">
                                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
                                                Print
                                            </button>
                                            <template v-if="p.status !== 'Rolled Back'">
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center gap-1 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-600 transition hover:bg-sky-100 dark:border-sky-500/30 dark:bg-sky-500/10 dark:text-sky-400"
                                                    title="Edit"
                                                    @click="openEdit(p)"
                                                >
                                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path stroke-linecap="round" stroke-linejoin="round" d="M18.5 2.5a2.12 2.12 0 013 3L12 15l-4 1 1-4z"/></svg>
                                                    Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-xs font-semibold text-rose-600 transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-50 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-400"
                                                    :disabled="rollbackingId === p.id"
                                                    title="Rollback"
                                                    @click="openRollback(p)"
                                                >
                                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M3 12a9 9 0 109-9 9.75 9.75 0 00-6.74 2.74L3 8"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 3v5h5"/></svg>
                                                    {{ rollbackingId === p.id ? '...' : 'Rollback' }}
                                                </button>
                                                <button
                                                    v-if="p.edited_at"
                                                    type="button"
                                                    class="inline-flex items-center rounded-lg border border-slate-200 p-1.5 text-slate-500 transition hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                                                    title="View edit history"
                                                    @click="openAudits(p)"
                                                >
                                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 3"/></svg>
                                                </button>
                                            </template>
                                            <button
                                                v-else
                                                type="button"
                                                class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300"
                                                title="View rollback details"
                                                @click="openAudits(p)"
                                            >
                                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 16v-4M12 8h.01"/></svg>
                                                View rollback details
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>

            <!-- REPORT -->
            <template v-else>
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-primary-100 bg-primary-50/70 px-4 py-3 text-sm dark:border-primary-500/20 dark:bg-primary-500/10">
                    <p class="font-semibold text-slate-800 dark:text-slate-100">
                        Total collected:
                        <span class="text-primary-700 dark:text-primary-300">₹{{ money(reportTotal) }}</span>
                    </p>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Grouped automatically by the selected academic scope.</p>
                </div>

                <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div v-if="historyLoading" class="px-6 py-16 text-center text-sm text-slate-400">Loading...</div>
                    <div v-else class="overflow-x-auto">
                        <table class="w-full min-w-[720px] text-center text-sm">
                            <thead class="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                                <tr>
                                    <th class="cursor-pointer px-4 py-3 text-left text-sm font-bold text-slate-800 dark:text-slate-100" @click="toggleSort3('group')">Group {{ sortArrow3('group') }}</th>
                                    <th class="cursor-pointer px-4 py-3 text-sm font-bold text-slate-800 dark:text-slate-100" @click="toggleSort3('receipts')">Receipts {{ sortArrow3('receipts') }}</th>
                                    <th class="cursor-pointer px-4 py-3 text-sm font-bold text-slate-800 dark:text-slate-100" @click="toggleSort3('payable')">Payable {{ sortArrow3('payable') }}</th>
                                    <th class="cursor-pointer px-4 py-3 text-sm font-bold text-slate-800 dark:text-slate-100" @click="toggleSort3('discount')">Discount {{ sortArrow3('discount') }}</th>
                                    <th class="cursor-pointer px-4 py-3 text-sm font-bold text-slate-800 dark:text-slate-100" @click="toggleSort3('extra')">Extra {{ sortArrow3('extra') }}</th>
                                    <th class="cursor-pointer px-4 py-3 text-sm font-bold text-slate-800 dark:text-slate-100" @click="toggleSort3('paid')">Paid {{ sortArrow3('paid') }}</th>
                                    <th class="cursor-pointer px-4 py-3 text-sm font-bold text-slate-800 dark:text-slate-100" @click="toggleSort3('due')">Due {{ sortArrow3('due') }}</th>
                                    <th class="cursor-pointer px-4 py-3 text-sm font-bold text-slate-800 dark:text-slate-100" @click="toggleSort3('rollback')">Rollback {{ sortArrow3('rollback') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                <tr v-if="!reportGroups.length">
                                    <td colspan="8" class="px-4 py-12 text-slate-400">No report data for these filters.</td>
                                </tr>
                                <tr v-for="(g, i) in sortedReportGroups" :key="i" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                    <td class="px-4 py-3 text-left font-medium text-slate-800 dark:text-slate-100">{{ g.group }}</td>
                                    <td class="px-4 py-3 text-slate-700 dark:text-slate-200">{{ g.receipts }}</td>
                                    <td class="px-4 py-3 text-slate-700 dark:text-slate-200">₹{{ money(g.payable) }}</td>
                                    <td class="px-4 py-3 text-slate-700 dark:text-slate-200">₹{{ money(g.discount) }}</td>
                                    <td class="px-4 py-3 text-slate-700 dark:text-slate-200">₹{{ money(g.extra) }}</td>
                                    <td class="px-4 py-3 font-semibold text-slate-900 dark:text-slate-100">₹{{ money(g.paid) }}</td>
                                    <td class="px-4 py-3 text-slate-700 dark:text-slate-200">₹{{ money(g.due) }}</td>
                                    <td class="px-4 py-3 font-medium text-rose-600">₹{{ money(g.rollback) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </template>

        <!-- Select student modal -->
        <div v-if="studentModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-900/40" @click="studentModalOpen = false" />
            <div class="relative z-10 flex max-h-[85vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">Select student</h2>
                    <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" @click="studentModalOpen = false">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="space-y-3 px-5 py-4">
                    <div class="grid gap-3 sm:grid-cols-4">
                        <div>
                            <label class="form-label">Branch</label>
                            <select v-model="modal.branch_id" class="form-input" @change="modal.school_class_id = null; modal.section_id = null">
                                <option :value="null">All branches</option>
                                <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Class</label>
                            <select v-model="modal.school_class_id" class="form-input" @change="modal.section_id = null">
                                <option :value="null">All classes</option>
                                <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Section</label>
                            <select v-model="modal.section_id" class="form-input">
                                <option :value="null">All sections</option>
                                <option v-for="s in modalSections" :key="s.id" :value="s.id">{{ s.name }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Search</label>
                            <input v-model="modal.search" type="search" class="form-input" placeholder="Name / admission..." />
                        </div>
                    </div>
                    <div class="max-h-72 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700">
                        <div v-if="studentsLoading" class="px-4 py-16 text-center text-sm text-slate-400">Loading students...</div>
                        <div v-else-if="!modalStudents.length" class="px-4 py-16 text-center text-sm text-slate-400">No students found.</div>
                        <button
                            v-for="s in modalStudents"
                            :key="s.id"
                            type="button"
                            class="flex w-full items-center justify-between border-b border-slate-100 px-4 py-2.5 text-left text-sm last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50"
                            :class="modalPick?.id === s.id ? 'bg-primary-50 dark:bg-primary-500/10' : ''"
                            @click="modalPick = s"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block break-words font-medium text-slate-800 dark:text-slate-100">{{ s.name }}</span>
                                <span class="block break-words text-xs text-slate-500">Father: {{ s.father?.name || '—' }}</span>
                            </span>
                            <span class="shrink-0 text-xs text-slate-400">{{ s.admission_no }} · {{ s.section?.name || '—' }}</span>
                        </button>
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-100 bg-slate-50 px-5 py-4 dark:border-slate-800 dark:bg-slate-800/40">
                    <button type="button" class="btn-outline" @click="studentModalOpen = false">Cancel</button>
                    <button type="button" class="btn-primary" :disabled="!modalPick" @click="confirmStudent">Select</button>
                </div>
            </div>
        </div>

        <!-- Rollback modal -->
        <div v-if="rollbackOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-900/40" @click="closeRollback" />
            <div class="relative z-10 w-full max-w-md rounded-2xl border border-slate-200 bg-white p-5 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">Rollback receipt</h2>
                <p class="mt-1 text-sm text-slate-500">
                    This fully cancels <strong>{{ rollbackTarget?.receipt_no }}</strong>
                    (₹{{ money(rollbackMax) }}) for {{ rollbackTarget?.student?.name }} and restores their fee balance.
                    The receipt stays in history marked <strong>Rolled Back</strong> — it isn't deleted.
                </p>
                <div class="mt-4 space-y-3">
                    <div>
                        <label class="form-label">Reason for rollback</label>
                        <input v-model="rollbackForm.reason" type="text" class="form-input" placeholder="e.g. Duplicate entry, wrong student" />
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300">
                        <input v-model="rollbackForm.hasRefund" type="checkbox" class="rounded" />
                        Money was actually refunded to the payer
                    </label>
                    <div v-if="rollbackForm.hasRefund" class="grid gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <div>
                            <label class="form-label">Refund amount (₹)</label>
                            <input v-model.number="rollbackForm.refund_amount" type="number" min="0.01" :max="rollbackMax" step="0.01" class="form-input" />
                        </div>
                        <div>
                            <label class="form-label">Refund reason / method</label>
                            <input v-model="rollbackForm.refund_reason" type="text" class="form-input" placeholder="e.g. ₹2,000 cash returned" />
                        </div>
                    </div>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="btn-outline" @click="closeRollback">Cancel</button>
                    <button type="button" class="inline-flex items-center rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700 disabled:opacity-50" :disabled="rollbackingId" @click="confirmRollback">
                        {{ rollbackingId ? 'Rolling back...' : 'Confirm rollback' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Edit payment modal -->
        <div v-if="editOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-900/40" @click="closeEdit" />
            <div class="relative z-10 flex max-h-[92vh] w-full max-w-3xl flex-col rounded-2xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900">
                <!-- Header + steps -->
                <div class="border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">Edit receipt {{ editTarget?.receipt_no }}</h2>
                            <p class="mt-0.5 text-sm text-slate-500">
                                <span class="font-semibold uppercase text-slate-700 dark:text-slate-200">{{ editTarget?.student?.name }}</span>
                                <span v-if="editTarget?.student?.admission_no"> · Adm. {{ editTarget.student.admission_no }}</span>
                                · paid {{ formatDate(editTarget?.payment_date) }}
                            </p>
                        </div>
                        <ol class="flex items-center gap-2 text-xs font-semibold">
                            <li class="inline-flex items-center gap-1.5" :class="editStep === 'edit' ? 'text-primary-600' : 'text-emerald-600'">
                                <span class="flex h-5 w-5 items-center justify-center rounded-full text-[11px] text-white" :class="editStep === 'edit' ? 'bg-primary-600' : 'bg-emerald-600'">{{ editStep === 'edit' ? '1' : '✓' }}</span>
                                Make changes
                            </li>
                            <li class="h-px w-6 bg-slate-300 dark:bg-slate-600" />
                            <li class="inline-flex items-center gap-1.5" :class="editStep === 'otp' ? 'text-primary-600' : 'text-slate-400'">
                                <span class="flex h-5 w-5 items-center justify-center rounded-full text-[11px]" :class="editStep === 'otp' ? 'bg-primary-600 text-white' : 'bg-slate-200 text-slate-500 dark:bg-slate-700'">2</span>
                                Approve with OTP
                            </li>
                        </ol>
                    </div>
                </div>

                <!-- Step 1: make changes -->
                <div v-if="editStep === 'edit'" class="space-y-5 overflow-y-auto px-5 py-4">
                    <section>
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Fee lines</h3>
                            <p class="text-xs text-slate-400">Net fee = Fee − Discount. Change what was paid or discounted; the old value shows under a changed box.</p>
                        </div>
                        <div class="mt-2 space-y-2">
                            <div
                                v-for="(item, idx) in editForm.items"
                                :key="item.key"
                                class="rounded-xl border p-3"
                                :class="editLineChanged(item) ? 'border-amber-300 bg-amber-50/50 dark:border-amber-500/40 dark:bg-amber-500/5' : 'border-slate-200 dark:border-slate-700'"
                            >
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                        Line {{ idx + 1 }}
                                        <span v-if="!item.original" class="ml-1 rounded-full bg-emerald-100 px-1.5 py-0.5 text-[10px] text-emerald-700">New</span>
                                        <span v-else-if="editLineChanged(item)" class="ml-1 rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] text-amber-700">Changed</span>
                                    </span>
                                    <button type="button" class="inline-flex items-center gap-1 text-xs font-medium text-rose-600 hover:text-rose-700" @click="removeEditItem(idx)">
                                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6L6 18"/></svg>
                                        Remove line
                                    </button>
                                </div>
                                <div class="mt-2 grid gap-2 sm:grid-cols-[1.4fr_1fr_1fr_1fr]">
                                    <div>
                                        <label class="form-label">Fee type</label>
                                        <select v-model.number="item.fee_head_id" class="form-input">
                                            <option v-for="h in feeHeads" :key="h.id" :value="h.id">{{ h.name }}</option>
                                        </select>
                                        <p v-if="item.original && item.fee_head_id !== item.original.fee_head_id" class="mt-0.5 text-[11px] text-amber-700">was {{ feeHeadName(item.original.fee_head_id) }}</p>
                                    </div>
                                    <div>
                                        <label class="form-label">Fee (₹)</label>
                                        <div class="form-input bg-slate-50 tabular-nums text-slate-600 dark:bg-slate-800/60">{{ money(editLineFee(item)) }}</div>
                                        <p class="mt-0.5 text-[11px] text-slate-400">Paid + discount</p>
                                    </div>
                                    <div>
                                        <label class="form-label">Discount (₹)</label>
                                        <input v-model.number="item.discount" type="number" min="0" step="1" class="form-input" />
                                        <p v-if="item.original && Number(item.discount || 0) !== item.original.discount" class="mt-0.5 text-[11px] text-amber-700">was ₹{{ money(item.original.discount) }}</p>
                                    </div>
                                    <div>
                                        <label class="form-label">Paid (₹)</label>
                                        <input v-model.number="item.amount" type="number" min="0.01" step="1" class="form-input" />
                                        <p v-if="item.original && Number(item.amount || 0) !== item.original.amount" class="mt-0.5 text-[11px] text-amber-700">was ₹{{ money(item.original.amount) }}</p>
                                    </div>
                                </div>
                                <div class="mt-2">
                                    <label class="form-label">Months this line pays for</label>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span v-for="m in item.months" :key="m" class="inline-flex items-center gap-1 rounded-full bg-primary-50 px-2.5 py-0.5 text-xs font-medium text-primary-700 dark:bg-primary-500/10 dark:text-primary-300">
                                            {{ editMonthLabel(m) }}
                                            <button type="button" class="text-primary-400 hover:text-rose-600" :title="`Remove ${editMonthLabel(m)}`" @click="removeEditItemMonth(idx, m)">×</button>
                                        </span>
                                        <span v-if="!item.months.length" class="text-xs text-slate-400">No month (one-time fee)</span>
                                        <input v-model="editNewMonth[item.key]" type="month" class="form-input !w-auto !py-1 !text-xs" @change="addEditItemMonth(idx)" />
                                    </div>
                                    <p v-if="item.original && editMonthsText(item.months) !== editMonthsText(item.original.months)" class="mt-1 text-[11px] text-amber-700">was {{ editMonthsText(item.original.months) || 'no month' }}</p>
                                </div>
                            </div>
                            <p v-if="editRemovedLines.length" class="rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700 dark:bg-rose-500/10 dark:text-rose-300">
                                Removed: {{ editRemovedLines.map(editLineText).join(' · ') }}
                            </p>
                            <button type="button" class="btn-outline !py-1.5 !text-xs" @click="addEditItem">+ Add fee line</button>
                        </div>
                    </section>

                    <section>
                        <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Payment details</h3>
                        <div class="mt-2 grid gap-3 sm:grid-cols-3">
                            <div>
                                <label class="form-label">Payment date</label>
                                <input v-model="editForm.payment_date" type="date" class="form-input" />
                                <p v-if="editForm.payment_date !== editOriginal.payment_date" class="mt-0.5 text-[11px] text-amber-700">was {{ formatDate(editOriginal.payment_date) }}</p>
                            </div>
                            <div>
                                <label class="form-label">Payment mode</label>
                                <select v-model="editForm.payment_mode" class="form-input">
                                    <option>Cash</option>
                                    <option>UPI</option>
                                    <option>Card</option>
                                    <option>Bank Transfer</option>
                                    <option>Cheque</option>
                                </select>
                                <p v-if="editForm.payment_mode !== editOriginal.payment_mode" class="mt-0.5 text-[11px] text-amber-700">was {{ editOriginal.payment_mode }}</p>
                            </div>
                            <div>
                                <label class="form-label">Fine (₹)</label>
                                <input v-model.number="editForm.fine_amount" type="number" min="0" step="1" class="form-input" />
                                <p v-if="Number(editForm.fine_amount || 0) !== editOriginal.fine_amount" class="mt-0.5 text-[11px] text-amber-700">was ₹{{ money(editOriginal.fine_amount) }}</p>
                            </div>
                            <div>
                                <label class="form-label">Reference / transaction no.</label>
                                <input v-model="editForm.reference_no" type="text" class="form-input" placeholder="Cheque / UTR / txn no." />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="form-label">Remarks</label>
                                <input v-model="editForm.remarks" type="text" class="form-input" />
                            </div>
                        </div>
                    </section>

                    <section>
                        <label class="form-label">Why are you editing this receipt? <span class="text-rose-500">*</span></label>
                        <input v-model="editForm.reason" type="text" class="form-input" maxlength="200" placeholder="e.g. Wrong amount entered at collection" />
                        <p class="mt-0.5 text-[11px] text-slate-400">Goes into the approval email and the receipt's edit history.</p>
                    </section>
                </div>

                <!-- Step 2: review + OTP -->
                <div v-else class="space-y-4 overflow-y-auto px-5 py-4">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Check the changes</h3>
                        <ul class="mt-2 divide-y divide-slate-100 rounded-xl border border-slate-200 text-sm dark:divide-slate-800 dark:border-slate-700">
                            <li v-for="(c, i) in editChanges" :key="i" class="flex flex-wrap items-start gap-x-3 gap-y-0.5 px-3 py-2">
                                <span class="w-40 shrink-0 font-medium text-slate-700 dark:text-slate-200">{{ c.label }}</span>
                                <span class="text-slate-400 line-through">{{ c.from || '—' }}</span>
                                <span class="text-slate-400">→</span>
                                <span class="font-semibold text-slate-800 dark:text-slate-100">{{ c.to || '—' }}</span>
                            </li>
                        </ul>
                        <p class="mt-2 text-xs text-slate-500">Reason: {{ editForm.reason }}</p>
                    </div>

                    <div class="rounded-xl border border-primary-200 bg-primary-50/60 p-4 dark:border-primary-500/30 dark:bg-primary-500/10">
                        <p class="text-sm text-slate-700 dark:text-slate-200">
                            We emailed a 6-digit code to the school email <strong>{{ editOtp.sentTo }}</strong>.
                            Ask whoever reads that inbox for the code. Nothing changes until it is entered.
                        </p>
                        <div class="mt-3 flex flex-wrap items-end gap-3">
                            <div>
                                <label class="form-label">OTP code</label>
                                <input
                                    ref="editOtpInput"
                                    v-model="editOtp.code"
                                    type="text"
                                    inputmode="numeric"
                                    autocomplete="one-time-code"
                                    maxlength="6"
                                    class="form-input !w-40 text-center font-mono text-lg tracking-[0.4em]"
                                    placeholder="••••••"
                                    @input="editOtp.code = editOtp.code.replace(/\D/g, '').slice(0, 6); editOtp.error = ''"
                                    @keyup.enter="submitEdit"
                                />
                            </div>
                            <button type="button" class="btn-outline !py-2 !text-xs" :disabled="editOtp.sending || editOtp.cooldown > 0" @click="sendEditOtp">
                                {{ editOtp.sending ? 'Sending…' : editOtp.cooldown > 0 ? `Resend in ${editOtp.cooldown}s` : 'Resend code' }}
                            </button>
                        </div>
                        <p v-if="editOtp.error" class="mt-2 text-sm font-medium text-rose-600">{{ editOtp.error }}</p>
                        <p v-else class="mt-2 text-xs text-slate-500">The code works for {{ Math.round(editOtp.expiresIn / 60) }} minutes and only for these exact changes.</p>
                    </div>
                </div>

                <!-- Footer: totals + actions -->
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4 dark:border-slate-800">
                    <div class="flex items-center gap-3 text-sm">
                        <div>
                            <p class="text-[11px] uppercase tracking-wide text-slate-400">Before</p>
                            <p class="font-semibold text-slate-500 tabular-nums">₹{{ money(editOriginal.total) }}</p>
                        </div>
                        <span class="text-slate-300">→</span>
                        <div>
                            <p class="text-[11px] uppercase tracking-wide text-slate-400">After</p>
                            <p class="text-lg font-bold text-primary-600 tabular-nums">₹{{ money(editTotal) }}</p>
                        </div>
                        <span
                            v-if="editTotal !== editOriginal.total"
                            class="rounded-full px-2 py-0.5 text-xs font-semibold"
                            :class="editTotal > editOriginal.total ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
                        >{{ editTotal > editOriginal.total ? '+' : '−' }}₹{{ money(Math.abs(editTotal - editOriginal.total)) }}</span>
                    </div>
                    <div class="flex gap-2">
                        <template v-if="editStep === 'edit'">
                            <button type="button" class="btn-outline" @click="closeEdit">Cancel</button>
                            <button type="button" class="btn-primary disabled:opacity-50" :disabled="editOtp.sending || !editChanges.length" @click="reviewEdit">
                                {{ editOtp.sending ? 'Sending code…' : 'Review & send OTP' }}
                            </button>
                        </template>
                        <template v-else>
                            <button type="button" class="btn-outline" :disabled="editSaving" @click="backToEdit">Back to edit</button>
                            <button type="button" class="btn-primary disabled:opacity-50" :disabled="editSaving || editOtp.code.length !== 6" @click="submitEdit">
                                {{ editSaving ? 'Saving…' : 'Confirm & save' }}
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- Audit trail / rollback details modal -->
        <div v-if="auditOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-900/40" @click="closeAudits" />
            <div class="relative z-10 max-h-[85vh] w-full max-w-lg overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">
                    {{ auditTarget?.status === 'Rolled Back' ? 'Rollback details' : 'Edit history' }} — {{ auditTarget?.receipt_no }}
                </h2>
                <div v-if="auditLoading" class="py-10 text-center text-sm text-slate-400">Loading...</div>
                <div v-else-if="!auditRows.length" class="py-10 text-center text-sm text-slate-400">No changes recorded for this receipt.</div>
                <div v-else class="mt-4 space-y-3">
                    <div v-for="a in auditRows" :key="a.id" class="rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700">
                        <div class="flex items-center justify-between">
                            <span
                                class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1 ring-inset"
                                :class="a.action === 'Rollback' ? 'bg-rose-50 text-rose-700 ring-rose-600/20' : 'bg-indigo-50 text-indigo-700 ring-indigo-600/20'"
                            >{{ a.action }}</span>
                            <span class="text-xs text-slate-400">{{ formatDateTime(a.created_at) }}</span>
                        </div>
                        <p class="mt-1.5 text-slate-700 dark:text-slate-200">{{ a.reason || '—' }}</p>
                        <p class="mt-1 text-xs text-slate-400">By {{ a.performed_by?.name || 'Unknown' }}</p>
                        <div v-if="a.action === 'Edit'" class="mt-2 grid grid-cols-2 gap-2 rounded-lg bg-slate-50 p-2 text-xs dark:bg-slate-800/60">
                            <div>
                                <p class="font-semibold text-slate-500">Before</p>
                                <p>₹{{ money(a.before?.amount) }} · {{ a.before?.payment_mode }} · {{ formatDate(a.before?.payment_date) }}</p>
                            </div>
                            <div>
                                <p class="font-semibold text-slate-500">After</p>
                                <p>₹{{ money(a.after?.amount) }} · {{ a.after?.payment_mode }} · {{ formatDate(a.after?.payment_date) }}</p>
                            </div>
                        </div>
                        <p v-if="a.action === 'Rollback' && a.refund_amount" class="mt-2 rounded-lg bg-amber-50 p-2 text-xs text-amber-700 dark:bg-amber-500/10 dark:text-amber-400">
                            Refunded ₹{{ money(a.refund_amount) }} — {{ a.refund_reason }}
                        </p>
                    </div>
                </div>
                <div class="mt-5 flex justify-end">
                    <button type="button" class="btn-outline" @click="closeAudits">Close</button>
                </div>
            </div>
        </div>

        <!-- Receipt view / print -->
        <div v-if="receipt" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 print:static print:bg-transparent print:p-0">
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-2xl dark:bg-slate-900 print:max-w-none print:shadow-none">
                <div id="receipt-print-area">
                    <div class="mb-4 text-center">
                        <p class="text-lg font-bold text-slate-800 dark:text-slate-100">Fee Receipt</p>
                        <p class="font-mono text-xs text-slate-400">{{ receipt.receipt_no }}</p>
                    </div>
                    <div class="mb-4 space-y-1 text-sm">
                        <p><strong>Student:</strong> {{ receipt.student?.name }} ({{ receipt.student?.admission_no }})</p>
                        <p><strong>Date:</strong> {{ formatDate(receipt.payment_date) }}</p>
                        <p><strong>Mode:</strong> {{ receipt.payment_mode }}</p>
                    </div>
                    <table class="mb-4 w-full text-sm">
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <tr v-for="(item, i) in receipt.items" :key="i">
                                <td class="py-1.5 text-slate-600">{{ item.fee_head_name }}</td>
                                <td class="py-1.5 text-right">₹{{ money(item.amount) }}</td>
                            </tr>
                            <tr v-if="Number(receipt.fine_amount) > 0">
                                <td class="py-1.5 text-slate-600">Fine</td>
                                <td class="py-1.5 text-right">₹{{ money(receipt.fine_amount) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-slate-200 font-semibold">
                                <td class="py-2">Total</td>
                                <td class="py-2 text-right">₹{{ money(receipt.amount) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="flex justify-end gap-2 print:hidden">
                    <button type="button" class="btn-outline" @click="receipt = null">Close</button>
                    <button type="button" class="btn-primary" @click="windowPrint">Print</button>
                </div>
            </div>
        </div>

        <ConfirmDialog
            v-model:open="confirmSubmitOpen"
            title="Confirm fee submission"
            message="Review the summary below, then confirm to submit the fee and open the receipt."
            :summary="confirmSubmitSummary"
            confirm-label="Confirm & submit"
            :busy="collecting"
            busy-label="Submitting…"
            @confirm="submitFeeConfirmed"
        />
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { fetchAcademicsLookups } from '../../api/academics';
import client from '../../api/client';
import { fetchFeeStudentsLite, invalidateFeeLookups } from '../../api/feeManagement';
import { erpStore } from '../../store';
import { downloadPdf } from '../../utils/documentPdf';
import { chargeMonthsFor, monthsLabel } from '../../utils/feeSchedule';
import { pushToast } from '../../utils/toast';
import ConfirmDialog from '../../components/common/ConfirmDialog.vue';

const route = useRoute();
const tabs = [
    { id: 'receipt', label: 'Receipt' },
    { id: 'history', label: 'History' },
    { id: 'report', label: 'Report' },
];
const activeTab = ref(route.path.includes('fee-refund') ? 'history' : 'receipt');

const students = ref([]);
const branches = ref([]);
const classes = ref([]);
const sections = ref([]);
const feeMeta = ref(null);
const transportRoutes = ref([]);
const transportStops = ref([]);

const quickSearch = ref('');
const showQuickResults = ref(false);
const student = ref(null);
const due = ref(null);
const loadingDue = ref(false);
const selectedHeadIds = ref([]);
const amounts = reactive({});
const discounts = reactive({});
const selectedMonths = ref([]);
const paidMonths = ref([]);
const waivedMonths = ref([]);
const feeStartMonth = ref(null);
const paidByHead = ref({});
const paidByHeadDiscount = ref({});
const paidByHeadMonth = ref({});
const paidByHeadMonthDiscount = ref({});
const applyAllMonths = ref(true);
/** Today in the browser's own time zone (toISOString() is UTC — yesterday before 05:30 IST). */
function todayLocal() {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
const paymentDate = ref(todayLocal());
const paymentMode = ref('Cash');
// Back-date entry — only offered when Super Admin allows it for this school (due/meta flag).
const backdateAllowed = computed(() => !!feeMeta.value?.backdate_fee_allowed);
const backdate = reactive({ on: false });
const manualReceiptNo = ref('');
/** Session for a back-dated receipt — the header session picker, so dues/months reload with it. */
const backdateSession = computed({
    get: () => erpStore.currentSession,
    set: (name) => { erpStore.currentSession = name; },
});
const bankAccounts = ref([]);
const bankAccountId = ref(null);
const referenceNo = ref('');
const remarks = ref('');
const feeHeads = ref([]);
const collecting = ref(false);
const confirmSubmitOpen = ref(false);
const confirmSubmitSummary = ref([]);
const receipt = ref(null);
const transport = reactive({
    apply: false,
    route_id: null,
    stop_id: null,
    fee: 0,
    discount: 0,
});
// Paid boxes the user typed into (fee_head_id, or 'transport'). Those hold money actually
// received, so a discount / month change never overwrites them; the others follow
// payable after discount automatically.
const paidEdited = reactive(new Set());
// Discount boxes the user typed into — concession pre-fill leaves those alone.
const discountEdited = reactive(new Set());

/**
 * Concession (Fee Settings › Discounts / FEES DISCOUNT) for one fee head over the months being paid,
 * from the server (same allocation as Fee Due). Annual / one-time heads use their "annual" slot.
 */
function concessionFor(headId, months, annual = false) {
    const byMonth = due.value?.concession_by_head_month?.[String(headId)] || {};
    if (annual) return round2(Number(byMonth.annual) || 0);
    return round2(months.reduce((sum, m) => sum + (Number(byMonth[m]) || 0), 0));
}
function headConcession(item) {
    const freq = feeFrequency(item);
    const months = chargeMonthsFor(item, feeOnly(unpaidSelectedMonths()));
    return Math.min(concessionFor(item.fee_head_id, months, freq === 'annual' || freq === 'one_time'), feeBase(item));
}
const transportConcession = computed(() => (transportHeadId.value
    ? Math.min(concessionFor(transportHeadId.value, transportBillableMonths(unpaidSelectedMonths())), transportDue.value)
    : 0));
/** Pre-fill Discount boxes with the concession for the selected months (unless typed by the user). */
function applyConcessions() {
    for (const item of due.value?.breakdown || []) {
        if (discountEdited.has(item.fee_head_id)) continue;
        discounts[item.fee_head_id] = selectedHeadIds.value.includes(item.fee_head_id) ? headConcession(item) : 0;
    }
    if (!discountEdited.has('transport')) transport.discount = transport.apply ? transportConcession.value : 0;
}
const transportHeadId = ref(null);
const transportFeeStartMonth = ref(null);
// People > Students Fee Months / Transport Fee Months as Y-m keys for the picker (null = not loaded, old start rule).
const feeMonthKeys = ref(null);
const transportMonthKeys = ref(null);

function isFeeMonthKey(key) {
    if (Array.isArray(feeMonthKeys.value)) return feeMonthKeys.value.includes(key);
    return !feeStartMonth.value || key >= feeStartMonth.value;
}

function isTransportMonthKey(key) {
    if (Array.isArray(transportMonthKeys.value)) return transportMonthKeys.value.includes(key);
    return !transportFeeStartMonth.value || key >= transportFeeStartMonth.value;
}

/** Months among $months where school fees (structure heads) are charged. */
function feeOnly(months) {
    return months.filter((k) => isFeeMonthKey(k));
}
const studentTransport = ref(null);

const studentReceipts = ref([]);
const studentReceiptsLoading = ref(false);
const studentReceiptSelected = ref([]);
const sortKey = ref(null);
const sortDir = ref('asc');

const studentModalOpen = ref(false);
const modalPick = ref(null);
const modal = reactive({ branch_id: null, school_class_id: null, section_id: null, search: '' });

const filters = reactive({
    search: '',
    period: 'month',
    date: new Date().toISOString().slice(0, 10),
    branch_id: null,
    school_class_id: null,
    section_id: null,
    order_by: 'submitted',
    order: 'desc',
    min_amount: 0,
    max_amount: '',
});
const historyLoading = ref(false);
const historyRows = ref([]);
const reportGroups = ref([]);
const reportTotal = ref(0);
const sortKey2 = ref(null);
const sortDir2 = ref('asc');
const sortKey3 = ref(null);
const sortDir3 = ref('asc');
const selectedIds = ref([]);
const multiPrint = ref(2);
const rollbackOpen = ref(false);
const rollbackTarget = ref(null);
const rollbackingId = ref(null);
const rollbackForm = reactive({ reason: '', hasRefund: false, refund_amount: 0, refund_reason: '' });
const rollbackMax = computed(() => {
    const p = rollbackTarget.value;
    if (!p) return 0;
    return Math.max(0, Number(p.paid_net ?? p.amount) || 0);
});

const filterSections = computed(() =>
    filters.school_class_id
        ? sections.value.filter((s) => s.school_class_id === filters.school_class_id)
        : sections.value,
);
const modalSections = computed(() =>
    modal.school_class_id
        ? sections.value.filter((s) => s.school_class_id === modal.school_class_id)
        : sections.value,
);

const quickFilteredStudents = computed(() => {
    if (!quickSearch.value) return [];
    const q = quickSearch.value.trim().toLowerCase();
    return students.value
        .filter((s) => s.status !== 'Inactive' && `${s.name} ${s.admission_no}`.toLowerCase().includes(q))
        .slice(0, 10);
});

const modalStudents = computed(() => {
    let rows = students.value.filter((s) => s.status !== 'Inactive');
    if (modal.school_class_id) rows = rows.filter((s) => s.school_class_id === modal.school_class_id);
    if (modal.branch_id) rows = rows.filter((s) => s.branch_id === modal.branch_id);
    if (modal.section_id) rows = rows.filter((s) => s.section_id === modal.section_id);
    if (modal.search.trim()) {
        const q = modal.search.trim().toLowerCase();
        rows = rows.filter((s) => `${s.name} ${s.admission_no}`.toLowerCase().includes(q));
    }
    return rows.slice(0, 100);
});

/** "2026-04" → { key: "2026-03", label: "Mar 2026" } — the month before a session's first month. */
function monthBefore(key) {
    const [y, m] = String(key).split('-').map(Number);
    const d = new Date(y, m - 2, 1);
    const k = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
    return { key: k, label: d.toLocaleString('en-US', { month: 'short' }) + ` ${d.getFullYear()}`, date: `${k}-01` };
}

const monthBlocks = computed(() => {
    const blocks = [];
    const curr = feeMeta.value?.current_session?.months || [];
    // Current session always starts from March: the month before its first month (school
    // counts March in the new year). That March is moved out of the previous session's block.
    const leadMarch = curr.length && curr[0].key.endsWith('-04') ? monthBefore(curr[0].key) : null;
    const prev = (feeMeta.value?.previous_session?.months || []).filter((m) => m.key !== leadMarch?.key);
    if (prev.length) {
        blocks.push({ key: 'prev', label: 'Previous session', months: prev });
    }
    if (curr.length) {
        blocks.push({ key: 'curr', label: 'Current session', months: leadMarch ? [leadMarch, ...curr] : curr });
    }
    if (feeMeta.value?.next_session?.months?.length) {
        blocks.push({ key: 'next', label: 'Next session', months: feeMeta.value.next_session.months });
    }
    return blocks;
});

const studentPlaceLabel = computed(() => {
    const s = student.value;
    if (!s) return '—';
    const branch = s.branch?.name || branches.value.find((b) => b.id === s.branch_id)?.name || '—';
    const klass = s.school_class?.name || s.schoolClass?.name || classes.value.find((c) => c.id === s.school_class_id)?.name || '—';
    const section = s.section?.name || sections.value.find((sec) => sec.id === s.section_id)?.name || '—';
    return `${branch} / ${klass} / ${section}`;
});

const transportStatusLabel = computed(() => {
    if (studentTransport.value?.status === 'Active') {
        const routeName = studentTransport.value.route?.name || 'Transport';
        return routeName;
    }
    return 'No transport';
});

const transportFare = computed(() => {
    const stop = transportStops.value.find((s) => s.id === transport.stop_id);
    if (stop?.fare != null) return Number(stop.fare) || 0;
    return Number(studentTransport.value?.routeStop?.fare) || 0;
});

/** Full transport charge for selected unpaid months (fare Ã— months). */
const transportChargeFull = computed(() => {
    const months = unpaidSelectedMonths();
    if (!months.length || transportFare.value <= 0) return 0;
    return transportFare.value * months.length;
});

/** Remaining transport due after prior payments on those months. */
const transportDue = computed(() => {
    const months = transportBillableMonths(unpaidSelectedMonths());
    const fare = transportFare.value;
    const headId = transportHeadId.value;
    if (!months.length || fare <= 0) return 0;
    let prior = 0;
    if (headId) {
        for (const m of months) {
            prior += alreadyPaidForHeadMonth({ fee_head_id: headId }, m);
        }
    }
    return Math.max(0, Math.round((fare * months.length - prior) * 100) / 100);
});

function transportBillableMonths(months) {
    return months.filter((m) => isTransportMonthKey(m));
}

function syncTransportPaid() {
    if (!transport.apply || paidEdited.has('transport')) return;
    transport.fee = transportLine.value.net;
}

/** A money box's value: blank / invalid / negative all count as ₹0. */
function amt(v) {
    return Math.max(0, Number(v) || 0);
}
function round2(n) {
    return Math.round(n * 100) / 100;
}
/** Clear a negative typed into a money box (min="0" doesn't stop typing "-"). */
function clampInput(obj, key) {
    if (obj[key] !== '' && obj[key] != null && Number(obj[key]) < 0) obj[key] = 0;
}

/**
 * One fee line: Net payable = Fee − Discount; Remaining due = Net payable − Paid.
 * Paid above the payable is allowed and collected in full on the line (no advance; due is ₹0).
 * A discount lowers what is owed; it is never counted as money received.
 */
function lineCalc(fee, discount, paid, overall = 0) {
    const net = round2(Math.max(0, fee - discount));
    return {
        fee,
        discount,
        overall,
        net,
        paid,
        remaining: round2(Math.max(0, net - paid)),
        overDiscount: discount > fee + 0.0001,
        overPaid: discount <= fee + 0.0001 && paid > net + 0.0001,
    };
}

// Overall discount (summary box) — on top of the fee-wise discounts.
const overallDiscount = ref(0);
// Fine / late fee collected with this receipt (saved as fine_amount; not part of any fee line).
const fineAmount = ref(0);

/** Selected lines in screen order (fee heads, then transport) with their fee-wise discount only. */
function selectedBaseLines() {
    const rows = chargeableBreakdown.value
        .filter((item) => selectedHeadIds.value.includes(item.fee_head_id))
        .map((item) => ({ key: item.fee_head_id, fee: feeBase(item), disc: amt(discounts[item.fee_head_id]) }));
    if (transport.apply) rows.push({ key: 'transport', fee: transportDue.value, disc: amt(transport.discount) });
    return rows;
}

/**
 * Overall discount split onto the selected lines in proportion to what each still owes after its
 * own discount, so every fee line — and so fee-wise balances, reports and the PDF — carries its
 * share. key → ₹.
 *
 * Largest-remainder rounding: each line gets its share rounded down to a whole rupee, then the
 * rupees left over go one by one to the lines with the biggest fractions (ties: screen order).
 * The shares are whole rupees and add up to exactly the overall discount. If the discount or a
 * line's amount itself has paise, the same method runs in paise so the totals stay exact.
 */
const overallAlloc = computed(() => {
    const rows = selectedBaseLines().map((r) => ({ key: r.key, room: round2(Math.max(0, r.fee - r.disc)) }));
    const roomTotal = rows.reduce((s, r) => s + r.room, 0);
    const take = round2(Math.min(amt(overallDiscount.value), roomTotal));
    const out = {};
    if (take <= 0 || roomTotal <= 0) return out;

    const isWhole = (v) => Math.abs(v - Math.round(v)) < 0.001;
    const unit = isWhole(take) && rows.every((r) => isWhole(r.room)) ? 1 : 0.01;
    const toUnits = (v) => Math.round(v / unit);
    const takeUnits = toUnits(take);
    const roomUnits = toUnits(roomTotal);

    const shares = rows.map((r, i) => {
        const exact = (takeUnits * toUnits(r.room)) / roomUnits;
        return { r, i, units: Math.floor(exact), frac: exact - Math.floor(exact), cap: toUnits(r.room) };
    });
    let left = takeUnits - shares.reduce((s, x) => s + x.units, 0);
    const byFraction = [...shares].sort((a, b) => b.frac - a.frac || a.i - b.i);
    while (left > 0) {
        const before = left;
        for (const x of byFraction) {
            if (left <= 0) break;
            if (x.units < x.cap) { x.units++; left--; }
        }
        if (left === before) break; // every line is full (can't happen: take ≤ room)
    }
    shares.forEach((x) => { out[x.r.key] = round2(x.units * unit); });
    return out;
});

function headLine(item) {
    const overall = overallAlloc.value[item.fee_head_id] || 0;
    return lineCalc(feeBase(item), amt(discounts[item.fee_head_id]) + overall, amt(amounts[item.fee_head_id]), overall);
}
const transportLine = computed(() => {
    const overall = overallAlloc.value.transport || 0;
    return lineCalc(transportDue.value, amt(transport.discount) + overall, amt(transport.fee), overall);
});

function lineNote(l) {
    if (l.overDiscount) return { text: `Discount is more than the fee ₹${money(l.fee)}`, cls: 'text-rose-600' };
    const share = l.overall > 0 ? ` (incl. ₹${money(l.overall)} of overall discount)` : '';
    return {
        text: `Payable ₹${money(l.net)}${share} · Remaining due ₹${money(l.remaining)}`,
        cls: l.remaining > 0.0001 ? 'text-amber-600' : 'text-slate-400',
    };
}

// Amount typed in the summary's Received now box (null = the Paid boxes are the source). Kept so a
// later discount change re-spreads the same money instead of leaving a line over-paid.
const receivedOverall = ref(null);

/** Re-fill every Paid box the user hasn't typed into (a discount on one line moves the overall split). */
function resyncAllPaid() {
    applyConcessions();
    chargeableBreakdown.value.forEach((item) => syncFeePaid(item));
    syncTransportPaid();
    if (receivedOverall.value != null) spreadReceived(receivedOverall.value);
}

function onDiscountInput(item) {
    discountEdited.add(item.fee_head_id);
    clampInput(discounts, item.fee_head_id);
    resyncAllPaid();
}
function onPaidInput(item) {
    clampInput(amounts, item.fee_head_id);
    paidEdited.add(item.fee_head_id);
    receivedOverall.value = null;
}
function onFineInput() {
    clampInput(fineAmount, 'value');
}
function onTransportDiscountInput() {
    discountEdited.add('transport');
    clampInput(transport, 'discount');
    resyncAllPaid();
}
function onOverallDiscountInput() {
    clampInput(overallDiscount, 'value');
    resyncAllPaid();
}

/**
 * Received now (summary box): the money actually collected, filled into the selected fees in
 * screen order up to each one's payable; anything beyond the total is collected on the last line
 * (no advance). The Paid boxes count as typed, so a later discount keeps them.
 */
function onReceivedNowInput(e) {
    if (Number(e.target.value) < 0) e.target.value = 0;
    receivedOverall.value = amt(e.target.value);
    spreadReceived(receivedOverall.value);
}
function spreadReceived(total) {
    let left = amt(total);
    const lines = chargeableBreakdown.value
        .filter((item) => selectedHeadIds.value.includes(item.fee_head_id))
        .map((item) => ({ key: item.fee_head_id, net: headLine(item).net }));
    if (transport.apply) lines.push({ key: 'transport', net: transportLine.value.net });
    lines.forEach((l, i) => {
        const take = round2(i === lines.length - 1 ? left : Math.min(left, l.net));
        left = round2(left - take);
        if (l.key === 'transport') transport.fee = take;
        else amounts[l.key] = take;
        paidEdited.add(l.key);
    });
}
function onTransportPaidInput() {
    clampInput(transport, 'fee');
    paidEdited.add('transport');
    receivedOverall.value = null;
}

function isMonthWaived(key) {
    return waivedMonths.value.includes(key);
}

function isMonthPaid(key) {
    return paidMonths.value.includes(key) && !isMonthWaived(key);
}

/** Neither school fees nor transport are charged in this month (not in Fee Months). */
function isMonthBeforeFeeStart(key) {
    return !isFeeMonthKey(key) && !(transportFare.value > 0 && isTransportMonthKey(key));
}

function isMonthLocked(key) {
    return isMonthPaid(key) || isMonthWaived(key) || isMonthBeforeFeeStart(key);
}

function monthLabelClass(key) {
    if (isMonthWaived(key)) return 'cursor-not-allowed text-sky-700 dark:text-sky-300';
    if (isMonthPaid(key)) return 'cursor-not-allowed text-emerald-600';
    if (isMonthBeforeFeeStart(key)) return 'cursor-not-allowed text-slate-400 line-through';
    return 'text-slate-700 dark:text-slate-200';
}

function toggleMonth(key, checked) {
    if (isMonthLocked(key)) return;
    if (checked) {
        if (!selectedMonths.value.includes(key)) selectedMonths.value = [...selectedMonths.value, key];
    } else {
        selectedMonths.value = selectedMonths.value.filter((m) => m !== key);
    }
}

function unpaidSelectedMonths() {
    return selectedMonths.value.filter((m) => !isMonthLocked(m));
}

function feeFrequency(item) {
    return String(item?.frequency || 'monthly').toLowerCase().replace(' ', '_');
}

function headKey(item) {
    return String(item?.fee_head_id ?? '');
}

function alreadyPaidForHead(item) {
    const key = headKey(item);
    return (Number(paidByHead.value[key]) || 0) + (Number(paidByHeadDiscount.value[key]) || 0);
}

function alreadyPaidForHeadMonth(item, monthKey) {
    const key = headKey(item);
    const byMonth = paidByHeadMonth.value[key] || {};
    const discByMonth = paidByHeadMonthDiscount.value[key] || {};
    return (Number(byMonth[monthKey]) || 0) + (Number(discByMonth[monthKey]) || 0);
}

function unitsForFee(item) {
    const months = unpaidSelectedMonths();
    if (!months.length) return 0;
    const freq = feeFrequency(item);
    if (freq === 'monthly' || freq === 'quarterly') {
        return chargeMonthsFor(item, feeOnly(months)).filter((m) => Math.max(0, (Number(item.amount) || 0) - alreadyPaidForHeadMonth(item, m)) > 0.0001).length;
    }
    // annual / one_time — once per session until fully paid
    return Math.max(0, (Number(item.amount) || 0) - alreadyPaidForHead(item)) > 0.0001 ? 1 : 0;
}

/** Full units for selected months (ignores prior payments) — used for receipt Amount/charge. */
function unitsForFeeFull(item) {
    const months = unpaidSelectedMonths();
    if (!months.length) return 0;
    const freq = feeFrequency(item);
    if (freq === 'monthly' || freq === 'quarterly') return chargeMonthsFor(item, feeOnly(months)).length;
    return 1;
}

function feeChargeFull(item) {
    return (Number(item.amount) || 0) * unitsForFeeFull(item);
}

function feeBase(item) {
    const amount = Number(item.amount) || 0;
    const freq = feeFrequency(item);
    const months = unpaidSelectedMonths();

    if (freq === 'annual' || freq === 'one_time') {
        return Math.max(0, amount - alreadyPaidForHead(item));
    }

    if (!applyAllMonths.value) {
        return Math.max(0, amount - alreadyPaidForHead(item));
    }

    if (freq === 'monthly' || freq === 'quarterly') {
        return chargeMonthsFor(item, feeOnly(months)).reduce((sum, m) => sum + Math.max(0, amount - alreadyPaidForHeadMonth(item, m)), 0);
    }

    return Math.max(0, amount - alreadyPaidForHead(item));
}

function feeStatusLabel(item) {
    const base = feeBase(item);
    // What is really owed: the fee left after earlier payments, minus the student's concession
    // (Fee Settings › Discounts) — a fee the concession fully covers is not "due".
    const concession = headConcession(item);
    const owed = round2(Math.max(0, base - concession));
    const paidNow = amt(amounts[item.fee_head_id]);
    const discNow = amt(discounts[item.fee_head_id]);
    const dueAmt = Math.max(0, base - discNow - paidNow);
    const freq = feeFrequency(item);
    const prior = (freq === 'annual' || freq === 'one_time')
        ? alreadyPaidForHead(item)
        : unpaidSelectedMonths().reduce((sum, m) => sum + alreadyPaidForHeadMonth(item, m), 0);
    const conc = concession > 0 ? ` after concession ₹${money(concession)}` : '';

    if (base <= 0.0001) return 'Settled';
    if (owed <= 0.0001) return `No due — covered by concession ₹${money(concession)}`;
    if (dueAmt <= 0.0001) {
        if (prior > 0) return `Collecting remaining ₹${money(owed)}${conc}`;
        return `Due ₹${money(owed)}${conc}`;
    }
    if (prior > 0) return `Due ₹${money(dueAmt)} (already paid ₹${money(prior)})`;
    return `Due ₹${money(dueAmt)}`;
}
/** Colour of the status line: blue when the concession covers the fee, amber while something is owed. */
function feeStatusClass(item) {
    return feeBase(item) > 0.0001 && feeBase(item) - headConcession(item) <= 0.0001
        ? 'text-sky-600 dark:text-sky-400'
        : 'text-amber-600';
}

const chargeableBreakdown = computed(() =>
    (due.value?.breakdown || []).filter((item) => feeBase(item) > 0.0001),
);

// Receipt totals = the sum of each line's own Fee / Discount / Payable / Paid / Remaining, so a
// discount on one fee never lowers another fee's due, and is never counted as money received.
const summary = computed(() => {
    const lines = chargeableBreakdown.value
        .filter((item) => selectedHeadIds.value.includes(item.fee_head_id))
        .map(headLine);
    if (transport.apply) lines.push(transportLine.value);
    const sum = (key) => round2(lines.reduce((s, l) => s + l[key], 0));
    const base = sum('fee');
    // Each line's discount counts up to its own fee only.
    const discount = round2(lines.reduce((s, l) => s + Math.min(l.discount, l.fee), 0));
    const applied = sum('paid');
    // What the overall discount can cover: payable after the fee-wise discounts.
    const overallRoom = round2(selectedBaseLines().reduce((s, r) => s + Math.max(0, r.fee - r.disc), 0));
    const fine = round2(amt(fineAmount.value));
    return {
        base,
        discount,
        payable: sum('net'),
        applied,
        received: applied,
        fine,
        // Money taken at the counter for this receipt: fee received + fine.
        collectNow: round2(applied + fine),
        dueAfter: sum('remaining'),
        // Only a discount above the fee blocks the receipt; paying more than payable is allowed.
        overpaid: lines.some((l) => l.overDiscount),
        overallRoom,
        overallTooBig: amt(overallDiscount.value) > overallRoom + 0.0001,
    };
});

const canSubmit = computed(() => {
    if (!student.value) return false;
    if (!unpaidSelectedMonths().length) return false;
    if (paymentMode.value === 'Bank Transfer' && !bankAccountId.value && hasCashReceived()) return false;
    // A discount above a fee, or an overall discount above the payable, blocks it (paying more is allowed).
    if (summary.value.overpaid || summary.value.overallTooBig) return false;
    // A fee line counts when something is paid OR discounted on it — a 100% discount with ₹0
    // paid is a waiver and is saved as a discount-only line (it settles the fee, not as income).
    const hasFee = selectedHeadIds.value.some((id) => amt(amounts[id]) > 0 || amt(discounts[id]) > 0 || (overallAlloc.value[id] || 0) > 0);
    const hasTransport = transport.apply && (amt(transport.fee) > 0 || transportLine.value.discount > 0);
    return hasFee || hasTransport;
});

/** Is any money actually received on this receipt (fee paid or transport)? */
function hasCashReceived() {
    const fee = selectedHeadIds.value.some((id) => amt(amounts[id]) > 0);
    return fee || (transport.apply && amt(transport.fee) > 0);
}

const studentReceiptsAllSelected = computed(
    () => studentReceipts.value.length > 0 && studentReceiptSelected.value.length === studentReceipts.value.length,
);

const allSelected = computed(() => historyRows.value.length > 0 && selectedIds.value.length === historyRows.value.length);

function money(n) {
    return Number(n || 0).toLocaleString('en-IN');
}

function feeBaseForMonths(item, months) {
    const amount = Number(item.amount) || 0;
    const freq = feeFrequency(item);
    if (!months.length) {
        if (freq === 'annual' || freq === 'one_time') {
            return Math.max(0, amount - alreadyPaidForHead(item));
        }
        return 0;
    }
    if (freq === 'annual' || freq === 'one_time') {
        return Math.max(0, amount - alreadyPaidForHead(item));
    }
    if (freq === 'monthly' || freq === 'quarterly') {
        return chargeMonthsFor(item, feeOnly(months)).reduce((sum, m) => sum + Math.max(0, amount - alreadyPaidForHeadMonth(item, m)), 0);
    }
    return Math.max(0, amount - alreadyPaidForHead(item));
}

/** Remaining due for months already under collection (matches receipt balance dues), not the whole session. */
const studentRemainingDue = computed(() => {
    if (!due.value) return null;
    const currMonths = feeMeta.value?.current_session?.months || [];
    const nowKey = new Date().toISOString().slice(0, 7);
    const unpaid = currMonths
        .map((m) => m.key)
        .filter((k) => !paidMonths.value.includes(k) && k <= nowKey && !isMonthBeforeFeeStart(k));

    // Only months that already appear on a receipt — otherwise the first unpaid month.
    // Avoid summing every future unpaid month (that inflated DUE to ₹20,500+).
    const touched = new Set();
    for (const byMonth of Object.values(paidByHeadMonth.value || {})) {
        for (const key of Object.keys(byMonth || {})) {
            touched.add(key);
        }
    }
    let focusMonths = unpaid.filter((k) => touched.has(k));
    if (!focusMonths.length) {
        // Previously collected months are fully settled — no open receipt balance.
        return 0;
    }
    const lastTouched = focusMonths[focusMonths.length - 1];
    focusMonths = unpaid.filter((k) => k <= lastTouched);

    let total = 0;
    for (const item of due.value.breakdown || []) {
        const freq = feeFrequency(item);
        if (freq === 'annual' || freq === 'one_time') {
            // Session fees: only count while the first session month is still unpaid / in focus.
            const firstKey = currMonths[0]?.key;
            if (firstKey && (focusMonths.includes(firstKey) || unpaid.includes(firstKey))) {
                total += Math.max(0, (Number(item.amount) || 0) - alreadyPaidForHead(item));
            }
        } else {
            total += feeBaseForMonths(item, focusMonths);
        }
    }

    const fare = transportFare.value;
    const headId = transportHeadId.value;
    const hasTransport = studentTransport.value?.status === 'Active' || (transport.apply && fare > 0);
    const transportMonths = transportBillableMonths(focusMonths);
    if (hasTransport && fare > 0 && transportMonths.length) {
        let prior = 0;
        if (headId) {
            for (const m of transportMonths) {
                prior += alreadyPaidForHeadMonth({ fee_head_id: headId }, m);
            }
        }
        total += Math.max(0, fare * transportMonths.length - prior);
    }

    return Math.round(total * 100) / 100;
});

/** Current remaining due for the selected student (shared across their receipt rows). */
function formatStudentDue() {
    const amount = studentRemainingDue.value;
    if (amount == null || Number.isNaN(amount)) return '—';
    return `₹${money(amount)}`;
}

function formatDate(value) {
    if (!value) return '—';
    return new Date(value).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

function formatDateTime(value) {
    if (!value) return '—';
    return new Date(value).toLocaleString('en-IN', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function frequencyLabel(f) {
    return { monthly: 'Monthly', quarterly: 'Quarterly', annual: 'Annual', one_time: 'One time' }[f] || String(f || '').replace('_', ' ');
}

function statusClass(status) {
    if (status === 'Paid' || status === 'active' || !status) return 'bg-sky-50 text-sky-700 ring-sky-600/20';
    if (status === 'Refunded') return 'bg-rose-50 text-rose-700 ring-rose-600/20';
    return 'bg-amber-50 text-amber-700 ring-amber-600/20';
}

function historyStatusLabel(p) {
    const status = String(p.status || '').toLowerCase();
    if (status === 'rolled back') return 'rolled back';
    if (status === 'refunded') return 'refunded';
    if (status.includes('partial')) return 'partial';
    if (p.edited_at) return 'edited';
    return 'active';
}

function historyStatusClass(p) {
    const label = historyStatusLabel(p);
    if (label === 'rolled back') return 'bg-slate-100 text-slate-600 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300';
    if (label === 'refunded') return 'bg-rose-50 text-rose-700 ring-rose-600/20';
    if (label === 'partial') return 'bg-amber-50 text-amber-700 ring-amber-600/20';
    if (label === 'edited') return 'bg-indigo-50 text-indigo-700 ring-indigo-600/20';
    return 'bg-sky-50 text-sky-700 ring-sky-600/20';
}

function monthShortLabel(key) {
    const [y, m] = String(key).split('-').map(Number);
    if (!y || !m) return key;
    return new Date(y, m - 1, 1).toLocaleDateString('en-IN', { month: 'short' });
}

function historyMonths(p) {
    const keys = [];
    for (const item of p.items || []) {
        if (Array.isArray(item.months)) keys.push(...item.months);
        else if (item.month) keys.push(item.month);
    }
    const unique = [...new Set(keys.map((k) => String(k).slice(0, 7)).filter((k) => /^\d{4}-\d{2}$/.test(k)))];
    if (unique.length) return unique.sort().map(monthShortLabel).join(', ');
    return p.months || '—';
}

function genericSort(rows, key, dir) {
    if (!key) return rows;
    return [...rows].sort((a, b) => {
        let av = a[key];
        let bv = b[key];
        av = av ?? '';
        bv = bv ?? '';
        if (typeof av === 'string') av = av.toLowerCase();
        if (typeof bv === 'string') bv = bv.toLowerCase();
        if (av < bv) return dir === 'asc' ? -1 : 1;
        if (av > bv) return dir === 'asc' ? 1 : -1;
        return 0;
    });
}

function toggleSort(key) {
    if (sortKey.value === key) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortKey.value = key;
        sortDir.value = 'asc';
    }
}
function sortArrow(key) {
    if (sortKey.value !== key) return '';
    return sortDir.value === 'asc' ? '↑' : '↓';
}
const sortedStudentReceipts = computed(() => {
    if (!sortKey.value) return studentReceipts.value;
    const decorated = studentReceipts.value.map((p) => ({
        receipt_no: p.receipt_no,
        payment_date: p.payment_date || p.created_at || '',
        months: p.months || '',
        advance: Number(p.advance) || 0,
        paid: Number(p.paid_net ?? p.amount) || 0,
        __row: p,
    }));
    return genericSort(decorated, sortKey.value, sortDir.value).map((d) => d.__row);
});

function toggleSort2(key) {
    if (sortKey2.value === key) {
        sortDir2.value = sortDir2.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortKey2.value = key;
        sortDir2.value = 'asc';
    }
}
function sortArrow2(key) {
    if (sortKey2.value !== key) return '';
    return sortDir2.value === 'asc' ? '↑' : '↓';
}
const sortedHistoryRows = computed(() => {
    if (!sortKey2.value) return historyRows.value;
    const decorated = historyRows.value.map((p) => ({
        receipt_no: p.receipt_no,
        payment_date: p.payment_date || p.created_at || '',
        student_name: p.student?.name || '',
        months: historyMonths(p),
        fee_types: p.fee_types || '',
        advance: Number(p.advance) || 0,
        paid: Number(p.paid_net ?? p.amount) || 0,
        due: Number(p.due_amount) || 0,
        status: historyStatusLabel(p),
        __row: p,
    }));
    return genericSort(decorated, sortKey2.value, sortDir2.value).map((d) => d.__row);
});

function toggleSort3(key) {
    if (sortKey3.value === key) {
        sortDir3.value = sortDir3.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortKey3.value = key;
        sortDir3.value = 'asc';
    }
}
function sortArrow3(key) {
    if (sortKey3.value !== key) return '';
    return sortDir3.value === 'asc' ? '↑' : '↓';
}
const sortedReportGroups = computed(() => genericSort(reportGroups.value, sortKey3.value, sortDir3.value));

function openRollback(p) {
    rollbackTarget.value = p;
    rollbackForm.reason = '';
    rollbackForm.hasRefund = false;
    rollbackForm.refund_amount = Number(p.paid_net ?? p.amount) || 0;
    rollbackForm.refund_reason = '';
    rollbackOpen.value = true;
}

function closeRollback() {
    rollbackOpen.value = false;
    rollbackTarget.value = null;
    rollbackingId.value = null;
}

async function confirmRollback() {
    if (!rollbackTarget.value) return;
    if (!rollbackForm.reason.trim()) {
        pushToast('Enter a reason for the rollback.', 'error');
        return;
    }
    if (rollbackForm.hasRefund) {
        if (!(Number(rollbackForm.refund_amount) > 0)) {
            pushToast('Enter the refund amount.', 'error');
            return;
        }
        if (!rollbackForm.refund_reason.trim()) {
            pushToast('Enter how/why the refund was given.', 'error');
            return;
        }
    }
    rollbackingId.value = rollbackTarget.value.id;
    try {
        await client.post(`/fee-management/payments/${rollbackTarget.value.id}/rollback`, {
            reason: rollbackForm.reason.trim(),
            refund_amount: rollbackForm.hasRefund ? Number(rollbackForm.refund_amount) : null,
            refund_reason: rollbackForm.hasRefund ? rollbackForm.refund_reason.trim() : null,
        });
        pushToast('Receipt rolled back — student balance restored.', 'success');
        closeRollback();
        await loadHistory();
    } catch (e) {
        pushToast(e?.response?.data?.message || e?.response?.data?.errors?.reason?.[0] || e?.response?.data?.errors?.refund_amount?.[0] || 'Rollback failed.', 'error');
    } finally {
        rollbackingId.value = null;
    }
}

// --- Edit payment ---
const editOpen = ref(false);
const editTarget = ref(null);
const editSaving = ref(false);
const editForm = reactive({
    items: [],
    payment_mode: 'Cash',
    payment_date: '',
    reference_no: '',
    remarks: '',
    fine_amount: 0,
    reason: '',
});
const editNewMonth = reactive({});
// 'edit' = making changes, 'otp' = reviewing them and entering the code emailed to the school.
const editStep = ref('edit');
const editOtpInput = ref(null);
const editOtp = reactive({ sentTo: '', code: '', error: '', sending: false, cooldown: 0, expiresIn: 600 });
let editCooldownTimer = null;
// The receipt as it was when the dialog opened — every "was …" hint compares with this.
const editOriginal = reactive({ items: [], payment_mode: '', payment_date: '', reference_no: '', remarks: '', fine_amount: 0, total: 0 });
let editKeySeq = 0;

const editTotal = computed(() => {
    const itemsTotal = editForm.items.reduce((sum, i) => sum + (Number(i.amount) || 0), 0);
    return round2(itemsTotal + (Number(editForm.fine_amount) || 0));
});

function editLine(i) {
    return {
        fee_head_id: i.fee_head_id,
        amount: Number(i.amount) || 0,
        discount: Number(i.discount) || 0,
        months: Array.isArray(i.months) ? i.months.map((m) => String(m).slice(0, 7)) : i.month ? [String(i.month).slice(0, 7)] : [],
    };
}

function openEdit(p) {
    editTarget.value = p;
    const originals = (p.items || []).map(editLine);
    editOriginal.items = originals;
    editForm.items = originals.map((o) => ({ ...o, months: [...o.months], key: ++editKeySeq, original: o }));
    editForm.payment_mode = editOriginal.payment_mode = p.payment_mode || 'Cash';
    editForm.payment_date = editOriginal.payment_date = String(p.payment_date || '').slice(0, 10);
    editForm.reference_no = editOriginal.reference_no = p.reference_no || '';
    editForm.remarks = editOriginal.remarks = p.remarks || '';
    editForm.fine_amount = editOriginal.fine_amount = Number(p.fine_amount) || 0;
    editOriginal.total = round2(Number(p.amount) || 0);
    editForm.reason = '';
    Object.keys(editNewMonth).forEach((k) => delete editNewMonth[k]);
    editStep.value = 'edit';
    resetEditOtp();
    editOpen.value = true;
}

function closeEdit() {
    editOpen.value = false;
    editTarget.value = null;
    editSaving.value = false;
    resetEditOtp();
}

function resetEditOtp() {
    clearInterval(editCooldownTimer);
    Object.assign(editOtp, { sentTo: '', code: '', error: '', sending: false, cooldown: 0, expiresIn: 600 });
}

function feeHeadName(id) {
    return feeHeads.value.find((h) => h.id === id)?.name || 'Fee';
}
function editMonthLabel(key) {
    const [y, m] = String(key).split('-').map(Number);
    return y && m ? new Date(y, m - 1, 1).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' }) : String(key);
}
function editMonthsText(months) {
    return [...(months || [])].sort().map(editMonthLabel).join(', ');
}
function editLineFee(item) {
    return round2((Number(item.amount) || 0) + (Number(item.discount) || 0));
}
function editLineText(i) {
    const months = editMonthsText(i.months);
    return `${feeHeadName(i.fee_head_id)}${months ? ` (${months})` : ''}: paid ₹${money(i.amount)}${Number(i.discount) ? `, discount ₹${money(i.discount)}` : ''}`;
}
function editLineChanged(item) {
    const o = item.original;
    if (!o) return true;
    return item.fee_head_id !== o.fee_head_id
        || (Number(item.amount) || 0) !== o.amount
        || (Number(item.discount) || 0) !== o.discount
        || editMonthsText(item.months) !== editMonthsText(o.months);
}
const editRemovedLines = computed(() => editOriginal.items.filter((o) => !editForm.items.some((i) => i.original === o)));

// Before → after list for the review step (also tells whether anything changed at all).
const editChanges = computed(() => {
    const out = [];
    editForm.items.forEach((item, idx) => {
        if (!item.original) out.push({ label: `New line ${idx + 1}`, from: '', to: editLineText(item) });
        else if (editLineChanged(item)) out.push({ label: `Line ${idx + 1}`, from: editLineText(item.original), to: editLineText(item) });
    });
    editRemovedLines.value.forEach((o) => out.push({ label: 'Removed line', from: editLineText(o), to: '' }));
    const fields = [
        ['Payment date', formatDate(editOriginal.payment_date), formatDate(editForm.payment_date), editOriginal.payment_date !== editForm.payment_date],
        ['Payment mode', editOriginal.payment_mode, editForm.payment_mode],
        ['Fine', `₹${money(editOriginal.fine_amount)}`, `₹${money(editForm.fine_amount)}`, editOriginal.fine_amount !== (Number(editForm.fine_amount) || 0)],
        ['Reference no.', editOriginal.reference_no, editForm.reference_no.trim()],
        ['Remarks', editOriginal.remarks, editForm.remarks.trim()],
    ];
    for (const [label, from, to, changed = from !== to] of fields) {
        if (changed) out.push({ label, from, to });
    }
    if (out.length && editTotal.value !== editOriginal.total) {
        out.push({ label: 'Receipt total', from: `₹${money(editOriginal.total)}`, to: `₹${money(editTotal.value)}` });
    }
    return out;
});

function addEditItemMonth(idx) {
    const item = editForm.items[idx];
    const m = editNewMonth[item.key];
    if (!m) return;
    if (!item.months.includes(m)) item.months = [...item.months, m].sort();
    editNewMonth[item.key] = '';
}

function removeEditItemMonth(idx, month) {
    editForm.items[idx].months = editForm.items[idx].months.filter((m) => m !== month);
}

function addEditItem() {
    editForm.items.push({ fee_head_id: feeHeads.value[0]?.id ?? null, amount: 0, discount: 0, months: [], key: ++editKeySeq, original: null });
}

function removeEditItem(idx) {
    if (editForm.items.length <= 1) {
        pushToast('A receipt needs at least one fee line.', 'error');
        return;
    }
    editForm.items.splice(idx, 1);
}

function editPayload() {
    return {
        items: editForm.items.map((i) => ({
            fee_head_id: i.fee_head_id,
            amount: Number(i.amount),
            discount: Number(i.discount) || 0,
            months: i.months,
        })),
        fine_amount: Number(editForm.fine_amount) || 0,
        payment_mode: editForm.payment_mode,
        payment_date: editForm.payment_date,
        reference_no: editForm.reference_no.trim() || null,
        remarks: editForm.remarks.trim() || null,
        reason: editForm.reason.trim(),
    };
}

function editErrorMessage(e, fallback) {
    const errors = e?.response?.data?.errors || {};
    return Object.values(errors)[0]?.[0] || e?.response?.data?.message || fallback;
}

async function reviewEdit() {
    if (!editTarget.value) return;
    if (!editForm.items.length) {
        pushToast('Add at least one fee line.', 'error');
        return;
    }
    if (editForm.items.some((i) => !i.fee_head_id)) {
        pushToast('Pick a fee type for every line.', 'error');
        return;
    }
    if (editForm.items.some((i) => !(Number(i.amount) > 0))) {
        pushToast('Every line needs a paid amount greater than zero.', 'error');
        return;
    }
    if (!editChanges.value.length) {
        pushToast('Nothing has changed yet.', 'error');
        return;
    }
    if (!editForm.reason.trim()) {
        pushToast('Enter why you are editing this receipt.', 'error');
        return;
    }
    if (await sendEditOtp()) editStep.value = 'otp';
}

async function sendEditOtp() {
    editOtp.sending = true;
    editOtp.error = '';
    try {
        const { data } = await client.post(`/fee-management/payments/${editTarget.value.id}/edit-otp`, editPayload());
        editOtp.sentTo = data.sent_to;
        editOtp.expiresIn = data.expires_in || 600;
        editOtp.code = '';
        editOtp.cooldown = 30;
        clearInterval(editCooldownTimer);
        editCooldownTimer = setInterval(() => {
            editOtp.cooldown -= 1;
            if (editOtp.cooldown <= 0) clearInterval(editCooldownTimer);
        }, 1000);
        pushToast(`Code sent to ${data.sent_to}.`, 'success');
        nextTick(() => editOtpInput.value?.focus());
        return true;
    } catch (e) {
        const message = e?.response?.status === 429 ? 'Too many codes requested — wait a minute and try again.' : editErrorMessage(e, 'Could not send the code.');
        if (editStep.value === 'otp') editOtp.error = message;
        else pushToast(message, 'error');
        return false;
    } finally {
        editOtp.sending = false;
    }
}

onBeforeUnmount(() => clearInterval(editCooldownTimer));

function backToEdit() {
    // Any change made now needs a fresh code (the server checks the code matches the edit).
    editStep.value = 'edit';
    resetEditOtp();
}

async function submitEdit() {
    if (!editTarget.value || editOtp.code.length !== 6 || editSaving.value) return;
    editSaving.value = true;
    editOtp.error = '';
    try {
        await client.patch(`/fee-management/payments/${editTarget.value.id}`, { ...editPayload(), otp: editOtp.code });
        pushToast(`Receipt ${editTarget.value.receipt_no} updated.`, 'success');
        closeEdit();
        await loadHistory();
    } catch (e) {
        editOtp.error = editErrorMessage(e, 'Edit failed.');
    } finally {
        editSaving.value = false;
    }
}

// --- Audit trail / rollback details ---
const auditOpen = ref(false);
const auditTarget = ref(null);
const auditLoading = ref(false);
const auditRows = ref([]);

async function openAudits(p) {
    auditTarget.value = p;
    auditOpen.value = true;
    auditLoading.value = true;
    auditRows.value = [];
    try {
        const { data } = await client.get(`/fee-management/payments/${p.id}/audits`);
        auditRows.value = data || [];
    } catch {
        pushToast('Could not load the audit trail.', 'error');
    } finally {
        auditLoading.value = false;
    }
}

function closeAudits() {
    auditOpen.value = false;
    auditTarget.value = null;
    auditRows.value = [];
}

function windowPrint() {
    window.print();
}

/** Paid box follows payable after discount — unless the user typed the amount actually received. */
function syncFeePaid(item) {
    if (!selectedHeadIds.value.includes(item.fee_head_id)) {
        amounts[item.fee_head_id] = 0;
        paidEdited.delete(item.fee_head_id);
        return;
    }
    if (paidEdited.has(item.fee_head_id)) return;
    amounts[item.fee_head_id] = headLine(item).net;
}

function sameIdSet(a, b) {
    if (a.length !== b.length) return false;
    const set = new Set(a);
    return b.every((id) => set.has(id));
}

function refreshSelectedAmounts() {
    const chargeableIds = chargeableBreakdown.value.map((i) => i.fee_head_id);
    const chargeableSet = new Set(chargeableIds);
    let nextIds = selectedHeadIds.value.filter((id) => chargeableSet.has(id));
    if (!nextIds.length && chargeableIds.length) {
        nextIds = [...chargeableIds];
    }
    // Avoid reassigning selectedHeadIds unless the set actually changed — otherwise the
    // selectedHeadIds watcher re-enters forever and the Select button appears to do nothing.
    if (!sameIdSet(selectedHeadIds.value, nextIds)) {
        selectedHeadIds.value = nextIds;
    }
    applyConcessions();
    for (const item of due.value?.breakdown || []) {
        if (!chargeableSet.has(item.fee_head_id) || !selectedHeadIds.value.includes(item.fee_head_id)) {
            amounts[item.fee_head_id] = 0;
            paidEdited.delete(item.fee_head_id);
            continue;
        }
        syncFeePaid(item);
    }
    syncTransportPaid();
}

async function loadLookups() {
    const [lookups, meta, accounts, feeLookups] = await Promise.all([
        fetchAcademicsLookups(),
        client.get('/fee-management/due/meta').then((r) => r.data).catch(() => null),
        client.get('/finance-payroll/bank-accounts').then((r) => r.data).catch(() => []),
        client.get('/fee-management/lookups').then((r) => r.data).catch(() => null),
    ]);
    branches.value = lookups.branches || [];
    classes.value = lookups.classes || [];
    sections.value = lookups.sections || [];
    feeMeta.value = meta;
    bankAccounts.value = accounts || [];
    feeHeads.value = feeLookups?.heads || [];
}

watch(paymentMode, (mode) => {
    if (mode !== 'Bank Transfer') bankAccountId.value = null;
});

const studentsLoading = ref(false);
/** @type {Promise<void> | null} */
let studentsLoadPromise = null;
async function ensureStudentsLoaded() {
    if (students.value.length) return;
    if (!studentsLoadPromise) {
        studentsLoading.value = true;
        studentsLoadPromise = fetchFeeStudentsLite()
            .then((st) => {
                students.value = Array.isArray(st) ? st : [];
            })
            .finally(() => {
                studentsLoading.value = false;
                studentsLoadPromise = null;
            });
    }
    await studentsLoadPromise;
}

const transportRoutesLoading = ref(false);
async function ensureTransportRoutes() {
    if (transportRoutes.value.length || transportRoutesLoading.value) return;
    transportRoutesLoading.value = true;
    try {
        const { data } = await client.get('/transport/routes');
        transportRoutes.value = Array.isArray(data) ? data : [];
    } catch {
        transportRoutes.value = [];
    } finally {
        transportRoutesLoading.value = false;
    }
}

function studentClassLabel(s) {
    const branch = s.branch?.name || branches.value.find((b) => b.id === s.branch_id)?.name || '—';
    const klass = s.school_class?.name || s.schoolClass?.name || classes.value.find((c) => c.id === s.school_class_id)?.name || '—';
    const section = s.section?.name || sections.value.find((sec) => sec.id === s.section_id)?.name || '—';
    return `${branch} / ${klass} / ${section}`;
}

function hideQuickResultsSoon() {
    setTimeout(() => { showQuickResults.value = false; }, 150);
}

function quickSelectStudent(s) {
    showQuickResults.value = false;
    quickSearch.value = '';
    selectStudent(s).catch((e) => {
        pushToast(e?.response?.data?.message || 'Could not load student fee details.', 'error');
    });
}

async function openStudentModal(prefill = '') {
    modal.search = prefill || '';
    modalPick.value = null;
    studentModalOpen.value = true;
    await ensureStudentsLoaded();
}

function confirmStudent() {
    if (!modalPick.value) return;
    const pick = modalPick.value;
    studentModalOpen.value = false;
    selectStudent(pick).catch((e) => {
        pushToast(e?.response?.data?.message || 'Could not load student fee details.', 'error');
    });
}

async function selectStudent(s) {
    student.value = s;
    due.value = null;
    selectedHeadIds.value = [];
    Object.keys(amounts).forEach((k) => delete amounts[k]);
    Object.keys(discounts).forEach((k) => delete discounts[k]);
    paidEdited.clear();
    overallDiscount.value = 0;
    fineAmount.value = 0;
    receivedOverall.value = null;
    selectedMonths.value = [];
    paidMonths.value = [];
    waivedMonths.value = [];
    feeStartMonth.value = null;
    feeMonthKeys.value = null;
    transportMonthKeys.value = null;
    paidByHead.value = {};
    paidByHeadDiscount.value = {};
    paidByHeadMonth.value = {};
    paidByHeadMonthDiscount.value = {};
    remarks.value = '';
    referenceNo.value = '';
    // Back-date entry keeps the chosen date and the typed receipt no. when a student is picked
    // (both are usually filled first); the receipt no. is cleared only after it has been used.
    if (!backdate.on) paymentDate.value = todayLocal();
    transport.apply = false;
    transport.route_id = null;
    transport.stop_id = null;
    transport.fee = 0;
    transport.discount = 0;
    transportHeadId.value = null;
    transportFeeStartMonth.value = null;
    transportStops.value = [];
    studentTransport.value = null;
    studentReceiptSelected.value = [];
    loadingDue.value = true;
    try {
        const [dueRes, transportRes] = await Promise.all([
            client.get(`/fee-management/students/${s.id}/due`),
            client.get('/transport/student-transport', { params: { student_id: s.id } }).catch(() => ({ data: [] })),
        ]);
        due.value = dueRes.data;
        paidMonths.value = Array.isArray(dueRes.data.paid_months) ? dueRes.data.paid_months : [];
        waivedMonths.value = Array.isArray(dueRes.data.waived_months) ? dueRes.data.waived_months : [];
        feeStartMonth.value = dueRes.data.fee_start_month || null;
        feeMonthKeys.value = Array.isArray(dueRes.data.fee_month_keys) ? dueRes.data.fee_month_keys : null;
        transportMonthKeys.value = Array.isArray(dueRes.data.transport_month_keys) ? dueRes.data.transport_month_keys : null;
        paidByHead.value = dueRes.data.paid_by_head && typeof dueRes.data.paid_by_head === 'object' ? dueRes.data.paid_by_head : {};
        paidByHeadDiscount.value = dueRes.data.paid_by_head_discount && typeof dueRes.data.paid_by_head_discount === 'object'
            ? dueRes.data.paid_by_head_discount
            : {};
        paidByHeadMonth.value = dueRes.data.paid_by_head_month && typeof dueRes.data.paid_by_head_month === 'object'
            ? dueRes.data.paid_by_head_month
            : {};
        paidByHeadMonthDiscount.value = dueRes.data.paid_by_head_month_discount && typeof dueRes.data.paid_by_head_month_discount === 'object'
            ? dueRes.data.paid_by_head_month_discount
            : {};
        transportHeadId.value = dueRes.data.transport_head_id || null;
        transportFeeStartMonth.value = dueRes.data.transport_fee_start_month || null;
        const assignment = (Array.isArray(transportRes.data) ? transportRes.data : []).find((row) => row.status === 'Active') || transportRes.data?.[0] || null;
        studentTransport.value = assignment;
        if (assignment) {
            if (!transportFeeStartMonth.value) {
                transportFeeStartMonth.value = (assignment.fee_start_month || assignment.start_date || '').toString().slice(0, 7) || null;
            }
            transport.apply = true;
            transport.route_id = assignment.route_id || assignment.route?.id || null;
            transport.stop_id = assignment.route_stop_id || assignment.routeStop?.id || null;
            // Routes + stops load in background so fee entry is usable immediately.
            ensureTransportRoutes().then(() => {
                if (transport.route_id) return loadTransportStops(transport.route_id);
            }).then(() => {
                syncTransportPaid();
            }).catch(() => {
                syncTransportPaid();
            });
        } else {
            syncTransportPaid();
        }
        (due.value.breakdown || []).forEach((item) => {
            discounts[item.fee_head_id] = 0;
            amounts[item.fee_head_id] = 0;
        });
        discountEdited.clear();
        // Default: first unpaid month in current session (else first unpaid anywhere).
        const currMonths = feeMeta.value?.current_session?.months || [];
        const allMonths = monthBlocks.value.flatMap((b) => b.months.map((m) => m.key));
        const nowKey = new Date().toISOString().slice(0, 7);
        const isBillable = (k) => !isMonthBeforeFeeStart(k);
        const unpaidCurr = currMonths.map((m) => m.key).filter((k) => isBillable(k) && !paidMonths.value.includes(k));
        const unpaidAll = allMonths.filter((k) => isBillable(k) && !paidMonths.value.includes(k));
        if (backdate.on) {
            // Old receipt: the user ticks exactly the months it paid for.
            selectedMonths.value = [];
        } else if (unpaidCurr.includes(nowKey)) {
            // Include all unpaid months up to the current month (so partial payments
            // like Aug due ₹500 automatically carry into Sep totals).
            selectedMonths.value = unpaidCurr.filter((k) => k <= nowKey);
        } else if (unpaidCurr.length) {
            selectedMonths.value = [unpaidCurr[0]];
        } else if (unpaidAll.length) {
            selectedMonths.value = [unpaidAll[0]];
        } else {
            selectedMonths.value = [];
        }
        selectedHeadIds.value = chargeableBreakdown.value.map((i) => i.fee_head_id);
        refreshSelectedAmounts();
        // Receipt history is secondary — don't block the collect form.
        loadStudentReceipts();
    } finally {
        loadingDue.value = false;
    }
}

async function loadStudentReceipts() {
    if (!student.value) {
        studentReceipts.value = [];
        return;
    }
    studentReceiptsLoading.value = true;
    try {
        const { data } = await client.get('/fee-management/payments', {
            params: { student_id: student.value.id, limit: 50, order_by: 'submitted', order: 'desc' },
        });
        studentReceipts.value = Array.isArray(data) ? data : [];
    } finally {
        studentReceiptsLoading.value = false;
    }
}

function clearStudent() {
    student.value = null;
    due.value = null;
    selectedHeadIds.value = [];
    paidMonths.value = [];
    waivedMonths.value = [];
    paidByHead.value = {};
    paidByHeadDiscount.value = {};
    paidByHeadMonth.value = {};
    paidByHeadMonthDiscount.value = {};
    selectedMonths.value = [];
    studentReceipts.value = [];
    studentReceiptSelected.value = [];
}

async function onTransportRouteChange() {
    transport.stop_id = null;
    transport.fee = 0;
    paidEdited.delete('transport');
    await loadTransportStops(transport.route_id);
    syncTransportPaid();
}

async function loadTransportStops(routeId) {
    if (!routeId) {
        transportStops.value = [];
        return;
    }
    const { data } = await client.get('/transport/stops', { params: { route_id: routeId } });
    transportStops.value = Array.isArray(data) ? data : [];
}

function onTransportStopChange() {
    syncTransportPaid();
}

/** Split a head's paid/discount across unpaid months (earliest first). */
function allocateHeadAcrossMonths(item, months, paidAmt, discountAmt) {
    const amount = Number(item.amount) || 0;
    const freq = feeFrequency(item);
    const sorted = [...months].sort();
    const lines = [];

    if (freq === 'annual' || freq === 'one_time') {
        const dueAmt = Math.max(0, amount - alreadyPaidForHead(item));
        if (paidAmt <= 0 && discountAmt <= 0) return [];
        return [{
            fee_head_id: item.fee_head_id,
            amount: paidAmt,
            discount: discountAmt || 0,
            charge: Math.max(dueAmt, paidAmt),
            months: feeOnly(sorted).length ? [feeOnly(sorted)[0]] : sorted.slice(0, 1),
        }];
    }

    let paidLeft = paidAmt;
    let discLeft = discountAmt;
    const targets = chargeMonthsFor(item, feeOnly(sorted));

    for (const m of targets) {
        const unitDue = Math.max(0, amount - alreadyPaidForHeadMonth(item, m));
        if (unitDue <= 0.0001) continue;

        const discTake = Math.min(discLeft, unitDue);
        discLeft -= discTake;
        const need = Math.max(0, unitDue - discTake);
        const paidTake = Math.min(paidLeft, need);
        paidLeft -= paidTake;

        if (paidTake <= 0.0001 && discTake <= 0.0001) continue;

        lines.push({
            fee_head_id: item.fee_head_id,
            amount: paidTake > 0 ? paidTake : 0,
            discount: discTake || 0,
            charge: unitDue,
            months: [m],
        });
    }

    if (paidLeft > 0.0001 && lines.length) {
        lines[lines.length - 1].amount = Math.round((lines[lines.length - 1].amount + paidLeft) * 100) / 100;
        lines[lines.length - 1].charge = Math.max(lines[lines.length - 1].charge, lines[lines.length - 1].amount);
    }

    return lines.filter((l) => l.amount > 0 || l.discount > 0);
}

/**
 * Selected months this receipt leaves fully unpaid — no payment or discount reaches them, so they
 * get no line on the receipt. Same earliest-month-first split as the save (fee heads above;
 * transport mirrors FeeMonthAllocator on the server). They stay due on every fee screen.
 */
const unpaidPreview = computed(() => {
    const months = unpaidSelectedMonths();
    if (!months.length) return [];
    const out = [];
    for (const item of chargeableBreakdown.value) {
        if (!selectedHeadIds.value.includes(item.fee_head_id)) continue;
        const l = headLine(item);
        const name = item.fee_head_name || 'Fee';
        const freq = feeFrequency(item);
        if (freq === 'annual' || freq === 'one_time') {
            if (l.paid <= 0 && l.discount <= 0 && l.fee > 0) {
                out.push({ fee_head_id: item.fee_head_id, name, month: feeOnly([...months].sort())[0] || null, amount: l.fee });
            }
            continue;
        }
        const covered = new Set(allocateHeadAcrossMonths(item, months, l.paid, l.discount).flatMap((x) => x.months));
        const amount = Number(item.amount) || 0;
        for (const m of chargeMonthsFor(item, feeOnly([...months].sort()))) {
            const unitDue = round2(Math.max(0, amount - alreadyPaidForHeadMonth(item, m)));
            if (unitDue > 0.0001 && !covered.has(m)) out.push({ fee_head_id: item.fee_head_id, name, month: m, amount: unitDue });
        }
    }
    if (transport.apply && transportDue.value > 0) {
        const t = transportLine.value;
        let discLeft = t.discount;
        let paidLeft = t.paid;
        for (const m of transportBillableMonths(months).sort()) {
            const need = round2(Math.max(0, transportFare.value - alreadyPaidForHeadMonth({ fee_head_id: transportHeadId.value }, m)));
            if (need <= 0.0001) continue;
            const discTake = Math.min(discLeft, need);
            discLeft -= discTake;
            const paidTake = Math.min(paidLeft, need - discTake);
            paidLeft -= paidTake;
            if (discTake <= 0.0001 && paidTake <= 0.0001) out.push({ fee_head_id: transportHeadId.value, name: 'Transport', month: m, amount: need });
        }
    }
    return out;
});

function monthName(key) {
    if (!key) return '';
    const [y, m] = key.split('-').map(Number);
    return new Date(y, m - 1, 1).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
}
function unpaidWarning(u) {
    return `${monthName(u.month)} ${u.name}: ₹${money(u.amount)} remains outstanding and will not appear as a paid line item on this receipt.`.trim();
}

/** The form's totals, saved with the receipt (the server re-checks them against the lines). */
function receiptSnapshot() {
    const lines = chargeableBreakdown.value
        .filter((item) => selectedHeadIds.value.includes(item.fee_head_id))
        .map((item) => ({ item, l: headLine(item), name: item.fee_head_name || 'Fee', id: item.fee_head_id }));
    if (transport.apply) lines.push({ l: transportLine.value, name: 'Transport', id: transportHeadId.value });
    return {
        base_fee: summary.value.base,
        individual_discount: round2(lines.reduce((s, x) => s + (x.l.discount - x.l.overall), 0)),
        overall_discount: round2(lines.reduce((s, x) => s + x.l.overall, 0)),
        lines: lines.map((x) => ({
            fee_head_id: x.id,
            name: x.name,
            fee: x.l.fee,
            individual_discount: round2(x.l.discount - x.l.overall),
            overall_discount: x.l.overall,
            paid: x.l.paid,
        })),
        unpaid: unpaidPreview.value,
    };
}

async function collect() {
    if (!canSubmit.value) {
        if (paymentMode.value === 'Bank Transfer' && !bankAccountId.value && hasCashReceived()) {
            pushToast('Select which bank account received this transfer.', 'error');
        } else if (summary.value.overpaid || summary.value.overallTooBig) {
            pushToast('A discount is more than the fee it is on — lower it before submitting.', 'error');
        } else {
            pushToast(unpaidSelectedMonths().length ? 'Enter a paid amount or a discount.' : 'Select unpaid months to collect.', 'error');
        }
        return;
    }
    // Discount can't exceed the fee (it would leave a negative due). Paid above the payable is
    // allowed and collected in full (no advance).
    const checks = selectedHeadIds.value
        .map((id) => (due.value?.breakdown || []).find((row) => row.fee_head_id === id))
        .filter(Boolean)
        .map((item) => ({ name: item.fee_head_name || 'Fee', line: headLine(item) }));
    if (transport.apply) checks.push({ name: 'Transport', line: transportLine.value });
    if (summary.value.overallTooBig) {
        pushToast(`Overall discount is more than the payable after fee-wise discounts ₹${money(summary.value.overallRoom)}.`, 'error');
        return;
    }
    const bad = checks.find((c) => c.line.overDiscount);
    if (bad) {
        pushToast(`Discount on ${bad.name} is more than its due ₹${money(bad.line.fee)}.`, 'error');
        return;
    }

    const months = unpaidSelectedMonths();
    const monthLabels = months.map((key) => {
        for (const block of monthBlocks.value) {
            const hit = (block.months || []).find((m) => m.key === key);
            if (hit?.label) return hit.label;
        }
        return key;
    });

    const headLines = selectedHeadIds.value
        .map((id) => {
            const item = (due.value?.breakdown || []).find((row) => row.fee_head_id === id);
            const paidAmt = amt(amounts[id]);
            const discAmt = item ? headLine(item).discount : 0;
            if (!item || (paidAmt <= 0 && discAmt <= 0)) return null;
            if (paidAmt <= 0) return `${item.fee_head_name || 'Fee'}: waived (discount ₹${money(discAmt)})`;
            const disc = discAmt > 0 ? ` (disc ₹${money(discAmt)})` : '';
            return `${item.fee_head_name || 'Fee'}: ₹${money(paidAmt)}${disc}`;
        })
        .filter(Boolean);

    const transportPaid = transport.apply ? amt(transport.fee) : 0;
    const transportDisc = transport.apply ? transportLine.value.discount : 0;
    const s = summary.value;

    confirmSubmitSummary.value = [
        ...(backdate.on
            ? [
                { label: 'Back-date entry', value: `Session ${erpStore.currentSession || '—'}`, emphasis: true },
                { label: 'Receipt no.', value: manualReceiptNo.value.trim() || 'Auto-generated' },
            ]
            : []),
        { label: 'Student', value: student.value?.name || '—' },
        { label: 'Admission No', value: student.value?.admission_no || '—' },
        { label: 'Class', value: studentPlaceLabel.value },
        { label: 'Months', value: monthLabels.join(', ') || '—' },
        { label: 'Fee heads', value: headLines.length ? headLines.join(' · ') : '—' },
        ...(transportPaid > 0 || transportDisc > 0
            ? [{ label: 'Transport', value: `₹${money(transportPaid)}${transportDisc > 0 ? ` (disc ₹${money(transportDisc)})` : ''}` }]
            : []),
        { label: 'Base fee', value: `₹${money(s.base)}` },
        ...(s.discount > 0 ? [{ label: 'Discount', value: `-₹${money(s.discount)}` }] : []),
        ...(amt(overallDiscount.value) > 0 ? [{ label: 'of which overall discount', value: `₹${money(amt(overallDiscount.value))}` }] : []),
        { label: 'Payment mode', value: paymentMode.value },
        { label: 'Payment date', value: paymentDate.value || '—' },
        ...(referenceNo.value ? [{ label: 'Reference', value: referenceNo.value }] : []),
        { label: 'Total payable', value: `₹${money(s.payable)}` },
        ...(s.fine > 0
            ? [
                { label: 'Fee received', value: `₹${money(s.received)}` },
                { label: 'Fine / late fee', value: `₹${money(s.fine)}` },
                { label: 'Submitting now', value: `₹${money(s.collectNow)} (fee + fine)`, emphasis: true },
            ]
            : [{ label: 'Submitting now', value: `₹${money(s.received)}`, emphasis: true }]),
        { label: 'Due after payment', value: `₹${money(s.dueAfter)}` },
        ...unpaidPreview.value.map((u) => ({ label: 'Stays unpaid', value: unpaidWarning(u) })),
    ];
    confirmSubmitOpen.value = true;
}

async function submitFeeConfirmed() {
    if (collecting.value) return;
    confirmSubmitOpen.value = false;
    collecting.value = true;
    try {
        const months = unpaidSelectedMonths();
        const items = [];
        for (const id of selectedHeadIds.value) {
            const item = (due.value?.breakdown || []).find((row) => row.fee_head_id === id);
            const paidAmt = amt(amounts[id]);
            // Fee-wise discount + this fee's share of the overall discount.
            const discAmt = item ? headLine(item).discount : 0;
            // Discount-only lines (₹0 paid) are kept — they are the waiver record for that fee.
            if ((paidAmt <= 0 && discAmt <= 0) || !item) continue;
            items.push(...allocateHeadAcrossMonths(item, months, paidAmt, discAmt));
        }

        const transportFee = transport.apply ? amt(transport.fee) : 0;
        const transportDiscount = transport.apply ? transportLine.value.discount : 0;
        const transportCharge = transport.apply ? Math.max(transportDue.value, transportFee + transportDiscount) : 0;
        if (!items.length && transportFee <= 0 && transportDiscount <= 0) {
            pushToast('Enter amounts for selected fee types.', 'error');
            return;
        }

        const { data } = await client.post('/fee-management/payments', {
            student_id: student.value.id,
            items,
            months,
            discount_amount: summary.value.discount,
            fine_amount: summary.value.fine,
            payment_mode: paymentMode.value,
            bank_account_id: paymentMode.value === 'Bank Transfer' ? bankAccountId.value : null,
            payment_date: paymentDate.value,
            backdate: backdate.on,
            receipt_no: backdate.on ? (manualReceiptNo.value.trim() || null) : null,
            reference_no: referenceNo.value || null,
            remarks: remarks.value || null,
            transport_fee: transportFee,
            transport_discount: transportDiscount,
            transport_charge: transportCharge,
            transport_route_id: transport.apply ? transport.route_id : null,
            transport_stop_id: transport.apply ? transport.stop_id : null,
            snapshot: receiptSnapshot(),
        });

        pushToast(`Receipt ${data.receipt_no || ''} generated.`.replace('  ', ' '), 'success');
        manualReceiptNo.value = '';
        openDepositReceipt(data.id);
        await selectStudent(student.value);
    } catch (e) {
        const errors = e?.response?.data?.errors;
        const msg = errors?.months?.[0] || errors?.receipt_no?.[0] || errors?.payment_date?.[0] || e?.response?.data?.message || 'Could not submit fee.';
        pushToast(msg, 'error');
    } finally {
        collecting.value = false;
    }
}

function toggleStudentReceiptsAll(e) {
    studentReceiptSelected.value = e.target.checked ? studentReceipts.value.map((p) => p.id) : [];
}

function openDepositReceipt(paymentId, extraQuery = '') {
    if (!paymentId) return;
    // Print and Download both open in a new tab and save the PDF.
    downloadPdf(`/fee-management/payments/${paymentId}/pdf`, `fee-receipt-${paymentId}.pdf`).catch(() => {
        pushToast(extraQuery === 'download' ? 'Could not download receipt PDF.' : 'Could not open receipt PDF.', 'error');
    });
}

function printStudentSelected() {
    const rows = studentReceipts.value.filter((p) => studentReceiptSelected.value.includes(p.id));
    if (rows.length !== multiPrint.value) {
        pushToast(`Select exactly ${multiPrint.value} receipts.`, 'error');
        return;
    }
    rows.forEach((p) => openDepositReceipt(p.id));
    pushToast(`Opened ${rows.length} receipt(s) in new tabs.`, 'info');
}

function downloadDepositReceipt(paymentId) {
    openDepositReceipt(paymentId, 'download');
}

function downloadReceipt(p) {
    downloadDepositReceipt(p.id);
}

function filterParams() {
    const params = {
        period: filters.period,
        date: filters.date,
        order_by: filters.order_by,
        order: filters.order,
        min_amount: filters.min_amount || 0,
        with_due: 1,
        limit: 400,
    };
    if (filters.search.trim()) params.search = filters.search.trim();
    if (filters.branch_id) params.branch_id = filters.branch_id;
    if (filters.school_class_id) params.school_class_id = filters.school_class_id;
    if (filters.section_id) params.section_id = filters.section_id;
    if (filters.max_amount !== '' && filters.max_amount != null) params.max_amount = filters.max_amount;
    return params;
}

async function loadHistory() {
    historyLoading.value = true;
    selectedIds.value = [];
    try {
        const { data } = await client.get('/fee-management/payments', { params: filterParams() });
        historyRows.value = data;
    } finally {
        historyLoading.value = false;
    }
}

async function loadReport() {
    historyLoading.value = true;
    try {
        const params = { ...filterParams() };
        delete params.with_due;
        const { data } = await client.get('/fee-management/payments/report', { params });
        reportGroups.value = data.groups || [];
        reportTotal.value = data.total_collected || 0;
    } finally {
        historyLoading.value = false;
    }
}

function applyFilters() {
    if (activeTab.value === 'report') loadReport();
    else loadHistory();
}

async function exportCsv() {
    const params = new URLSearchParams(filterParams());
    params.delete('with_due');
    const response = await client.get(`/fee-management/payments/export?${params}`, { responseType: 'blob' });
    const url = URL.createObjectURL(new Blob([response.data]));
    const a = document.createElement('a');
    a.href = url;
    a.download = 'fee-receipts.csv';
    a.click();
    URL.revokeObjectURL(url);
}

function toggleSelectAll(e) {
    selectedIds.value = e.target.checked ? historyRows.value.map((p) => p.id) : [];
}

function viewReceipt(p) {
    openDepositReceipt(p.id);
}

function printSelected() {
    const rows = historyRows.value.filter((p) => selectedIds.value.includes(p.id));
    if (rows.length !== multiPrint.value) {
        pushToast(`Select exactly ${multiPrint.value} receipts.`, 'error');
        return;
    }
    rows.forEach((p) => openDepositReceipt(p.id));
    pushToast(`Opened ${rows.length} receipt(s) in new tabs.`, 'info');
}

watch(selectedMonths, () => {
    refreshSelectedAmounts();
    resyncAllPaid();
}, { deep: true });
watch(applyAllMonths, () => refreshSelectedAmounts());
watch(() => backdate.on, (on) => {
    if (!on) {
        paymentDate.value = todayLocal();
        manualReceiptNo.value = '';
    }
});
watch(
    () => transport.apply,
    (on) => {
        if (on) ensureTransportRoutes();
        // Transport joining / leaving the receipt moves the overall-discount split.
        resyncAllPaid();
    },
);
watch(
    () => transport.stop_id,
    () => resyncAllPaid(),
);

watch(activeTab, (tab) => {
    if (tab === 'history') loadHistory();
    if (tab === 'report') loadReport();
});

watch(() => erpStore.currentSession, async () => {
    invalidateFeeLookups();
    const { data } = await client.get('/fee-management/due/meta').catch(() => ({ data: null }));
    feeMeta.value = data;
    students.value = [];
    if (student.value) await selectStudent(student.value);
});

/** Open a student when arriving from People → Students → Fee → Pay Fee (?student_id=). */
async function openStudentFromQuery() {
    const raw = route.query.student_id;
    const id = Number(Array.isArray(raw) ? raw[0] : raw);
    if (! id) {
        return;
    }
    try {
        await ensureStudentsLoaded();
        let s = students.value.find((row) => Number(row.id) === id);
        if (! s) {
            const { data } = await client.get(`/people/students/${id}`);
            s = data;
        }
        if (s) {
            await selectStudent(s);
        }
    } catch (e) {
        pushToast(e?.response?.data?.message || 'Could not open that student for Pay Fee.', 'error');
    }
}

onMounted(async () => {
    await loadLookups();
    await openStudentFromQuery();
});
</script>
