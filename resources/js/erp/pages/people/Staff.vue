<template>
    <div class="space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-xl font-bold text-slate-800 dark:text-slate-100">Staff</h1>
                <Breadcrumb :items="['Dashboard', 'People', 'Staff']" class="mt-1" />
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn-outline" :disabled="exportingProfiles" title="SALARY DETAILS + STAFF DETAILS workbook, re-importable from Salary Sheet" @click="exportProfiles">
                    {{ exportingProfiles ? 'Exporting...' : 'Export profiles (Excel)' }}
                </button>
                <button v-if="can('people.staff.create')" type="button" class="btn-primary" @click="openAdd">+ Add Staff</button>
            </div>
        </div>

        <FilterBar :filters="filters" v-model="filterValues" label="staff" @reset="filterValues = {}" />

        <div class="grid grid-cols-3 gap-4">
            <StatCard label="Total" :value="staff.length" color="indigo" icon="🧑‍💼" />
            <StatCard label="Active" :value="staff.filter((s) => s.status === 'active').length" color="emerald" icon="✅" />
            <StatCard label="Inactive" :value="staff.filter((s) => s.status === 'inactive').length" color="rose" icon="⛔" />
        </div>

        <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/50">
                    <tr>
                        <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('employee_id')">Emp ID {{ sortArrow('employee_id') }}</th>
                        <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('name')">Name {{ sortArrow('name') }}</th>
                        <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('department')">Department {{ sortArrow('department') }}</th>
                        <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('email')">Email {{ sortArrow('email') }}</th>
                        <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('phone')">Phone {{ sortArrow('phone') }}</th>
                        <th class="cursor-pointer px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500" @click="toggleSort('status')">Status {{ sortArrow('status') }}</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-slate-500">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    <tr v-if="loading">
                        <td colspan="7" class="px-4 py-10 text-center text-slate-400">Loading...</td>
                    </tr>
                    <tr v-else-if="!filteredStaff.length">
                        <td colspan="7" class="px-4 py-10 text-center text-slate-400">No staff match your filters.</td>
                    </tr>
                    <tr v-for="s in sortedStaff" :key="s.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                        <td class="px-4 py-3 font-mono text-xs text-slate-500 dark:text-slate-400">{{ s.employee_id }}</td>
                        <td class="px-4 py-3">
                            <button type="button" class="text-left font-medium text-slate-800 hover:text-primary-600 hover:underline dark:text-slate-100" @click="openView(s)">{{ s.name }}</button>
                        </td>
                        <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ s.department || '—' }}</td>
                        <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ s.email || '—' }}</td>
                        <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ s.phone || '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium capitalize ring-1 ring-inset" :class="statusBadgeClass(s.status)">{{ s.status }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-1">
                                <button type="button" class="btn-outline !py-1 !text-xs" @click="openView(s)">View</button>
                                <button v-if="can('people.staff.edit')" type="button" title="Edit" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-primary-600 dark:hover:bg-slate-800" @click="openEdit(s)">✎</button>
                                <button v-if="can('people.staff.delete')" type="button" title="Delete" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-rose-600 dark:hover:bg-slate-800" @click="remove(s)">🗑</button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <SlideOver :open="drawerOpen" :title="editing ? 'Edit Staff' : 'Add Staff'" wide @close="drawerOpen = false">
            <div>
                <label class="form-label">EMP code <span class="text-rose-500">*</span></label>
                <input v-model="form.employee_id" type="text" class="form-input" required />
            </div>
            <div>
                <label class="form-label">Name <span class="text-rose-500">*</span></label>
                <input v-model="form.name" type="text" class="form-input" required />
            </div>
            <div>
                <label class="form-label">Department <span class="text-rose-500">*</span></label>
                <select v-model="form.department" class="form-input" required>
                    <option value="" disabled>Select department</option>
                    <option v-for="d in departmentOptions" :key="d" :value="d">{{ d }}</option>
                </select>
                <p class="mt-1 text-xs text-slate-400">Permissions come from Settings → Roles &amp; Permissions → Departments.</p>
                <input
                    v-if="allowCustomDepartment"
                    v-model="customDepartment"
                    type="text"
                    class="form-input mt-2"
                    placeholder="Or type a new department name"
                    @change="onCustomDepartment"
                />
            </div>
            <div>
                <label class="form-label">Phone number</label>
                <input v-model="form.phone" type="tel" inputmode="tel" class="form-input" placeholder="10-digit mobile" />
            </div>
            <div>
                <label class="form-label">Email (Gmail)</label>
                <input v-model="form.email" type="email" class="form-input" placeholder="name@gmail.com" />
                <p class="mt-1 text-xs text-slate-400">Optional. When filled, it is also used to sign in to the ERP login page.</p>
            </div>
            <div>
                <label class="form-label">
                    {{ editing ? 'Password (leave blank to keep current)' : 'Password' }}
                    <span v-if="!editing && form.email.trim()" class="text-rose-500">*</span>
                </label>
                <input v-model="form.password" type="password" class="form-input" :required="!editing && !!form.email.trim()" autocomplete="new-password" />
                <p class="mt-1 text-xs text-slate-400">Needed only with an email — staff log in with that email and password.</p>
            </div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                    <label class="form-label">Basic salary (present)</label>
                    <input v-model="form.salary" type="number" min="0" step="0.01" class="form-input" placeholder="₹" />
                    <p v-if="Number(profile.increment_salary) > 0" class="mt-1 text-xs text-slate-500">
                        Total salary: ₹{{ (Number(form.salary || 0) + Number(profile.increment_salary || 0)).toLocaleString('en-IN') }} (basic + increment)
                    </p>
                </div>
                <div>
                    <label class="form-label">Status</label>
                    <select v-model="form.status" class="form-input">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
                <EmployeeProfileFormFields :profile="profile" type="staff" />
            </div>
            <template #footer>
                <button type="button" class="btn-outline" @click="drawerOpen = false">Cancel</button>
                <button type="button" class="btn-primary" :disabled="saving" @click="save">{{ saving ? 'Saving...' : 'Save' }}</button>
            </template>
        </SlideOver>

        <EmployeeProfileModal
            :open="viewOpen"
            :person="viewTarget"
            type="staff"
            :can-edit="can('people.staff.edit')"
            @close="viewOpen = false"
            @edit="(s) => { viewOpen = false; openEdit(s); }"
        />
    </div>
</template>

<script setup>
import { computed, reactive, ref } from 'vue';
import Breadcrumb from '../../components/common/Breadcrumb.vue';
import FilterBar from '../../components/common/FilterBar.vue';
import StatCard from '../../components/common/StatCard.vue';
import SlideOver from '../../components/common/SlideOver.vue';
import EmployeeProfileFormFields from '../../components/people/EmployeeProfileFormFields.vue';
import EmployeeProfileModal from '../../components/people/EmployeeProfileModal.vue';
import { emptyProfile, profileFromFields } from '../../utils/customFields';
import { downloadStaffProfiles } from '../../utils/downloadExport';
import { invalidatePeopleLookups } from '../../api/people';
import client from '../../api/client';
import { statusBadgeClass } from '../../utils/colors';
import { pushToast } from '../../utils/toast';
import { usePermissions } from '../../composables/usePermissions';

const { can } = usePermissions();

const filters = [
    { key: 'search', label: 'Search', type: 'search' },
    { key: 'status', label: 'Status', type: 'select', options: ['Active', 'Inactive'] },
];

const loading = ref(true);
const saving = ref(false);
const staff = ref([]);
const departmentOptions = ref([]);
const customDepartment = ref('');
const allowCustomDepartment = ref(true);
const filterValues = reactive({});
const drawerOpen = ref(false);
const editing = ref(null);

const form = reactive({ employee_id: '', name: '', department: '', phone: '', email: '', password: '', status: 'active', salary: '' });
const profile = reactive(emptyProfile());

const viewOpen = ref(false);
const viewTarget = ref(null);

function openView(member) {
    viewTarget.value = member;
    viewOpen.value = true;
}

const exportingProfiles = ref(false);

async function exportProfiles() {
    exportingProfiles.value = true;
    try {
        await downloadStaffProfiles({ type: 'staff' });
    } catch (err) {
        pushToast(err?.response?.status === 403 ? 'You do not have permission to export profiles (Salary Sheet → Export).' : 'Could not export profiles.', 'error');
    } finally {
        exportingProfiles.value = false;
    }
}

const filteredStaff = computed(() =>
    staff.value.filter((s) => {
        if (filterValues.search && !`${s.name} ${s.employee_id} ${s.department || ''} ${s.email || ''} ${s.phone || ''}`.toLowerCase().includes(filterValues.search.toLowerCase())) return false;
        if (filterValues.status && s.status !== filterValues.status.toLowerCase()) return false;
        return true;
    }),
);

const sortKey = ref('name');
const sortDir = ref('asc');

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

const sortedStaff = computed(() => {
    return [...filteredStaff.value].sort((a, b) => {
        let av = a[sortKey.value];
        let bv = b[sortKey.value];
        av = av ?? '';
        bv = bv ?? '';
        if (typeof av === 'string') av = av.toLowerCase();
        if (typeof bv === 'string') bv = bv.toLowerCase();
        if (av < bv) return sortDir.value === 'asc' ? -1 : 1;
        if (av > bv) return sortDir.value === 'asc' ? 1 : -1;
        return 0;
    });
});

function onCustomDepartment() {
    const name = customDepartment.value.trim();
    if (!name) return;
    if (!departmentOptions.value.includes(name)) {
        departmentOptions.value = [...departmentOptions.value, name].sort((a, b) => a.localeCompare(b));
    }
    form.department = name;
}

async function loadDepartments() {
    try {
        const { data } = await client.get('/settings/departments/suggestions');
        departmentOptions.value = Array.isArray(data) ? data : [];
    } catch {
        departmentOptions.value = [];
    }
}

async function load() {
    loading.value = true;
    try {
        const { data } = await client.get('/people/staff');
        staff.value = Array.isArray(data) ? data : (data.data || []);
    } catch {
        staff.value = [];
        pushToast('You do not have permission to view staff.', 'error');
    } finally {
        loading.value = false;
    }
}
load();
loadDepartments();

function openAdd() {
    editing.value = null;
    customDepartment.value = '';
    Object.assign(form, { employee_id: '', name: '', department: departmentOptions.value[0] || '', phone: '', email: '', password: '', status: 'active', salary: '' });
    Object.assign(profile, emptyProfile());
    drawerOpen.value = true;
}

function openEdit(member) {
    editing.value = member;
    customDepartment.value = '';
    Object.assign(form, {
        employee_id: member.employee_id,
        name: member.name,
        department: member.department || '',
        phone: member.phone || '',
        email: member.email || '',
        password: '',
        status: member.status,
        salary: member.salary ?? '',
    });
    Object.assign(profile, profileFromFields(member.custom_field_values));
    if (member.department && !departmentOptions.value.includes(member.department)) {
        departmentOptions.value = [...departmentOptions.value, member.department];
    }
    drawerOpen.value = true;
}

async function save() {
    if (!form.department?.trim()) {
        pushToast('Department is required.', 'error');
        return;
    }
    if (!editing.value && form.email?.trim() && !form.password) {
        pushToast('Password is required with an email so the staff member can log in.', 'error');
        return;
    }
    saving.value = true;
    try {
        const payload = { ...form, salary: form.salary === '' ? null : form.salary, profile: { ...profile } };
        if (editing.value && !payload.password) {
            delete payload.password;
        }
        if (editing.value) {
            await client.put(`/people/staff/${editing.value.id}`, payload);
            pushToast('Staff updated.', 'success');
        } else {
            await client.post('/people/staff', payload);
            pushToast('Staff added. They can sign in with their email and password.', 'success');
        }
        drawerOpen.value = false;
        invalidatePeopleLookups();
        await load();
        await loadDepartments();
    } catch (e) {
        const msg = e?.response?.data?.message
            || (e?.response?.data?.errors && Object.values(e.response.data.errors).flat()[0])
            || 'Could not save staff.';
        pushToast(msg, 'error');
    } finally {
        saving.value = false;
    }
}

async function remove(member) {
    staff.value = staff.value.filter((s) => s.id !== member.id);
    await client.delete(`/people/staff/${member.id}`);
    invalidatePeopleLookups();
    pushToast(`Staff "${member.name}" deleted.`, 'success');
}
</script>
