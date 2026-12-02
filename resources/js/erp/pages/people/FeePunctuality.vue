<template>
    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-slate-800 dark:text-slate-100">Fee Punctuality</h1>
                <Breadcrumb :items="['Dashboard', 'People', 'Fee Punctuality']" class="mt-1" />
                <p class="mt-1 max-w-3xl text-sm text-slate-500 dark:text-slate-400">
                    Student-wise fee payment record for {{ sessionName || 'the session' }}, month by month. A month is due on its
                    <strong class="font-medium text-slate-700 dark:text-slate-200">{{ dueDayLabel }}</strong>.
                </p>
            </div>
            <button type="button" class="btn-outline" :disabled="!filteredRows.length" @click="printList">Print</button>
        </div>

        <!-- Summary (click to filter) -->
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
            <button v-for="c in CATEGORY_CARDS" :key="c.key" type="button" class="text-left" @click="filters.category = filters.category === c.key ? '' : c.key">
                <StatCard
                    :label="c.label"
                    :value="c.key === '' ? summary.students || 0 : summary[c.key] || 0"
                    :color="c.color"
                    :icon="c.icon"
                    :class="filters.category === c.key ? 'ring-2 ring-primary-400' : ''"
                />
            </button>
        </div>

        <!-- Filters -->
        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label class="form-label">Class</label>
                    <select v-model="filters.class" class="form-input" @change="filters.section = ''">
                        <option value="">All classes</option>
                        <option v-for="c in classOptions" :key="c" :value="c">{{ c }}</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Section</label>
                    <select v-model="filters.section" class="form-input" :disabled="!filters.class">
                        <option value="">All sections</option>
                        <option v-for="s in sectionOptions" :key="s" :value="s">{{ s }}</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Status</label>
                    <select v-model="filters.category" class="form-input">
                        <option value="">All students</option>
                        <option v-for="c in CATEGORY_CARDS.slice(1)" :key="c.key" :value="c.key">{{ c.label }}</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Fee due by</label>
                    <select v-model.number="dueDay" class="form-input">
                        <option v-for="d in [5, 10, 15, 20]" :key="d" :value="d">{{ ordinal(d) }} of the month</option>
                        <option :value="31">End of the month</option>
                    </select>
                </div>
                <div>
                    <label class="form-label">Search</label>
                    <input v-model="filters.search" type="search" class="form-input" placeholder="Name, adm no, father, mobile" />
                </div>
            </div>
            <!-- Legend -->
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-slate-500 dark:text-slate-400">
                <span class="font-semibold uppercase tracking-wide text-slate-400">Months:</span>
                <span v-for="s in MONTH_LEGEND" :key="s.key" class="inline-flex items-center gap-1.5">
                    <span class="inline-block h-3 w-3 rounded" :class="MONTH_STYLE[s.key]"></span>{{ s.label }}
                </span>
            </div>
        </div>

        <!-- Table -->
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-800/50">
                        <tr>
                            <th class="px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-slate-500">#</th>
                            <th class="cursor-pointer whitespace-nowrap px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('name')">Student {{ sortArrow('name') }}</th>
                            <th class="cursor-pointer whitespace-nowrap px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('class')">Class {{ sortArrow('class') }}</th>
                            <th class="px-3 py-2.5 text-xs font-semibold uppercase tracking-wide text-slate-500">Months</th>
                            <th class="cursor-pointer whitespace-nowrap px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('on_time_pct')">On time {{ sortArrow('on_time_pct') }}</th>
                            <th class="cursor-pointer whitespace-nowrap px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('overdue')">Overdue {{ sortArrow('overdue') }}</th>
                            <th class="cursor-pointer whitespace-nowrap px-3 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('due')">Due {{ sortArrow('due') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr v-if="loading">
                            <td colspan="7" class="px-4 py-10 text-center text-slate-400">Loading… (checking every student's receipts)</td>
                        </tr>
                        <tr v-else-if="!pagedRows.length">
                            <td colspan="7" class="px-4 py-10 text-center text-slate-400">No students match your filters.</td>
                        </tr>
                        <tr v-for="(r, i) in pagedRows" v-else :key="r.student_id" :class="ROW_STYLE[r.category]">
                            <td class="px-3 py-2 text-xs text-slate-400">{{ (page - 1) * perPage + i + 1 }}</td>
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-2">
                                    <span class="inline-block h-2.5 w-2.5 shrink-0 rounded-full" :class="DOT_STYLE[r.category]" :title="categoryLabel(r.category)"></span>
                                    <div class="min-w-0">
                                        <div class="font-medium text-slate-800 dark:text-slate-100">{{ r.name }}</div>
                                        <div class="text-xs text-slate-400">{{ r.admission_no }}<template v-if="r.father"> · {{ r.father }}</template><template v-if="r.mobile"> · {{ r.mobile }}</template></div>
                                    </div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-slate-600 dark:text-slate-300">{{ r.class || '—' }}<template v-if="r.section">-{{ r.section }}</template></td>
                            <td class="px-3 py-2">
                                <div class="flex flex-wrap gap-1">
                                    <span
                                        v-for="m in months"
                                        :key="m.key"
                                        class="inline-flex h-6 min-w-[2.6rem] items-center justify-center rounded px-1 text-[10px] font-semibold"
                                        :class="MONTH_STYLE[r.months[m.key]?.status || 'none']"
                                        :title="monthTitle(m, r.months[m.key])"
                                    >{{ m.label.split(' ')[0] }}</span>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-slate-700 dark:text-slate-200">{{ r.on_time_pct === null ? '—' : `${r.on_time_pct}%` }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums" :class="r.overdue ? 'font-semibold text-rose-600 dark:text-rose-400' : 'text-slate-400'">{{ r.overdue ? `${r.overdue} mo` : '—' }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right">
                                <RouterLink
                                    v-if="r.due > 0"
                                    :to="{ path: '/fee-management/fee-due', query: { search: r.admission_no, student_id: r.student_id } }"
                                    class="font-semibold tabular-nums text-rose-600 hover:underline dark:text-rose-400"
                                    title="Open in Fee Due"
                                >₹{{ money(r.due) }}</RouterLink>
                                <span v-else class="tabular-nums text-emerald-600 dark:text-emerald-400">₹0</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="sortedRows.length" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-4 py-3 text-xs text-slate-500 dark:border-slate-800">
                <span>Showing {{ (page - 1) * perPage + 1 }}–{{ Math.min(page * perPage, sortedRows.length) }} of {{ sortedRows.length }}</span>
                <div class="flex items-center gap-3">
                    <label class="flex items-center gap-2">
                        Show
                        <select v-model="perPageSelection" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs dark:border-slate-700 dark:bg-slate-800">
                            <option v-for="opt in [25, 50, 100, 'all']" :key="opt" :value="opt">{{ opt === 'all' ? 'All' : opt }}</option>
                        </select>
                        per page
                    </label>
                    <div v-if="perPageSelection !== 'all'" class="flex gap-2">
                        <button type="button" class="btn-outline !py-1 !text-xs" :disabled="page <= 1" @click="page--">Prev</button>
                        <button type="button" class="btn-outline !py-1 !text-xs" :disabled="page * perPage >= sortedRows.length" @click="page++">Next</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import Breadcrumb from '../../components/common/Breadcrumb.vue';
import StatCard from '../../components/common/StatCard.vue';
import client from '../../api/client';
import { erpStore } from '../../store';
import { pushToast } from '../../utils/toast';

/** People › Fee Punctuality — students coloured by how regularly they pay (data: /people/fee-punctuality). */
const CATEGORY_CARDS = [
    { key: '', label: 'All Students', color: 'indigo', icon: '🎓' },
    { key: 'regular', label: 'Pays on time', color: 'emerald', icon: '✅' },
    { key: 'irregular', label: '1–2 months overdue', color: 'amber', icon: '⚠️' },
    { key: 'defaulter', label: '3+ months overdue', color: 'rose', icon: '⛔' },
    { key: 'no_fee', label: 'No fee charged', color: 'slate', icon: '➖' },
];
const ROW_STYLE = {
    regular: 'bg-emerald-50/70 hover:bg-emerald-50 dark:bg-emerald-500/5',
    irregular: 'bg-amber-50/70 hover:bg-amber-50 dark:bg-amber-500/5',
    defaulter: 'bg-rose-50/70 hover:bg-rose-50 dark:bg-rose-500/5',
    no_fee: 'hover:bg-slate-50 dark:hover:bg-slate-800/40',
};
const DOT_STYLE = { regular: 'bg-emerald-500', irregular: 'bg-amber-500', defaulter: 'bg-rose-500', no_fee: 'bg-slate-300' };
const MONTH_STYLE = {
    on_time: 'bg-emerald-500 text-white',
    late: 'bg-amber-400 text-amber-950',
    overdue: 'bg-rose-500 text-white',
    upcoming: 'bg-sky-100 text-sky-700 dark:bg-sky-500/20 dark:text-sky-300',
    none: 'bg-slate-100 text-slate-400 dark:bg-slate-800 dark:text-slate-500',
};
const MONTH_LEGEND = [
    { key: 'on_time', label: 'Paid by due date' },
    { key: 'late', label: 'Paid late' },
    { key: 'overdue', label: 'Unpaid, past due date' },
    { key: 'upcoming', label: 'Not due yet' },
    { key: 'none', label: 'No fee' },
];

const loading = ref(false);
const rows = ref([]);
const months = ref([]);
const summary = ref({});
const sessionName = ref('');
const dueDay = ref(10);
const filters = reactive({ class: '', section: '', category: '', search: '' });
const page = ref(1);
const perPageSelection = ref(50);
const sortKey = ref(null);
const sortDir = ref('asc');

const dueDayLabel = computed(() => (dueDay.value >= 31 ? 'last day' : `${ordinal(dueDay.value)}`));
const classOptions = computed(() => [...new Set(rows.value.map((r) => r.class).filter(Boolean))]);
const sectionOptions = computed(() => [...new Set(rows.value.filter((r) => r.class === filters.class).map((r) => r.section).filter(Boolean))]);

const filteredRows = computed(() => {
    const q = filters.search.trim().toLowerCase();
    return rows.value.filter((r) => {
        if (filters.class && r.class !== filters.class) return false;
        if (filters.section && r.section !== filters.section) return false;
        if (filters.category && r.category !== filters.category) return false;
        if (q && !`${r.name} ${r.admission_no} ${r.father || ''} ${r.mobile || ''}`.toLowerCase().includes(q)) return false;
        return true;
    });
});
const sortedRows = computed(() => {
    if (!sortKey.value) return filteredRows.value;
    const key = sortKey.value;
    const dir = sortDir.value === 'asc' ? 1 : -1;
    return [...filteredRows.value].sort((a, b) => {
        const av = a[key] ?? -1;
        const bv = b[key] ?? -1;
        if (typeof av === 'number' && typeof bv === 'number') return (av - bv) * dir;
        return String(av).localeCompare(String(bv), undefined, { numeric: true, sensitivity: 'base' }) * dir;
    });
});
const perPage = computed(() => (perPageSelection.value === 'all' ? Math.max(sortedRows.value.length, 1) : perPageSelection.value));
const pagedRows = computed(() => (perPageSelection.value === 'all'
    ? sortedRows.value
    : sortedRows.value.slice((page.value - 1) * perPage.value, page.value * perPage.value)));

function toggleSort(key) {
    if (sortKey.value === key) sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    else { sortKey.value = key; sortDir.value = 'asc'; }
    page.value = 1;
}
function sortArrow(key) {
    return sortKey.value === key ? (sortDir.value === 'asc' ? '↑' : '↓') : '';
}
function ordinal(n) {
    const s = ['th', 'st', 'nd', 'rd'];
    const v = n % 100;
    return n + (s[(v - 20) % 10] || s[v] || s[0]);
}
function money(n) {
    return Number(n || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
}
function categoryLabel(key) {
    return CATEGORY_CARDS.find((c) => c.key === key)?.label || '';
}
function fmtDate(d) {
    if (!d) return '';
    const [y, m, day] = d.split('-');
    return `${day}/${m}/${y}`;
}
function monthTitle(m, info) {
    if (!info || info.status === 'none') return `${m.label}: no fee`;
    const parts = [`${m.label} — fee ₹${money(info.charge)}`];
    if (info.concession > 0) parts.push(`concession ₹${money(info.concession)}`);
    if (info.paid > 0) parts.push(`paid ₹${money(info.paid)}${info.paid_on ? ` on ${fmtDate(info.paid_on)}` : ''}`);
    if (info.due > 0) parts.push(`due ₹${money(info.due)}`);
    parts.push(`due by ${fmtDate(info.due_date)}`);
    return parts.join(' · ');
}

async function reload() {
    loading.value = true;
    page.value = 1;
    try {
        const { data } = await client.get('/people/fee-punctuality', { params: { due_day: dueDay.value } });
        rows.value = data.rows || [];
        months.value = data.months || [];
        summary.value = data.summary || {};
        sessionName.value = data.session?.name || '';
    } catch (err) {
        pushToast(err?.response?.data?.message || 'Could not load fee punctuality.', 'error');
    } finally {
        loading.value = false;
    }
}

function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
}
function printList() {
    const win = window.open('', '_blank');
    if (!win) { pushToast('Allow pop-ups for this site to print.', 'error'); return; }
    const colour = { on_time: '#10b981', late: '#fbbf24', overdue: '#f43f5e', upcoming: '#e0f2fe', none: '#f1f5f9' };
    const rowBg = { regular: '#ecfdf5', irregular: '#fffbeb', defaulter: '#fff1f2', no_fee: '#fff' };
    const head = `<tr><th>#</th><th>Adm No</th><th>Student</th><th>Class</th>${months.value.map((m) => `<th>${esc(m.label.split(' ')[0])}</th>`).join('')}<th>On time</th><th>Overdue</th><th>Due</th></tr>`;
    const body = sortedRows.value.map((r, i) => `<tr style="background:${rowBg[r.category]}"><td>${i + 1}</td><td>${esc(r.admission_no)}</td><td>${esc(r.name)}</td><td>${esc(r.class || '')}${r.section ? `-${esc(r.section)}` : ''}</td>${months.value.map((m) => `<td style="background:${colour[r.months[m.key]?.status || 'none']}"></td>`).join('')}<td class="n">${r.on_time_pct === null ? '—' : `${r.on_time_pct}%`}</td><td class="n">${r.overdue || ''}</td><td class="n">${money(r.due)}</td></tr>`).join('');
    win.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Fee Punctuality</title><style>
        body{font-family:Arial,sans-serif;font-size:10px;margin:10mm} h1{font-size:14px;text-align:center;margin:0 0 6px}
        table{width:100%;border-collapse:collapse} th,td{border:1px solid #cbd5e1;padding:2px 4px} th{background:#e2e8f0} .n{text-align:right}
        *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
    </style></head><body><h1>${esc(erpStore.school?.school_name || '')} — Fee Punctuality ${esc(sessionName.value)} (due by ${esc(dueDayLabel.value)} of month)</h1>
    <p>Green = paid by due date · Yellow = paid late · Red = unpaid past due · Blue = not due yet</p>
    <table><thead>${head}</thead><tbody>${body}</tbody></table><script>window.onload=function(){window.print();}<\/script></body></html>`);
    win.document.close();
}

watch([() => filters.class, () => filters.section, () => filters.category, () => filters.search, perPageSelection], () => { page.value = 1; });
watch(dueDay, reload);
watch(() => erpStore.currentSession, reload);
onMounted(reload);
</script>
