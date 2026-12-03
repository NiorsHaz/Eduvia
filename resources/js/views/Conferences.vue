<template>
  <div>
    <div class="page-header">
      <h1>{{ t('conferences.title') }}</h1>
    </div>

    <Tabs v-model:value="tab">
      <TabList>
        <Tab value="slots">{{ t('conferences.tabSlots') }}</Tab>
        <Tab value="bookings">{{ t('conferences.tabBookings') }}</Tab>
        <Tab value="complaints">{{ t('conferences.tabComplaints') }}</Tab>
      </TabList>
      <TabPanels>
        <TabPanel value="slots">
          <div class="toolbar">
            <Button :label="t('conferences.newSlot')" icon="pi pi-plus" @click="openSlot" />
          </div>
          <DataTable :value="slots" dataKey="id" stripedRows>
            <Column field="staff" :header="t('conferences.staff')" />
            <Column field="conference_date" :header="t('conferences.date')">
              <template #body="{ data }">{{ date(data.conference_date) }}</template>
            </Column>
            <Column field="start_time" :header="t('conferences.time')" />
            <Column field="duration_minutes" :header="t('conferences.duration')" />
            <Column field="booked" :header="t('conferences.booked')" />
            <Column field="capacity" :header="t('conferences.capacity')" />
            <Column field="remaining" :header="t('conferences.remaining')" />
            <Column field="location" :header="t('conferences.location')" />
            <Column field="is_active" :header="t('conferences.active')">
              <template #body="{ data }">
                <Tag :value="data.is_active ? t('common.yes') : t('common.no')" :severity="data.is_active ? 'success' : 'secondary'" />
              </template>
            </Column>
          </DataTable>
        </TabPanel>

        <TabPanel value="bookings">
          <DataTable :value="bookings" dataKey="id" stripedRows>
            <Column field="date" :header="t('conferences.date')">
              <template #body="{ data }">{{ date(data.date) }}</template>
            </Column>
            <Column field="start_time" :header="t('conferences.time')" />
            <Column field="staff" :header="t('conferences.staff')" />
            <Column field="guardian" :header="t('conferences.guardian')" />
            <Column field="student" :header="t('conferences.student')" />
            <Column field="status" :header="t('conferences.status')" />
            <Column field="notes" :header="t('conferences.notes')" />
          </DataTable>
        </TabPanel>

        <TabPanel value="complaints">
          <div class="summary-row">
            <Tag :value="`${t('conferences.openComplaints')}: ${complaintSummary.open}`" severity="info" />
            <Tag :value="`${t('conferences.overdue')}: ${complaintSummary.overdue}`" severity="danger" />
            <Tag :value="`${t('conferences.escalated')}: ${complaintSummary.escalated}`" severity="warn" />
          </div>
          <DataTable :value="complaints" dataKey="id" stripedRows>
            <Column field="guardian" :header="t('conferences.guardian')" />
            <Column field="student" :header="t('conferences.student')" />
            <Column field="category" :header="t('conferences.category')">
              <template #body="{ data }">{{ t(`portal.categories.${data.category}`) }}</template>
            </Column>
            <Column field="description" :header="t('conferences.description')" />
            <Column field="status" :header="t('conferences.status')">
              <template #body="{ data }">
                <Tag :value="data.status" :severity="data.overdue ? 'danger' : 'info'" />
                <Tag v-if="data.overdue" :value="t('conferences.overdue')" severity="danger" />
              </template>
            </Column>
            <Column field="response_due_at" :header="t('conferences.responseDue')">
              <template #body="{ data }">{{ date(data.response_due_at) }}</template>
            </Column>
            <Column header="">
              <template #body="{ data }">
                <Button icon="pi pi-reply" text size="small" :aria-label="t('conferences.respond')" @click="openRespond(data)" />
                <Button
                  v-if="!['resolved', 'rejected', 'escalated'].includes(data.status)"
                  icon="pi pi-arrow-up"
                  severity="warn"
                  text
                  size="small"
                  :aria-label="t('conferences.escalate')"
                  @click="escalate(data)"
                />
              </template>
            </Column>
          </DataTable>
        </TabPanel>
      </TabPanels>
    </Tabs>

    <Dialog v-model:visible="slotDialog" modal :header="t('conferences.newSlot')" style="width: 32rem">
      <div class="form-grid">
        <div class="field">
          <label>{{ t('conferences.staff') }} *</label>
          <Select v-model="slotForm.staff_id" :options="staffOptions" optionLabel="label" optionValue="value" filter />
        </div>
        <div class="field">
          <label>{{ t('conferences.date') }} *</label>
          <DatePicker v-model="slotForm.conference_date" dateFormat="yy-mm-dd" />
        </div>
        <div class="field">
          <label>{{ t('conferences.time') }} *</label>
          <InputText v-model="slotForm.start_time" placeholder="14:00" />
        </div>
        <div class="field">
          <label>{{ t('conferences.duration') }}</label>
          <InputNumber v-model="slotForm.duration_minutes" :min="5" :max="120" />
        </div>
        <div class="field">
          <label>{{ t('conferences.capacity') }}</label>
          <InputNumber v-model="slotForm.capacity" :min="1" :max="50" />
        </div>
        <div class="field">
          <label>{{ t('conferences.location') }}</label>
          <InputText v-model="slotForm.location" />
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="slotDialog = false" />
        <Button :label="t('common.save')" :loading="saving" @click="saveSlot" />
      </template>
    </Dialog>

    <Dialog v-model:visible="respondDialog" modal :header="t('conferences.respond')" style="width: 32rem">
      <div class="form-grid">
        <div class="field full">
          <label>{{ t('conferences.response') }} *</label>
          <Textarea v-model="respondForm.response" rows="4" />
        </div>
        <div class="field">
          <label>{{ t('conferences.status') }}</label>
          <Select v-model="respondForm.status" :options="responseStatuses" optionLabel="label" optionValue="value" />
        </div>
        <div class="field">
          <label>{{ t('conferences.resolution') }}</label>
          <InputText v-model="respondForm.resolution" />
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="respondDialog = false" />
        <Button :label="t('common.save')" :loading="saving" @click="saveResponse" />
      </template>
    </Dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import InputNumber from 'primevue/inputnumber';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import DatePicker from 'primevue/datepicker';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { api, firstError } from '../api';
import { lookups, ensureLookups } from '../stores/lookups';
import { date } from '../lib/format';

const { t } = useI18n();
const toast = useToast();

const tab = ref('slots');
const saving = ref(false);
const slots = ref([]);
const bookings = ref([]);
const complaints = ref([]);
const complaintSummary = ref({ open: 0, overdue: 0, escalated: 0 });
const slotDialog = ref(false);
const slotForm = ref({});
const respondDialog = ref(false);
const respondForm = ref({});
const respondingId = ref(null);

const staffOptions = computed(() => (lookups.staff || []).map((member) => ({
  label: `${member.first_name} ${member.last_name}`.trim(),
  value: member.id,
})));
const responseStatuses = computed(() => [
  { label: t('conferences.acknowledged'), value: 'acknowledged' },
  { label: t('conferences.resolved'), value: 'resolved' },
  { label: t('conferences.rejected'), value: 'rejected' },
]);

function reportError(e) {
  toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
}

async function loadSlots() {
  try {
    slots.value = await api.get('/conferences/slots');
  } catch (e) {
    reportError(e);
  }
}

async function loadBookings() {
  try {
    bookings.value = await api.get('/conferences/bookings');
  } catch (e) {
    reportError(e);
  }
}

async function loadComplaints() {
  try {
    const response = await api.get('/complaints');
    complaints.value = response.items || [];
    complaintSummary.value = response.summary || { open: 0, overdue: 0, escalated: 0 };
  } catch (e) {
    reportError(e);
  }
}

function openSlot() {
  slotForm.value = {
    staff_id: null,
    conference_date: null,
    start_time: '14:00',
    duration_minutes: 15,
    capacity: 1,
    location: '',
  };
  slotDialog.value = true;
}

async function saveSlot() {
  saving.value = true;
  try {
    await api.post('/conferences/slots', slotForm.value);
    slotDialog.value = false;
    await loadSlots();
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

function openRespond(complaint) {
  respondingId.value = complaint.id;
  respondForm.value = { response: complaint.response || '', status: 'acknowledged', resolution: complaint.resolution || '' };
  respondDialog.value = true;
}

async function saveResponse() {
  saving.value = true;
  try {
    await api.post(`/complaints/${respondingId.value}/respond`, respondForm.value);
    respondDialog.value = false;
    await loadComplaints();
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

async function escalate(complaint) {
  try {
    await api.post(`/complaints/${complaint.id}/escalate`);
    await loadComplaints();
  } catch (e) {
    reportError(e);
  }
}

onMounted(async () => {
  await ensureLookups(['staff', 'terms']);
  await Promise.all([loadSlots(), loadBookings(), loadComplaints()]);
});
</script>

<style scoped>
.toolbar { margin-bottom: 1rem; }
.summary-row { display: flex; gap: .5rem; flex-wrap: wrap; margin-bottom: .75rem; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
.field { display: flex; flex-direction: column; gap: .25rem; }
.field.full { grid-column: 1 / -1; }
</style>
