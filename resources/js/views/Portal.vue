<template>
  <div>
    <div class="page-header">
      <div>
        <h1>{{ t('portal.title') }}</h1>
        <p class="muted small">{{ t('portal.subtitle') }}</p>
      </div>
      <Select
        v-model="selectedChildId"
        :options="childOptions"
        optionLabel="label"
        optionValue="value"
        :placeholder="t('portal.selectChild')"
        class="child-select"
      />
    </div>

    <Message v-if="!children.length" severity="info" :closable="false">{{ t('portal.noChildren') }}</Message>

    <template v-if="selectedChild">
      <div class="child-strip">
        <Tag :value="selectedChild.student_number" severity="secondary" />
        <span>{{ selectedChild.class || '—' }}</span>
        <span class="muted">·</span>
        <span>{{ selectedChild.level || '—' }}</span>
      </div>

      <Tabs v-model:value="tab">
        <TabList>
          <Tab value="attendance">{{ t('portal.tabAttendance') }}</Tab>
          <Tab value="grades">{{ t('portal.tabGrades') }}</Tab>
          <Tab value="reports">{{ t('portal.tabReports') }}</Tab>
          <Tab v-if="selectedChild.can_view_finance && can('finance.view')" value="finance">{{ t('portal.tabFinance') }}</Tab>
          <Tab value="meetings">{{ t('portal.tabMeetings') }}</Tab>
          <Tab value="announcements">{{ t('portal.tabAnnouncements') }}</Tab>
          <Tab value="complaints">{{ t('portal.tabComplaints') }}</Tab>
        </TabList>
        <TabPanels>
          <TabPanel value="attendance">
            <div class="summary-row">
              <Tag v-for="(count, status) in attendance.summary" :key="status" :value="`${status}: ${count}`" severity="info" />
            </div>
            <DataTable :value="attendance.records" dataKey="id" stripedRows>
              <Column field="date" :header="t('portal.date')">
                <template #body="{ data }">{{ date(data.date) }}</template>
              </Column>
              <Column field="status" :header="t('portal.status')" />
              <Column field="minutes_late" :header="t('portal.minutesLate')" />
              <Column field="note" :header="t('portal.note')" />
            </DataTable>
          </TabPanel>

          <TabPanel value="grades">
            <h3 class="section">{{ t('portal.termAverages') }}</h3>
            <DataTable :value="grades.terms" stripedRows>
              <Column field="term" :header="t('portal.term')" />
              <Column field="average" :header="t('portal.average')" />
              <Column field="class_average" :header="t('portal.classAverage')" />
              <Column field="rank" :header="t('portal.rank')" />
              <Column field="days_absent" :header="t('portal.daysAbsent')" />
            </DataTable>
            <h3 class="section">{{ t('portal.detail') }}</h3>
            <DataTable :value="grades.grades" dataKey="id" stripedRows>
              <Column field="date" :header="t('portal.date')">
                <template #body="{ data }">{{ date(data.date) }}</template>
              </Column>
              <Column field="subject" :header="t('portal.subject')" />
              <Column field="assessment" :header="t('portal.assessment')" />
              <Column field="score" :header="t('portal.score')">
                <template #body="{ data }">{{ data.score ?? '—' }} / {{ data.max_score ?? '—' }}</template>
              </Column>
              <Column field="status" :header="t('portal.status')" />
            </DataTable>
          </TabPanel>

          <TabPanel value="reports">
            <DataTable :value="reports" dataKey="id" stripedRows>
              <Column field="term" :header="t('portal.term')" />
              <Column field="class" :header="t('portal.class')" />
              <Column field="average" :header="t('portal.average')" />
              <Column field="rank" :header="t('portal.rank')" />
              <Column field="version" :header="t('portal.version')" />
              <Column field="published_at" :header="t('portal.publishedAt')">
                <template #body="{ data }">{{ date(data.published_at) }}</template>
              </Column>
            </DataTable>
          </TabPanel>

          <TabPanel v-if="selectedChild.can_view_finance && can('finance.view')" value="finance">
            <div class="summary-row">
              <Tag :value="`${t('portal.outstanding')}: ${money(finance.summary.outstanding)}`" severity="warn" />
              <Tag :value="`${t('portal.overdueAmount')}: ${money(finance.summary.overdue)}`" severity="danger" />
            </div>
            <h3 class="section">{{ t('portal.charges') }}</h3>
            <DataTable :value="finance.charges" dataKey="id" stripedRows>
              <Column field="description" :header="t('portal.charge')" />
              <Column field="category" :header="t('portal.category')" />
              <Column field="due_date" :header="t('portal.dueDate')">
                <template #body="{ data }">{{ date(data.due_date) }}</template>
              </Column>
              <Column field="amount" :header="t('portal.amount')">
                <template #body="{ data }">{{ money(data.amount) }}</template>
              </Column>
              <Column :header="t('portal.outstanding')">
                <template #body="{ data }">{{ money(data.balances.outstanding) }}</template>
              </Column>
            </DataTable>

            <h3 class="section">{{ t('portal.receipts') }}</h3>
            <DataTable :value="receipts" dataKey="id" stripedRows>
              <Column field="number" :header="t('portal.receipt')" />
              <Column field="issued_at" :header="t('portal.issuedAt')">
                <template #body="{ data }">{{ date(data.issued_at) }}</template>
              </Column>
              <Column field="amount" :header="t('portal.amount')">
                <template #body="{ data }">{{ money(data.amount) }}</template>
              </Column>
              <Column field="status" :header="t('portal.status')" />
            </DataTable>

            <h3 class="section">{{ t('portal.invoices') }}</h3>
            <DataTable :value="finance.invoices" dataKey="id" stripedRows>
              <Column field="number" :header="t('portal.invoice')" />
              <Column field="issue_date" :header="t('portal.issuedAt')">
                <template #body="{ data }">{{ date(data.issue_date) }}</template>
              </Column>
              <Column field="due_date" :header="t('portal.dueDate')">
                <template #body="{ data }">{{ date(data.due_date) }}</template>
              </Column>
              <Column field="status" :header="t('portal.status')" />
            </DataTable>
          </TabPanel>

          <TabPanel value="meetings">
            <h3 class="section">{{ t('portal.openSlots') }}</h3>
            <DataTable :value="meetings.slots" dataKey="id" stripedRows>
              <Column field="staff" :header="t('portal.staff')" />
              <Column field="date" :header="t('portal.date')">
                <template #body="{ data }">{{ date(data.date) }}</template>
              </Column>
              <Column field="start_time" :header="t('portal.time')" />
              <Column field="duration_minutes" :header="t('portal.duration')" />
              <Column field="remaining" :header="t('portal.remaining')" />
              <Column header="">
                <template #body="{ data }">
                  <Button
                    :label="data.already_booked ? t('portal.booked') : t('portal.book')"
                    size="small"
                    :disabled="data.already_booked || data.remaining <= 0"
                    @click="bookSlot(data)"
                  />
                </template>
              </Column>
            </DataTable>

            <h3 class="section">{{ t('portal.myBookings') }}</h3>
            <DataTable :value="meetings.bookings" dataKey="id" stripedRows>
              <Column field="student" :header="t('portal.child')" />
              <Column field="staff" :header="t('portal.staff')" />
              <Column field="date" :header="t('portal.date')">
                <template #body="{ data }">{{ date(data.date) }}</template>
              </Column>
              <Column field="start_time" :header="t('portal.time')" />
              <Column field="status" :header="t('portal.status')" />
              <Column header="">
                <template #body="{ data }">
                  <Button
                    v-if="data.status === 'booked'"
                    icon="pi pi-times"
                    severity="danger"
                    text
                    size="small"
                    :aria-label="t('portal.cancelBooking')"
                    @click="cancelBooking(data)"
                  />
                </template>
              </Column>
            </DataTable>
          </TabPanel>

          <TabPanel value="announcements">
            <div v-if="!announcements.length" class="muted">{{ t('common.noData') }}</div>
            <div v-for="item in announcements" :key="item.id" class="announcement">
              <div class="announcement-head">
                <strong>{{ item.title }}</strong>
                <span class="muted small">{{ date(item.published_at) }}</span>
              </div>
              <p>{{ item.body }}</p>
            </div>
          </TabPanel>

          <TabPanel value="complaints">
            <div class="toolbar">
              <Button :label="t('portal.newComplaint')" icon="pi pi-plus" @click="openComplaint" />
            </div>
            <DataTable :value="complaints" dataKey="id" stripedRows>
              <Column field="category" :header="t('portal.category')">
                <template #body="{ data }">{{ t(`portal.categories.${data.category}`) }}</template>
              </Column>
              <Column field="description" :header="t('portal.description')" />
              <Column field="status" :header="t('portal.status')" />
              <Column field="response_due_at" :header="t('portal.deadline')">
                <template #body="{ data }">
                  {{ date(data.response_due_at) }}
                  <Tag v-if="data.overdue" :value="t('portal.late')" severity="danger" />
                </template>
              </Column>
              <Column field="response" :header="t('portal.response')" />
            </DataTable>
          </TabPanel>
        </TabPanels>
      </Tabs>
    </template>

    <Dialog v-model:visible="complaintDialog" modal :header="t('portal.newComplaint')" style="width: 30rem">
      <div class="form-grid">
        <div class="field">
          <label>{{ t('portal.category') }}</label>
          <Select v-model="complaintForm.category" :options="categoryOptions" optionLabel="label" optionValue="value" />
        </div>
        <div class="field">
          <label>{{ t('portal.child') }}</label>
          <Select v-model="complaintForm.student_id" :options="childOptions" optionLabel="label" optionValue="value" />
        </div>
        <div class="field full">
          <label>{{ t('portal.description') }} *</label>
          <Textarea v-model="complaintForm.description" rows="4" />
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="complaintDialog = false" />
        <Button :label="t('portal.submit')" :loading="saving" @click="saveComplaint" />
      </template>
    </Dialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { auth, can } from '../stores/auth';
import Tabs from 'primevue/tabs';
import TabList from 'primevue/tablist';
import Tab from 'primevue/tab';
import TabPanels from 'primevue/tabpanels';
import TabPanel from 'primevue/tabpanel';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Button from 'primevue/button';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { api, firstError } from '../api';
import { date, money } from '../lib/format';

const { t } = useI18n();
const toast = useToast();

const tab = ref('attendance');
const saving = ref(false);
const children = ref([]);
const selectedChildId = ref(null);
const attendance = ref({ records: [], summary: {} });
const grades = ref({ grades: [], terms: [], subjects: [] });
const reports = ref([]);
const finance = ref({ charges: [], invoices: [], summary: { outstanding: 0, overdue: 0 } });
const receipts = ref([]);
const announcements = ref([]);
const meetings = ref({ bookings: [], slots: [] });
const complaints = ref([]);
const complaintDialog = ref(false);
const complaintForm = ref({ category: 'academic', student_id: null, description: '' });

const categoryOptions = computed(() =>
  ['fees', 'academic', 'discipline', 'safety', 'other'].map((value) => ({ label: t(`portal.categories.${value}`), value })),
);
const childOptions = computed(() => children.value.map((child) => ({ label: `${child.name} · ${child.student_number}`, value: child.id })));
const selectedChild = computed(() => children.value.find((child) => child.id === selectedChildId.value) || null);

function reportError(e) {
  toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
}

async function loadChildren() {
  try {
    children.value = await api.get('/portal/children');
    selectedChildId.value = children.value[0]?.id ?? null;
    await loadChildData();
  } catch (e) {
    reportError(e);
  }
}

async function loadChildData() {
  if (!selectedChild.value) return;

  try {
    [attendance.value, grades.value, reports.value] = await Promise.all([
      api.get(`/portal/children/${selectedChild.value.id}/attendance`),
      api.get(`/portal/children/${selectedChild.value.id}/grades`),
      api.get(`/portal/children/${selectedChild.value.id}/report-cards`),
    ]);

    if (selectedChild.value.can_view_finance) {
      [finance.value, receipts.value] = await Promise.all([
        api.get(`/portal/children/${selectedChild.value.id}/invoices`),
        api.get(`/portal/children/${selectedChild.value.id}/receipts`),
      ]);
    } else {
      finance.value = { charges: [], invoices: [], summary: { outstanding: 0, overdue: 0 } };
      receipts.value = [];
    }
  } catch (e) {
    reportError(e);
  }
}

async function loadMeetings() {
  try {
    meetings.value = await api.get('/portal/meetings');
  } catch (e) {
    reportError(e);
  }
}

async function loadAnnouncements() {
  try {
    announcements.value = await api.get('/portal/announcements');
  } catch (e) {
    reportError(e);
  }
}

async function loadComplaints() {
  try {
    complaints.value = await api.get('/portal/complaints');
  } catch (e) {
    reportError(e);
  }
}

async function bookSlot(slot) {
  try {
    await api.post(`/portal/conferences/${slot.id}/book`, { student_id: selectedChildId.value });
    toast.add({ severity: 'success', summary: 'OK', detail: t('portal.booked'), life: 3000 });
    await loadMeetings();
  } catch (e) {
    reportError(e);
  }
}

async function cancelBooking(booking) {
  try {
    await api.post(`/portal/conference-bookings/${booking.id}/cancel`);
    await loadMeetings();
  } catch (e) {
    reportError(e);
  }
}

function openComplaint() {
  complaintForm.value = { category: 'academic', student_id: selectedChildId.value, description: '' };
  complaintDialog.value = true;
}

async function saveComplaint() {
  saving.value = true;
  try {
    await api.post('/portal/complaints', complaintForm.value);
    complaintDialog.value = false;
    await loadComplaints();
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

watch(selectedChildId, () => loadChildData());

onMounted(async () => {
  await loadChildren();
  await Promise.all([loadMeetings(), loadAnnouncements(), loadComplaints()]);
});
</script>

<style scoped>
.page-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap; }
.child-select { min-width: 260px; }
.child-strip { display: flex; gap: .6rem; align-items: center; margin: 1rem 0; }
.section { margin: 1.25rem 0 .5rem; font-size: .95rem; }
.summary-row { display: flex; gap: .5rem; flex-wrap: wrap; margin-bottom: .75rem; }
.announcement { border: 1px solid var(--surface-border); border-radius: .5rem; padding: .85rem 1rem; margin-bottom: .75rem; }
.announcement-head { display: flex; justify-content: space-between; gap: 1rem; }
.toolbar { margin-bottom: .75rem; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
.field { display: flex; flex-direction: column; gap: .25rem; }
.field.full { grid-column: 1 / -1; }
</style>
