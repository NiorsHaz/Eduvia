<script setup>
import { computed, onMounted, ref } from 'vue';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import Select from 'primevue/select';
import CrudTable from '../components/CrudTable.vue';
import { api } from '../api';
import { can } from '../stores/auth';
import { staffName } from '../stores/lookups';

const writable = computed(() => can('governance.manage'));

const tab = ref('bodies');
const bodies = ref([]);
const committees = ref([]);
const bodyId = ref(null);
const committeeId = ref(null);

async function loadOptions() {
    const [bodyList, committeeList] = await Promise.all([
        api.get('/reference/governing-bodies', { per_page: 200 }),
        api.get('/reference/committees', { per_page: 200 }),
    ]);

    bodies.value = (bodyList.data || []).map((row) => ({ label: row.name, value: row.id }));
    committees.value = (committeeList.data || []).map((row) => ({ label: row.name, value: row.id }));

    bodyId.value = bodies.value.some((option) => option.value === bodyId.value) ? bodyId.value : bodies.value[0]?.value ?? null;
    committeeId.value = committees.value.some((option) => option.value === committeeId.value) ? committeeId.value : committees.value[0]?.value ?? null;
}

onMounted(loadOptions);

const bodyTypes = [
    { label: 'Conseil d’administration', value: 'board' },
    { label: 'Conseil de fondation', value: 'trustees' },
    { label: 'Gouverneurs', value: 'governors' },
    { label: 'Conseil consultatif', value: 'advisory' },
];

const bodyColumns = [
    { field: 'name', header: 'Organe' },
    { field: 'type', header: 'Type', type: 'select', options: bodyTypes },
    { field: 'term_length_years', header: 'Mandat (ans)', type: 'number', digits: 0 },
    { field: 'is_active', header: 'Actif', type: 'boolean' },
];

const bodyFields = [
    { field: 'name', label: 'Nom', required: true, span: 2 },
    { field: 'type', label: 'Type', type: 'select', options: bodyTypes, required: true, default: 'board' },
    { field: 'term_length_years', label: 'Durée du mandat (ans)', type: 'number', min: 1, default: 3, required: true },
    { field: 'bylaws', label: 'Règlement intérieur', type: 'textarea', span: 2 },
    { field: 'is_active', label: 'Organe actif', type: 'checkbox', hint: 'Siège et prend des décisions', default: true },
];

const memberRoles = [
    { label: 'Président', value: 'chair' },
    { label: 'Vice-président', value: 'vice' },
    { label: 'Secrétaire', value: 'secretary' },
    { label: 'Membre', value: 'member' },
];

const memberColumns = [
    { field: 'member', header: 'Membre', compute: (row) => row.full_name || staffName(row.staff_id) || '—' },
    { field: 'role', header: 'Rôle', type: 'select', options: memberRoles },
    { field: 'term_start', header: 'Début', type: 'date' },
    { field: 'term_end', header: 'Fin', type: 'date' },
    { field: 'is_voting', header: 'Voix', type: 'boolean' },
];

const memberFields = computed(() => [
    { field: 'body_id', label: 'Organe', type: 'select', options: bodies.value, required: true, default: bodyId.value },
    { field: 'role', label: 'Rôle', type: 'select', options: memberRoles, required: true, default: 'member' },
    { field: 'staff_id', label: 'Membre du personnel', type: 'select', optionsFrom: 'staff', hint: 'Laisser vide pour un membre externe' },
    { field: 'full_name', label: 'Nom du membre externe', hint: 'Nécessaire si aucun membre du personnel' },
    { field: 'term_start', label: 'Début du mandat', type: 'date', required: true },
    { field: 'term_end', label: 'Fin du mandat', type: 'date', hint: 'Vide = mandat en cours' },
    { field: 'is_voting', label: 'Droit de vote', type: 'checkbox', hint: 'Vote lors des décisions', default: true },
]);

const committeeColumns = [
    { field: 'name', header: 'Comité' },
    { field: 'owner', header: 'Responsable', compute: (row) => staffName(row.owner_staff_id) || '—' },
    { field: 'is_active', header: 'Actif', type: 'boolean' },
];

const committeeFields = [
    { field: 'name', label: 'Nom', required: true, span: 2 },
    { field: 'purpose', label: 'Mission', type: 'textarea', span: 2 },
    { field: 'owner_staff_id', label: 'Responsable', type: 'select', optionsFrom: 'staff' },
    { field: 'is_active', label: 'Comité actif', type: 'checkbox', hint: 'En activité cette année', default: true },
];

const committeeMemberRoles = [
    { label: 'Président', value: 'chair' },
    { label: 'Secrétaire', value: 'secretary' },
    { label: 'Membre', value: 'member' },
];

const committeeMemberColumns = [
    { field: 'member', header: 'Membre', compute: (row) => staffName(row.staff_id) || '—' },
    { field: 'role', header: 'Rôle', type: 'select', options: committeeMemberRoles },
];

const committeeMemberFields = computed(() => [
    { field: 'committee_id', label: 'Comité', type: 'select', options: committees.value, required: true, default: committeeId.value },
    { field: 'staff_id', label: 'Membre du personnel', type: 'select', optionsFrom: 'staff', required: true },
    { field: 'role', label: 'Rôle', type: 'select', options: committeeMemberRoles, required: true, default: 'member' },
]);

const meetingColumns = [
    { field: 'held_at', header: 'Date', type: 'date' },
    { field: 'agenda', header: 'Ordre du jour' },
    { field: 'minutes_excerpt', header: 'Procès-verbal', compute: (row) => (row.minutes ? `${row.minutes.slice(0, 120)}${row.minutes.length > 120 ? '…' : ''}` : '—') },
];

const meetingFields = computed(() => [
    { field: 'committee_id', label: 'Comité', type: 'select', options: committees.value, required: true, default: committeeId.value },
    { field: 'held_at', label: 'Date de la réunion', type: 'date', required: true },
    { field: 'agenda', label: 'Ordre du jour', type: 'textarea', span: 2 },
    { field: 'minutes', label: 'Procès-verbal', type: 'textarea', span: 2, hint: 'Décisions, votes et actions décidées' },
]);

const decisionAreas = [
    { label: 'Finances', value: 'finance' },
    { label: 'Pédagogie', value: 'academics' },
    { label: 'Personnel', value: 'staffing' },
    { label: 'Admissions', value: 'admissions' },
    { label: 'Protection des élèves', value: 'safeguarding' },
    { label: 'Locaux', value: 'facilities' },
];

const decidingRoles = [
    { label: 'Directeur', value: 'director' },
    { label: 'Directeur académique', value: 'academic_director' },
    { label: 'Conseil d’administration', value: 'board' },
    { label: 'Comptabilité', value: 'finance' },
];

const decisionColumns = [
    { field: 'area', header: 'Domaine', type: 'select', options: decisionAreas },
    { field: 'decision', header: 'Décision' },
    { field: 'deciding_role', header: 'Décideur', type: 'select', options: decidingRoles },
    { field: 'notes', header: 'Conditions' },
];

const decisionFields = [
    { field: 'area', label: 'Domaine', type: 'select', options: decisionAreas, required: true },
    { field: 'deciding_role', label: 'Décideur', type: 'select', options: decidingRoles, required: true },
    { field: 'decision', label: 'Décision', required: true, span: 2 },
    { field: 'notes', label: 'Conditions / seuils', type: 'textarea', span: 2 },
];
</script>

<template>
    <div class="page">
        <div class="page-head">
            <div>
                <h1>Gouvernance</h1>
                <p>Organes, comités et réunions, avec les mandats, les procès-verbaux et la matrice des droits de décision.</p>
            </div>
        </div>

        <Tabs v-model:value="tab">
            <TabList>
                <Tab value="bodies">Organes</Tab>
                <Tab value="committees">Comités</Tab>
                <Tab value="meetings">Réunions</Tab>
                <Tab value="rights">Droits de décision</Tab>
            </TabList>

            <TabPanels>
                <TabPanel value="bodies">
                    <CrudTable
                        endpoint="governing-bodies"
                        :columns="bodyColumns"
                        :fields="bodyFields"
                        :can-create="writable"
                        :can-edit="writable"
                        :can-delete="writable"
                        title="Organes de gouvernance"
                        empty-text="Aucun organe"
                        @saved="loadOptions"
                    />

                    <div class="card section">
                        <div class="toolbar">
                            <h3 class="section-title">Membres et mandats</h3>
                            <div class="grow"></div>
                            <label for="governance-body" class="small muted">Organe</label>
                            <Select id="governance-body" v-model="bodyId" :options="bodies" optionLabel="label" optionValue="value" placeholder="Tous les organes" showClear style="min-width: 220px" />
                        </div>

                        <CrudTable
                            endpoint="governing-members"
                            :columns="memberColumns"
                            :fields="memberFields"
                            :params="{ body_id: bodyId }"
                            :can-create="writable"
                            :can-edit="writable"
                            :can-delete="writable"
                            :searchable="false"
                            empty-text="Aucun membre pour cet organe"
                        />
                    </div>
                </TabPanel>

                <TabPanel value="committees">
                    <CrudTable
                        endpoint="committees"
                        :columns="committeeColumns"
                        :fields="committeeFields"
                        :can-create="writable"
                        :can-edit="writable"
                        :can-delete="writable"
                        title="Comités"
                        empty-text="Aucun comité"
                        @saved="loadOptions"
                    />

                    <div class="card section">
                        <div class="toolbar">
                            <h3 class="section-title">Membres du comité</h3>
                            <div class="grow"></div>
                            <label for="governance-committee-members" class="small muted">Comité</label>
                            <Select id="governance-committee-members" v-model="committeeId" :options="committees" optionLabel="label" optionValue="value" placeholder="Tous les comités" showClear style="min-width: 220px" />
                        </div>

                        <CrudTable
                            endpoint="committee-members"
                            :columns="committeeMemberColumns"
                            :fields="committeeMemberFields"
                            :params="{ committee_id: committeeId }"
                            :can-create="writable"
                            :can-edit="writable"
                            :can-delete="writable"
                            :searchable="false"
                            empty-text="Aucun membre pour ce comité"
                        />
                    </div>
                </TabPanel>

                <TabPanel value="meetings">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Réunions et procès-verbaux</h3>
                            <div class="grow"></div>
                            <label for="governance-committee-meetings" class="small muted">Comité</label>
                            <Select id="governance-committee-meetings" v-model="committeeId" :options="committees" optionLabel="label" optionValue="value" placeholder="Tous les comités" showClear style="min-width: 220px" />
                        </div>

                        <CrudTable
                            endpoint="committee-meetings"
                            :columns="meetingColumns"
                            :fields="meetingFields"
                            :params="{ committee_id: committeeId }"
                            :can-create="writable"
                            :can-edit="writable"
                            :can-delete="writable"
                            dialog-width="760px"
                            :searchable="false"
                            empty-text="Aucune réunion pour ce comité"
                        />
                    </div>
                </TabPanel>

                <TabPanel value="rights">
                    <CrudTable
                        endpoint="decision-rights"
                        :columns="decisionColumns"
                        :fields="decisionFields"
                        :can-create="writable"
                        :can-edit="writable"
                        :can-delete="writable"
                        title="Matrice des droits de décision"
                        empty-text="Aucun droit de décision"
                    />
                </TabPanel>
            </TabPanels>
        </Tabs>
    </div>
</template>

<style scoped>
.section { margin-top: 16px; }
:deep(.toolbar) { align-items: center; }
</style>
