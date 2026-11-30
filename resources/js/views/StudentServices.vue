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
import InputNumber from 'primevue/inputnumber';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import DatePicker from 'primevue/datepicker';
import ProgressBar from 'primevue/progressbar';
import Message from 'primevue/message';
import { useToast } from 'primevue/usetoast';
import { api, firstError } from '../api';
import { can } from '../stores/auth';
import { lookups, staffName } from '../stores/lookups';
import { date } from '../lib/format';

const toast = useToast();
const writable = computed(() => can('support.manage'));
const mayReadNotes = computed(() => can('support.confidential'));
const mayReadHealth = computed(() => can('students.medical'));

const planTypes = [
    { label: 'Plan d’accompagnement (PPS)', value: 'iep' },
    { label: 'Suivi psychologique', value: 'counselling' },
    { label: 'Haut potentiel', value: 'gifted' },
    { label: 'Soutien linguistique', value: 'language' },
    { label: 'Aménagement temporaire', value: 'temporary' },
];

const planStatuses = [
    { label: 'Brouillon', value: 'draft' },
    { label: 'Actif', value: 'active' },
    { label: 'En révision', value: 'under_review' },
    { label: 'Clôturé', value: 'closed' },
];

const statusClass = { draft: 'gray', active: '', under_review: 'warn', closed: 'gray' };

const accommodationTypes = [
    { label: 'Temps majoré', value: 'extended_time' },
    { label: 'Lecteur / scripteur', value: 'reader' },
    { label: 'Pauses régulières', value: 'rest_breaks' },
    { label: 'Outils numériques', value: 'assistive_tech' },
    { label: 'Supports adaptés', value: 'modified_material' },
];

const appliesToOptions = [
    { label: 'Examens', value: 'exams' },
    { label: 'Classe', value: 'classwork' },
    { label: 'Les deux', value: 'both' },
];

const referralServices = [
    { label: 'Psychologie', value: 'psychology' },
    { label: 'Orthophonie', value: 'speech' },
    { label: 'Médical', value: 'medical' },
    { label: 'Travail social', value: 'social_work' },
    { label: 'École externe', value: 'external_school' },
    { label: 'Autre', value: 'other' },
];

const referralStatuses = [
    { label: 'Ouverte', value: 'open' },
    { label: 'En cours', value: 'in_progress' },
    { label: 'Clôturée', value: 'closed' },
    { label: 'Annulée', value: 'cancelled' },
];

const labelOf = (options, value) => options.find((option) => option.value === value)?.label || value || '—';
const iso = (value) => (value instanceof Date ? value.toLocaleDateString('sv-SE') : value || null);

const tab = ref('plans');
const saving = ref(false);
const error = ref('');

const plans = ref([]);
const plansLoading = ref(false);
const reviews = ref({ count: 0, items: [] });
const filters = ref({ q: '', type: null, status: null });

const students = ref([]);

async function loadStudents() {
    if (students.value.length) return;

    try {
        const response = await api.get('/students', { per_page: 300, status: 'enrolled' });
        students.value = (response.data || []).map((student) => ({
            label: `${student.last_name} ${student.first_name} — ${student.student_number}`,
            value: student.id,
            name: `${student.last_name} ${student.first_name}`,
        }));
    } catch (e) {
        /* the picker stays empty; support managers always hold students.view */
    }
}

async function loadPlans() {
    plansLoading.value = true;
    try {
        const response = await api.get('/support/plans', {
            per_page: 200,
            q: filters.value.q || undefined,
            type: filters.value.type || undefined,
            status: filters.value.status || undefined,
        });
        plans.value = response.data || [];
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    } finally {
        plansLoading.value = false;
    }
}

async function loadReviews() {
    try {
        reviews.value = await api.get('/support/reviews', { days: 14 });
    } catch (e) {
        /* the badge is informative; the list still loads */
    }
}

const planDialog = ref(false);
const editingPlan = ref(null);
const planForm = ref({});

function openPlan(plan = null) {
    error.value = '';
    editingPlan.value = plan;
    loadStudents();
    planForm.value = plan
        ? {
            student_id: plan.student_id,
            type: plan.type,
            status: plan.status,
            started_on: plan.started_on ? new Date(plan.started_on) : new Date(),
            review_on: plan.review_on ? new Date(plan.review_on) : null,
            owner_staff_id: plan.owner_staff_id,
            confidential_notes: '',
        }
        : {
            student_id: null,
            type: 'iep',
            status: 'active',
            started_on: new Date(),
            review_on: null,
            owner_staff_id: null,
            confidential_notes: '',
        };
    planDialog.value = true;
}

async function savePlan() {
    saving.value = true;
    error.value = '';

    const payload = {
        student_id: planForm.value.student_id,
        type: planForm.value.type,
        status: planForm.value.status,
        started_on: iso(planForm.value.started_on),
        review_on: iso(planForm.value.review_on),
        owner_staff_id: planForm.value.owner_staff_id || null,
    };

    if (mayReadNotes.value && planForm.value.confidential_notes) {
        payload.confidential_notes = planForm.value.confidential_notes;
    }

    try {
        if (editingPlan.value) {
            await api.put(`/support/plans/${editingPlan.value.id}`, payload);
        } else {
            await api.post('/support/plans', payload);
        }
        toast.add({ severity: 'success', summary: 'Plan enregistré', life: 2500 });
        planDialog.value = false;
        await Promise.all([loadPlans(), loadReviews()]);
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

const detailDialog = ref(false);
const detail = ref(null);

async function openDetail(plan) {
    try {
        detail.value = await api.get(`/support/plans/${plan.id}`);
        detailDialog.value = true;
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

const goalForm = ref({ description: '', target: '' });

async function addGoal() {
    error.value = '';
    try {
        const goal = await api.post(`/support/plans/${detail.value.id}/goals`, {
            description: goalForm.value.description,
            target: goalForm.value.target || null,
        });
        detail.value.goals.push(goal);
        goalForm.value = { description: '', target: '' };
        await loadPlans();
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 4000 });
    }
}

async function saveGoal(goal) {
    try {
        const updated = await api.put(`/support/goals/${goal.id}`, { progress: goal.progress || 0 });
        Object.assign(goal, updated);
        toast.add({ severity: 'success', summary: 'Progression enregistrée', life: 2000 });
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 4000 });
    }
}

const accommodationForm = ref({ type: 'extended_time', applies_to: 'exams', note: '' });

async function addAccommodation() {
    error.value = '';
    try {
        const created = await api.post(`/support/plans/${detail.value.id}/accommodations`, {
            type: accommodationForm.value.type,
            applies_to: accommodationForm.value.applies_to,
            note: accommodationForm.value.note || null,
        });
        detail.value.accommodations.push(created);
        accommodationForm.value = { type: 'extended_time', applies_to: 'exams', note: '' };
        await loadPlans();
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

async function removeAccommodation(accommodation) {
    try {
        await api.delete(`/support/accommodations/${accommodation.id}`);
        detail.value.accommodations = detail.value.accommodations.filter((item) => item.id !== accommodation.id);
        await loadPlans();
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 4000 });
    }
}

const sessions = ref([]);
const sessionDialog = ref(false);
const sessionForm = ref({});

async function loadSessions() {
    try {
        sessions.value = (await api.get('/support/sessions', { per_page: 100 })).data || [];
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

function openSession() {
    error.value = '';
    loadStudents();
    sessionForm.value = { student_id: null, counsellor_staff_id: null, held_at: new Date(), topic: '', confidential_summary: '', follow_up_on: null };
    sessionDialog.value = true;
}

async function saveSession() {
    saving.value = true;
    error.value = '';
    try {
        await api.post('/support/sessions', {
            student_id: sessionForm.value.student_id,
            counsellor_staff_id: sessionForm.value.counsellor_staff_id || null,
            held_at: iso(sessionForm.value.held_at),
            topic: sessionForm.value.topic,
            confidential_summary: mayReadNotes.value ? sessionForm.value.confidential_summary || null : null,
            follow_up_on: iso(sessionForm.value.follow_up_on),
        });
        toast.add({ severity: 'success', summary: 'Entretien enregistré', life: 2500 });
        sessionDialog.value = false;
        await loadSessions();
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

const referrals = ref([]);
const referralDialog = ref(false);
const referralForm = ref({});
const closeDialog = ref(false);
const closingReferral = ref(null);
const closeForm = ref({ status: 'closed', outcome: '' });

async function loadReferrals() {
    try {
        referrals.value = (await api.get('/support/referrals', { per_page: 100 })).data || [];
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

function openReferral() {
    error.value = '';
    loadStudents();
    referralForm.value = { student_id: null, service: 'psychology', external_contact: '', referred_on: new Date() };
    referralDialog.value = true;
}

async function saveReferral() {
    saving.value = true;
    error.value = '';
    try {
        await api.post('/support/referrals', {
            student_id: referralForm.value.student_id,
            service: referralForm.value.service,
            external_contact: referralForm.value.external_contact || null,
            referred_on: iso(referralForm.value.referred_on),
        });
        toast.add({ severity: 'success', summary: 'Orientation enregistrée', life: 2500 });
        referralDialog.value = false;
        await loadReferrals();
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

function openClose(referral) {
    error.value = '';
    closingReferral.value = referral;
    closeForm.value = { status: 'closed', outcome: referral.outcome || '' };
    closeDialog.value = true;
}

async function saveClose() {
    saving.value = true;
    error.value = '';
    try {
        await api.post(`/support/referrals/${closingReferral.value.id}/close`, {
            status: closeForm.value.status,
            outcome: closeForm.value.outcome,
        });
        toast.add({ severity: 'success', summary: 'Orientation clôturée', life: 2500 });
        closeDialog.value = false;
        await loadReferrals();
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

const healthStudent = ref(null);
const immunizations = ref([]);
const medications = ref([]);
const immunizationDialog = ref(false);
const medicationDialog = ref(false);
const immunizationForm = ref({});
const medicationForm = ref({});

async function loadHealth() {
    if (!healthStudent.value) {
        immunizations.value = [];
        medications.value = [];
        return;
    }

    try {
        const [shots, meds] = await Promise.all([
            api.get('/support/immunizations', { student_id: healthStudent.value }),
            api.get('/support/medications', { student_id: healthStudent.value }),
        ]);
        immunizations.value = shots || [];
        medications.value = meds || [];
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

function openImmunization() {
    error.value = '';
    immunizationForm.value = { vaccine: '', dose: '', administered_on: new Date(), provider: '' };
    immunizationDialog.value = true;
}

async function saveImmunization() {
    saving.value = true;
    error.value = '';
    try {
        await api.post('/support/immunizations', {
            student_id: healthStudent.value,
            vaccine: immunizationForm.value.vaccine,
            dose: immunizationForm.value.dose || null,
            administered_on: iso(immunizationForm.value.administered_on),
            provider: immunizationForm.value.provider || null,
        });
        toast.add({ severity: 'success', summary: 'Vaccination enregistrée', life: 2000 });
        immunizationDialog.value = false;
        await loadHealth();
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

function openMedication() {
    error.value = '';
    medicationForm.value = { medication: '', dose: '', given_at: new Date(), notes: '' };
    medicationDialog.value = true;
}

async function saveMedication() {
    saving.value = true;
    error.value = '';
    try {
        await api.post('/support/medications', {
            student_id: healthStudent.value,
            medication: medicationForm.value.medication,
            dose: medicationForm.value.dose,
            given_at: medicationForm.value.given_at instanceof Date
                ? medicationForm.value.given_at.toISOString().slice(0, 19).replace('T', ' ')
                : medicationForm.value.given_at,
            notes: medicationForm.value.notes || null,
        });
        toast.add({ severity: 'success', summary: 'Prise en charge enregistrée', life: 2000 });
        medicationDialog.value = false;
        await loadHealth();
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

onMounted(() => {
    loadPlans();
    loadReviews();
    if (mayReadNotes.value) loadSessions();
    loadReferrals();
});
</script>

<template>
    <div class="page">
        <div class="page-head">
            <div>
                <h1>Services aux élèves</h1>
                <p>Plans d’accompagnement, entretiens, orientations et suivi de santé. Les enseignants voient les aménagements, jamais le dossier.</p>
            </div>
            <div class="flex gap-2">
                <Button v-if="writable" label="Nouveau plan" icon="pi pi-plus" size="small" @click="openPlan()" />
            </div>
        </div>

        <Tabs v-model:value="tab">
            <TabList>
                <Tab value="plans">Plans</Tab>
                <Tab value="reviews">Revues <span v-if="reviews.count" class="tab-badge">{{ reviews.count }}</span></Tab>
                <Tab v-if="mayReadNotes" value="sessions">Entretiens</Tab>
                <Tab value="referrals">Orientations</Tab>
                <Tab v-if="mayReadHealth" value="health">Santé</Tab>
            </TabList>

            <TabPanels>
                <TabPanel value="plans">
                    <div class="card">
                        <div class="toolbar">
                            <InputText v-model="filters.q" placeholder="Élève ou matricule" class="grow" @keyup.enter="loadPlans" />
                            <Select v-model="filters.type" :options="planTypes" optionLabel="label" optionValue="value" placeholder="Tous les types" showClear style="min-width: 190px" @change="loadPlans" />
                            <Select v-model="filters.status" :options="planStatuses" optionLabel="label" optionValue="value" placeholder="Tous les statuts" showClear style="min-width: 170px" @change="loadPlans" />
                            <Button label="Filtrer" icon="pi pi-search" size="small" outlined @click="loadPlans" />
                        </div>

                        <DataTable :value="plans" :loading="plansLoading" dataKey="id" size="small" stripedRows emptyMessage="Aucun plan d’accompagnement">
                            <Column header="Élève">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.student_name }}</div>
                                    <div class="hint mono">{{ data.student_number }}</div>
                                </template>
                            </Column>
                            <Column header="Type">
                                <template #body="{ data }">{{ labelOf(planTypes, data.type) }}</template>
                            </Column>
                            <Column header="Statut">
                                <template #body="{ data }">
                                    <span class="badge" :class="statusClass[data.status]">{{ labelOf(planStatuses, data.status) }}</span>
                                </template>
                            </Column>
                            <Column header="Aménagements">
                                <template #body="{ data }">
                                    <div class="chips">
                                        <span v-for="item in data.accommodations" :key="item.id" class="badge gray">
                                            {{ labelOf(accommodationTypes, item.type) }}
                                        </span>
                                        <span v-if="!data.accommodations.length" class="hint">—</span>
                                    </div>
                                </template>
                            </Column>
                            <Column header="Revue">
                                <template #body="{ data }">
                                    <span>{{ date(data.review_on) }}</span>
                                    <span v-if="data.review_overdue" class="badge danger">En retard</span>
                                    <span v-else-if="data.review_due_soon && data.review_on" class="badge warn">Sous 14 jours</span>
                                </template>
                            </Column>
                            <Column header="Responsable">
                                <template #body="{ data }">{{ data.owner || '—' }}</template>
                            </Column>
                            <Column header="" style="width: 120px">
                                <template #body="{ data }">
                                    <Button label="Ouvrir" text size="small" @click="openDetail(data)" />
                                    <Button v-if="writable" icon="pi pi-pencil" text rounded size="small" aria-label="Modifier" @click="openPlan(data)" />
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel value="reviews">
                    <div class="card">
                        <h3 class="section-title">Revues des 14 prochains jours</h3>
                        <DataTable :value="reviews.items" size="small" stripedRows emptyMessage="Aucune revue prévue dans les 14 jours">
                            <Column header="Échéance">
                                <template #body="{ data }"><span class="mono">{{ date(data.review_on) }}</span></template>
                            </Column>
                            <Column header="Élève">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.student_name }}</div>
                                    <div class="hint mono">{{ data.student_number }}</div>
                                </template>
                            </Column>
                            <Column header="Type">
                                <template #body="{ data }">{{ labelOf(planTypes, data.type) }}</template>
                            </Column>
                            <Column header="Responsable">
                                <template #body="{ data }">{{ data.owner || '—' }}</template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel v-if="mayReadNotes" value="sessions">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Entretiens de suivi</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Nouvel entretien" icon="pi pi-plus" size="small" @click="openSession" />
                        </div>
                        <DataTable :value="sessions" size="small" stripedRows emptyMessage="Aucun entretien enregistré">
                            <Column header="Date">
                                <template #body="{ data }"><span class="mono">{{ date(data.held_at) }}</span></template>
                            </Column>
                            <Column header="Élève">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.student_name }}</div>
                                    <div class="hint mono">{{ data.student_number }}</div>
                                </template>
                            </Column>
                            <Column field="topic" header="Objet" />
                            <Column header="Conseiller">
                                <template #body="{ data }">{{ data.counsellor || '—' }}</template>
                            </Column>
                            <Column header="Compte rendu">
                                <template #body="{ data }">
                                    <span v-if="data.confidential_summary" class="summary">{{ data.confidential_summary }}</span>
                                    <span v-else class="hint">—</span>
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel value="referrals">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Orientations externes</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Nouvelle orientation" icon="pi pi-plus" size="small" @click="openReferral" />
                        </div>
                        <DataTable :value="referrals" size="small" stripedRows emptyMessage="Aucune orientation enregistrée">
                            <Column header="Élève">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.student_name }}</div>
                                    <div class="hint mono">{{ data.student_number }}</div>
                                </template>
                            </Column>
                            <Column header="Service">
                                <template #body="{ data }">{{ labelOf(referralServices, data.service) }}</template>
                            </Column>
                            <Column header="Contact">
                                <template #body="{ data }">{{ data.external_contact || '—' }}</template>
                            </Column>
                            <Column header="Orientée le">
                                <template #body="{ data }"><span class="mono">{{ date(data.referred_on) }}</span></template>
                            </Column>
                            <Column header="Statut">
                                <template #body="{ data }">
                                    <span class="badge" :class="{ gray: data.status === 'cancelled', danger: data.status === 'closed' }">
                                        {{ labelOf(referralStatuses, data.status) }}
                                    </span>
                                </template>
                            </Column>
                            <Column header="Résultat">
                                <template #body="{ data }">{{ data.outcome || '—' }}</template>
                            </Column>
                            <Column v-if="writable" header="" style="width: 120px">
                                <template #body="{ data }">
                                    <Button v-if="data.status !== 'closed'" label="Clôturer" text size="small" @click="openClose(data)" />
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel v-if="mayReadHealth" value="health">
                    <div class="card">
                        <div class="toolbar">
                            <Select
                                v-model="healthStudent"
                                :options="students"
                                optionLabel="label"
                                optionValue="value"
                                filter
                                placeholder="Choisir un élève"
                                style="min-width: 280px"
                                @show="loadStudents"
                                @change="loadHealth"
                            />
                            <div class="grow"></div>
                            <Button v-if="healthStudent" label="Vaccination" icon="pi pi-plus" size="small" outlined @click="openImmunization" />
                            <Button v-if="healthStudent" label="Prise de médicament" icon="pi pi-plus" size="small" @click="openMedication" />
                        </div>

                        <div v-if="!healthStudent" class="empty">Choisissez un élève pour consulter son dossier de santé.</div>
                        <template v-else>
                            <h4 class="section-title">Vaccinations</h4>
                            <DataTable :value="immunizations" size="small" stripedRows emptyMessage="Aucune vaccination enregistrée">
                                <Column field="vaccine" header="Vaccin" />
                                <Column field="dose" header="Dose" />
                                <Column header="Administré le">
                                    <template #body="{ data }"><span class="mono">{{ date(data.administered_on) }}</span></template>
                                </Column>
                                <Column field="provider" header="Lieu / prestataire" />
                            </DataTable>

                            <h4 class="section-title" style="margin-top: 18px">Médicaments administrés</h4>
                            <DataTable :value="medications" size="small" stripedRows emptyMessage="Aucune prise enregistrée">
                                <Column header="Date">
                                    <template #body="{ data }"><span class="mono">{{ date(data.given_at) }}</span></template>
                                </Column>
                                <Column field="medication" header="Médicament" />
                                <Column field="dose" header="Dose" />
                                <Column field="given_by" header="Administré par" />
                                <Column field="notes" header="Notes" />
                            </DataTable>
                        </template>
                    </div>
                </TabPanel>
            </TabPanels>
        </Tabs>

        <Dialog v-model:visible="planDialog" modal :style="{ width: 'min(640px, calc(100vw - 32px))' }" :header="editingPlan ? 'Modifier le plan' : 'Nouveau plan d’accompagnement'">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <div class="form-grid">
                <div class="field span-2">
                    <label>Élève *</label>
                    <Select
                        v-model="planForm.student_id"
                        :options="students"
                        optionLabel="label"
                        optionValue="value"
                        filter
                        fluid
                        placeholder="Rechercher un élève"
                        :disabled="!!editingPlan"
                        @show="loadStudents"
                    />
                </div>
                <div class="field">
                    <label>Type *</label>
                    <Select v-model="planForm.type" :options="planTypes" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field">
                    <label>Statut *</label>
                    <Select v-model="planForm.status" :options="planStatuses" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field">
                    <label>Début *</label>
                    <DatePicker v-model="planForm.started_on" dateFormat="dd/mm/yy" showIcon fluid />
                </div>
                <div class="field">
                    <label>Revue prévue</label>
                    <DatePicker v-model="planForm.review_on" dateFormat="dd/mm/yy" showIcon fluid />
                </div>
                <div class="field span-2">
                    <label>Responsable</label>
                    <Select
                        v-model="planForm.owner_staff_id"
                        :options="(lookups.staff || []).map((s) => ({ label: `${s.first_name} ${s.last_name}`, value: s.id }))"
                        optionLabel="label"
                        optionValue="value"
                        showClear
                        filter
                        fluid
                        placeholder="Sélectionner"
                    />
                </div>
                <div v-if="mayReadNotes" class="field span-2">
                    <label>Notes confidentielles</label>
                    <Textarea v-model="planForm.confidential_notes" rows="3" autoResize />
                    <span class="hint">Visibles uniquement avec la permission <span class="mono">support.confidential</span>.</span>
                </div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="planDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="savePlan" />
            </template>
        </Dialog>

        <Dialog v-model:visible="detailDialog" modal :style="{ width: 'min(760px, calc(100vw - 32px))' }" :header="detail ? `${detail.student_name} — ${labelOf(planTypes, detail.type)}` : ''">
            <div v-if="detail">
                <div class="meta-row">
                    <span class="badge" :class="statusClass[detail.status]">{{ labelOf(planStatuses, detail.status) }}</span>
                    <span class="hint">Début {{ date(detail.started_on) }}</span>
                    <span class="hint">Revue {{ date(detail.review_on) }}</span>
                    <span v-if="detail.owner" class="hint">Responsable {{ detail.owner }}</span>
                </div>

                <h4 class="section-title" style="margin-top: 16px">Objectifs</h4>
                <div v-if="!detail.goals.length" class="hint">Aucun objectif défini.</div>
                <div v-for="goal in detail.goals" :key="goal.id" class="goal-row">
                    <div class="grow">
                        <div class="strong">{{ goal.description }}</div>
                        <div class="hint">
                            <span v-if="goal.target">Cible : {{ goal.target }}</span>
                            <span v-if="goal.reviewed_on"> · évalué le {{ date(goal.reviewed_on) }}</span>
                        </div>
                        <ProgressBar :value="goal.progress || 0" :showValue="false" style="height: 6px; margin-top: 6px" />
                    </div>
                    <InputNumber v-if="writable" v-model="goal.progress" :min="0" :max="100" size="small" style="width: 96px" />
                    <Button v-if="writable" label="OK" text size="small" @click="saveGoal(goal)" />
                </div>
                <div v-if="writable" class="goal-row add-goal">
                    <InputText v-model="goalForm.description" placeholder="Nouvel objectif" class="grow" />
                    <InputText v-model="goalForm.target" placeholder="Cible" style="width: 160px" />
                    <Button label="Ajouter" size="small" outlined :disabled="!goalForm.description" @click="addGoal" />
                </div>

                <h4 class="section-title" style="margin-top: 18px">Aménagements</h4>
                <div class="chips" style="margin-bottom: 8px">
                    <span v-for="item in detail.accommodations" :key="item.id" class="badge chip-item">
                        {{ labelOf(accommodationTypes, item.type) }} · {{ labelOf(appliesToOptions, item.applies_to) }}
                        <Button v-if="writable" icon="pi pi-times" text rounded size="small" aria-label="Retirer" @click="removeAccommodation(item)" />
                    </span>
                    <span v-if="!detail.accommodations.length" class="hint">Aucun aménagement — rien ne remonte aux enseignants.</span>
                </div>
                <div v-if="writable" class="add-accommodation">
                    <Select v-model="accommodationForm.type" :options="accommodationTypes" optionLabel="label" optionValue="value" size="small" />
                    <Select v-model="accommodationForm.applies_to" :options="appliesToOptions" optionLabel="label" optionValue="value" size="small" />
                    <InputText v-model="accommodationForm.note" placeholder="Précision (optionnel)" size="small" />
                    <Button label="Ajouter" size="small" outlined @click="addAccommodation" />
                </div>
                <p class="hint">Seuls le type et la portée de chaque aménagement apparaissent sur l’appel et la grille de notes.</p>

                <template v-if="mayReadNotes">
                    <h4 class="section-title" style="margin-top: 18px">Notes confidentielles</h4>
                    <p v-if="detail.confidential_notes" class="notes">{{ detail.confidential_notes }}</p>
                    <p v-else class="hint">Aucune note pour ce plan.</p>
                </template>
            </div>
            <template #footer>
                <Button label="Fermer" text severity="secondary" @click="detailDialog = false" />
            </template>
        </Dialog>

        <Dialog v-model:visible="sessionDialog" modal :style="{ width: 'min(600px, calc(100vw - 32px))' }" header="Nouvel entretien">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <div class="form-grid">
                <div class="field span-2">
                    <label>Élève *</label>
                    <Select v-model="sessionForm.student_id" :options="students" optionLabel="label" optionValue="value" filter fluid @show="loadStudents" />
                </div>
                <div class="field">
                    <label>Date *</label>
                    <DatePicker v-model="sessionForm.held_at" dateFormat="dd/mm/yy" showIcon fluid />
                </div>
                <div class="field">
                    <label>Conseiller</label>
                    <Select
                        v-model="sessionForm.counsellor_staff_id"
                        :options="(lookups.staff || []).map((s) => ({ label: `${s.first_name} ${s.last_name}`, value: s.id }))"
                        optionLabel="label"
                        optionValue="value"
                        showClear
                        filter
                        fluid
                    />
                </div>
                <div class="field span-2">
                    <label>Objet *</label>
                    <InputText v-model="sessionForm.topic" />
                </div>
                <div v-if="mayReadNotes" class="field span-2">
                    <label>Compte rendu confidentiel</label>
                    <Textarea v-model="sessionForm.confidential_summary" rows="3" autoResize />
                </div>
                <div class="field">
                    <label>Suivi prévu</label>
                    <DatePicker v-model="sessionForm.follow_up_on" dateFormat="dd/mm/yy" showIcon fluid />
                </div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="sessionDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveSession" />
            </template>
        </Dialog>

        <Dialog v-model:visible="referralDialog" modal :style="{ width: 'min(600px, calc(100vw - 32px))' }" header="Nouvelle orientation">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <div class="form-grid">
                <div class="field span-2">
                    <label>Élève *</label>
                    <Select v-model="referralForm.student_id" :options="students" optionLabel="label" optionValue="value" filter fluid @show="loadStudents" />
                </div>
                <div class="field">
                    <label>Service *</label>
                    <Select v-model="referralForm.service" :options="referralServices" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field">
                    <label>Orientée le *</label>
                    <DatePicker v-model="referralForm.referred_on" dateFormat="dd/mm/yy" showIcon fluid />
                </div>
                <div class="field span-2">
                    <label>Contact externe</label>
                    <InputText v-model="referralForm.external_contact" placeholder="Cabinet, praticien, structure" />
                </div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="referralDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveReferral" />
            </template>
        </Dialog>

        <Dialog v-model:visible="closeDialog" modal :style="{ width: 'min(560px, calc(100vw - 32px))' }" header="Clôturer l’orientation">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <div class="form-grid">
                <div class="field span-2">
                    <label>Issue *</label>
                    <Select v-model="closeForm.status" :options="referralStatuses.filter((s) => s.value === 'closed' || s.value === 'cancelled')" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field span-2">
                    <label>Résultat *</label>
                    <Textarea v-model="closeForm.outcome" rows="3" autoResize />
                </div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="closeDialog = false" />
                <Button label="Clôturer" icon="pi pi-check" :loading="saving" @click="saveClose" />
            </template>
        </Dialog>

        <Dialog v-model:visible="immunizationDialog" modal :style="{ width: 'min(560px, calc(100vw - 32px))' }" header="Vaccination">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <div class="form-grid">
                <div class="field"><label>Vaccin *</label><InputText v-model="immunizationForm.vaccine" /></div>
                <div class="field"><label>Dose</label><InputText v-model="immunizationForm.dose" /></div>
                <div class="field"><label>Administré le *</label><DatePicker v-model="immunizationForm.administered_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>Lieu / prestataire</label><InputText v-model="immunizationForm.provider" /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="immunizationDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveImmunization" />
            </template>
        </Dialog>

        <Dialog v-model:visible="medicationDialog" modal :style="{ width: 'min(560px, calc(100vw - 32px))' }" header="Prise de médicament">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <div class="form-grid">
                <div class="field"><label>Médicament *</label><InputText v-model="medicationForm.medication" /></div>
                <div class="field"><label>Dose *</label><InputText v-model="medicationForm.dose" placeholder="500 mg" /></div>
                <div class="field span-2"><label>Date et heure *</label><DatePicker v-model="medicationForm.given_at" showTime dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field span-2"><label>Notes</label><Textarea v-model="medicationForm.notes" rows="2" autoResize /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="medicationDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveMedication" />
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.mb { margin-bottom: 12px; }
.strong { font-weight: 600; font-size: 13px; }
.chips { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.chip-item { gap: 4px; padding-right: 4px; }
.chip-item :deep(.p-button) { width: 18px; height: 18px; padding: 0; }
.chip-item :deep(.p-button .p-button-icon) { font-size: 9px; }
.meta-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; }
.goal-row { display: flex; align-items: flex-end; gap: 10px; padding: 10px 0; border-bottom: 1px solid var(--line); }
.goal-row:last-of-type { border-bottom: none; }
.add-goal { border-bottom: none; padding-top: 12px; }
.add-accommodation { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.add-accommodation :deep(.p-select) { min-width: 150px; }
.add-accommodation :deep(.p-inputtext) { min-width: 180px; }
.notes { white-space: pre-line; background: var(--sunken); border-radius: 10px; padding: 12px; font-size: 13px; margin: 0; }
.summary { font-size: 12.5px; color: var(--ink-soft); }
.tab-badge {
    display: inline-flex; align-items: center; justify-content: center;
    min-width: 18px; height: 18px; padding: 0 5px; margin-left: 6px;
    border-radius: 999px; background: var(--brand-soft); color: var(--brand-strong);
    font-size: 10.5px; font-weight: 700;
}
</style>
