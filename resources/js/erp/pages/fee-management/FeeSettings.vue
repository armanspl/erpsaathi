<template>
    <div class="space-y-5">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">Fee Settings</h1>
            <p class="mt-1 text-sm text-slate-500">Configure fee heads, fines, discounts, and receipt preferences.</p>
        </div>

        <nav class="flex flex-wrap gap-6 border-b border-slate-200 dark:border-slate-800">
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

        <!-- HEADS -->
        <template v-if="activeTab === 'heads'">
            <div class="flex justify-end">
                <button type="button" class="btn-primary" @click="openHeadAdd">+ Add Fee Head</button>
            </div>
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                        <tr>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('name')">Name {{ sortArrow('name') }}</th>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('description')">Description {{ sortArrow('description') }}</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr v-if="loadingHeads"><td colspan="3" class="px-4 py-10 text-center text-slate-400">Loading...</td></tr>
                        <tr v-else-if="!heads.length"><td colspan="3" class="px-4 py-10 text-center text-slate-400">No fee heads yet.</td></tr>
                        <tr v-for="h in sortedHeads" :key="h.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">{{ h.name }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ h.description || '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" class="mr-1 text-xs font-semibold text-primary-600" @click="openHeadEdit(h)">Edit</button>
                                <button type="button" class="text-xs font-semibold text-rose-600" @click="removeHead(h)">Delete</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- FINES -->
        <template v-else-if="activeTab === 'fines'">
            <div class="flex justify-end">
                <button type="button" class="btn-primary" @click="openFineAdd">+ Add Fine Rule</button>
            </div>
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                        <tr>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('name')">Name {{ sortArrow2('name') }}</th>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('type')">Type {{ sortArrow2('type') }}</th>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('amount')">Amount {{ sortArrow2('amount') }}</th>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort2('grace_days')">Grace Days {{ sortArrow2('grace_days') }}</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr v-if="loadingFines"><td colspan="5" class="px-4 py-10 text-center text-slate-400">Loading...</td></tr>
                        <tr v-else-if="!fines.length"><td colspan="5" class="px-4 py-10 text-center text-slate-400">No fine rules yet.</td></tr>
                        <tr v-for="r in sortedFines" :key="r.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">{{ r.name }}</td>
                            <td class="px-4 py-3 capitalize text-slate-500">{{ String(r.type).replace('_', ' ') }}</td>
                            <td class="px-4 py-3">₹{{ money(r.amount) }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ r.grace_days }}</td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" class="mr-1 text-xs font-semibold text-primary-600" @click="openFineEdit(r)">Edit</button>
                                <button type="button" class="text-xs font-semibold text-rose-600" @click="removeFine(r)">Delete</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- DISCOUNTS -->
        <template v-else-if="activeTab === 'discounts'">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="relative w-full sm:max-w-sm">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3-3"/></svg>
                    <input
                        v-model="discountSearch"
                        type="search"
                        class="form-input !pl-9"
                        placeholder="Search student, adm no, fee head, reason…"
                    />
                </div>
                <button type="button" class="btn-primary shrink-0" @click="openDiscountAdd">+ Add Discount</button>
            </div>
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                        <tr>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort3('student_name')">Student {{ sortArrow3('student_name') }}</th>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort3('fee_head_name')">Fee Head {{ sortArrow3('fee_head_name') }}</th>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort3('type')">Type {{ sortArrow3('type') }}</th>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort3('value')">Value {{ sortArrow3('value') }}</th>
                            <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort3('reason')">Reason {{ sortArrow3('reason') }}</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr v-if="loadingDiscounts"><td colspan="6" class="px-4 py-10 text-center text-slate-400">Loading...</td></tr>
                        <tr v-else-if="!discounts.length"><td colspan="6" class="px-4 py-10 text-center text-slate-400">No discounts yet.</td></tr>
                        <tr v-else-if="!sortedDiscounts.length"><td colspan="6" class="px-4 py-10 text-center text-slate-400">No discounts match “{{ discountSearch }}”.</td></tr>
                        <tr v-for="d in sortedDiscounts" :key="d.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                            <td class="px-4 py-3 font-medium text-slate-800 dark:text-slate-100">
                                {{ d.student?.name }}
                                <div class="font-mono text-xs font-normal text-slate-400">{{ d.student?.admission_no }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-500">{{ d.fee_head?.name || 'All Fees' }}</td>
                            <td class="px-4 py-3 capitalize text-slate-500">{{ d.type }}</td>
                            <td class="px-4 py-3">
                                {{ d.type === 'percentage' ? `${d.value}%` : `₹${money(d.value)}` }}
                                <div v-if="d.month_amounts && Object.keys(d.month_amounts).length" class="text-xs text-slate-400">{{ monthSummary(d.month_amounts) }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-500">{{ d.reason || '—' }}</td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" class="mr-1 text-xs font-semibold text-primary-600" @click="openDiscountEdit(d)">Edit</button>
                                <button type="button" class="text-xs font-semibold text-rose-600" @click="removeDiscount(d)">Delete</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- PREFERENCES -->
        <template v-else>
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Collection preferences</h2>
                <p class="mt-1 text-sm text-slate-500">Defaults used on Pay Fee, Fee Receipt, and printed deposit receipts.</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="form-label">Default payment mode</label>
                        <select v-model="prefs.default_payment_mode" class="form-input">
                            <option>Cash</option>
                            <option>UPI</option>
                            <option>Card</option>
                            <option>Bank Transfer</option>
                            <option>Cheque</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Receipt “Paid At” label</label>
                        <input v-model="prefs.receipt_paid_at" type="text" class="form-input" placeholder="SCHOOL" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="form-label">Last receipt no. (optional)</label>
                        <input v-model.number="prefs.receipt_last_no" type="number" min="0" step="1" class="form-input sm:max-w-xs" :placeholder="prefs.highest_receipt_no ? `Last saved: ${prefs.highest_receipt_no}` : 'e.g. 4481'" />
                        <p class="mt-1 text-xs text-slate-400">
                            Receipts are numbered automatically after the last saved receipt (4481 → 4482, 4483 …) — no prefix, never reset, never reused.
                            Fill this only if your receipt book is ahead of the last receipt saved here.
                            <span v-if="prefs.next_receipt_no" class="font-semibold text-slate-600 dark:text-slate-300">Next receipt: {{ prefs.next_receipt_no }}</span>
                            <span v-if="prefs.receipt_last_no !== null && prefs.receipt_last_no !== '' && prefs.highest_receipt_no > prefs.receipt_last_no" class="block text-amber-600 dark:text-amber-400">
                                Receipt {{ prefs.highest_receipt_no }} is already saved, so numbering continues after {{ prefs.highest_receipt_no }}.
                            </span>
                        </p>
                    </div>
                </div>
                <label class="mt-4 flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input v-model="prefs.auto_select_current_month" type="checkbox" class="rounded border-slate-300 text-primary-600" />
                    Auto-select current unpaid month when opening Pay Fee / Fee Receipt
                </label>
                <div class="mt-5 flex justify-end">
                    <button type="button" class="btn-primary" :disabled="savingPrefs" @click="savePrefs">
                        {{ savingPrefs ? 'Saving...' : 'Save preferences' }}
                    </button>
                </div>
            </div>

            <div class="mt-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Other / Service Charges</h2>
                <p class="mt-1 text-sm text-slate-500">
                    Transfer Certificate Fee is not part of regular class fee structures. It is created only when a TC is processed.
                </p>
                <label class="mt-4 flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input v-model="prefs.tc_fee_enabled" type="checkbox" class="rounded border-slate-300 text-primary-600" />
                    Enable Transfer Certificate Fee
                </label>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="form-label">Transfer Certificate Fee (₹)</label>
                        <input v-model.number="prefs.tc_fee_amount" type="number" min="0" step="0.01" class="form-input" :disabled="!prefs.tc_fee_enabled" />
                    </div>
                </div>
                <label class="mt-4 flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                    <input v-model="prefs.tc_allow_pending_fees" type="checkbox" class="rounded border-slate-300 text-primary-600" />
                    Allow TC issuance even when fees are pending
                </label>
                <p class="mt-2 text-xs text-slate-500">
                    When off (recommended), TC download is blocked until previous outstanding and TC Fee are cleared.
                </p>
                <div class="mt-5 flex justify-end">
                    <button type="button" class="btn-primary" :disabled="savingPrefs" @click="savePrefs">
                        {{ savingPrefs ? 'Saving...' : 'Save service charges' }}
                    </button>
                </div>
            </div>
            <div class="rounded-xl border border-primary-100 bg-primary-50/60 px-4 py-3 text-sm text-slate-600 dark:border-primary-500/20 dark:bg-primary-500/10 dark:text-slate-300">
                Tally company name and ledger mappings live under
                <router-link class="font-semibold text-primary-700 underline" to="/fee-management/tally-accounting">Tally Accounting</router-link>.
            </div>
        </template>

        <!-- Head drawer -->
        <SlideOver :open="headOpen" :title="headEditing ? 'Edit Fee Head' : 'Add Fee Head'" @close="headOpen = false">
            <div>
                <label class="form-label">Name</label>
                <input v-model="headForm.name" type="text" class="form-input" />
            </div>
            <div>
                <label class="form-label">Description</label>
                <input v-model="headForm.description" type="text" class="form-input" />
            </div>
            <template #footer>
                <button type="button" class="btn-outline" @click="headOpen = false">Cancel</button>
                <button type="button" class="btn-primary" :disabled="saving" @click="saveHead">{{ saving ? 'Saving...' : 'Save' }}</button>
            </template>
        </SlideOver>

        <!-- Fine drawer -->
        <SlideOver :open="fineOpen" :title="fineEditing ? 'Edit Fine Rule' : 'Add Fine Rule'" @close="fineOpen = false">
            <div>
                <label class="form-label">Name</label>
                <input v-model="fineForm.name" type="text" class="form-input" />
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="form-label">Type</label>
                    <select v-model="fineForm.type" class="form-input">
                        <option value="per_day">Per Day</option>
                        <option value="fixed">Fixed</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Amount (₹)</label>
                    <input v-model.number="fineForm.amount" type="number" class="form-input" />
                </div>
            </div>
            <div>
                <label class="form-label">Grace Days</label>
                <input v-model.number="fineForm.grace_days" type="number" class="form-input" />
            </div>
            <template #footer>
                <button type="button" class="btn-outline" @click="fineOpen = false">Cancel</button>
                <button type="button" class="btn-primary" :disabled="saving" @click="saveFine">{{ saving ? 'Saving...' : 'Save' }}</button>
            </template>
        </SlideOver>

        <!-- Discount drawer -->
        <SlideOver :open="discountOpen" :title="discountEditing ? 'Edit Discount' : 'Add Discount'" @close="discountOpen = false">
            <div>
                <label class="form-label">Student</label>
                <SearchableSelect
                    v-model="discountForm.student_id"
                    :options="studentOptions"
                    placeholder="Search name or admission no…"
                    empty-label="Select student"
                />
            </div>
            <div>
                <label class="form-label">Fee Head (optional)</label>
                <select v-model="discountForm.fee_head_id" class="form-input">
                    <option :value="null">All Fees</option>
                    <option v-for="h in heads" :key="h.id" :value="h.id">{{ h.name }}</option>
                </select>
            </div>

            <!-- Student's fee for the chosen head -->
            <div v-if="discountForm.student_id && discountForm.fee_head_id" class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm dark:border-slate-700 dark:bg-slate-800/50">
                <p v-if="studentFeeLoading" class="text-slate-400">Loading student fee…</p>
                <p v-else-if="!selectedHeadFee" class="text-amber-600">This student has no {{ selectedHeadName }} in {{ studentFeeSession || 'the current session' }}.</p>
                <template v-else-if="!selectedHeadFee.monthly">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500">{{ selectedHeadFee.name }} ({{ studentFeeSession }})</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-100">₹{{ money(selectedHeadFee.amount) }}</span>
                    </div>
                    <div v-if="selectedHeadFee.paid > 0" class="mt-1 flex items-center justify-between text-xs">
                        <span class="text-slate-500">Paid</span>
                        <span class="font-semibold text-emerald-600">₹{{ money(selectedHeadFee.paid) }}</span>
                    </div>
                    <div v-if="oneTimeAlready > 0" class="mt-1 flex items-center justify-between text-xs">
                        <span class="text-slate-500">Already discount</span>
                        <span class="font-semibold text-amber-600">₹{{ money(oneTimeAlready) }}</span>
                    </div>
                    <div v-if="discountForm.value" class="mt-1 flex items-center justify-between text-xs">
                        <span class="text-slate-500">This discount</span>
                        <span class="font-semibold text-emerald-600">₹{{ money(oneTimeDiscount) }}</span>
                    </div>
                    <div class="mt-1 flex items-center justify-between border-t border-slate-200 pt-1 text-xs dark:border-slate-700">
                        <span class="text-slate-500">Due</span>
                        <span class="font-semibold text-slate-800 dark:text-slate-100">₹{{ money(Math.max(0, selectedHeadFee.amount - selectedHeadFee.paid - oneTimeAlready - oneTimeDiscount)) }}</span>
                    </div>
                </template>
                <template v-else>
                    <div class="mb-2 flex items-center justify-between">
                        <span class="text-slate-500">{{ selectedHeadFee.name }} per month ({{ studentFeeSession }})</span>
                        <span class="text-xs text-slate-400">Total ₹{{ money(selectedHeadFee.amount) }}</span>
                    </div>
                    <div class="mb-2 flex items-center gap-2">
                        <input v-model.number="bulkMonthAmount" type="number" min="0" class="form-input !py-1 text-xs" placeholder="Same discount for every month" />
                        <button type="button" class="btn-outline shrink-0 !px-2 !py-1 text-xs" @click="applyBulkMonths">Apply all</button>
                        <button type="button" class="btn-outline shrink-0 !px-2 !py-1 text-xs" @click="monthAmounts = {}">Clear</button>
                    </div>
                    <table class="w-full text-xs">
                        <thead>
                            <tr class="text-left text-slate-500">
                                <th class="py-1">Month</th>
                                <th class="py-1 text-right">Fee</th>
                                <th class="py-1 text-right">Paid</th>
                                <th class="py-1 text-right" title="Discount already given (earlier discounts / receipts)">Already Disc.</th>
                                <th class="py-1 text-right">Discount</th>
                                <th class="py-1 text-right">Due</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="m in selectedHeadFee.months" :key="m.key" class="border-t border-slate-200 dark:border-slate-700" :class="{ 'text-slate-400': !m.charged }">
                                <td class="py-1">{{ m.label }}</td>
                                <template v-if="m.charged">
                                    <td class="py-1 text-right">₹{{ money(m.amount) }}</td>
                                    <td class="py-1 text-right">
                                        <span v-if="m.paid >= m.amount" class="rounded bg-emerald-100 px-1.5 py-0.5 font-semibold text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300">Paid</span>
                                        <span v-else-if="m.paid > 0" class="text-emerald-600">₹{{ money(m.paid) }}</span>
                                        <span v-else>—</span>
                                    </td>
                                    <td class="py-1 text-right">
                                        <span v-if="alreadyDisc(m) > 0" class="text-amber-600">₹{{ money(alreadyDisc(m)) }}</span>
                                        <span v-else>—</span>
                                    </td>
                                    <td class="py-1 text-right">
                                        <input v-model.number="monthAmounts[m.key]" type="number" min="0" :max="m.amount" class="form-input !w-24 !py-0.5 text-right text-xs" placeholder="0" />
                                    </td>
                                    <td class="py-1 text-right font-medium">₹{{ money(monthDue(m)) }}</td>
                                </template>
                                <td v-else colspan="5" class="py-1 text-right text-xs italic">Not charged</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-slate-300 font-semibold dark:border-slate-600">
                                <td class="py-1">Total</td>
                                <td class="py-1 text-right">₹{{ money(selectedHeadFee.amount) }}</td>
                                <td class="py-1 text-right text-emerald-600">₹{{ money(selectedHeadFee.paid) }}</td>
                                <td class="py-1 text-right text-amber-600">₹{{ money(selectedHeadFee.months.reduce((s, m) => s + (m.charged ? alreadyDisc(m) : 0), 0)) }}</td>
                                <td class="py-1 text-right text-emerald-600">₹{{ money(monthDiscountTotal) }}</td>
                                <td class="py-1 text-right">₹{{ money(selectedHeadFee.months.reduce((s, m) => s + (m.charged ? monthDue(m) : 0), 0)) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </template>
            </div>

            <div v-if="!isMonthlyHead" class="grid grid-cols-2 gap-3">
                <div>
                    <label class="form-label">Type</label>
                    <select v-model="discountForm.type" class="form-input">
                        <option value="percentage">Percentage</option>
                        <option value="fixed">Fixed Amount</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Value</label>
                    <input v-model.number="discountForm.value" type="number" class="form-input" />
                </div>
            </div>
            <div>
                <label class="form-label">Reason</label>
                <input v-model="discountForm.reason" type="text" class="form-input" />
            </div>
            <template #footer>
                <button type="button" class="btn-outline" @click="discountOpen = false">Cancel</button>
                <button type="button" class="btn-primary" :disabled="saving" @click="saveDiscount">{{ saving ? 'Saving...' : 'Save' }}</button>
            </template>
        </SlideOver>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import SlideOver from '../../components/common/SlideOver.vue';
import SearchableSelect from '../../components/common/SearchableSelect.vue';
import client from '../../api/client';
import { fetchFeeLookups, fetchFeeStudentsLite, invalidateFeeLookups } from '../../api/feeManagement';
import { pushToast } from '../../utils/toast';

const tabs = [
    { id: 'heads', label: 'Fee Heads' },
    { id: 'fines', label: 'Fine Rules' },
    { id: 'discounts', label: 'Discounts' },
    { id: 'prefs', label: 'Preferences' },
];
const activeTab = ref('heads');
const saving = ref(false);
const savingPrefs = ref(false);

const heads = ref([]);
const fines = ref([]);
const discounts = ref([]);
const students = ref([]);
const loadingHeads = ref(false);
const loadingFines = ref(false);
const loadingDiscounts = ref(false);
const sortKey = ref(null);
const sortDir = ref('asc');
const sortKey2 = ref(null);
const sortDir2 = ref('asc');
const sortKey3 = ref(null);
const sortDir3 = ref('asc');
const discountSearch = ref('');

const prefs = reactive({
    default_payment_mode: 'Cash',
    receipt_paid_at: 'SCHOOL',
    receipt_last_no: null,
    next_receipt_no: null,
    highest_receipt_no: 0,
    auto_select_current_month: true,
    tc_fee_enabled: true,
    tc_fee_amount: 500,
    tc_allow_pending_fees: false,
});

const headOpen = ref(false);
const headEditing = ref(null);
const headForm = reactive({ name: '', description: '' });

const fineOpen = ref(false);
const fineEditing = ref(null);
const fineForm = reactive({ name: '', type: 'fixed', amount: null, grace_days: 0 });

const discountOpen = ref(false);
const discountEditing = ref(null);
const discountForm = reactive({ student_id: null, fee_head_id: null, type: 'percentage', value: null, reason: '' });

function money(n) {
    return Number(n || 0).toLocaleString('en-IN');
}

const studentOptions = computed(() => students.value.map((s) => ({
    value: s.id,
    label: [s.name, `(${s.admission_no})`, s.class_name || s.class || ''].filter(Boolean).join(' '),
})));

// Student's fee per head (Add/Edit Discount drawer)
const studentFeeHeads = ref([]);
const studentFeeSession = ref('');
const studentFeeLoading = ref(false);
const monthAmounts = ref({});
const bulkMonthAmount = ref(null);
let studentFeeReq = 0;

const selectedHeadFee = computed(() => studentFeeHeads.value.find((h) => Number(h.fee_head_id) === Number(discountForm.fee_head_id)) || null);
const selectedHeadName = computed(() => heads.value.find((h) => Number(h.id) === Number(discountForm.fee_head_id))?.name || 'fee');
const isMonthlyHead = computed(() => !!selectedHeadFee.value?.monthly);
const monthDiscountTotal = computed(() => Object.values(monthAmounts.value).reduce((s, v) => s + (Number(v) || 0), 0));
const oneTimeDiscount = computed(() => {
    const fee = Number(selectedHeadFee.value?.amount || 0);
    const v = Number(discountForm.value || 0);
    return discountForm.type === 'percentage' ? Math.round(fee * v) / 100 : Math.min(v, fee);
});

async function loadStudentFees(studentId) {
    const req = ++studentFeeReq;
    studentFeeHeads.value = [];
    if (!studentId) return;
    studentFeeLoading.value = true;
    try {
        const { data } = await client.get(`/fee-management/discounts/student-fees/${studentId}`);
        if (req !== studentFeeReq) return;
        studentFeeHeads.value = data.heads || [];
        studentFeeSession.value = data.session?.name || '';
    } finally {
        if (req === studentFeeReq) studentFeeLoading.value = false;
    }
}
watch(() => discountForm.student_id, (id) => {
    if (discountOpen.value) loadStudentFees(id);
});
watch(() => discountForm.fee_head_id, () => {
    if (!discountEditing.value) monthAmounts.value = {};
});

// Discount already on this month, not counting the discount being edited (its amounts are in the input).
function alreadyDisc(m) {
    const own = Number(discountEditing.value?.month_amounts?.[m.key]) || 0;
    return Math.max(0, Number(m.discount || 0) - own);
}
function monthDue(m) {
    return Math.max(0, Number(m.amount) - Number(m.paid || 0) - alreadyDisc(m) - (Number(monthAmounts.value[m.key]) || 0));
}
// One-time heads: discount already given, minus the one being edited.
const oneTimeAlready = computed(() => {
    const h = selectedHeadFee.value;
    if (!h || h.monthly) return 0;
    const d = discountEditing.value;
    let own = 0;
    if (d && Number(d.fee_head?.id) === Number(h.fee_head_id) && !(d.month_amounts && Object.keys(d.month_amounts).length)) {
        own = d.type === 'percentage' ? Math.round(Number(h.amount) * Number(d.value)) / 100 : Math.min(Number(d.value), Number(h.amount));
    }
    return Math.max(0, Number(h.discount || 0) - own);
});

function applyBulkMonths() {
    const v = Number(bulkMonthAmount.value) || 0;
    const out = {};
    for (const m of selectedHeadFee.value?.months || []) if (m.charged) out[m.key] = Math.min(v, Number(m.amount) || 0);
    monthAmounts.value = out;
}

function monthSummary(map) {
    const keys = Object.keys(map || {}).sort();
    const label = (k) => new Date(`${k}-01T00:00:00`).toLocaleString('en-IN', { month: 'short' });
    return keys.map((k) => `${label(k)} ₹${money(map[k])}`).join(', ');
}

function genericSort(list, key, dir) {
    if (!key) return list;
    return [...list].sort((a, b) => {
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
    if (sortKey.value === key) sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    else {
        sortKey.value = key;
        sortDir.value = 'asc';
    }
}
function sortArrow(key) {
    if (sortKey.value !== key) return '';
    return sortDir.value === 'asc' ? '↑' : '↓';
}
const sortedHeads = computed(() => genericSort(heads.value, sortKey.value, sortDir.value));

function toggleSort2(key) {
    if (sortKey2.value === key) sortDir2.value = sortDir2.value === 'asc' ? 'desc' : 'asc';
    else {
        sortKey2.value = key;
        sortDir2.value = 'asc';
    }
}
function sortArrow2(key) {
    if (sortKey2.value !== key) return '';
    return sortDir2.value === 'asc' ? '↑' : '↓';
}
const sortedFines = computed(() => {
    if (!sortKey2.value) return fines.value;
    const decorated = fines.value.map((r) => ({
        name: r.name,
        type: r.type,
        amount: Number(r.amount) || 0,
        grace_days: Number(r.grace_days) || 0,
        __row: r,
    }));
    return genericSort(decorated, sortKey2.value, sortDir2.value).map((d) => d.__row);
});

function toggleSort3(key) {
    if (sortKey3.value === key) sortDir3.value = sortDir3.value === 'asc' ? 'desc' : 'asc';
    else {
        sortKey3.value = key;
        sortDir3.value = 'asc';
    }
}
function sortArrow3(key) {
    if (sortKey3.value !== key) return '';
    return sortDir3.value === 'asc' ? '↑' : '↓';
}
const filteredDiscounts = computed(() => {
    const q = discountSearch.value.trim().toLowerCase();
    if (!q) return discounts.value;
    return discounts.value.filter((d) => {
        const hay = [
            d.student?.name,
            d.student?.admission_no,
            d.fee_head?.name || 'All Fees',
            d.type,
            d.value,
            d.type === 'percentage' ? `${d.value}%` : d.value,
            d.reason,
        ].map((v) => String(v ?? '').toLowerCase()).join(' ');
        return hay.includes(q);
    });
});

const sortedDiscounts = computed(() => {
    const list = filteredDiscounts.value;
    if (!sortKey3.value) return list;
    const decorated = list.map((d) => ({
        student_name: d.student?.name || '',
        fee_head_name: d.fee_head?.name || '',
        type: d.type,
        value: Number(d.value) || 0,
        reason: d.reason || '',
        __row: d,
    }));
    return genericSort(decorated, sortKey3.value, sortDir3.value).map((d) => d.__row);
});

async function loadHeads() {
    loadingHeads.value = true;
    try {
        const fee = await fetchFeeLookups({ force: true });
        heads.value = fee.heads || [];
    } finally {
        loadingHeads.value = false;
    }
}

async function loadFines() {
    loadingFines.value = true;
    try {
        const fee = await fetchFeeLookups({ force: true });
        fines.value = fee.fine_rules || [];
    } finally {
        loadingFines.value = false;
    }
}

async function loadDiscounts() {
    loadingDiscounts.value = true;
    try {
        const [dRes, st] = await Promise.all([
            client.get('/fee-management/discounts'),
            fetchFeeStudentsLite(),
        ]);
        discounts.value = dRes.data || [];
        students.value = st || [];
        if (!heads.value.length) await loadHeads();
    } finally {
        loadingDiscounts.value = false;
    }
}

async function loadPrefs() {
    const { data } = await client.get('/fee-management/settings');
    Object.assign(prefs, data.preferences || {});
}

function openHeadAdd() {
    headEditing.value = null;
    Object.assign(headForm, { name: '', description: '' });
    headOpen.value = true;
}
function openHeadEdit(h) {
    headEditing.value = h;
    Object.assign(headForm, { name: h.name, description: h.description || '' });
    headOpen.value = true;
}
async function saveHead() {
    saving.value = true;
    try {
        if (headEditing.value) await client.put(`/fee-management/heads/${headEditing.value.id}`, headForm);
        else await client.post('/fee-management/heads', headForm);
        invalidateFeeLookups();
        headOpen.value = false;
        pushToast('Fee head saved.', 'success');
        await loadHeads();
    } finally {
        saving.value = false;
    }
}
async function removeHead(h) {
    await client.delete(`/fee-management/heads/${h.id}`);
    invalidateFeeLookups();
    pushToast('Fee head deleted.', 'success');
    await loadHeads();
}

function openFineAdd() {
    fineEditing.value = null;
    Object.assign(fineForm, { name: '', type: 'fixed', amount: null, grace_days: 0 });
    fineOpen.value = true;
}
function openFineEdit(r) {
    fineEditing.value = r;
    Object.assign(fineForm, { name: r.name, type: r.type, amount: Number(r.amount), grace_days: r.grace_days });
    fineOpen.value = true;
}
async function saveFine() {
    saving.value = true;
    try {
        if (fineEditing.value) await client.put(`/fee-management/fine-rules/${fineEditing.value.id}`, fineForm);
        else await client.post('/fee-management/fine-rules', fineForm);
        invalidateFeeLookups();
        fineOpen.value = false;
        pushToast('Fine rule saved.', 'success');
        await loadFines();
    } finally {
        saving.value = false;
    }
}
async function removeFine(r) {
    await client.delete(`/fee-management/fine-rules/${r.id}`);
    invalidateFeeLookups();
    pushToast('Fine rule deleted.', 'success');
    await loadFines();
}

function openDiscountAdd() {
    discountEditing.value = null;
    Object.assign(discountForm, { student_id: null, fee_head_id: null, type: 'percentage', value: null, reason: '' });
    monthAmounts.value = {};
    bulkMonthAmount.value = null;
    studentFeeHeads.value = [];
    discountOpen.value = true;
}
function openDiscountEdit(d) {
    discountEditing.value = d;
    Object.assign(discountForm, {
        student_id: d.student?.id,
        fee_head_id: d.fee_head?.id ?? null,
        type: d.type,
        value: Number(d.value),
        reason: d.reason || '',
    });
    monthAmounts.value = { ...(d.month_amounts || {}) };
    bulkMonthAmount.value = null;
    discountOpen.value = true;
    loadStudentFees(discountForm.student_id);
}
async function saveDiscount() {
    const payload = { ...discountForm, month_amounts: null };
    if (isMonthlyHead.value) {
        const months = {};
        for (const [k, v] of Object.entries(monthAmounts.value)) if (Number(v) > 0) months[k] = Number(v);
        if (!Object.keys(months).length) {
            pushToast('Enter a discount for at least one month.', 'error');
            return;
        }
        Object.assign(payload, { month_amounts: months, type: 'fixed', value: Object.values(months).reduce((s, v) => s + v, 0) });
    }
    saving.value = true;
    try {
        if (discountEditing.value) await client.put(`/fee-management/discounts/${discountEditing.value.id}`, payload);
        else await client.post('/fee-management/discounts', payload);
        invalidateFeeLookups();
        discountOpen.value = false;
        pushToast('Discount saved.', 'success');
        await loadDiscounts();
    } finally {
        saving.value = false;
    }
}
async function removeDiscount(d) {
    await client.delete(`/fee-management/discounts/${d.id}`);
    invalidateFeeLookups();
    pushToast('Discount deleted.', 'success');
    await loadDiscounts();
}

async function savePrefs() {
    savingPrefs.value = true;
    try {
        const { data } = await client.put('/fee-management/settings/preferences', {
            ...prefs,
            receipt_last_no: prefs.receipt_last_no === '' ? null : prefs.receipt_last_no,
        });
        Object.assign(prefs, data?.preferences || {});
        pushToast('Preferences saved.', 'success');
    } catch (e) {
        pushToast(e?.response?.data?.message || 'Could not save preferences.', 'error');
    } finally {
        savingPrefs.value = false;
    }
}

watch(activeTab, (tab) => {
    if (tab === 'heads') loadHeads();
    if (tab === 'fines') loadFines();
    if (tab === 'discounts') loadDiscounts();
    if (tab === 'prefs') loadPrefs();
});

onMounted(() => {
    loadHeads();
});
</script>
