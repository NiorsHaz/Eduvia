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
import CrudTable from '../components/CrudTable.vue';
import { api, firstError } from '../api';
import { can } from '../stores/auth';
import { lookups, staffName } from '../stores/lookups';
import { date } from '../lib/format';

const toast = useToast();
const writable = computed(() => can('compliance.manage'));
const tab = ref('policies');

const categories = [
    { label: 'Gouvernance', value: 'governance' },
    { label: 'Pédagogie', value: 'academic' },
    { label: 'Finances', value: 'finance' },
    { label: 'Personnel', value: 'hr' },
    { label: 'Sécurité', value: 'safety' },
    { label: 'Données', value: 'data' },
];

const policyStatuses = [
    { label: 'Brouillon', value: 'draft' },
    { label: 'Actif', value: 'active' },
    { label: 'En révision', value: 'under_review' },
    { label: 'Archivé', value: 'archived' },
];

const policyStatusClass = { draft: 'gray', active: '', under_review: 'warn', archived: 'gray' };
const labelOf = (options, value) => options.find((option) => option.value === value)?.label || value || '—';

const policies = ref([]);
const loading = ref(false);
const dialog = ref(false);
const editing = ref(null);
const saving = ref(false);
const error = ref('');
const form = ref({});

const versionDialog = ref(false);
const versionPolicy = ref(null);
const versionForm = ref({});
const historyDialog = ref(false);
const history = ref([]);
const historyTitle = ref('');

const iso = (value) => (value instanceof Date ? value.toLocaleDateString('sv-SE') : value || null);

async function loadPolicies() {
    loading.value = true;
    try {
        policies.value = (await api.get('/policies', { per_page: 200 })).data || [];
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    } finally {
        loading.value = false;
    }
}

onMounted(loadPolicies);

function openNew() {
    editing.value = null;
    error.value = '';
    form.value = { title: '', category: 'governance', owner_staff_id: null, review_due_on: null, status: 'draft' };
    dialog.value = true;
}

function openEdit(policy) {
    editing.value = policy;
    error.value = '';
    form.value = {
        title: policy.title,
        category: policy.category,
        owner_staff_id: policy.owner_staff_id,
        review_due_on: policy.review_due_on ? new Date(policy.review_due_on) : null,
        status: policy.status,
    };
    dialog.value = true;
}

async function save() {
    error.value = '';
    saving.value = true;
    const payload = { ...form.value, review_due_on: iso(form.value.review_due_on) };

    try {
        if (editing.value) {
            await api.put(`/policies/${editing.value.id}`, payload);
        } else {
            await api.post('/policies', payload);
        }
        toast.add({ severity: 'success', summary: 'Politique enregistrée', life: 2500 });
        dialog.value = false;
        await loadPolicies();
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

function openVersion(policy) {
    versionPolicy.value = policy;
    error.value = '';
    versionForm.value = { summary: '', approved_on: new Date(), review_due_on: policy.review_due_on ? new Date(policy.review_due_on) : null };
    versionDialog.value = true;
}

async function approveVersion() {
    error.value = '';
    saving.value = true;

    try {
        const response = await api.post(`/policies/${versionPolicy.value.id}/versions`, {
            summary: versionForm.value.summary || null,
            approved_on: iso(versionForm.value.approved_on),
            review_due_on: iso(versionForm.value.review_due_on),
        });
        toast.add({ severity: 'success', summary: `Version ${response.version.version} approuvée`, life: 3000 });
        versionDialog.value = false;
        await loadPolicies();
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

async function openHistory(policy) {
    try {
        const detail = await api.get(`/policies/${policy.id}`);
        history.value = detail.versions || [];
        historyTitle.value = policy.title;
        historyDialog.value = true;
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

const recurrences = [
    { label: 'Ponctuel', value: 'once' },
    { label: 'Annuel', value: 'annual' },
    { label: 'Par trimestre', value: 'termly' },
    { label: 'Trimestriel', value: 'quarterly' },
    { label: 'Mensuel', value: 'monthly' },
];

const itemStatuses = [
    { label: 'À faire', value: 'pending' },
    { label: 'En cours', value: 'in_progress' },
    { label: 'Terminé', value: 'done' },
];

const itemColumns = [
    { field: 'due_on', header: 'Échéance', type: 'date' },
    { field: 'due_on', header: 'État', type: 'due' },
    { field: 'title', header: 'Obligation' },
    { field: 'authority', header: 'Autorité' },
    { field: 'recurrence', header: 'Récurrence', type: 'select', options: recurrences },
    { field: 'owner', header: 'Responsable', compute: (row) => staffName(row.owner_staff_id) || '—' },
    { field: 'status', header: 'Avancement', type: 'select', options: itemStatuses },
];

const itemFields = [
    { field: 'title', label: 'Obligation', required: true, span: 2 },
    { field: 'authority', label: 'Autorité', span: 2 },
    { field: 'due_on', label: 'Échéance', type: 'date', required: true },
    { field: 'recurrence', label: 'Récurrence', type: 'select', options: recurrences, required: true, default: 'annual' },
    { field: 'owner_staff_id', label: 'Responsable', type: 'select', optionsFrom: 'staff' },
    { field: 'status', label: 'Avancement', type: 'select', options: itemStatuses, required: true, default: 'pending' },
    { field: 'completed_on', label: 'Terminé le', type: 'date' },
    { field: 'notes', label: 'Notes', type: 'textarea', span: 2 },
];

const insuranceTypes = [
    { label: 'Bâtiments', value: 'property' },
    { label: 'Responsabilité civile', value: 'liability' },
    { label: 'Accidents', value: 'accident' },
    { label: 'Santé', value: 'health' },
    { label: 'Autre', value: 'other' },
];

const insuranceColumns = [
    { field: 'provider', header: 'Assureur' },
    { field: 'type', header: 'Type', type: 'select', options: insuranceTypes },
    { field: 'cover_amount', header: 'Couverture', type: 'money' },
    { field: 'expires_on', header: 'Expire le', type: 'date' },
    {
        field: 'expires_on',
        header: 'Validité',
        type: 'due',
        labels: { overdue: 'Expiré', soon: 'Bientôt', ok: 'Valide', done: 'Valide', none: '—' },
    },
    { field: 'is_active', header: 'Actif', type: 'boolean' },
];

const consentPurposes = [
    { label: 'Photo', value: 'photo' },
    { label: 'Médias', value: 'media' },
    { label: 'Médical', value: 'medical' },
    { label: 'Sortie / voyage', value: 'trip' },
    { label: 'Partage de données', value: 'data_sharing' },
];

const consents = ref([]);
const consentSummary = ref({ granted: 0, withdrawn: 0 });
const purposeFilter = ref(null);
const consentDialog = ref(false);
const consentForm = ref({});
const studentOptions = ref([]);

async function loadConsents() {
    try {
        const response = await api.get('/compliance/consents', { purpose: purposeFilter.value || undefined });
        consents.value = response.items || [];
        consentSummary.value = { granted: response.granted, withdrawn: response.withdrawn };
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

async function loadStudents() {
    if (studentOptions.value.length) return;

    try {
        const response = await api.get('/students', { per_page: 200, status: 'enrolled' });
        studentOptions.value = (response.data || []).map((student) => ({
            label: `${student.first_name} ${student.last_name} — ${student.student_number}`,
            value: student.id,
        }));
    } catch (e) {
        /* the picker stays empty; compliance managers always hold students.view */
    }
}

function openConsent() {
    error.value = '';
    consentForm.value = { student_id: null, purpose: 'photo', granted_at: new Date() };
    loadStudents();
    consentDialog.value = true;
}

async function grantConsent() {
    error.value = '';
    saving.value = true;

    try {
        await api.post('/reference/consents', {
            student_id: consentForm.value.student_id,
            purpose: consentForm.value.purpose,
            granted_by_guardian_id: null,
            granted_at: iso(consentForm.value.granted_at),
            withdrawn_at: null,
        });
        toast.add({ severity: 'success', summary: 'Consentement enregistré', life: 2500 });
        consentDialog.value = false;
        await loadConsents();
    } catch (e) {
        error.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

async function toggleWithdrawal(row) {
    const withdraw = !row.withdrawn;
    if (withdraw && !window.confirm('Retirer ce consentement ?')) return;

    try {
        await api.put(`/reference/consents/${row.id}`, {
            student_id: row.student_id,
            purpose: row.purpose,
            granted_by_guardian_id: row.granted_by_guardian_id,
            granted_at: String(row.granted_at).slice(0, 10),
            withdrawn_at: withdraw ? iso(new Date()) : null,
        });
        toast.add({ severity: 'success', summary: withdraw ? 'Consentement retiré' : 'Consentement rétabli', life: 2500 });
        await loadConsents();
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    }
}

onMounted(loadConsents);

const insuranceFields = [
    { field: 'provider', label: 'Assureur', required: true, span: 2 },
    { field: 'type', label: 'Type', type: 'select', options: insuranceTypes, required: true, default: 'liability' },
    { field: 'cover_amount', label: 'Couverture (MGA)', type: 'number', required: true, default: 0 },
    { field: 'expires_on', label: 'Expire le', type: 'date', required: true },
    { field: 'is_active', label: 'Contrat actif', type: 'checkbox', hint: 'Suivi dans le calendrier', default: true },
    { field: 'notes', label: 'Notes', type: 'textarea', span: 2 },
];
</script>

<template>
    <div class="page">
        <div class="page-head">
            <div>
                <h1>Conformité</h1>
                <p>Manuel de politiques versionnées, calendrier des obligations réglementaires et assurances de l’établissement.</p>
            </div>
        </div>

        <Tabs v-model:value="tab">
            <TabList>
                <Tab value="policies">Politiques</Tab>
                <Tab value="calendar">Calendrier</Tab>
                <Tab value="insurance">Assurances</Tab>
                <Tab value="consents">Consentements</Tab>
            </TabList>

            <TabPanels>
                <TabPanel value="policies">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Manuel de politiques</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Nouvelle politique" icon="pi pi-plus" size="small" @click="openNew" />
                        </div>

                        <DataTable :value="policies" :loading="loading" dataKey="id" size="small" stripedRows :emptyMessage="'Aucune politique'">
                            <Column header="Politique">
                                <template #body="{ data: row }">
                                    <div class="policy-title">{{ row.title }}</div>
                                    <div class="hint">{{ row.owner_name || 'Sans responsable' }}</div>
                                </template>
                            </Column>
                            <Column header="Catégorie">
                                <template #body="{ data: row }">{{ labelOf(categories, row.category) }}</template>
                            </Column>
                            <Column header="Statut">
                                <template #body="{ data: row }">
                                    <span class="badge" :class="policyStatusClass[row.status]">{{ labelOf(policyStatuses, row.status) }}</span>
                                </template>
                            </Column>
                            <Column header="Version">
                                <template #body="{ data: row }">
                                    <span class="mono">v{{ row.current_version }}</span>
                                    <Button icon="pi pi-history" text rounded size="small" aria-label="Historique" @click="openHistory(row)" />
                                </template>
                            </Column>
                            <Column header="Approuvée le">
                                <template #body="{ data: row }">{{ date(row.approved_on) }}</template>
                            </Column>
                            <Column header="Revue">
                                <template #body="{ data: row }">
                                    <span :class="{ 'text-danger': row.review_overdue }">{{ date(row.review_due_on) }}</span>
                                    <span v-if="row.review_overdue" class="badge danger">En retard</span>
                                    <span v-else-if="row.review_due_soon && row.review_due_on" class="badge warn">Sous 30 jours</span>
                                </template>
                            </Column>
                            <Column header="" style="width: 120px">
                                <template #body="{ data: row }">
                                    <Button v-if="writable" icon="pi pi-upload" text rounded size="small" aria-label="Nouvelle version" @click="openVersion(row)" />
                                    <Button v-if="writable" icon="pi pi-pencil" text rounded size="small" aria-label="Modifier" @click="openEdit(row)" />
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel value="calendar">
                    <CrudTable
                        endpoint="compliance-items"
                        :columns="itemColumns"
                        :fields="itemFields"
                        :can-create="writable"
                        :can-edit="writable"
                        :can-delete="writable"
                        title="Calendrier des obligations"
                        empty-text="Aucune obligation enregistrée"
                    />
                </TabPanel>

                <TabPanel value="insurance">
                    <CrudTable
                        endpoint="insurance-policies"
                        :columns="insuranceColumns"
                        :fields="insuranceFields"
                        :can-create="writable"
                        :can-edit="writable"
                        :can-delete="writable"
                        title="Assurances"
                        empty-text="Aucun contrat d’assurance"
                    />
                </TabPanel>

                <TabPanel value="consents">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Registre des consentements</h3>
                            <span class="badge">{{ consentSummary.granted }} accordé(s)</span>
                            <span v-if="consentSummary.withdrawn" class="badge gray">{{ consentSummary.withdrawn }} retiré(s)</span>
                            <div class="grow"></div>
                            <label for="consent-purpose" class="small muted">Objet</label>
                            <Select
                                id="consent-purpose"
                                v-model="purposeFilter"
                                :options="consentPurposes"
                                optionLabel="label"
                                optionValue="value"
                                showClear
                                placeholder="Tous"
                                style="min-width: 170px"
                                @change="loadConsents"
                            />
                            <Button v-if="writable" label="Accorder" icon="pi pi-plus" size="small" @click="openConsent" />
                        </div>

                        <DataTable :value="consents" dataKey="id" size="small" stripedRows emptyMessage="Aucun consentement enregistré">
                            <Column header="Élève">
                                <template #body="{ data: row }">
                                    <div class="policy-title">{{ row.student_name }}</div>
                                    <div class="hint mono">{{ row.student_number }}</div>
                                </template>
                            </Column>
                            <Column header="Objet">
                                <template #body="{ data: row }">{{ labelOf(consentPurposes, row.purpose) }}</template>
                            </Column>
                            <Column header="Tuteur">
                                <template #body="{ data: row }">{{ row.guardian_name || '—' }}</template>
                            </Column>
                            <Column header="Accordé le">
                                <template #body="{ data: row }">{{ date(row.granted_at) }}</template>
                            </Column>
                            <Column header="Statut">
                                <template #body="{ data: row }">
                                    <span v-if="row.withdrawn" class="badge danger">Retiré le {{ date(row.withdrawn_at) }}</span>
                                    <span v-else class="badge">Accordé</span>
                                </template>
                            </Column>
                            <Column header="" style="width: 110px">
                                <template #body="{ data: row }">
                                    <Button
                                        v-if="writable"
                                        :label="row.withdrawn ? 'Rétablir' : 'Retirer'"
                                        text
                                        size="small"
                                        :severity="row.withdrawn ? 'secondary' : 'danger'"
                                        @click="toggleWithdrawal(row)"
                                    />
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>
            </TabPanels>
        </Tabs>

        <Dialog v-model:visible="dialog" modal :style="{ width: '680px' }" :header="editing ? 'Modifier la politique' : 'Nouvelle politique'">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <div class="form-grid">
                <div class="field span-2">
                    <label for="policy-title">Titre *</label>
                    <InputText id="policy-title" v-model="form.title" />
                </div>
                <div class="field">
                    <label for="policy-category">Catégorie *</label>
                    <Select inputId="policy-category" v-model="form.category" :options="categories" optionLabel="label" optionValue="value" />
                </div>
                <div class="field">
                    <label for="policy-status">Statut</label>
                    <Select inputId="policy-status" v-model="form.status" :options="policyStatuses" optionLabel="label" optionValue="value" />
                </div>
                <div class="field">
                    <label for="policy-owner">Responsable</label>
                    <Select
                        inputId="policy-owner"
                        v-model="form.owner_staff_id"
                        :options="(lookups.staff || []).map((s) => ({ label: `${s.first_name} ${s.last_name}`, value: s.id }))"
                        optionLabel="label"
                        optionValue="value"
                        showClear
                        placeholder="Sélectionner"
                    />
                </div>
                <div class="field">
                    <label for="policy-review">Revue avant le</label>
                    <DatePicker inputId="policy-review" v-model="form.review_due_on" dateFormat="dd/mm/yy" showIcon fluid />
                </div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="dialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="save" />
            </template>
        </Dialog>

        <Dialog v-model:visible="versionDialog" modal :style="{ width: '620px' }" header="Approuver une nouvelle version">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <p class="hint" style="margin-top: 0">
                {{ versionPolicy?.title }} — la version actuelle (v{{ versionPolicy?.current_version }}) reste dans l’historique.
            </p>
            <div class="form-grid">
                <div class="field span-2">
                    <label for="version-summary">Changements de cette version</label>
                    <Textarea id="version-summary" v-model="versionForm.summary" rows="3" autoResize />
                </div>
                <div class="field">
                    <label for="version-approved">Approuvée le *</label>
                    <DatePicker inputId="version-approved" v-model="versionForm.approved_on" dateFormat="dd/mm/yy" showIcon fluid />
                </div>
                <div class="field">
                    <label for="version-review">Revue avant le</label>
                    <DatePicker inputId="version-review" v-model="versionForm.review_due_on" dateFormat="dd/mm/yy" showIcon fluid />
                </div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="versionDialog = false" />
                <Button label="Approuver" icon="pi pi-check" :loading="saving" @click="approveVersion" />
            </template>
        </Dialog>

        <Dialog v-model:visible="consentDialog" modal :style="{ width: '560px' }" header="Accorder un consentement">
            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>
            <div class="form-grid">
                <div class="field span-2">
                    <label for="consent-student">Élève *</label>
                    <Select
                        inputId="consent-student"
                        v-model="consentForm.student_id"
                        :options="studentOptions"
                        optionLabel="label"
                        optionValue="value"
                        filter
                        placeholder="Rechercher un élève"
                    />
                </div>
                <div class="field">
                    <label for="consent-form-purpose">Objet *</label>
                    <Select inputId="consent-form-purpose" v-model="consentForm.purpose" :options="consentPurposes" optionLabel="label" optionValue="value" />
                </div>
                <div class="field">
                    <label for="consent-date">Accordé le *</label>
                    <DatePicker inputId="consent-date" v-model="consentForm.granted_at" dateFormat="dd/mm/yy" showIcon fluid />
                </div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="consentDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="grantConsent" />
            </template>
        </Dialog>

        <Dialog v-model:visible="historyDialog" modal :style="{ width: '620px' }" :header="`Historique — ${historyTitle}`">
            <div v-if="history.length" class="history">
                <div v-for="version in history" :key="version.id" class="history-row">
                    <span class="badge gray mono">v{{ version.version }}</span>
                    <div class="grow">
                        <div class="small">{{ version.summary || 'Sans description' }}</div>
                        <div class="hint">Approuvée le {{ date(version.approved_on) }}<span v-if="version.approved_by"> par {{ version.approved_by }}</span></div>
                    </div>
                </div>
            </div>
            <div v-else class="empty">Aucune version approuvée pour cette politique.</div>
            <template #footer>
                <Button label="Fermer" text severity="secondary" @click="historyDialog = false" />
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.mb { margin-bottom: 12px; }
.policy-title { font-weight: 600; font-size: 13px; }
.text-danger { color: var(--danger); font-weight: 600; margin-right: 6px; }
.history { display: flex; flex-direction: column; gap: 12px; }
.history-row { display: flex; gap: 10px; align-items: flex-start; }
</style>
