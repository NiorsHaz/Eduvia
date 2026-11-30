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
import { api, firstError } from '../api';
import { can } from '../stores/auth';
import { lookups } from '../stores/lookups';
import { date, dateTime } from '../lib/format';

const toast = useToast();
const writable = computed(() => can('safety.manage'));
const mayReadChecks = computed(() => can('safety.safeguarding'));

const tab = ref('plans');

const planTypes = [
    { label: 'Incendie', value: 'fire' },
    { label: 'Confinement', value: 'lockdown' },
    { label: 'Mise à l’abri', value: 'shelter' },
    { label: 'Évacuation', value: 'evacuation' },
    { label: 'Urgence médicale', value: 'medical' },
    { label: 'Regroupement des familles', value: 'reunification' },
];

const incidentTypes = [
    { label: 'Accident', value: 'injury' },
    { label: 'Violence', value: 'violence' },
    { label: 'Harcèlement', value: 'bullying' },
    { label: 'Intrusion', value: 'intrusion' },
    { label: 'Incendie', value: 'fire' },
    { label: 'Urgence médicale', value: 'medical' },
    { label: 'Dégât matériel', value: 'property' },
    { label: 'Autre', value: 'other' },
];

const checkTypes = [
    { label: 'Casier judiciaire', value: 'criminal_record' },
    { label: 'Protection de l’enfance', value: 'child_protection' },
    { label: 'Références', value: 'references' },
    { label: 'Diplôme', value: 'qualification' },
];

const incidentStatuses = [
    { label: 'Ouvert', value: 'open' },
    { label: 'Instruction', value: 'investigating' },
    { label: 'Clôturé', value: 'closed' },
];

const severityLabels = { 1: 'Signal faible', 2: 'Mineur', 3: 'Grave', 4: 'Critique' };
const severityClass = { 1: 'gray', 2: 'warn', 3: 'warn', 4: 'danger' };
const statusClass = { open: 'danger', investigating: 'warn', closed: 'gray' };

const labelOf = (options, value) => options.find((option) => option.value === value)?.label || value || '—';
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

const staffOptions = computed(() => lookups.staff.map((s) => ({
    label: `${s.first_name} ${s.last_name}`.trim(),
    value: s.id,
})));

const saving = ref(false);

/* ---- Plans ---------------------------------------------------------- */
const plans = ref([]);
const planDialog = ref(false);
const planForm = ref({});
const planError = ref('');
const editingPlan = ref(null);

async function loadPlans() {
    try {
        plans.value = await api.get('/safety/plans');
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

function openPlan(plan = null) {
    editingPlan.value = plan?.id || null;
    planError.value = '';
    planForm.value = plan
        ? {
            type: plan.type,
            title: plan.title,
            version: plan.version,
            approved_on: plan.approved_on ? new Date(plan.approved_on) : null,
            reviewed_on: plan.reviewed_on ? new Date(plan.reviewed_on) : null,
            notes: plan.notes || '',
        }
        : { type: 'fire', title: '', version: 1, approved_on: null, reviewed_on: null, notes: '' };
    planDialog.value = true;
}

async function savePlan() {
    saving.value = true;
    planError.value = '';
    const payload = {
        type: planForm.value.type,
        title: planForm.value.title,
        version: planForm.value.version || 1,
        approved_on: iso(planForm.value.approved_on),
        reviewed_on: iso(planForm.value.reviewed_on),
        notes: planForm.value.notes || null,
    };

    try {
        if (editingPlan.value) await api.put(`/safety/plans/${editingPlan.value}`, payload);
        else await api.post('/safety/plans', payload);
        toast.add({ severity: 'success', summary: 'Plan enregistré', life: 2500 });
        planDialog.value = false;
        await loadPlans();
    } catch (e) {
        planError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

/* ---- Drills --------------------------------------------------------- */
const drills = ref([]);
const drillDialog = ref(false);
const drillForm = ref({});
const drillError = ref('');
const heldDialog = ref(false);
const heldForm = ref({});
const heldDrill = ref(null);
const heldError = ref('');

const drillModes = [
    { label: 'Programmé', value: 'scheduled' },
    { label: 'Réalisé', value: 'held' },
];

async function loadDrills() {
    try {
        drills.value = await api.get('/safety/drills');
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

function openDrill() {
    drillError.value = '';
    drillForm.value = {
        type: 'fire',
        mode: 'scheduled',
        when: new Date(),
        duration_minutes: null,
        participants: null,
        findings: '',
    };
    drillDialog.value = true;
}

async function saveDrill() {
    saving.value = true;
    drillError.value = '';
    const held = drillForm.value.mode === 'held';
    try {
        await api.post('/safety/drills', {
            type: drillForm.value.type,
            scheduled_on: held ? null : iso(drillForm.value.when),
            held_at: held ? isoTime(drillForm.value.when) : null,
            duration_minutes: drillForm.value.duration_minutes || null,
            participants: drillForm.value.participants || null,
            findings: drillForm.value.findings || null,
        });
        toast.add({ severity: 'success', summary: 'Exercice enregistré', life: 2500 });
        drillDialog.value = false;
        await loadDrills();
    } catch (e) {
        drillError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

function openHeld(drill) {
    heldError.value = '';
    heldDrill.value = drill;
    heldForm.value = {
        held_at: new Date(),
        duration_minutes: drill.duration_minutes,
        participants: drill.participants,
        findings: '',
    };
    heldDialog.value = true;
}

async function saveHeld() {
    saving.value = true;
    heldError.value = '';
    try {
        await api.post(`/safety/drills/${heldDrill.value.id}/held`, {
            held_at: isoTime(heldForm.value.held_at),
            duration_minutes: heldForm.value.duration_minutes || null,
            participants: heldForm.value.participants || null,
            findings: heldForm.value.findings,
        });
        toast.add({ severity: 'success', summary: 'Exercice clôturé', life: 2500 });
        heldDialog.value = false;
        await loadDrills();
    } catch (e) {
        heldError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

/* ---- Incidents ------------------------------------------------------ */
const incidents = ref([]);
const incidentDialog = ref(false);
const incidentForm = ref({});
const incidentError = ref('');
const caseDialog = ref(false);
const activeIncident = ref(null);

async function loadIncidents() {
    try {
        incidents.value = await api.get('/safety/incidents');
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

function openIncidentDialog() {
    incidentError.value = '';
    incidentForm.value = {
        type: 'injury',
        severity: 2,
        occurred_at: new Date(),
        description: '',
        authority_notified_at: null,
        actions_taken: '',
        status: 'open',
    };
    incidentDialog.value = true;
}

async function saveIncident() {
    saving.value = true;
    incidentError.value = '';
    try {
        await api.post('/safety/incidents', {
            type: incidentForm.value.type,
            severity: incidentForm.value.severity,
            occurred_at: isoTime(incidentForm.value.occurred_at) || iso(new Date()),
            description: incidentForm.value.description,
            authority_notified_at: isoTime(incidentForm.value.authority_notified_at),
            actions_taken: incidentForm.value.actions_taken || null,
            status: incidentForm.value.status,
        });
        toast.add({ severity: 'success', summary: 'Incident signalé', life: 2500 });
        incidentDialog.value = false;
        await loadIncidents();
    } catch (e) {
        incidentError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

function openCase(incident) {
    activeIncident.value = incident;
    caseDialog.value = true;
}

/* ---- Visitors ------------------------------------------------------- */
const visitors = ref([]);
const visitorForm = ref({});
const visitorError = ref('');
const visitorSaving = ref(false);

const openVisits = computed(() => visitors.value.filter((visit) => visit.open));
const pastVisits = computed(() => visitors.value.filter((visit) => !visit.open));

async function loadVisitors() {
    try {
        visitors.value = await api.get('/safety/visitors');
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

function resetVisitor() {
    visitorForm.value = {
        name: '',
        organisation: '',
        purpose: '',
        phone: '',
        badge_number: '',
        host_staff_id: null,
    };
}

async function signIn() {
    visitorError.value = '';
    visitorSaving.value = true;
    try {
        await api.post('/safety/visitors', {
            ...visitorForm.value,
            organisation: visitorForm.value.organisation || null,
            phone: visitorForm.value.phone || null,
            badge_number: visitorForm.value.badge_number || null,
        });
        toast.add({ severity: 'success', summary: 'Entrée enregistrée', life: 2500 });
        resetVisitor();
        await loadVisitors();
    } catch (e) {
        visitorError.value = firstError(e);
    } finally {
        visitorSaving.value = false;
    }
}

async function signOut(visitor) {
    try {
        await api.post(`/safety/visitors/${visitor.id}/signout`, {});
        toast.add({ severity: 'success', summary: 'Sortie enregistrée', life: 2000 });
        await loadVisitors();
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 4000 });
    }
}

/* ---- Safeguarding checks -------------------------------------------- */
const checks = ref([]);
const checkDialog = ref(false);
const checkForm = ref({});
const checkError = ref('');

async function loadChecks() {
    if (!mayReadChecks.value) return;
    try {
        checks.value = await api.get('/safety/checks');
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

function openCheck() {
    checkError.value = '';
    checkForm.value = { staff_id: null, type: 'criminal_record', checked_on: new Date(), expires_on: null, notes: '' };
    checkDialog.value = true;
}

async function saveCheck() {
    saving.value = true;
    checkError.value = '';
    try {
        await api.post('/safety/checks', {
            staff_id: checkForm.value.staff_id,
            type: checkForm.value.type,
            checked_on: iso(checkForm.value.checked_on),
            expires_on: iso(checkForm.value.expires_on),
            notes: checkForm.value.notes || null,
        });
        toast.add({ severity: 'success', summary: 'Contrôle enregistré', life: 2500 });
        checkDialog.value = false;
        await loadChecks();
    } catch (e) {
        checkError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

onMounted(async () => {
    resetVisitor();
    await Promise.all([loadPlans(), loadDrills(), loadIncidents(), loadVisitors(), loadChecks()]);
});
</script>

<template>
    <div class="page">
        <div class="page-head">
            <div>
                <h1>Sécurité et protection</h1>
                <p>Plans d’urgence, exercices, registre des visiteurs et fiches de protection de l’enfance.</p>
            </div>
        </div>

        <Tabs v-model:value="tab">
            <TabList>
                <Tab value="plans">Plans</Tab>
                <Tab value="drills">Exercices</Tab>
                <Tab value="incidents">Incidents</Tab>
                <Tab value="visitors">Visiteurs <span v-if="openVisits.length" class="tab-badge">{{ openVisits.length }}</span></Tab>
                <Tab v-if="mayReadChecks" value="checks">Contrôles</Tab>
            </TabList>

            <TabPanels>
                <TabPanel value="plans">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Plans d’urgence en vigueur</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Nouveau plan" icon="pi pi-plus" size="small" @click="openPlan()" />
                        </div>
                        <DataTable :value="plans" dataKey="id" size="small" stripedRows emptyMessage="Aucun plan enregistré">
                            <Column header="Type">
                                <template #body="{ data }">{{ labelOf(planTypes, data.type) }}</template>
                            </Column>
                            <Column header="Plan">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.title }}</div>
                                    <div class="hint">Version {{ data.version }}</div>
                                </template>
                            </Column>
                            <Column header="Approuvé le">
                                <template #body="{ data }"><span class="mono">{{ data.approved_on ? date(data.approved_on) : '—' }}</span></template>
                            </Column>
                            <Column header="Révision">
                                <template #body="{ data }">
                                    <span class="mono">{{ data.reviewed_on ? date(data.reviewed_on) : '—' }}</span>
                                    <span v-if="data.overdue_review" class="badge danger">À réviser</span>
                                </template>
                            </Column>
                            <Column v-if="writable" header="" style="width: 100px">
                                <template #body="{ data }">
                                    <Button label="Modifier" size="small" text @click="openPlan(data)" />
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel value="drills">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Exercices et retours d’expérience</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Enregistrer un exercice" icon="pi pi-plus" size="small" @click="openDrill" />
                        </div>
                        <DataTable :value="drills" dataKey="id" size="small" stripedRows emptyMessage="Aucun exercice enregistré">
                            <Column header="Type">
                                <template #body="{ data }">{{ labelOf(planTypes, data.type) }}</template>
                            </Column>
                            <Column header="Date">
                                <template #body="{ data }">
                                    <span class="mono">{{ data.scheduled_on ? date(data.scheduled_on) : dateTime(data.held_at) }}</span>
                                    <span v-if="data.scheduled" class="badge warn">Programmé</span>
                                    <span v-else class="badge">Réalisé</span>
                                </template>
                            </Column>
                            <Column header="Durée">
                                <template #body="{ data }">{{ data.duration_minutes ? `${data.duration_minutes} min` : '—' }}</template>
                            </Column>
                            <Column header="Participants">
                                <template #body="{ data }">{{ data.participants ?? '—' }}</template>
                            </Column>
                            <Column header="Enseignements">
                                <template #body="{ data }"><span class="small">{{ data.findings }}</span></template>
                            </Column>
                            <Column v-if="writable" header="" style="width: 150px">
                                <template #body="{ data }">
                                    <Button v-if="data.scheduled" label="Réalisé" size="small" text @click="openHeld(data)" />
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel value="incidents">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Incidents de sécurité</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Signaler un incident" icon="pi pi-plus" size="small" @click="openIncidentDialog" />
                        </div>
                        <DataTable :value="incidents" dataKey="id" size="small" stripedRows selectionMode="single" emptyMessage="Aucun incident signalé" @row-click="openCase($event.data)">
                            <Column header="Date">
                                <template #body="{ data }"><span class="mono">{{ dateTime(data.occurred_at) }}</span></template>
                            </Column>
                            <Column header="Type">
                                <template #body="{ data }">{{ labelOf(incidentTypes, data.type) }}</template>
                            </Column>
                            <Column header="Gravité">
                                <template #body="{ data }">
                                    <span class="badge" :class="severityClass[data.severity]">{{ severityLabels[data.severity] || data.severity }}</span>
                                </template>
                            </Column>
                            <Column header="Signalé par">
                                <template #body="{ data }">{{ data.reported_by || '—' }}</template>
                            </Column>
                            <Column header="Statut">
                                <template #body="{ data }">
                                    <span class="badge" :class="statusClass[data.status]">{{ labelOf(incidentStatuses, data.status) }}</span>
                                </template>
                            </Column>
                        </DataTable>
                        <p class="hint">Le détail des incidents est réservé au référent de protection (safety.safeguarding).</p>
                    </div>
                </TabPanel>

                <TabPanel value="visitors">
                    <div class="grid cols-2">
                        <div class="card">
                            <h3 class="section-title">Entrée d’un visiteur</h3>
                            <Message v-if="visitorError" severity="error" :closable="false" class="mb">{{ visitorError }}</Message>
                            <div class="form-grid">
                                <div class="field span-2"><label>Nom *</label><InputText v-model="visitorForm.name" fluid /></div>
                                <div class="field"><label>Organisation</label><InputText v-model="visitorForm.organisation" fluid /></div>
                                <div class="field"><label>Téléphone</label><InputText v-model="visitorForm.phone" fluid /></div>
                                <div class="field span-2"><label>Motif *</label><InputText v-model="visitorForm.purpose" fluid /></div>
                                <div class="field"><label>Badge</label><InputText v-model="visitorForm.badge_number" fluid /></div>
                                <div class="field"><label>Hôte</label>
                                    <Select v-model="visitorForm.host_staff_id" :options="staffOptions" optionLabel="label" optionValue="value" filter showClear fluid />
                                </div>
                            </div>
                            <Button v-if="writable" label="Enregistrer l’entrée" icon="pi pi-sign-in" :loading="visitorSaving" style="margin-top: 12px" @click="signIn" />
                        </div>

                        <div class="card">
                            <h3 class="section-title">Présents ({{ openVisits.length }})</h3>
                            <div v-if="!openVisits.length" class="muted small">Aucun visiteur dans l’établissement.</div>
                            <div v-for="visit in openVisits" :key="visit.id" class="visit">
                                <div class="grow">
                                    <div class="strong">{{ visit.name }}</div>
                                    <div class="hint">{{ visit.purpose }} · {{ visit.host || 'sans hôte' }}</div>
                                    <div class="hint mono">Entrée {{ dateTime(visit.checked_in_at) }}<span v-if="visit.badge_number"> · badge {{ visit.badge_number }}</span></div>
                                </div>
                                <Button v-if="writable" label="Sortie" icon="pi pi-sign-out" size="small" outlined @click="signOut(visit)" />
                            </div>
                        </div>
                    </div>

                    <div class="card" style="margin-top: 14px">
                        <h3 class="section-title">Historique des visites</h3>
                        <DataTable :value="pastVisits" dataKey="id" size="small" stripedRows emptyMessage="Aucune visite clôturée">
                            <Column header="Visiteur">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.name }}</div>
                                    <div class="hint">{{ data.organisation || '' }}</div>
                                </template>
                            </Column>
                            <Column header="Motif"><template #body="{ data }">{{ data.purpose }}</template></Column>
                            <Column header="Hôte"><template #body="{ data }">{{ data.host || '—' }}</template></Column>
                            <Column header="Entrée"><template #body="{ data }"><span class="mono">{{ dateTime(data.checked_in_at) }}</span></template></Column>
                            <Column header="Sortie"><template #body="{ data }"><span class="mono">{{ dateTime(data.checked_out_at) }}</span></template></Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel v-if="mayReadChecks" value="checks">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Fiches de protection de l’enfance</h3>
                            <div class="grow"></div>
                            <Button label="Enregistrer un contrôle" icon="pi pi-plus" size="small" @click="openCheck" />
                        </div>
                        <DataTable :value="checks" dataKey="id" size="small" stripedRows emptyMessage="Aucun contrôle enregistré">
                            <Column header="Membre du personnel">
                                <template #body="{ data }">{{ data.staff_name || '—' }}</template>
                            </Column>
                            <Column header="Contrôle"><template #body="{ data }">{{ labelOf(checkTypes, data.type) }}</template></Column>
                            <Column header="Vérifié le"><template #body="{ data }"><span class="mono">{{ data.checked_on ? date(data.checked_on) : '—' }}</span></template></Column>
                            <Column header="Expire le">
                                <template #body="{ data }">
                                    <span class="mono">{{ data.expires_on ? date(data.expires_on) : '—' }}</span>
                                    <span v-if="data.expired" class="badge danger">Expiré</span>
                                    <span v-else-if="data.expiring_soon" class="badge warn">Bientôt</span>
                                </template>
                            </Column>
                            <Column header="Notes"><template #body="{ data }"><span class="small">{{ data.notes || '—' }}</span></template></Column>
                        </DataTable>
                    </div>
                </TabPanel>
            </TabPanels>
        </Tabs>

        <!-- Plan -->
        <Dialog v-model:visible="planDialog" modal :header="editingPlan ? 'Modifier le plan' : 'Nouveau plan d’urgence'" :style="{ width: '600px' }">
            <Message v-if="planError" severity="error" :closable="false" class="mb">{{ planError }}</Message>
            <div class="form-grid">
                <div class="field"><label>Type *</label>
                    <Select v-model="planForm.type" :options="planTypes" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field"><label>Version</label><InputText v-model="planForm.version" type="number" fluid /></div>
                <div class="field span-2"><label>Titre *</label><InputText v-model="planForm.title" fluid /></div>
                <div class="field"><label>Approuvé le</label><DatePicker v-model="planForm.approved_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>Révisé le</label><DatePicker v-model="planForm.reviewed_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field span-2"><label>Notes</label><Textarea v-model="planForm.notes" rows="3" autoResize fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="planDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="savePlan" />
            </template>
        </Dialog>

        <!-- Drill -->
        <Dialog v-model:visible="drillDialog" modal header="Exercice de sécurité" :style="{ width: '600px' }">
            <Message v-if="drillError" severity="error" :closable="false" class="mb">{{ drillError }}</Message>
            <div class="form-grid">
                <div class="field"><label>Type *</label>
                    <Select v-model="drillForm.type" :options="planTypes" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field"><label>Statut *</label>
                    <Select v-model="drillForm.mode" :options="drillModes" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field span-2">
                    <label>{{ drillForm.mode === 'held' ? 'Réalisé le *' : 'Programmé pour *' }}</label>
                    <DatePicker v-model="drillForm.when" :showTime="drillForm.mode === 'held'" dateFormat="dd/mm/yy" fluid />
                </div>
                <div class="field"><label>Durée (min)</label><InputText v-model="drillForm.duration_minutes" type="number" fluid /></div>
                <div class="field"><label>Participants</label><InputText v-model="drillForm.participants" type="number" fluid /></div>
                <div class="field span-2">
                    <label>Enseignements {{ drillForm.mode === 'held' ? '*' : '(facultatif)' }}</label>
                    <Textarea v-model="drillForm.findings" rows="4" autoResize fluid />
                </div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="drillDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveDrill" />
            </template>
        </Dialog>

        <!-- Drill held -->
        <Dialog v-model:visible="heldDialog" modal header="Clôturer l’exercice" :style="{ width: '560px' }">
            <Message v-if="heldError" severity="error" :closable="false" class="mb">{{ heldError }}</Message>
            <div class="form-grid">
                <div class="field span-2"><label>Réalisé le *</label><DatePicker v-model="heldForm.held_at" showTime dateFormat="dd/mm/yy" fluid /></div>
                <div class="field"><label>Durée (min)</label><InputText v-model="heldForm.duration_minutes" type="number" fluid /></div>
                <div class="field"><label>Participants</label><InputText v-model="heldForm.participants" type="number" fluid /></div>
                <div class="field span-2"><label>Enseignements *</label><Textarea v-model="heldForm.findings" rows="4" autoResize fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="heldDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveHeld" />
            </template>
        </Dialog>

        <!-- Incident -->
        <Dialog v-model:visible="incidentDialog" modal header="Signaler un incident" :style="{ width: '620px' }">
            <Message v-if="incidentError" severity="error" :closable="false" class="mb">{{ incidentError }}</Message>
            <div class="form-grid">
                <div class="field"><label>Type *</label>
                    <Select v-model="incidentForm.type" :options="incidentTypes" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field"><label>Gravité *</label>
                    <Select
                        v-model="incidentForm.severity"
                        :options="[{ label: 'Signal faible', value: 1 }, { label: 'Mineur', value: 2 }, { label: 'Grave', value: 3 }, { label: 'Critique', value: 4 }]"
                        optionLabel="label"
                        optionValue="value"
                        fluid
                    />
                </div>
                <div class="field"><label>Survenu le *</label><DatePicker v-model="incidentForm.occurred_at" showTime dateFormat="dd/mm/yy" fluid /></div>
                <div class="field"><label>Autorité prévenue le</label><DatePicker v-model="incidentForm.authority_notified_at" showTime dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field span-2"><label>Faits *</label><Textarea v-model="incidentForm.description" rows="3" autoResize fluid /></div>
                <div class="field span-2"><label>Mesures prises</label><Textarea v-model="incidentForm.actions_taken" rows="3" autoResize fluid /></div>
                <div class="field span-2"><label>Statut</label>
                    <Select v-model="incidentForm.status" :options="incidentStatuses" optionLabel="label" optionValue="value" fluid />
                </div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="incidentDialog = false" />
                <Button label="Signaler" icon="pi pi-exclamation-triangle" :loading="saving" @click="saveIncident" />
            </template>
        </Dialog>

        <!-- Incident detail -->
        <Dialog v-model:visible="caseDialog" modal header="Incident de sécurité" :style="{ width: '600px' }">
            <div v-if="activeIncident">
                <div class="flex justify-between items-center gap-2" style="margin-bottom: 8px">
                    <div>
                        <div class="strong">{{ labelOf(incidentTypes, activeIncident.type) }} · {{ dateTime(activeIncident.occurred_at) }}</div>
                        <div class="hint">Signalé par {{ activeIncident.reported_by || '—' }}</div>
                    </div>
                    <span class="badge" :class="severityClass[activeIncident.severity]">{{ severityLabels[activeIncident.severity] }}</span>
                </div>

                <template v-if="activeIncident.detail">
                    <div class="case-block">
                        <div class="stat-label">Faits</div>
                        <p>{{ activeIncident.description }}</p>
                    </div>
                    <div class="case-block">
                        <div class="stat-label">Mesures prises</div>
                        <p>{{ activeIncident.actions_taken || '—' }}</p>
                    </div>
                    <div class="case-block">
                        <div class="stat-label">Autorité</div>
                        <p>{{ activeIncident.authority_notified_at ? dateTime(activeIncident.authority_notified_at) : 'Non prévenue' }}</p>
                    </div>
                </template>
                <Message v-else severity="info" :closable="false">
                    Le détail de cet incident est réservé au référent de protection.
                </Message>
            </div>
        </Dialog>

        <!-- Check -->
        <Dialog v-model:visible="checkDialog" modal header="Contrôle de protection" :style="{ width: '560px' }">
            <Message v-if="checkError" severity="error" :closable="false" class="mb">{{ checkError }}</Message>
            <div class="form-grid">
                <div class="field span-2"><label>Membre du personnel *</label>
                    <Select v-model="checkForm.staff_id" :options="staffOptions" optionLabel="label" optionValue="value" filter fluid />
                </div>
                <div class="field"><label>Type *</label>
                    <Select v-model="checkForm.type" :options="checkTypes" optionLabel="label" optionValue="value" fluid />
                </div>
                <div class="field"><label>Vérifié le</label><DatePicker v-model="checkForm.checked_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>Expire le</label><DatePicker v-model="checkForm.expires_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field span-2"><label>Notes</label><Textarea v-model="checkForm.notes" rows="2" autoResize fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="checkDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveCheck" />
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.mb { margin-bottom: 12px; }
.visit { display: flex; gap: 10px; align-items: center; border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; margin-bottom: 8px; }
.case-block { border-top: 1px solid var(--line); padding-top: 12px; margin-top: 12px; }
.case-block p { margin: 6px 0; font-size: 13px; }
</style>
