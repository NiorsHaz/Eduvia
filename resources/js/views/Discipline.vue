<script setup>
import { computed, onMounted, ref } from 'vue';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Dialog from 'primevue/dialog';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import DatePicker from 'primevue/datepicker';
import Message from 'primevue/message';
import { useToast } from 'primevue/usetoast';
import { api, firstError, getToken } from '../api';
import { can } from '../stores/auth';
import { lookups, className } from '../stores/lookups';
import { date, dateTime } from '../lib/format';

const toast = useToast();
const writable = computed(() => can('discipline.manage'));
const mayAppeal = computed(() => can('discipline.appeal'));

const tab = ref('register');

const statusLabels = {
    open: 'Ouvert',
    under_review: 'Instruction',
    decided: 'Décidé',
    appealed: 'Appel en cours',
    closed: 'Clôturé',
};

const statusClass = { open: 'warn', under_review: 'warn', decided: '', appealed: 'danger', closed: 'gray' };

const severityLabels = { 1: 'Rappel', 2: 'Avertissement', 3: 'Grave', 4: 'Critique' };
const severityClass = { 1: 'gray', 2: 'warn', 3: 'warn', 4: 'danger' };

const consequenceTypes = [
    { label: 'Entretien', value: 'conversation' },
    { label: 'Contact du tuteur', value: 'parent_contact' },
    { label: 'Retenue', value: 'detention' },
    { label: 'Mesure réparatrice', value: 'restorative' },
    { label: 'Suspension', value: 'suspension' },
    { label: 'Exclusion définitive', value: 'expulsion' },
];

const labelOf = (options, value) => options.find((option) => option.value === value)?.label || value;

const iso = (value) => {
    if (!value) return null;
    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) return null;
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const isoTime = (value) => {
    if (!value) return null;
    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) return null;
    return `${iso(d)} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}:00`;
};

/* ---- Register ------------------------------------------------------ */
const incidents = ref([]);
const registerLoading = ref(false);
const filters = ref({ q: '', class_id: null, category_id: null, status: null, term_id: null });
const statusOptions = Object.entries(statusLabels).map(([value, label]) => ({ label, value }));
const categories = ref([]);

const classOptions = computed(() => lookups.classes.map((c) => ({ label: className(c.id), value: c.id })));
const staffOptions = computed(() => lookups.staff.map((s) => ({ label: `${s.first_name} ${s.last_name}`.trim(), value: s.id })));
const categoryOptions = computed(() => categories.value.filter((c) => c.is_active).map((c) => ({ label: c.name, value: c.id })));
const termOptions = computed(() => lookups.terms.map((t) => ({ label: t.name, value: t.id })));

async function loadRegister() {
    registerLoading.value = true;
    try {
        const response = await api.get('/discipline/incidents', { per_page: 100, ...filters.value });
        incidents.value = response.data || [];
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    } finally {
        registerLoading.value = false;
    }
}

/* ---- Case ---------------------------------------------------------- */
const caseDialog = ref(false);
const detail = ref(null);
const detailLoading = ref(false);

async function openCase(incident) {
    caseDialog.value = true;
    detail.value = null;
    detailLoading.value = true;
    try {
        detail.value = await api.get(`/discipline/incidents/${incident.id}`);
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    } finally {
        detailLoading.value = false;
    }
}

async function refreshCase() {
    if (!detail.value) return;
    detail.value = await api.get(`/discipline/incidents/${detail.value.id}`);
    await loadRegister();
}

/* ---- New incident --------------------------------------------------- */
const incidentDialog = ref(false);
const incidentForm = ref({});
const incidentError = ref('');
const saving = ref(false);
const students = ref([]);

async function loadStudents() {
    if (students.value.length) return;
    try {
        const response = await api.get('/students', { per_page: 300, status: 'enrolled' });
        students.value = (response.data || []).map((student) => ({
            label: `${student.last_name} ${student.first_name} — ${student.student_number}`,
            value: student.id,
        }));
    } catch (e) {
        /* the picker stays empty; screen keeps working */
    }
}

function openIncident() {
    incidentError.value = '';
    loadStudents();
    incidentForm.value = {
        student_id: null,
        discipline_category_id: null,
        reported_by_staff_id: null,
        occurred_at: new Date(),
        location: '',
        description: '',
        witnesses: '',
        term_id: filters.value.term_id || lookups.terms.find((t) => t.data_entry_open)?.id || null,
    };
    incidentDialog.value = true;
}

async function saveIncident() {
    saving.value = true;
    incidentError.value = '';
    try {
        await api.post('/discipline/incidents', {
            ...incidentForm.value,
            occurred_at: isoTime(incidentForm.value.occurred_at) || iso(new Date()),
            location: incidentForm.value.location || null,
            witnesses: incidentForm.value.witnesses || null,
        });
        toast.add({ severity: 'success', summary: 'Dossier enregistré', life: 2500 });
        incidentDialog.value = false;
        await loadRegister();
        await loadWatchlist();
    } catch (e) {
        incidentError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

/* ---- Consequences --------------------------------------------------- */
const actionDialog = ref(false);
const actionForm = ref({});
const actionError = ref('');
const approvers = ref([]);

const needsDueProcess = computed(() => ['suspension', 'expulsion'].includes(actionForm.value.type));
const needsSecondApprover = computed(() => actionForm.value.type === 'expulsion');

function allowedConsequences() {
    const category = categories.value.find((c) => c.id === detail.value?.category_id);
    const allowed = category?.allowed_consequences || [];
    return allowed.length ? consequenceTypes.filter((option) => allowed.includes(option.value)) : consequenceTypes;
}

async function loadApprovers() {
    if (approvers.value.length) return;
    try {
        approvers.value = await api.get('/discipline/approvers');
    } catch (e) {
        approvers.value = [];
    }
}

function openAction() {
    actionError.value = '';
    loadApprovers();
    actionForm.value = {
        type: null,
        starts_on: null,
        ends_on: null,
        notice_sent_at: null,
        response_at: null,
        second_approver_id: null,
        note: '',
    };
    actionDialog.value = true;
}

async function saveAction() {
    saving.value = true;
    actionError.value = '';
    try {
        await api.post(`/discipline/incidents/${detail.value.id}/actions`, {
            type: actionForm.value.type,
            starts_on: iso(actionForm.value.starts_on),
            ends_on: iso(actionForm.value.ends_on),
            notice_sent_at: isoTime(actionForm.value.notice_sent_at),
            response_at: isoTime(actionForm.value.response_at),
            second_approver_id: needsSecondApprover.value ? actionForm.value.second_approver_id : null,
            note: actionForm.value.note || null,
        });
        toast.add({ severity: 'success', summary: 'Décision enregistrée', life: 2500 });
        actionDialog.value = false;
        await refreshCase();
    } catch (e) {
        actionError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

/* ---- Appeals -------------------------------------------------------- */
const appealDialog = ref(false);
const appealForm = ref({});
const appealActionId = ref(null);
const appealError = ref('');
const closeDialog = ref(false);
const closeForm = ref({ outcome: '' });
const closingAppeal = ref(null);
const guardians = ref([]);

async function loadGuardians() {
    if (guardians.value.length) return;
    try {
        const response = await api.get('/guardians', { per_page: 500 });
        guardians.value = (response.data || []).map((g) => ({
            label: `${g.last_name} ${g.first_name}`,
            value: g.id,
        }));
    } catch (e) {
        guardians.value = [];
    }
}

function openAppeal(action) {
    appealError.value = '';
    appealActionId.value = action.id;
    loadGuardians();
    appealForm.value = { lodged_by_guardian_id: null, lodged_at: new Date(), grounds: '' };
    appealDialog.value = true;
}

async function saveAppeal() {
    saving.value = true;
    appealError.value = '';
    try {
        await api.post(`/discipline/actions/${appealActionId.value}/appeals`, {
            lodged_by_guardian_id: appealForm.value.lodged_by_guardian_id || null,
            lodged_at: iso(appealForm.value.lodged_at),
            grounds: appealForm.value.grounds,
        });
        toast.add({ severity: 'success', summary: 'Appel enregistré', life: 2500 });
        appealDialog.value = false;
        await refreshCase();
    } catch (e) {
        appealError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

function openClose(appeal) {
    appealError.value = '';
    closingAppeal.value = appeal;
    closeForm.value = { outcome: '' };
    closeDialog.value = true;
}

async function saveClose() {
    saving.value = true;
    appealError.value = '';
    try {
        await api.post(`/discipline/appeals/${closingAppeal.value.id}/close`, {
            outcome: closeForm.value.outcome,
        });
        toast.add({ severity: 'success', summary: 'Appel tranché', life: 2500 });
        closeDialog.value = false;
        await refreshCase();
    } catch (e) {
        appealError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

/* ---- Categories ----------------------------------------------------- */
const categoryDialog = ref(false);
const categoryForm = ref({});
const categoryError = ref('');

async function loadCategories() {
    try {
        categories.value = await api.get('/discipline/categories');
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

function openCategory(category = null) {
    categoryError.value = '';
    categoryForm.value = category
        ? {
            id: category.id,
            name: category.name,
            severity: category.severity,
            allowed_consequences: [...(category.allowed_consequences || [])],
            description: category.description || '',
            is_active: category.is_active,
        }
        : { id: null, name: '', severity: 1, allowed_consequences: [], description: '', is_active: true };
    categoryDialog.value = true;
}

async function saveCategory() {
    saving.value = true;
    categoryError.value = '';
    const payload = {
        name: categoryForm.value.name,
        severity: categoryForm.value.severity,
        allowed_consequences: categoryForm.value.allowed_consequences?.length ? categoryForm.value.allowed_consequences : null,
        description: categoryForm.value.description || null,
        is_active: categoryForm.value.is_active,
    };
    try {
        if (categoryForm.value.id) {
            await api.put(`/discipline/categories/${categoryForm.value.id}`, payload);
        } else {
            await api.post('/discipline/categories', payload);
        }
        toast.add({ severity: 'success', summary: 'Catégorie enregistrée', life: 2500 });
        categoryDialog.value = false;
        await loadCategories();
    } catch (e) {
        categoryError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

/* ---- Watchlist and stats -------------------------------------------- */
const watchlist = ref({ count: 0, items: [] });
const stats = ref(null);

async function loadWatchlist() {
    try {
        watchlist.value = await api.get('/discipline/watchlist', { term_id: filters.value.term_id || undefined });
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

async function loadStats() {
    try {
        stats.value = await api.get('/discipline/stats', { term_id: filters.value.term_id || undefined });
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

function suggestCase(row) {
    tab.value = 'register';
    openIncident();
    incidentForm.value.student_id = row.student_id;
    incidentForm.value.description = `Absences non justifiées : ${row.unexcused} sur ${row.marked} appels (${row.rate} %).`;
}

/* ---- Export --------------------------------------------------------- */
async function exportCsv() {
    try {
        const query = new URLSearchParams();
        Object.entries(filters.value).forEach(([key, value]) => {
            if (value !== null && value !== '') query.append(key, value);
        });
        const qs = query.toString();
        const response = await fetch(`/api/v1/discipline/export${qs ? `?${qs}` : ''}`, {
            headers: { Authorization: `Bearer ${getToken()}`, Accept: 'text/csv' },
        });

        if (!response.ok) throw new Error('Export impossible.');

        const blob = await response.blob();
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `discipline-${iso(new Date())}.csv`;
        link.click();
        URL.revokeObjectURL(link.href);
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 4000 });
    }
}

function reload() {
    loadRegister();
    loadWatchlist();
    loadStats();
}

onMounted(() => {
    loadCategories();
    reload();
});
</script>

<template>
    <div class="page">
        <div class="page-head">
            <div>
                <h1>Discipline et vie scolaire</h1>
                <p>Signalements, mesures éducatives, procédures contradictoires et suivi des absences.</p>
            </div>
            <div class="flex gap-2 wrap">
                <Button label="Exporter" icon="pi pi-download" size="small" outlined @click="exportCsv" />
                <Button v-if="writable" label="Nouveau dossier" icon="pi pi-plus" size="small" @click="openIncident" />
            </div>
        </div>

        <Tabs v-model:value="tab">
            <TabList>
                <Tab value="register">Registre</Tab>
                <Tab value="watchlist">Absences <span v-if="watchlist.count" class="tab-badge">{{ watchlist.count }}</span></Tab>
                <Tab value="categories">Catégories</Tab>
                <Tab value="stats">Statistiques</Tab>
            </TabList>

            <TabPanels>
                <TabPanel value="register">
                    <div class="card">
                        <div class="toolbar">
                            <InputText v-model="filters.q" placeholder="Élève ou matricule" class="grow" @keyup.enter="reload" />
                            <Select v-model="filters.class_id" :options="classOptions" optionLabel="label" optionValue="value" placeholder="Toutes les classes" filter showClear style="min-width: 180px" @change="reload" />
                            <Select v-model="filters.category_id" :options="categoryOptions" optionLabel="label" optionValue="value" placeholder="Toutes les catégories" showClear style="min-width: 190px" @change="reload" />
                            <Select v-model="filters.status" :options="statusOptions" optionLabel="label" optionValue="value" placeholder="Tous les statuts" showClear style="min-width: 160px" @change="reload" />
                            <Button label="Filtrer" icon="pi pi-search" size="small" outlined @click="reload" />
                        </div>

                        <DataTable
                            :value="incidents"
                            :loading="registerLoading"
                            dataKey="id"
                            size="small"
                            stripedRows
                            selectionMode="single"
                            emptyMessage="Aucun dossier de discipline"
                            @row-click="openCase($event.data)"
                        >
                            <Column header="Date">
                                <template #body="{ data }"><span class="mono">{{ dateTime(data.occurred_at) }}</span></template>
                            </Column>
                            <Column header="Élève">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.student_name }}</div>
                                    <div class="hint mono">{{ data.student_number }}</div>
                                </template>
                            </Column>
                            <Column header="Catégorie">
                                <template #body="{ data }">
                                    <div>{{ data.category }}</div>
                                    <span class="badge" :class="severityClass[data.severity]">{{ severityLabels[data.severity] || data.severity }}</span>
                                </template>
                            </Column>
                            <Column header="Lieu">
                                <template #body="{ data }">{{ data.location || '—' }}</template>
                            </Column>
                            <Column header="Signalé par">
                                <template #body="{ data }">{{ data.reported_by || '—' }}</template>
                            </Column>
                            <Column header="Suites">
                                <template #body="{ data }">{{ data.actions_count }}</template>
                            </Column>
                            <Column header="Statut">
                                <template #body="{ data }">
                                    <span class="badge" :class="statusClass[data.status]">{{ statusLabels[data.status] || data.status }}</span>
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel value="watchlist">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Absences non justifiées ≥ {{ watchlist.threshold || 10 }} %</h3>
                            <div class="grow"></div>
                            <Select v-model="filters.term_id" :options="termOptions" optionLabel="label" optionValue="value" placeholder="Trimestre" showClear style="min-width: 170px" @change="reload" />
                        </div>
                        <DataTable :value="watchlist.items" size="small" stripedRows emptyMessage="Aucun élève au-dessus du seuil">
                            <Column header="Élève">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.student_name }}</div>
                                    <div class="hint mono">{{ data.student_number }}</div>
                                </template>
                            </Column>
                            <Column header="Appels">
                                <template #body="{ data }"><span class="mono">{{ data.marked }}</span></template>
                            </Column>
                            <Column header="Absences">
                                <template #body="{ data }"><span class="mono">{{ data.unexcused }}</span></template>
                            </Column>
                            <Column header="Taux">
                                <template #body="{ data }"><span class="badge warn">{{ data.rate }} %</span></template>
                            </Column>
                            <Column header="Dossiers ouverts">
                                <template #body="{ data }">{{ data.open_cases }}</template>
                            </Column>
                            <Column v-if="writable" header="" style="width: 170px">
                                <template #body="{ data }">
                                    <Button label="Ouvrir un dossier" size="small" text @click="suggestCase(data)" />
                                </template>
                            </Column>
                        </DataTable>
                        <p class="hint">Le seuil de 10 % d’absences non justifiées sur un trimestre ouvre un dossier de suivi plutôt que de laisser le compteur s’accumuler.</p>
                    </div>
                </TabPanel>

                <TabPanel value="categories">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Catégories et conséquences autorisées</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Nouvelle catégorie" icon="pi pi-plus" size="small" @click="openCategory()" />
                        </div>
                        <DataTable :value="categories" size="small" stripedRows emptyMessage="Aucune catégorie">
                            <Column field="name" header="Catégorie" />
                            <Column header="Gravité">
                                <template #body="{ data }">
                                    <span class="badge" :class="severityClass[data.severity]">{{ severityLabels[data.severity] || data.severity }}</span>
                                </template>
                            </Column>
                            <Column header="Conséquences autorisées">
                                <template #body="{ data }">
                                    <span v-for="type in data.allowed_consequences" :key="type" class="badge gray" style="margin-right: 4px">
                                        {{ labelOf(consequenceTypes, type) }}
                                    </span>
                                    <span v-if="!data.allowed_consequences?.length" class="muted">Toutes</span>
                                </template>
                            </Column>
                            <Column header="Dossiers">
                                <template #body="{ data }">{{ data.incidents_count }}</template>
                            </Column>
                            <Column header="État">
                                <template #body="{ data }">
                                    <span class="badge" :class="data.is_active ? '' : 'gray'">{{ data.is_active ? 'Active' : 'Inactive' }}</span>
                                </template>
                            </Column>
                            <Column v-if="writable" header="" style="width: 90px">
                                <template #body="{ data }">
                                    <Button label="Modifier" size="small" text @click="openCategory(data)" />
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel value="stats">
                    <div class="grid cols-2">
                        <div class="card">
                            <h3 class="section-title">Par catégorie</h3>
                            <DataTable :value="stats?.by_category || []" size="small" stripedRows emptyMessage="Aucun dossier sur la période">
                                <Column field="name" header="Catégorie" />
                                <Column header="Gravité">
                                    <template #body="{ data }">
                                        <span class="badge" :class="severityClass[data.severity]">{{ severityLabels[data.severity] || data.severity }}</span>
                                    </template>
                                </Column>
                                <Column field="total" header="Dossiers" />
                            </DataTable>
                        </div>
                        <div class="card">
                            <h3 class="section-title">Par classe</h3>
                            <DataTable :value="stats?.by_class || []" size="small" stripedRows emptyMessage="Aucun dossier sur la période">
                                <Column field="name" header="Classe" />
                                <Column field="total" header="Dossiers" />
                            </DataTable>
                            <div class="hint" style="margin-top: 10px">Total de la période : {{ stats?.total ?? 0 }} dossier(s).</div>
                        </div>
                    </div>
                    <div class="card" style="margin-top: 14px">
                        <h3 class="section-title">Conséquences décidées</h3>
                        <div class="flex gap-2 wrap">
                            <span v-for="(value, key) in stats?.consequences || {}" :key="key" class="badge gray">
                                {{ labelOf(consequenceTypes, key) }} · {{ value }}
                            </span>
                            <span v-if="!Object.keys(stats?.consequences || {}).length" class="muted">Aucune conséquence décidée sur la période.</span>
                        </div>
                    </div>
                </TabPanel>
            </TabPanels>
        </Tabs>

        <!-- Case page -->
        <Dialog v-model:visible="caseDialog" modal :header="detail ? `Dossier — ${detail.student_name}` : 'Dossier'" :style="{ width: '860px' }">
            <div v-if="detailLoading" class="hint">Chargement…</div>
            <div v-else-if="detail">
                <div class="flex justify-between items-center wrap gap-2" style="margin-bottom: 10px">
                    <div>
                        <div class="strong">{{ detail.category }} · <span class="badge" :class="severityClass[detail.severity]">{{ severityLabels[detail.severity] }}</span></div>
                        <div class="hint">{{ dateTime(detail.occurred_at) }} · {{ detail.location || 'Lieu non précisé' }} · signalé par {{ detail.reported_by || '—' }}</div>
                    </div>
                    <div class="flex gap-2 items-center">
                        <span class="badge" :class="statusClass[detail.status]">{{ statusLabels[detail.status] }}</span>
                        <Button v-if="writable" label="Conséquence" icon="pi pi-gavel" size="small" @click="openAction" />
                    </div>
                </div>

                <div class="case-block">
                    <div class="stat-label">Faits</div>
                    <p>{{ detail.description }}</p>
                    <p v-if="detail.witnesses" class="hint">Témoins : {{ detail.witnesses }}</p>
                </div>

                <div class="case-block">
                    <div class="stat-label">Décisions</div>
                    <DataTable :value="detail.actions" size="small" stripedRows emptyMessage="Aucune conséquence décidée">
                        <Column header="Mesure">
                            <template #body="{ data }">{{ labelOf(consequenceTypes, data.type) }}</template>
                        </Column>
                        <Column header="Période">
                            <template #body="{ data }">
                                <span class="mono">{{ data.starts_on ? date(data.starts_on) : '—' }}</span>
                                <span v-if="data.ends_on"> → <span class="mono">{{ date(data.ends_on) }}</span></span>
                            </template>
                        </Column>
                        <Column header="Procédure">
                            <template #body="{ data }">
                                <div class="hint">Notification : {{ data.notice_sent_at ? dateTime(data.notice_sent_at) : '—' }}</div>
                                <div class="hint">Réponse : {{ data.response_at ? dateTime(data.response_at) : '—' }}</div>
                                <div v-if="data.second_approver" class="hint">Second approbateur : {{ data.second_approver }}</div>
                            </template>
                        </Column>
                        <Column header="Décidé par">
                            <template #body="{ data }">
                                <div>{{ data.decided_by || '—' }}</div>
                                <div class="hint">{{ data.decided_at ? dateTime(data.decided_at) : '' }}</div>
                            </template>
                        </Column>
                        <Column v-if="mayAppeal" header="" style="width: 110px">
                            <template #body="{ data }">
                                <Button label="Appel" size="small" text @click="openAppeal(data)" />
                            </template>
                        </Column>
                    </DataTable>
                </div>

                <div v-if="detail.actions?.some((a) => a.appeals?.length)" class="case-block">
                    <div class="stat-label">Appels</div>
                    <div v-for="action in detail.actions.filter((a) => a.appeals?.length)" :key="action.id">
                        <div v-for="appeal in action.appeals" :key="appeal.id" class="appeal">
                            <div class="flex justify-between items-center gap-2">
                                <div>
                                    <strong>Appel du {{ date(appeal.lodged_at) }}</strong>
                                    <span class="hint"> · {{ appeal.guardian || 'Tuteur non précisé' }}</span>
                                </div>
                                <span v-if="appeal.open" class="badge warn">En cours</span>
                                <span v-else class="badge gray">Tranché</span>
                            </div>
                            <p class="hint">Motifs : {{ appeal.grounds }}</p>
                            <p v-if="appeal.outcome">Décision : {{ appeal.outcome }} <span class="hint">— {{ appeal.decided_by }}, {{ dateTime(appeal.decided_at) }}</span></p>
                            <Button v-if="appeal.open && mayAppeal" label="Trancher l’appel" size="small" outlined @click="openClose(appeal)" />
                        </div>
                    </div>
                </div>

                <div class="case-block">
                    <div class="stat-label">Chronologie</div>
                    <div class="timeline">
                        <div v-for="(entry, index) in detail.timeline" :key="index" class="timeline-row">
                            <span class="timeline-dot" :class="entry.kind"></span>
                            <div>
                                <div class="small"><strong>{{ entry.title }}</strong> <span class="hint">— {{ entry.at ? (entry.kind.startsWith('appeal') && entry.at.endsWith('00:00:00') ? date(entry.at) : dateTime(entry.at)) : '' }}</span></div>
                                <div v-if="entry.detail" class="hint">{{ entry.detail }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </Dialog>

        <!-- New incident -->
        <Dialog v-model:visible="incidentDialog" modal header="Nouveau dossier" :style="{ width: '620px' }">
            <Message v-if="incidentError" severity="error" :closable="false" class="mb">{{ incidentError }}</Message>
            <div class="form-grid">
                <div class="field span-2"><label>Élève *</label>
                    <Select v-model="incidentForm.student_id" :options="students" optionLabel="label" optionValue="value" filter fluid placeholder="Sélectionner un élève" />
                </div>
                <div class="field"><label>Catégorie *</label>
                    <Select v-model="incidentForm.discipline_category_id" :options="categoryOptions" optionLabel="label" optionValue="value" fluid placeholder="Catégorie" />
                </div>
                <div class="field"><label>Date et heure *</label>
                    <DatePicker v-model="incidentForm.occurred_at" showTime dateFormat="dd/mm/yy" fluid />
                </div>
                <div class="field"><label>Lieu</label><InputText v-model="incidentForm.location" fluid /></div>
                <div class="field"><label>Signalé par</label>
                    <Select v-model="incidentForm.reported_by_staff_id" :options="staffOptions" optionLabel="label" optionValue="value" filter showClear fluid />
                </div>
                <div class="field span-2"><label>Faits *</label><Textarea v-model="incidentForm.description" rows="3" autoResize fluid /></div>
                <div class="field span-2"><label>Témoins</label><Textarea v-model="incidentForm.witnesses" rows="2" autoResize fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="incidentDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveIncident" />
            </template>
        </Dialog>

        <!-- Consequence -->
        <Dialog v-model:visible="actionDialog" modal header="Décider une conséquence" :style="{ width: '640px' }">
            <Message v-if="actionError" severity="error" :closable="false" class="mb">{{ actionError }}</Message>
            <div class="form-grid">
                <div class="field span-2"><label>Mesure *</label>
                    <Select v-model="actionForm.type" :options="allowedConsequences()" optionLabel="label" optionValue="value" fluid placeholder="Choisir une mesure" />
                </div>
                <div class="field"><label>Début</label><DatePicker v-model="actionForm.starts_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>Fin</label><DatePicker v-model="actionForm.ends_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <template v-if="needsDueProcess">
                    <div class="field span-2">
                        <Message severity="info" :closable="false">
                            Procédure contradictoire : la famille doit avoir été informée et avoir répondu avant la décision.
                        </Message>
                    </div>
                    <div class="field"><label>Notification envoyée le *</label><DatePicker v-model="actionForm.notice_sent_at" showTime dateFormat="dd/mm/yy" showIcon fluid /></div>
                    <div class="field"><label>Réponse de la famille le *</label><DatePicker v-model="actionForm.response_at" showTime dateFormat="dd/mm/yy" showIcon fluid /></div>
                </template>
                <div v-if="needsSecondApprover" class="field span-2"><label>Second approbateur *</label>
                    <Select v-model="actionForm.second_approver_id" :options="approvers" optionLabel="name" optionValue="id" fluid placeholder="Une autre personne que le décideur" />
                </div>
                <div class="field span-2"><label>Note interne</label><Textarea v-model="actionForm.note" rows="3" autoResize fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="actionDialog = false" />
                <Button label="Décider" icon="pi pi-gavel" :loading="saving" @click="saveAction" />
            </template>
        </Dialog>

        <!-- Appeal -->
        <Dialog v-model:visible="appealDialog" modal header="Appel du tuteur" :style="{ width: '560px' }">
            <Message v-if="appealError" severity="error" :closable="false" class="mb">{{ appealError }}</Message>
            <div class="form-grid">
                <div class="field span-2"><label>Tuteur</label>
                    <Select v-model="appealForm.lodged_by_guardian_id" :options="guardians" optionLabel="label" optionValue="value" filter showClear fluid placeholder="Tuteur qui dépose l’appel" />
                </div>
                <div class="field span-2"><label>Date de dépôt</label><DatePicker v-model="appealForm.lodged_at" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field span-2"><label>Motifs *</label><Textarea v-model="appealForm.grounds" rows="4" autoResize fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="appealDialog = false" />
                <Button label="Enregistrer l’appel" icon="pi pi-check" :loading="saving" @click="saveAppeal" />
            </template>
        </Dialog>

        <!-- Close appeal -->
        <Dialog v-model:visible="closeDialog" modal header="Trancher l’appel" :style="{ width: '520px' }">
            <Message v-if="appealError" severity="error" :closable="false" class="mb">{{ appealError }}</Message>
            <div class="field"><label>Décision motivée *</label><Textarea v-model="closeForm.outcome" rows="4" autoResize fluid /></div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="closeDialog = false" />
                <Button label="Trancher" icon="pi pi-check" :loading="saving" @click="saveClose" />
            </template>
        </Dialog>

        <!-- Category -->
        <Dialog v-model:visible="categoryDialog" modal :header="categoryForm.id ? 'Modifier la catégorie' : 'Nouvelle catégorie'" :style="{ width: '560px' }">
            <Message v-if="categoryError" severity="error" :closable="false" class="mb">{{ categoryError }}</Message>
            <div class="form-grid">
                <div class="field span-2"><label>Nom *</label><InputText v-model="categoryForm.name" fluid /></div>
                <div class="field"><label>Gravité *</label>
                    <Select
                        v-model="categoryForm.severity"
                        :options="[{ label: 'Rappel', value: 1 }, { label: 'Avertissement', value: 2 }, { label: 'Grave', value: 3 }, { label: 'Critique', value: 4 }]"
                        optionLabel="label"
                        optionValue="value"
                        fluid
                    />
                </div>
                <div class="field"><label>Conséquences autorisées</label>
                    <Select
                        v-model="categoryForm.allowed_consequences"
                        :options="consequenceTypes"
                        optionLabel="label"
                        optionValue="value"
                        multiple
                        fluid
                        placeholder="Toutes"
                    />
                </div>
                <div class="field span-2"><label>Description</label><InputText v-model="categoryForm.description" fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="categoryDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveCategory" />
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.case-block { border-top: 1px solid var(--line); padding-top: 12px; margin-top: 12px; }
.case-block p { margin: 6px 0; font-size: 13px; }
.appeal { border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; margin-bottom: 8px; }
.timeline { display: flex; flex-direction: column; gap: 10px; margin-top: 8px; }
.timeline-row { display: flex; gap: 10px; align-items: flex-start; font-size: 12.5px; }
.timeline-dot { width: 8px; height: 8px; border-radius: 50%; margin-top: 5px; flex: 0 0 8px; background: #9db6ff; }
.timeline-dot.action { background: var(--warn); }
.timeline-dot.appeal, .timeline-dot.appeal_decided { background: var(--accent); }
</style>
