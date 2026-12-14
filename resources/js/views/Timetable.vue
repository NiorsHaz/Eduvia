<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Select from 'primevue/select';
import SelectButton from 'primevue/selectbutton';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import DatePicker from 'primevue/datepicker';
import Message from 'primevue/message';
import { useToast } from 'primevue/usetoast';
import { api, firstError } from '../api';
import { auth, can } from '../stores/auth';
import { lookups, className, staffName, subjectLabel } from '../stores/lookups';
import { localeCode } from '../lib/format';

const toast = useToast();
const dayNames = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
const classId = ref(null);
const staffId = ref(null);
const myStaffId = computed(() => auth.user?.staff_id || null);
// A teacher opens on their own week; everyone else opens on the whole school.
const isTeacher = computed(() => !!myStaffId.value && (auth.user?.roles || []).includes('teacher'));
const scope = ref(isTeacher.value ? 'mine' : 'all');
const scopeOptions = [
    { label: 'Mon emploi du temps', value: 'mine' },
    { label: "Tout l'établissement", value: 'all' },
];
const mineOnly = computed(() => isTeacher.value && scope.value === 'mine');
const entries = ref([]);
const assignments = ref([]);
let assignmentsFor = null;
const loading = ref(false);
const dialog = ref(false);
const exceptionDialog = ref(false);
const saving = ref(false);
const error = ref('');
const form = ref({});
const exceptionForm = ref({});
const selectedEntry = ref(null);

// The timetable repeats weekly, so a board left open overnight has to pick up the new day.
const now = ref(new Date());

function syncToday() {
    now.value = new Date();
}

function onVisibilityChange() {
    if (!document.hidden) syncToday();
}

const classOptions = computed(() => lookups.classes.map((c) => ({ label: className(c.id), value: c.id })));
const teachers = computed(() => lookups.staff.filter((s) => s.staff_type === 'teacher'));
const teacherOptions = computed(() => teachers.value.map((t) => ({ label: `${t.first_name} ${t.last_name}`, value: t.id })));
const byDay = computed(() => {
    const map = {};
    for (let day = 1; day <= 5; day++) map[day] = [];
    entries.value.forEach((entry) => {
        if (!map[entry.day_of_week]) map[entry.day_of_week] = [];
        map[entry.day_of_week].push(entry);
    });
    Object.values(map).forEach((list) => list.sort((a, b) => a.start_time.localeCompare(b.start_time) || a.class_id - b.class_id));
    return map;
});

const shortDays = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
const accents = ['#a35bd8', '#e8892b', '#3b6ef6', '#00976a', '#d92d4b', '#0f9ba8', '#c2187f', '#6b7a99'];

const formatDate = (date, options) => date.toLocaleDateString(localeCode(), options);

// Colours follow the subject itself, so filtering the board never repaints a subject.
const subjectAccents = computed(() => {
    const map = new Map();
    const ids = [...new Set(lookups.subjects.map((subject) => subject.id))].sort((a, b) => a - b);
    ids.forEach((id, index) => map.set(id, accents[index % accents.length]));
    return map;
});

function accentFor(subjectId) {
    return subjectAccents.value.get(subjectId) || accents[0];
}

// The board shows the dates of the running week.
const weekDates = computed(() => {
    const today = now.value;
    const monday = new Date(today.getFullYear(), today.getMonth(), today.getDate() - ((today.getDay() + 6) % 7));
    return Array.from({ length: 7 }, (_, i) => new Date(monday.getFullYear(), monday.getMonth(), monday.getDate() + i));
});
const days = computed(() => (entries.value.some((entry) => entry.day_of_week === 6) ? [1, 2, 3, 4, 5, 6] : [1, 2, 3, 4, 5]));
const todayDow = computed(() => now.value.getDay() || 7);
const weekLabel = computed(() => {
    const list = weekDates.value.slice(0, days.value.length);
    if (!list.length) return '';
    const first = list[0];
    const last = list[list.length - 1];
    const start = first.getMonth() === last.getMonth() ? String(first.getDate()) : formatDate(first, { day: 'numeric', month: 'short' });
    return `${start} – ${formatDate(last, { day: 'numeric', month: 'long', year: 'numeric' })}`;
});
const legend = computed(() => {
    const present = [...new Set(entries.value.map((entry) => entry.subject_id))].sort((a, b) => a - b);
    return present.map((id) => ({ id, label: subjectLabel(id), color: accentFor(id) }));
});

function dayNumber(day) {
    return weekDates.value[day - 1]?.getDate();
}

async function load() {
    loading.value = true;
    try {
        entries.value = await api.get('/timetable', {
            class_id: mineOnly.value ? undefined : classId.value || undefined,
            staff_id: mineOnly.value ? myStaffId.value : staffId.value || undefined,
        });
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 4000 });
    } finally {
        loading.value = false;
    }
}

async function assignmentsForClass(cid) {
    if (!cid) return [];
    if (assignmentsFor === cid) return assignments.value;
    try {
        const detail = await api.get(`/classes/${cid}`);
        assignments.value = detail.subjects || [];
        assignmentsFor = cid;
    } catch (e) {
        assignments.value = [];
    }
    return assignments.value;
}

function applyAssignment(assignment) {
    form.value.subject_id = assignment?.subject_id ?? lookups.subjects[0]?.id ?? null;
    form.value.staff_id = assignment?.staff_id ?? teachers.value[0]?.id ?? null;
}

async function openNew(day = 1) {
    error.value = '';
    assignmentsFor = null;
    form.value = {
        academic_year_id: lookups.years.find((y) => y.is_current)?.id,
        class_id: classId.value || lookups.classes[0]?.id,
        subject_id: null,
        staff_id: null,
        room_id: null,
        day_of_week: day,
        start_time: '08:00',
        end_time: '10:00',
        valid_from: new Date(),
        valid_to: null,
    };
    const list = await assignmentsForClass(form.value.class_id);
    applyAssignment(list[0]);
    dialog.value = true;
}

async function onClassChange(cid) {
    if (!dialog.value) return;
    const list = await assignmentsForClass(cid);
    applyAssignment(list[0]);
}

function onSubjectChange(subjectId) {
    const assignment = assignments.value.find((a) => a.subject_id === subjectId);
    if (assignment) form.value.staff_id = assignment.staff_id;
}

async function save() {
    saving.value = true;
    error.value = '';
    try {
        const payload = { ...form.value };
        ['valid_from', 'valid_to'].forEach((key) => {
            if (payload[key] instanceof Date) payload[key] = payload[key].toISOString().slice(0, 10);
            if (payload[key] === '') payload[key] = null;
        });
        await api.post('/timetable', payload);
        toast.add({ severity: 'success', summary: 'Créneau ajouté', life: 2000 });
        dialog.value = false;
        await load();
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

async function remove(entry) {
    if (!window.confirm('Supprimer ce créneau ?')) return;
    try {
        await api.delete(`/timetable/${entry.id}`);
        await load();
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 4000 });
    }
}

function openException(entry) {
    error.value = '';
    selectedEntry.value = entry;
    exceptionForm.value = { exception_date: new Date(), type: 'substitute', substitute_staff_id: null, reason: '' };
    exceptionDialog.value = true;
}

async function saveException() {
    saving.value = true;
    error.value = '';
    try {
        const payload = { ...exceptionForm.value };
        if (payload.exception_date instanceof Date) payload.exception_date = payload.exception_date.toISOString().slice(0, 10);
        await api.post(`/timetable/${selectedEntry.value.id}/exceptions`, payload);
        toast.add({ severity: 'success', summary: 'Exception enregistrée', life: 2000 });
        exceptionDialog.value = false;
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

onMounted(() => {
    load();
    window.addEventListener('focus', syncToday);
    document.addEventListener('visibilitychange', onVisibilityChange);
});

onBeforeUnmount(() => {
    window.removeEventListener('focus', syncToday);
    document.removeEventListener('visibilitychange', onVisibilityChange);
});

watch([classId, staffId, scope], load);
</script>

<template>
    <div class="page">
        <div class="page-head">
            <div class="head-text">
                <h1>Emploi du temps</h1>
                <p v-if="mineOnly">Votre semaine de cours. Passez à la vue de l’établissement pour consulter les autres emplois du temps.</p>
                <p v-else>Un enseignant, une classe ou une salle ne peut pas être réservé deux fois au même moment.</p>
            </div>
            <div class="page-actions">
                <SelectButton v-if="isTeacher" v-model="scope" class="filter-scope" :options="scopeOptions" optionLabel="label" optionValue="value" :allowEmpty="false" />
                <template v-if="!mineOnly">
                    <Select v-model="classId" class="filter-select" :options="classOptions" optionLabel="label" optionValue="value" placeholder="Toutes les classes" showClear />
                    <Select v-model="staffId" class="filter-select wide" :options="teacherOptions" optionLabel="label" optionValue="value" placeholder="Tous les enseignants" showClear />
                </template>
                <Button v-if="can('timetable.manage')" label="Nouveau créneau" icon="pi pi-plus" size="small" @click="openNew(1)" />
            </div>
        </div>

        <div class="card cal-card">
            <div class="cal-top">
                <div class="cal-range">
                    <i class="pi pi-calendar" aria-hidden="true"></i>
                    <span class="mono">{{ weekLabel }}</span>
                </div>
                <span class="cal-count">{{ entries.length }} créneau{{ entries.length > 1 ? 'x' : '' }}</span>
            </div>
            <div v-if="legend.length" class="cal-legend">
                <span v-for="item in legend" :key="item.id" class="legend-item">
                    <i class="legend-dot" :style="{ background: item.color }" aria-hidden="true"></i>{{ item.label }}
                </span>
            </div>
            <div v-if="loading" class="empty">Chargement…</div>
            <div v-else class="cal-scroll">
                <div class="week" :class="{ 'six-days': days.length === 6 }">
                    <div v-for="day in days" :key="day" class="day-col" :class="{ today: day === todayDow }">
                        <div class="day-head">
                            <span class="cal-dow">{{ shortDays[day - 1] }}</span>
                            <span class="cal-date">{{ dayNumber(day) }}</span>
                        </div>
                        <div class="cal-body">
                            <article
                                v-for="entry in byDay[day]"
                                :key="entry.id"
                                class="event"
                                :style="{ '--accent': accentFor(entry.subject_id) }"
                            >
                                <div class="event-title">{{ subjectLabel(entry.subject_id) }}</div>
                                <div class="event-meta">
                                    <span class="mono"><i class="pi pi-clock" aria-hidden="true"></i>{{ entry.start_time.slice(0, 5) }} – {{ entry.end_time.slice(0, 5) }}</span>
                                    <span v-if="entry.room"><i class="pi pi-map-marker" aria-hidden="true"></i>{{ entry.room.name }}</span>
                                </div>
                                <div class="event-foot">
                                    <span v-if="!classId || mineOnly" class="event-chip">{{ entry.classroom?.level?.code }} {{ entry.classroom?.name }}</span>
                                    <span v-else class="event-teacher">{{ staffName(entry.staff_id) }}</span>
                                    <div v-if="can('timetable.manage')" class="event-actions">
                                        <Button icon="pi pi-calendar-plus" text rounded size="small" aria-label="Exception" @click="openException(entry)" />
                                        <Button icon="pi pi-trash" text rounded size="small" severity="danger" aria-label="Supprimer" @click="remove(entry)" />
                                    </div>
                                </div>
                            </article>
                            <Button
                                v-if="can('timetable.manage')"
                                label="Ajouter"
                                icon="pi pi-plus"
                                text
                                size="small"
                                class="add-slot"
                                @click="openNew(day)"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <Dialog v-model:visible="dialog" modal header="Nouveau créneau" :style="{ width: 'min(620px, calc(100vw - 32px))' }">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <div class="form-grid">
                <div class="field"><label>Classe *</label>
                    <Select v-model="form.class_id" :options="classOptions" optionLabel="label" optionValue="value" fluid @change="onClassChange(form.class_id)" />
                </div>
                <div class="field"><label>Matière *</label>
                    <Select v-model="form.subject_id" :options="lookups.subjects" optionLabel="name" optionValue="id" filter fluid @change="onSubjectChange(form.subject_id)" />
                </div>
                <div class="field"><label>Enseignant *</label>
                    <Select v-model="form.staff_id" :options="teacherOptions" optionLabel="label" optionValue="value" filter fluid />
                </div>
                <div class="field"><label>Jour *</label>
                    <Select v-model="form.day_of_week" :options="[1,2,3,4,5,6].map((d) => ({ label: dayNames[d-1], value: d }))" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field"><label>Salle</label>
                    <Select v-model="form.room_id" :options="lookups.rooms" optionLabel="name" optionValue="id" showClear fluid />
                </div>
                <div class="field"><label>Début (HH:MM) *</label><InputText v-model="form.start_time" placeholder="08:00" /></div>
                <div class="field"><label>Fin (HH:MM) *</label><InputText v-model="form.end_time" placeholder="10:00" /></div>
                <div class="field"><label>Valable à partir du *</label><DatePicker v-model="form.valid_from" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>Jusqu’au</label><DatePicker v-model="form.valid_to" dateFormat="dd/mm/yy" showIcon fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="dialog = false" />
                <Button label="Créer" icon="pi pi-check" :loading="saving" @click="save" />
            </template>
        </Dialog>

        <Dialog v-model:visible="exceptionDialog" modal header="Exception ponctuelle" :style="{ width: 'min(520px, calc(100vw - 32px))' }">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <div class="form-grid">
                <div class="field"><label>Date *</label><DatePicker v-model="exceptionForm.exception_date" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>Type *</label>
                    <Select v-model="exceptionForm.type" :options="[{label:'Annulé',value:'cancelled'},{label:'Remplaçant',value:'substitute'},{label:'Changement de salle',value:'room_change'}]" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field" v-if="exceptionForm.type === 'substitute'"><label>Remplaçant *</label>
                    <Select v-model="exceptionForm.substitute_staff_id" :options="lookups.staff" optionLabel="first_name" optionValue="id" filter fluid />
                </div>
                <div class="field" v-if="exceptionForm.type === 'room_change'"><label>Nouvelle salle *</label>
                    <Select v-model="exceptionForm.substitute_room_id" :options="lookups.rooms" optionLabel="name" optionValue="id" fluid />
                </div>
                <div class="field span-2"><label>Motif</label><InputText v-model="exceptionForm.reason" /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="exceptionDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveException" />
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.cal-card { padding: 0; overflow: hidden; }

.head-text { min-width: 0; }
.page-actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; flex: 1 1 auto; min-width: 0; }
.filter-select { min-width: 190px; }
.filter-select.wide { min-width: 210px; }

.cal-top {
    display: flex; align-items: center; justify-content: space-between; gap: 10px 16px;
    flex-wrap: wrap; padding: 13px 16px; border-bottom: 1px solid var(--line);
}
.cal-range {
    display: inline-flex; align-items: center; gap: 8px;
    background: var(--sunken); border: 1px solid var(--line); border-radius: 999px;
    padding: 5px 12px; font-size: 12.5px; font-weight: 600; color: var(--ink-soft);
}
.cal-range .pi { font-size: 11px; color: var(--brand); }
.cal-count { font-size: 11.5px; font-weight: 600; color: var(--faint); }
.cal-legend {
    display: flex; flex-wrap: wrap; gap: 6px 16px;
    padding: 9px 16px; border-bottom: 1px solid var(--line); background: #fcfcfe;
}
.legend-item { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; color: var(--muted); }
.legend-dot { width: 7px; height: 7px; border-radius: 999px; display: inline-block; flex: none; }

.cal-scroll { overflow-x: auto; }
.week { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); min-width: 750px; }
.week.six-days { grid-template-columns: repeat(6, minmax(0, 1fr)); min-width: 900px; }

.day-col { display: flex; flex-direction: column; min-height: 320px; border-right: 1px solid var(--line); }
.day-col:last-child { border-right: none; }
.day-col.today { background: #fbfcff; }

.day-head {
    display: flex; flex-direction: column; gap: 3px;
    padding: 11px 14px 10px; border-bottom: 1px solid var(--line);
}
.cal-dow { font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); }
.cal-date { font-size: 13.5px; font-weight: 700; color: var(--ink-soft); font-variant-numeric: tabular-nums; }
.today .cal-date {
    background: var(--brand); color: #fff; border-radius: 999px;
    width: 22px; height: 22px; display: inline-flex; align-items: center; justify-content: center;
    font-size: 11.5px; margin-top: 1px;
}

.cal-body { display: flex; flex-direction: column; flex: 1; padding: 9px 0 0; }

.event {
    position: relative; margin: 0 9px 8px; padding: 10px 11px 8px;
    background: #fff; border: 1px solid var(--line); border-radius: 10px;
    box-shadow: 0 1px 2px rgba(22, 31, 56, .04);
    transition: box-shadow .18s ease, transform .18s ease, border-color .18s ease;
}
.event::before {
    content: ''; display: block; width: 26px; height: 3px; border-radius: 999px;
    background: var(--accent); margin-bottom: 8px;
}
.event:hover { transform: translateY(-1px); border-color: var(--line-strong); box-shadow: var(--shadow-lift); }
.event-title { font-size: 12.5px; font-weight: 650; line-height: 1.35; color: var(--ink); }
.event-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; margin-top: 6px; font-size: 11px; color: var(--muted); }
.event-meta .pi { font-size: 9.5px; margin-right: 4px; color: var(--faint); }
.event-foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 8px; min-height: 20px; }
.event-chip {
    font-size: 10.5px; font-weight: 700; border-radius: 6px; padding: 2px 7px;
    background: var(--brand-soft); color: var(--brand-strong); white-space: nowrap;
}
.event-teacher { font-size: 10.5px; font-weight: 600; color: var(--faint); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.event-actions { display: flex; margin-left: auto; }
.event-actions :deep(.p-button) { width: 24px; height: 24px; padding: 0; }
.event-actions :deep(.p-button .p-button-icon) { font-size: 11px; }

.add-slot {
    margin: auto 9px 9px; font-size: 11.5px; color: var(--muted);
    border: 1px dashed var(--line-strong); border-radius: 9px; justify-content: center;
}
.add-slot:hover { color: var(--brand-strong); border-color: var(--brand); background: var(--brand-soft); }

.mb { margin-bottom: 12px; }

/* Tablets: keep the week side by side, just tighter columns. */
@media (max-width: 1200px) {
    .week { min-width: 620px; }
    .week.six-days { min-width: 740px; }
    .event { padding: 9px 9px 7px; }
    .event-title { font-size: 12px; }
    .event-meta { font-size: 10.5px; gap: 3px 8px; }
    .event-meta > span { white-space: nowrap; }
    .event-chip, .event-teacher { font-size: 10px; }
}

/* Phones: the week becomes a day-by-day agenda instead of six squeezed columns. */
@media (max-width: 760px) {
    .page-actions { width: 100%; }
    .filter-select, .filter-select.wide, .filter-scope { width: 100%; min-width: 0; }
    .filter-scope :deep(.p-togglebutton) { flex: 1; justify-content: center; }
    .page-actions :deep(.p-button) { width: 100%; justify-content: center; }

    .week, .week.six-days { grid-template-columns: 1fr; min-width: 0; }
    .day-col { min-height: 0; border-right: none; border-bottom: 1px solid var(--line); }
    .day-col:last-child { border-bottom: none; }
    .day-col.today { background: var(--brand-soft); }
    .day-head { flex-direction: row; align-items: center; justify-content: space-between; padding: 9px 12px; }
    .today .cal-date { margin-top: 0; }
    .cal-body { padding-top: 8px; }
    .event { margin: 0 10px 8px; padding: 10px 12px; }
    .event-title { font-size: 13px; }
    .add-slot { margin: 0 10px 10px; }
    .event-actions :deep(.p-button) { width: 30px; height: 30px; }
    .event-actions :deep(.p-button .p-button-icon) { font-size: 12px; }
    .cal-legend { gap: 4px 12px; padding: 8px 12px; }
    .cal-top { padding: 12px; }
}
</style>
