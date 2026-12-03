<template>
  <div>
    <div class="page-header">
      <h1>{{ t('comms.title') }}</h1>
    </div>

    <Tabs v-model:value="tab">
      <TabList>
        <Tab value="templates">{{ t('comms.tabTemplates') }}</Tab>
        <Tab value="outbox">{{ t('comms.tabOutbox') }}</Tab>
        <Tab value="announcements">{{ t('comms.tabAnnouncements') }}</Tab>
      </TabList>
      <TabPanels>
        <TabPanel value="templates">
          <div class="toolbar">
            <Button v-if="canSend" :label="t('comms.newTemplate')" icon="pi pi-plus" @click="openTemplate" />
          </div>
          <DataTable :value="templates" dataKey="id" stripedRows>
            <Column field="key" :header="t('comms.key')" />
            <Column field="channel" :header="t('comms.channel')" />
            <Column field="locale" :header="t('comms.locale')" />
            <Column field="subject" :header="t('comms.subject')" />
            <Column :header="t('comms.approved')">
              <template #body="{ data }">
                <Tag
                  :value="data.is_approved ? t('comms.approved') : t('comms.pendingApproval')"
                  :severity="data.is_approved ? 'success' : 'warn'"
                />
              </template>
            </Column>
            <Column v-if="canSend" header="">
              <template #body="{ data }">
                <Button
                  v-if="!data.is_approved"
                  icon="pi pi-check"
                  severity="success"
                  text
                  size="small"
                  :aria-label="t('comms.approve')"
                  @click="approveTemplate(data)"
                />
              </template>
            </Column>
          </DataTable>
        </TabPanel>

        <TabPanel value="outbox">
          <div class="toolbar">
            <Select v-model="outboxFilter" :options="statusOptions" optionLabel="label" optionValue="value" :placeholder="t('comms.status')" showClear @change="loadOutbox" />
            <Button :label="t('common.refresh')" icon="pi pi-refresh" severity="secondary" @click="loadOutbox" />
          </div>
          <DataTable :value="outbox" dataKey="id" stripedRows>
            <Column field="created_at" :header="t('comms.sentAt')">
              <template #body="{ data }">{{ date(data.created_at) }}</template>
            </Column>
            <Column field="channel" :header="t('comms.channel')" />
            <Column field="recipient_type" :header="t('comms.recipient')">
              <template #body="{ data }">{{ data.recipient_type || '—' }} #{{ data.recipient_id || '—' }}</template>
            </Column>
            <Column field="template_key" :header="t('comms.template')" />
            <Column field="subject" :header="t('comms.subject')" />
            <Column field="status" :header="t('comms.status')">
              <template #body="{ data }">
                <Tag :value="t(`comms.${data.status}`)" :severity="statusSeverity(data.status)" />
              </template>
            </Column>
            <Column field="attempts" :header="t('comms.attempts')" />
            <Column field="error" :header="t('comms.error')">
              <template #body="{ data }"><small>{{ data.error }}</small></template>
            </Column>
            <Column v-if="canSend" header="">
              <template #body="{ data }">
                <Button
                  v-if="data.status === 'failed'"
                  icon="pi pi-replay"
                  severity="warn"
                  text
                  size="small"
                  :aria-label="t('comms.retry')"
                  @click="retrySend(data)"
                />
              </template>
            </Column>
          </DataTable>
        </TabPanel>

        <TabPanel value="announcements">
          <div class="toolbar">
            <Button v-if="canAnnounce" :label="t('comms.newAnnouncement')" icon="pi pi-plus" @click="openAnnouncement" />
          </div>
          <DataTable :value="announcements" dataKey="id" stripedRows>
            <Column field="title" :header="t('comms.announcement')" />
            <Column field="channel" :header="t('comms.channel')" />
            <Column :header="t('comms.audience')">
              <template #body="{ data }">{{ t(`comms.by${audienceSuffix(data.audience_type)}`) }} · {{ data.audience_ref }}</template>
            </Column>
            <Column field="recipients" :header="t('comms.recipients')" />
            <Column field="published_at" :header="t('comms.publishedAt')">
              <template #body="{ data }">{{ date(data.published_at) }}</template>
            </Column>
          </DataTable>
        </TabPanel>
      </TabPanels>
    </Tabs>

    <Dialog v-model:visible="templateDialog" modal :header="t('comms.newTemplate')" style="width: 34rem">
      <div class="form-grid">
        <div class="field">
          <label>{{ t('comms.key') }} *</label>
          <InputText v-model="templateForm.key" />
        </div>
        <div class="field">
          <label>{{ t('comms.channel') }}</label>
          <Select v-model="templateForm.channel" :options="channelOptions" optionLabel="label" optionValue="value" />
        </div>
        <div class="field">
          <label>{{ t('comms.locale') }}</label>
          <Select v-model="templateForm.locale" :options="localeOptions" optionLabel="label" optionValue="value" />
        </div>
        <div class="field">
          <label>{{ t('comms.subject') }}</label>
          <InputText v-model="templateForm.subject" />
        </div>
        <div class="field full">
          <label>{{ t('comms.body') }} *</label>
          <Textarea v-model="templateForm.body" rows="5" />
          <small class="hint">{{ placeholderHint }}</small>
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="templateDialog = false" />
        <Button :label="t('common.save')" :loading="saving" @click="saveTemplate" />
      </template>
    </Dialog>

    <Dialog v-model:visible="announcementDialog" modal :header="t('comms.newAnnouncement')" style="width: 34rem">
      <div class="form-grid">
        <div class="field full">
          <label>{{ t('comms.announcement') }} *</label>
          <InputText v-model="announcementForm.title" />
        </div>
        <div class="field full">
          <label>{{ t('comms.body') }} *</label>
          <Textarea v-model="announcementForm.body" rows="4" />
        </div>
        <div class="field">
          <label>{{ t('comms.channel') }}</label>
          <Select v-model="announcementForm.channel" :options="channelOptions" optionLabel="label" optionValue="value" />
        </div>
        <div class="field">
          <label>{{ t('comms.audience') }}</label>
          <Select v-model="announcementForm.audience_type" :options="audienceOptions" optionLabel="label" optionValue="value" @change="announcementForm.audience_ref = null" />
        </div>
        <div class="field full">
          <label>{{ t('comms.audienceRef') }} *</label>
          <Select v-model="announcementForm.audience_ref" :options="audienceRefOptions" optionLabel="label" optionValue="value" filter />
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="announcementDialog = false" />
        <Button :label="t('common.save')" :loading="saving" @click="saveAnnouncement" />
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
import Dialog from 'primevue/dialog';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { api, firstError } from '../api';
import { can } from '../stores/auth';
import { lookups, ensureLookups } from '../stores/lookups';
import { date } from '../lib/format';

const { t } = useI18n();
const toast = useToast();
const canSend = computed(() => can('comms.send'));
const canAnnounce = computed(() => can('announcements.manage'));

const tab = ref('templates');
const saving = ref(false);
const placeholderHint = 'Placeholders : {{ guardian }}, {{ student }}, {{ amount }}, {{ due_date }}.';
const templates = ref([]);
const outbox = ref([]);
const outboxFilter = ref(null);
const announcements = ref([]);
const students = ref([]);

const templateDialog = ref(false);
const templateForm = ref({});
const announcementDialog = ref(false);
const announcementForm = ref({});

const channelOptions = [
  { label: 'Portail', value: 'portal' },
  { label: 'E-mail', value: 'email' },
  { label: 'SMS', value: 'sms' },
];
const localeOptions = [
  { label: 'Français', value: 'fr' },
  { label: 'Malagasy', value: 'mg' },
  { label: 'English', value: 'en' },
];
const statusOptions = [
  { label: t('comms.queued'), value: 'queued' },
  { label: t('comms.sent'), value: 'sent' },
  { label: t('comms.failed'), value: 'failed' },
];
const audienceOptions = [
  { label: t('comms.byRole'), value: 'role' },
  { label: t('comms.byClass'), value: 'class' },
  { label: t('comms.byLevel'), value: 'level' },
  { label: t('comms.byStudent'), value: 'student' },
];
const roleOptions = [
  'director', 'academic_director', 'admin_staff', 'finance', 'teacher',
  'class_supervisor', 'dean', 'safeguarding_lead', 'counsellor', 'guardian', 'student',
];
const audienceRefOptions = computed(() => {
  switch (announcementForm.value.audience_type) {
    case 'class':
      return (lookups.classes || []).map((c) => ({ label: c.name, value: String(c.id) }));
    case 'level':
      return (lookups.levels || []).map((l) => ({ label: l.name, value: String(l.id) }));
    case 'student':
      return students.value;
    default:
      return roleOptions.map((role) => ({ label: t(`roles.${role}`), value: role }));
  }
});

function reportError(e) {
  toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
}

function reportSaved() {
  toast.add({ severity: 'success', summary: 'OK', detail: t('common.saved'), life: 3000 });
}

function statusSeverity(status) {
  return { queued: 'info', sent: 'success', failed: 'danger' }[status] || 'info';
}

function audienceSuffix(type) {
  return { role: 'Role', class: 'Class', level: 'Level', student: 'Student' }[type] || 'Role';
}

async function loadTemplates() {
  try {
    templates.value = await api.get('/comms/templates');
  } catch (e) {
    reportError(e);
  }
}

async function loadOutbox() {
  try {
    outbox.value = await api.get('/comms/outbox', { status: outboxFilter.value || undefined });
  } catch (e) {
    reportError(e);
  }
}

async function loadAnnouncements() {
  try {
    announcements.value = await api.get('/comms/announcements');
  } catch (e) {
    reportError(e);
  }
}

async function loadStudents() {
  if (students.value.length) return;
  try {
    const response = await api.get('/students', { per_page: 300, status: 'enrolled' });
    students.value = (response.data || []).map((s) => ({
      label: `${s.last_name} ${s.first_name} - ${s.student_number}`,
      value: String(s.id),
    }));
  } catch (e) {
    // the audience picker simply stays empty
  }
}

function openTemplate() {
  templateForm.value = { key: '', channel: 'portal', locale: 'fr', subject: '', body: '' };
  templateDialog.value = true;
}

async function saveTemplate() {
  saving.value = true;
  try {
    await api.post('/comms/templates', templateForm.value);
    reportSaved();
    templateDialog.value = false;
    await loadTemplates();
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

async function approveTemplate(row) {
  try {
    await api.post(`/comms/templates/${row.id}/approve`);
    reportSaved();
    await loadTemplates();
  } catch (e) {
    reportError(e);
  }
}

async function retrySend(row) {
  try {
    await api.post(`/comms/messages/${row.id}/retry`);
    reportSaved();
    await loadOutbox();
  } catch (e) {
    reportError(e);
  }
}

function openAnnouncement() {
  announcementForm.value = { title: '', body: '', channel: 'portal', audience_type: 'class', audience_ref: null };
  announcementDialog.value = true;
}

async function saveAnnouncement() {
  saving.value = true;
  try {
    await api.post('/comms/announcements', announcementForm.value);
    reportSaved();
    announcementDialog.value = false;
    await loadAnnouncements();
    await loadOutbox();
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

onMounted(async () => {
  await ensureLookups(['classes', 'levels']);
  await Promise.all([loadTemplates(), loadOutbox(), loadAnnouncements(), loadStudents()]);
});
</script>

<style scoped>
.toolbar { display: flex; gap: .5rem; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
.field { display: flex; flex-direction: column; gap: .25rem; }
.field.full { grid-column: 1 / -1; }
.hint { color: var(--faint); }
</style>
