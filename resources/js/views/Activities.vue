<template>
  <div>
    <div class="page-header">
      <h1>{{ t('activities.title') }}</h1>
    </div>

    <Tabs v-model:value="tab">
      <TabList>
        <Tab value="activities">{{ t('activities.tabActivities') }}</Tab>
        <Tab value="members">{{ t('activities.tabMembers') }}</Tab>
        <Tab value="events">{{ t('activities.tabEvents') }}</Tab>
        <Tab value="consents">{{ t('activities.tabConsents') }}</Tab>
      </TabList>
      <TabPanels>
        <TabPanel value="activities">
          <div class="toolbar">
            <Button v-if="writable" :label="t('common.new')" icon="pi pi-plus" @click="openActivity" />
          </div>
          <DataTable :value="activities" dataKey="id" stripedRows>
            <Column field="title" :header="t('activities.titleCol')" />
            <Column field="type" :header="t('activities.type')" />
            <Column field="term" :header="t('activities.term')" />
            <Column field="advisor" :header="t('activities.advisor')" />
            <Column field="members_count" :header="t('activities.members')" />
            <Column field="events_count" :header="t('activities.events')" />
            <Column field="fee_amount" :header="t('activities.fee')">
              <template #body="{ data }">{{ money(data.fee_amount) }}</template>
            </Column>
          </DataTable>
        </TabPanel>

        <TabPanel value="members">
          <div class="toolbar">
            <Select v-model="selectedActivityId" :options="activityOptions" optionLabel="label" optionValue="value" :placeholder="t('activities.selectActivity')" @change="loadMembers" />
            <Button v-if="writable" :label="t('activities.addMember')" icon="pi pi-plus" :disabled="!selectedActivityId" @click="openMember" />
            <Button :label="t('activities.checkEligibility')" icon="pi pi-check" severity="secondary" :disabled="!memberForm.student_id" @click="checkElig" />
          </div>
          <Message v-if="eligibilityResult" :severity="eligibilityResult.eligible ? 'success' : 'warn'">{{ eligibilityResult.reason || t('activities.eligible') }}</Message>
          <DataTable :value="members" dataKey="id" stripedRows>
            <Column field="student" :header="t('common.student', 'Eleve')" />
            <Column field="student_number" :header="t('students.number')" />
            <Column field="role" :header="t('activities.role')" />
            <Column field="joined_on" :header="t('activities.joinedOn')">
              <template #body="{ data }">{{ date(data.joined_on) }}</template>
            </Column>
            <Column field="eligibility_ok" :header="t('activities.eligibility')">
              <template #body="{ data }">
                <Tag :value="data.eligibility_ok ? t('activities.eligible') : t('activities.ineligible')" :severity="data.eligibility_ok ? 'success' : 'danger'" />
                <small v-if="!data.eligibility_ok" class="reason">{{ data.ineligibility_reason }}</small>
              </template>
            </Column>
            <Column v-if="writable" header="">
              <template #body="{ data }">
                <Button v-if="!data.left_on" icon="pi pi-times" severity="danger" text size="small" @click="removeMember(data)" />
              </template>
            </Column>
          </DataTable>
        </TabPanel>

        <TabPanel value="events">
          <div class="toolbar">
            <Select v-model="selectedActivityId" :options="activityOptions" optionLabel="label" optionValue="value" :placeholder="t('activities.selectActivity')" @change="loadEvents" />
            <Button v-if="writable" :label="t('activities.addEvent')" icon="pi pi-plus" :disabled="!selectedActivityId" @click="openEvent" />
          </div>
          <DataTable :value="events" dataKey="id" stripedRows>
            <Column field="title" :header="t('activities.titleCol')" />
            <Column field="starts_at" :header="t('activities.startsAt')">
              <template #body="{ data }">{{ date(data.starts_at) }}</template>
            </Column>
            <Column field="location" :header="t('activities.location')" />
            <Column field="transport_mode" :header="t('activities.transport')" />
            <Column field="status" :header="t('activities.status')">
              <template #body="{ data }">
                <Tag :value="statusLabel(data.status)" :severity="statusSeverity(data.status)" />
              </template>
            </Column>
            <Column field="consented_count" :header="t('activities.consents')" />
            <Column v-if="writable" header="">
              <template #body="{ data }">
                <Button v-if="data.status !== 'ready'" icon="pi pi-check" severity="success" text size="small" :disabled="data.ready_blockers && data.ready_blockers.length" @click="markReady(data)" />
              </template>
            </Column>
          </DataTable>
        </TabPanel>

        <TabPanel value="consents">
          <div class="toolbar">
            <Select v-model="selectedEventId" :options="eventOptions" optionLabel="label" optionValue="value" :placeholder="t('activities.selectEvent')" @change="loadConsents" />
          </div>
          <DataTable :value="consents" dataKey="id" stripedRows>
            <Column field="student" :header="t('common.student', 'Eleve')" />
            <Column field="guardian" :header="t('activities.guardian')" />
            <Column field="signed_at" :header="t('activities.signedAt')">
              <template #body="{ data }">{{ date(data.signed_at) }}</template>
            </Column>
            <Column field="medical_snapshot" :header="t('activities.medicalSnapshot')" />
          </DataTable>
          <div v-if="writable && selectedEventId" class="consent-form">
            <h3>{{ t('activities.recordConsent') }}</h3>
            <div class="form-row">
              <Select v-model="consentForm.student_id" :options="studentOptions" optionLabel="label" optionValue="value" :placeholder="t('activities.student')" />
              <Select v-model="consentForm.guardian_id" :options="guardianOptions" optionLabel="label" optionValue="value" :placeholder="t('activities.guardian')" />
              <Button :label="t('common.save')" icon="pi pi-save" @click="saveConsent" />
            </div>
          </div>
        </TabPanel>
      </TabPanels>
    </Tabs>

    <Dialog v-model:visible="activityDialog" modal :header="t('activities.newActivity')" style="width: 32rem">
      <div class="form-grid">
        <div class="field">
          <label>{{ t('activities.type') }}</label>
          <Select v-model="activityForm.type" :options="typeOptions" optionLabel="label" optionValue="value" />
        </div>
        <div class="field">
          <label>{{ t('activities.titleCol') }} *</label>
          <InputText v-model="activityForm.title" />
        </div>
        <div class="field">
          <label>{{ t('activities.term') }}</label>
          <Select v-model="activityForm.term_id" :options="termOptions" optionLabel="label" optionValue="value" />
        </div>
        <div class="field">
          <label>{{ t('activities.advisor') }}</label>
          <Select v-model="activityForm.advisor_staff_id" :options="staffOptions" optionLabel="label" optionValue="value" />
        </div>
        <div class="field">
          <label>{{ t('activities.capacity') }}</label>
          <InputNumber v-model="activityForm.capacity" />
        </div>
        <div class="field">
          <label>{{ t('activities.fee') }}</label>
          <InputNumber v-model="activityForm.fee_amount" />
        </div>
        <div class="field full">
          <label>{{ t('activities.description') }}</label>
          <Textarea v-model="activityForm.description" rows="3" />
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="activityDialog = false" />
        <Button :label="t('common.save')" @click="saveActivity" :loading="saving" />
      </template>
    </Dialog>

    <Dialog v-model:visible="memberDialog" modal :header="t('activities.addMember')" style="width: 26rem">
      <div class="form-grid">
        <div class="field full">
          <label>{{ t('activities.student') }}</label>
          <Select v-model="memberForm.student_id" :options="studentOptions" optionLabel="label" optionValue="value" filter />
        </div>
        <div class="field">
          <label>{{ t('activities.role') }}</label>
          <Select v-model="memberForm.role" :options="roleOptions" optionLabel="label" optionValue="value" />
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="memberDialog = false" />
        <Button :label="t('common.save')" @click="saveMember" :loading="saving" />
      </template>
    </Dialog>

    <Dialog v-model:visible="eventDialog" modal :header="t('activities.addEvent')" style="width: 32rem">
      <div class="form-grid">
        <div class="field full">
          <label>{{ t('activities.titleCol') }}</label>
          <InputText v-model="eventForm.title" />
        </div>
        <div class="field">
          <label>{{ t('activities.startsAt') }} *</label>
          <DatePicker v-model="eventForm.starts_at" showTime />
        </div>
        <div class="field">
          <label>{{ t('activities.endsAt') }}</label>
          <DatePicker v-model="eventForm.ends_at" showTime />
        </div>
        <div class="field">
          <label>{{ t('activities.location') }}</label>
          <InputText v-model="eventForm.location" />
        </div>
        <div class="field">
          <label>{{ t('activities.transport') }}</label>
          <Select v-model="eventForm.transport_mode" :options="transportOptions" optionLabel="label" optionValue="value" />
        </div>
        <div class="field full">
          <label>{{ t('activities.notes') }}</label>
          <Textarea v-model="eventForm.notes" rows="2" />
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="eventDialog = false" />
        <Button :label="t('common.save')" @click="saveEvent" :loading="saving" />
      </template>
    </Dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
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
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { api, firstError } from '../api';
import { can } from '../stores/auth';
import { lookups, ensureLookups } from '../stores/lookups';
import { date, money } from '../lib/format';

const { t } = useI18n();
const toast = useToast();
const writable = computed(() => can('activities.manage'));

const tab = ref('activities');
const saving = ref(false);

const typeOptions = [
  { label: 'Sport', value: 'sport' },
  { label: 'Club', value: 'club' },
  { label: 'Sortie', value: 'trip' },
  { label: 'Evenement', value: 'event' },
];
const roleOptions = [
  { label: 'Membre', value: 'member' },
  { label: 'Capitaine', value: 'captain' },
];
const transportOptions = [
  { label: 'Bus', value: 'bus' },
  { label: 'Marche', value: 'walk' },
  { label: 'Parents', value: 'parent' },
  { label: 'Transport en commun', value: 'public' },
  { label: 'Aucun', value: 'none' },
];

const activities = ref([]);
const activityDialog = ref(false);
const activityForm = ref({});
const selectedActivityId = ref(null);
const members = ref([]);
const memberDialog = ref(false);
const memberForm = ref({});
const eligibilityResult = ref(null);
const events = ref([]);
const eventDialog = ref(false);
const eventForm = ref({});
const consents = ref([]);
const selectedEventId = ref(null);
const consentForm = ref({});
const students = ref([]);
const guardians = ref([]);

const activityOptions = computed(() => activities.value.map((a) => ({ label: a.title, value: a.id })));
const studentOptions = computed(() => students.value);
const guardianOptions = computed(() => guardians.value);
const staffOptions = computed(() => (lookups.staff || []).map((s) => ({ label: `${s.first_name} ${s.last_name}`.trim(), value: s.id })));
const termOptions = computed(() => (lookups.terms || []).map((term) => ({ label: term.name, value: term.id })));

const eventOptions = computed(() => events.value.map((e) => ({ label: e.title || e.starts_at, value: e.id })));

function reportError(e) {
  toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
}

async function loadActivities() {
  try {
    activities.value = await api.get('/activities');
  } catch (e) {
    reportError(e);
  }
}

function openActivity() {
  activityForm.value = { type: 'club', title: '', term_id: null, advisor_staff_id: null, capacity: null, fee_amount: null, description: '' };
  activityDialog.value = true;
}

async function saveActivity() {
  saving.value = true;
  try {
    await api.post('/activities', activityForm.value);
    toast.add({ severity: 'success', summary: 'OK', detail: 'Enregistre', life: 3000 });
    activityDialog.value = false;
    await loadActivities();
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

async function loadMembers() {
  if (!selectedActivityId.value) return;
  try {
    members.value = await api.get(`/activities/${selectedActivityId.value}/members`);
  } catch (e) {
    reportError(e);
  }
}

function openMember() {
  memberForm.value = { student_id: null, role: 'member' };
  eligibilityResult.value = null;
  memberDialog.value = true;
}

async function loadStudents() {
  if (students.value.length) return;
  try {
    const response = await api.get('/students', { per_page: 300, status: 'enrolled' });
    students.value = (response.data || []).map((s) => ({ label: `${s.last_name} ${s.first_name} - ${s.student_number}`, value: s.id }));
  } catch (e) { }
}

async function loadGuardians() {
  if (guardians.value.length) return;
  try {
    const response = await api.get('/guardians', { per_page: 300 });
    guardians.value = (response.data || []).map((g) => ({ label: `${g.last_name} ${g.first_name}`, value: g.id }));
  } catch (e) { }
}

async function checkElig() {
  if (!memberForm.value.student_id) return;
  try {
    eligibilityResult.value = await api.get('/activities/eligibility', { params: { student_id: memberForm.value.student_id } });
  } catch (e) {
    reportError(e);
  }
}

async function saveMember() {
  saving.value = true;
  try {
    await api.post(`/activities/${selectedActivityId.value}/members`, memberForm.value);
    toast.add({ severity: 'success', summary: 'OK', detail: 'Enregistre', life: 3000 });
    memberDialog.value = false;
    await loadMembers();
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

async function removeMember(row) {
  try {
    await api.delete(`/activities/members/${row.id}`);
    await loadMembers();
  } catch (e) {
    reportError(e);
  }
}

async function loadEvents() {
  if (!selectedActivityId.value) return;
  try {
    events.value = await api.get(`/activities/${selectedActivityId.value}/events`);
  } catch (e) {
    reportError(e);
  }
}

function openEvent() {
  eventForm.value = { title: '', starts_at: null, ends_at: null, location: '', transport_mode: null, notes: '' };
  eventDialog.value = true;
}

async function saveEvent() {
  saving.value = true;
  try {
    await api.post(`/activities/${selectedActivityId.value}/events`, {
      title: eventForm.value.title || null,
      starts_at: eventForm.value.starts_at,
      ends_at: eventForm.value.ends_at,
      location: eventForm.value.location || null,
      transport_mode: eventForm.value.transport_mode,
      notes: eventForm.value.notes || null,
    });
    toast.add({ severity: 'success', summary: 'OK', detail: 'Enregistre', life: 3000 });
    eventDialog.value = false;
    await loadEvents();
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

async function markReady(row) {
  try {
    await api.put(`/activities/events/${row.id}`, { status: 'ready' });
    toast.add({ severity: 'success', summary: 'OK', detail: 'Pret', life: 3000 });
    await loadEvents();
  } catch (e) {
    reportError(e);
  }
}

async function loadConsents() {
  if (!selectedEventId.value) return;
  try {
    consents.value = await api.get(`/activities/events/${selectedEventId.value}/consents`);
  } catch (e) {
    reportError(e);
  }
}

async function saveConsent() {
  if (!selectedEventId.value) return;
  saving.value = true;
  try {
    await api.post(`/activities/events/${selectedEventId.value}/consents`, consentForm.value);
    toast.add({ severity: 'success', summary: 'OK', detail: 'Enregistre', life: 3000 });
    await loadConsents();
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

function statusLabel(s) {
  return { planned: 'Planifie', ready: 'Pret', held: 'Suspendu', cancelled: 'Annule' }[s] || s;
}
function statusSeverity(s) {
  return { planned: 'info', ready: 'success', held: 'warn', cancelled: 'danger' }[s] || 'info';
}

watch(tab, (v) => {
  if (v === 'members' && selectedActivityId.value) loadMembers();
  if (v === 'events' && selectedActivityId.value) loadEvents();
  if (v === 'consents' && selectedEventId.value) loadConsents();
});

onMounted(async () => {
  await loadActivities();
  await ensureLookups(['staff', 'terms']);
  await loadStudents();
  await loadGuardians();
});
</script>

<style scoped>
.toolbar { display: flex; gap: .5rem; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
.field { display: flex; flex-direction: column; gap: .25rem; }
.field.full { grid-column: 1 / -1; }
.consent-form { margin-top: 1rem; padding: 1rem; border: 1px solid var(--surface-border); border-radius: .5rem; }
.form-row { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
.reason { display: block; color: var(--red-500); font-size: .8rem; }
</style>
