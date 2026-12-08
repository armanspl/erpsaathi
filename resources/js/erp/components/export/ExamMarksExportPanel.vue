<template>
    <p v-if="loading" class="py-6 text-center text-sm text-slate-400">Loading exams…</p>
    <p v-else-if="!terms.length" class="py-6 text-center text-sm text-slate-400">
        No exams in {{ session?.name || 'this session' }}. Pick another session at the top of the page.
    </p>
    <div v-else class="space-y-4">
        <div>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                    Exams <span class="font-normal text-slate-400">· {{ session?.name }} · {{ examIds.length }} selected</span>
                </p>
                <div class="flex gap-2">
                    <button type="button" class="btn-outline !py-1 !text-xs" @click="examIds = allExams.map((e) => e.id)">Select all</button>
                    <button type="button" class="btn-outline !py-1 !text-xs" @click="examIds = []">Clear</button>
                </div>
            </div>
            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                <fieldset v-for="t in terms" :key="t.term" class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                    <legend class="px-1 text-xs font-semibold text-slate-500">Term {{ t.term }}</legend>
                    <label v-for="e in t.exams" :key="e.id" class="flex cursor-pointer items-center gap-2 py-1 text-sm text-slate-700 dark:text-slate-200">
                        <input v-model="examIds" type="checkbox" :value="e.id" class="rounded border-slate-300" />
                        <span class="min-w-0 flex-1">{{ e.name }}</span>
                        <span class="text-xs" :class="e.marks ? 'text-slate-400' : 'text-amber-600'">{{ e.marks ? `${e.marks.toLocaleString('en-IN')} marks` : 'No marks yet' }}</span>
                    </label>
                </fieldset>
            </div>
        </div>

        <div class="grid items-end gap-3 sm:grid-cols-2">
            <div>
                <label class="form-label" for="exam-marks-class">Class</label>
                <select id="exam-marks-class" v-model="classId" class="form-input">
                    <option :value="null">All classes</option>
                    <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </div>
            <label class="flex cursor-pointer items-center gap-2 pb-2.5 text-sm text-slate-700 dark:text-slate-200">
                <input v-model="grades" type="checkbox" class="rounded border-slate-300" />
                Include co-scholastic grades sheet
            </label>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="button" class="btn-primary" :disabled="exporting || !examIds.length" @click="submit">
                {{ exporting ? 'Exporting…' : 'Export Excel' }}
            </button>
            <p class="text-xs" :class="examIds.length ? 'text-slate-400' : 'text-rose-500'">{{ hint }}</p>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import client from '../../api/client';
import { erpStore } from '../../store';

/** Import / Export › Exam Marks Export: pick the exams, class and grades sheet. */
defineProps({ exporting: { type: Boolean, default: false } });
const emit = defineEmits(['export']);

const loading = ref(true);
const session = ref(null);
const terms = ref([]);
const classes = ref([]);
const examIds = ref([]);
const classId = ref(null);
const grades = ref(true);

const allExams = computed(() => terms.value.flatMap((t) => t.exams));
const hint = computed(() => {
    if (!examIds.value.length) return 'Select at least one exam.';
    const files = terms.value.filter((t) => t.exams.some((e) => examIds.value.includes(e.id))).length;
    return files > 1 ? 'Downloads a zip with one Excel file per term.' : 'Downloads one Excel file.';
});

async function load() {
    loading.value = true;
    try {
        const { data } = await client.get('/import-export/export/exam-marks/options');
        session.value = data.session;
        terms.value = data.terms || [];
        classes.value = data.classes || [];
        examIds.value = allExams.value.filter((e) => e.marks).map((e) => e.id);
    } catch {
        terms.value = [];
    } finally {
        loading.value = false;
    }
}

function submit() {
    emit('export', {
        academic_session_id: session.value?.id,
        exam_ids: examIds.value,
        school_class_id: classId.value,
        grades: grades.value ? 1 : 0,
    });
}

watch(() => erpStore.currentSession, load);
onMounted(load);
</script>
