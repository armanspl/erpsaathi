<template>
    <div class="space-y-5">
        <!-- Period -->
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="form-label">Show</label>
                    <div class="inline-flex rounded-lg bg-slate-100 p-0.5 dark:bg-slate-800">
                        <button
                            v-for="p in PERIODS"
                            :key="p.key"
                            type="button"
                            class="rounded-md px-3 py-1.5 text-sm font-medium transition"
                            :class="filters.period === p.key ? 'bg-white text-primary-700 shadow-sm dark:bg-slate-700 dark:text-primary-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400'"
                            @click="filters.period = p.key"
                        >{{ p.label }}</button>
                    </div>
                </div>
                <div v-if="filters.period === 'day'">
                    <label class="form-label">Date</label>
                    <input v-model="filters.date" type="date" class="form-input" />
                </div>
                <div v-if="filters.period === 'month'">
                    <label class="form-label">Month</label>
                    <input v-model="filters.month" type="month" class="form-input" />
                </div>
                <div v-if="filters.period === 'year'">
                    <label class="form-label">Year</label>
                    <select v-model.number="filters.year" class="form-input">
                        <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
                    </select>
                </div>
                <template v-if="filters.period === 'range'">
                    <div>
                        <label class="form-label">From</label>
                        <input v-model="filters.from" type="date" class="form-input" />
                    </div>
                    <div>
                        <label class="form-label">To</label>
                        <input v-model="filters.to" type="date" class="form-input" />
                    </div>
                </template>
                <div class="ml-auto flex gap-2">
                    <button type="button" class="btn-outline" :disabled="!rows.length" @click="exportCsv">Export CSV</button>
                    <button type="button" class="btn-outline" :disabled="!rows.length" @click="printTable">Print</button>
                </div>
            </div>
            <p class="mt-3 text-xs text-slate-500">
                <strong class="text-slate-700 dark:text-slate-200">{{ periodLabel }}</strong> — transport fee received by date of receipt.
                Pending = transport fee still unpaid for {{ sessionName || 'the session' }} up to this month (same as Fee Due).
            </p>
        </div>

        <!-- Summary -->
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
            <StatCard label="Vehicles" :value="rows.filter((r) => r.vehicle !== 'No vehicle').length" color="indigo" icon="🚌" />
            <StatCard label="Collected" :value="`₹${money(totals.collected)}`" color="emerald" icon="💰" />
            <StatCard label="Receipts" :value="totals.receipts || 0" color="sky" icon="🧾" />
            <StatCard label="Pending" :value="`₹${money(totals.pending)}`" color="rose" icon="⏳" />
            <StatCard label="Students pending" :value="`${totals.pending_students || 0} / ${totals.transport_students || 0}`" color="amber" icon="🎓" />
        </div>

        <!-- Table -->
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-800/50">
                        <tr>
                            <th class="px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-slate-500">Vehicle</th>
                            <th class="px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Students</th>
                            <th v-for="m in months" :key="m.key" class="whitespace-nowrap px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">{{ m.label }}</th>
                            <th class="px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Receipts</th>
                            <th class="px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-emerald-600">Collected</th>
                            <th class="px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-rose-600">Pending</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr v-if="loading">
                            <td :colspan="5 + months.length" class="px-4 py-10 text-center text-slate-400">Loading…</td>
                        </tr>
                        <tr v-else-if="!rows.length">
                            <td :colspan="5 + months.length" class="px-4 py-10 text-center text-slate-400">No transport fee in this period.</td>
                        </tr>
                        <tr v-for="r in rows" v-else :key="r.vehicle" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                            <td class="whitespace-nowrap px-3 py-2.5 font-medium" :class="r.vehicle === 'No vehicle' ? 'text-slate-400' : 'text-slate-800 dark:text-slate-100'">
                                {{ r.vehicle }}
                                <span v-if="r.vehicle === 'No vehicle'" class="block text-[11px] font-normal">paid by students no longer on transport</span>
                            </td>
                            <td class="px-3 py-2.5 text-right tabular-nums text-slate-600 dark:text-slate-300">{{ r.transport_students || '—' }}</td>
                            <td v-for="m in months" :key="m.key" class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-slate-600 dark:text-slate-300">{{ r.by_month[m.key] ? money(r.by_month[m.key]) : '—' }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums text-slate-600 dark:text-slate-300">{{ r.receipts }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold tabular-nums text-emerald-600 dark:text-emerald-400">₹{{ money(r.collected) }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums" :class="r.pending > 0 ? 'font-semibold text-rose-600 dark:text-rose-400' : 'text-slate-400'">
                                {{ r.pending > 0 ? `₹${money(r.pending)}` : '—' }}
                                <span v-if="r.pending_students" class="block text-[11px] font-normal text-slate-400">{{ r.pending_students }} student{{ r.pending_students === 1 ? '' : 's' }}</span>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="!loading && rows.length" class="border-t-2 border-slate-200 bg-slate-50 font-semibold dark:border-slate-700 dark:bg-slate-800/50">
                        <tr>
                            <td class="px-3 py-2.5 text-slate-800 dark:text-slate-100">Total</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ totals.transport_students }}</td>
                            <td v-for="m in months" :key="m.key" class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums">{{ money(totals.by_month?.[m.key]) }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ totals.receipts }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-emerald-700 dark:text-emerald-300">₹{{ money(totals.collected) }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right tabular-nums text-rose-700 dark:text-rose-300">₹{{ money(totals.pending) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import StatCard from '../common/StatCard.vue';
import client from '../../api/client';
import { erpStore } from '../../store';
import { pushToast } from '../../utils/toast';

/** Fee History › Vehicle-wise income: transport fee collected per vehicle for a day / month / year / session / range, plus pending. */
const PERIODS = [
    { key: 'day', label: 'Date' },
    { key: 'month', label: 'Month' },
    { key: 'year', label: 'Year' },
    { key: 'session', label: 'Session' },
    { key: 'range', label: 'Custom' },
];
const today = new Date();
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const filters = reactive({
    period: 'session',
    date: iso(today),
    month: iso(today).slice(0, 7),
    year: today.getFullYear(),
    from: `${iso(today).slice(0, 7)}-01`,
    to: iso(today),
});
const yearOptions = Array.from({ length: 6 }, (_, i) => today.getFullYear() - i);

const loading = ref(false);
const rows = ref([]);
const months = ref([]);
const totals = ref({});
const periodLabel = ref('');
const sessionName = ref('');

function money(n) {
    return Number(n || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
}

const params = computed(() => {
    const p = { period: filters.period };
    if (filters.period === 'day') p.date = filters.date;
    if (filters.period === 'month') p.month = filters.month;
    if (filters.period === 'year') p.year = filters.year;
    if (filters.period === 'range') Object.assign(p, { from: filters.from, to: filters.to });
    return p;
});

async function reload() {
    loading.value = true;
    try {
        const { data } = await client.get('/fee-management/fee-history/vehicle-wise', { params: params.value });
        rows.value = data.rows || [];
        months.value = data.months || [];
        totals.value = data.totals || {};
        periodLabel.value = data.period?.label || '';
        sessionName.value = data.session?.name || '';
    } catch (err) {
        pushToast(err?.response?.data?.message || 'Could not load vehicle-wise income.', 'error');
    } finally {
        loading.value = false;
    }
}

function tableData() {
    const head = ['Vehicle', 'Students', ...months.value.map((m) => m.label), 'Receipts', 'Collected', 'Pending', 'Students pending'];
    const body = rows.value.map((r) => [r.vehicle, r.transport_students, ...months.value.map((m) => r.by_month[m.key] || 0), r.receipts, r.collected, r.pending, r.pending_students]);
    const t = totals.value;
    body.push(['TOTAL', t.transport_students, ...months.value.map((m) => t.by_month?.[m.key] || 0), t.receipts, t.collected, t.pending, t.pending_students]);
    return { head, body };
}

function exportCsv() {
    const { head, body } = tableData();
    const csv = [head, ...body].map((r) => r.map((v) => `"${String(v ?? '').replace(/"/g, '""')}"`).join(',')).join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
    a.download = `vehicle-wise-income-${params.value.period}.csv`;
    a.click();
    URL.revokeObjectURL(a.href);
}

function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
}
function printTable() {
    const win = window.open('', '_blank');
    if (!win) { pushToast('Allow pop-ups for this site to print.', 'error'); return; }
    const { head, body } = tableData();
    const num = (v, i) => (i === 0 ? esc(v) : money(v));
    win.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Vehicle-wise income</title><style>
        body{font-family:Arial,sans-serif;font-size:11px;margin:10mm} h1{font-size:15px;text-align:center;margin:0} p{text-align:center;margin:2px 0 8px;color:#555}
        table{width:100%;border-collapse:collapse} th,td{border:1px solid #cbd5e1;padding:3px 5px} th{background:#e2e8f0} td:not(:first-child){text-align:right}
        tr:last-child td{font-weight:bold;background:#f1f5f9}
    </style></head><body><h1>${esc(erpStore.school?.school_name || '')} — Vehicle-wise Transport Income</h1>
    <p>${esc(periodLabel.value)} · Pending as of today (${esc(sessionName.value)})</p>
    <table><thead><tr>${head.map((h) => `<th>${esc(h)}</th>`).join('')}</tr></thead>
    <tbody>${body.map((r) => `<tr>${r.map((v, i) => `<td>${num(v, i)}</td>`).join('')}</tr>`).join('')}</tbody></table>
    <script>window.onload=function(){window.print();}<\/script></body></html>`);
    win.document.close();
}

let timer;
watch(params, () => { clearTimeout(timer); timer = setTimeout(reload, 250); }, { deep: true });
watch(() => erpStore.currentSession, reload);
onMounted(reload);
</script>
