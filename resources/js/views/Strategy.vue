<template>
  <div>
    <div class="page-header">
      <h1>{{ t('strategy.title') }}</h1>
      <div class="header-actions">
        <Select
          v-if="plans.length"
          :modelValue="selectedId"
          :options="planOptions"
          optionLabel="label"
          optionValue="value"
          :placeholder="t('strategy.selectPlan')"
          @update:modelValue="selectPlan"
        />
        <Button :label="t('strategy.newPlan')" icon="pi pi-plus" @click="openPlan()" />
      </div>
    </div>

    <Message v-if="!current" severity="info" :closable="false">{{ t('strategy.noPlan') }}</Message>

    <template v-else>
      <div class="card plan-head">
        <div class="plan-title">
          <div>
            <h2>{{ current.name }} <span class="muted small">v{{ current.version }}</span></h2>
            <div class="muted small">
              {{ date(current.period_start) }} → {{ date(current.period_end) }}
              <template v-if="current.approved_on"> · {{ t('strategy.approvedOn') }} {{ date(current.approved_on) }}</template>
            </div>
          </div>
          <div class="plan-actions">
            <Tag :value="t(`strategy.statuses.${current.status}`)" :severity="statusSeverity(current.status)" />
            <Button v-if="current.editable" :label="t('strategy.editPlan')" icon="pi pi-pencil" text @click="openPlan(current)" />
            <Button v-if="current.editable" :label="t('strategy.approve')" icon="pi pi-check" @click="approvePlan" />
            <Button v-else :label="t('strategy.newVersion')" icon="pi pi-clone" outlined @click="newVersion" />
          </div>
        </div>

        <div class="plan-grid">
          <div>
            <div class="label">{{ t('strategy.mission') }}</div>
            <p>{{ current.mission || '—' }}</p>
          </div>
          <div>
            <div class="label">{{ t('strategy.vision') }}</div>
            <p>{{ current.vision || '—' }}</p>
          </div>
          <div class="full">
            <div class="label">{{ t('strategy.values') }}</div>
            <div class="chips">
              <Tag v-for="value in current.values" :key="value" :value="value" severity="secondary" />
              <span v-if="!current.values.length" class="muted">—</span>
            </div>
          </div>
        </div>
      </div>

      <Tabs v-model:value="tab">
        <TabList>
          <Tab value="plan">{{ t('strategy.tabPlan') }}</Tab>
          <Tab value="review">{{ t('strategy.tabReview') }}</Tab>
        </TabList>
        <TabPanels>
          <TabPanel value="plan">
            <div class="toolbar">
              <Button v-if="current.editable" :label="t('strategy.newGoal')" icon="pi pi-plus" size="small" @click="openGoal()" />
            </div>
            <DataTable :value="current.goals" dataKey="id" stripedRows>
              <Column field="title" :header="t('strategy.goalTitle')" />
              <Column field="metric_label" :header="t('strategy.metric')" />
              <Column :header="t('strategy.baseline')">
                <template #body="{ data }">{{ number(data.baseline) }}</template>
              </Column>
              <Column :header="t('strategy.current')">
                <template #body="{ data }">
                  {{ number(data.current) }}<span v-if="data.unit" class="muted small"> {{ data.unit }}</span>
                </template>
              </Column>
              <Column :header="t('strategy.target')">
                <template #body="{ data }">{{ number(data.target) }}<span v-if="data.unit" class="muted small"> {{ data.unit }}</span></template>
              </Column>
              <Column :header="t('strategy.progress')" style="min-width: 11rem">
                <template #body="{ data }">
                  <ProgressBar :value="data.percent || 0" :showValue="false" :style="{ height: '8px' }" />
                  <span class="muted small">{{ data.percent !== null ? data.percent + ' %' : '—' }}</span>
                </template>
              </Column>
              <Column :header="t('strategy.status')">
                <template #body="{ data }">
                  <Tag :value="t(`strategy.statuses.${data.status}`)" :severity="statusSeverity(data.status)" />
                </template>
              </Column>
              <Column field="owner" :header="t('strategy.owner')" />
              <Column :header="t('strategy.dueOn')">
                <template #body="{ data }">{{ date(data.due_on) }}</template>
              </Column>
              <Column header="">
                <template #body="{ data }">
                  <Button icon="pi pi-chart-line" text size="small" :aria-label="t('strategy.recordProgress')" @click="openProgress(data)" />
                  <Button
                    v-if="current.editable"
                    icon="pi pi-pencil"
                    text
                    size="small"
                    :aria-label="t('strategy.editGoal')"
                    @click="openGoal(data)"
                  />
                </template>
              </Column>
            </DataTable>
          </TabPanel>

          <TabPanel value="review">
            <div class="toolbar review-toolbar">
              <div class="field">
                <label>{{ t('strategy.reviewPeriod') }}</label>
                <InputText v-model="reviewPeriod" placeholder="2026-T2" />
              </div>
              <Button :label="t('strategy.loadReview')" icon="pi pi-refresh" @click="loadReview" />
              <Tag v-if="review" :value="`${review.goals.length} ${t('strategy.goals').toLowerCase()}`" severity="info" />
            </div>
            <DataTable v-if="review" :value="review.goals" dataKey="goal_id" stripedRows>
              <Column field="title" :header="t('strategy.goalTitle')" />
              <Column :header="t('strategy.baseline')">
                <template #body="{ data }">{{ number(data.baseline) }}</template>
              </Column>
              <Column :header="t('strategy.value')">
                <template #body="{ data }">
                  {{ number(data.value) }}<span v-if="data.unit" class="muted small"> {{ data.unit }}</span>
                  <Tag v-if="!data.recorded" :value="t('strategy.computed')" severity="secondary" />
                </template>
              </Column>
              <Column :header="t('strategy.target')">
                <template #body="{ data }">{{ number(data.target) }}</template>
              </Column>
              <Column :header="t('strategy.progress')">
                <template #body="{ data }">{{ data.percent !== null ? data.percent + ' %' : '—' }}</template>
              </Column>
              <Column :header="t('strategy.status')">
                <template #body="{ data }">
                  <Tag :value="t(`strategy.statuses.${data.status}`)" :severity="statusSeverity(data.status)" />
                </template>
              </Column>
              <Column field="note" :header="t('strategy.note')" />
            </DataTable>
          </TabPanel>
        </TabPanels>
      </Tabs>
    </template>

    <Dialog v-model:visible="planDialog" modal :header="planForm.id ? t('strategy.editPlan') : t('strategy.newPlan')" style="width: 36rem">
      <div class="form-grid">
        <div class="field full">
          <label>{{ t('strategy.title') }} *</label>
          <InputText v-model="planForm.name" />
        </div>
        <div class="field">
          <label>{{ t('strategy.period') }} — début *</label>
          <DatePicker v-model="planForm.period_start" dateFormat="yy-mm-dd" />
        </div>
        <div class="field">
          <label>{{ t('strategy.period') }} — fin *</label>
          <DatePicker v-model="planForm.period_end" dateFormat="yy-mm-dd" />
        </div>
        <div class="field full">
          <label>{{ t('strategy.mission') }}</label>
          <Textarea v-model="planForm.mission" rows="3" />
        </div>
        <div class="field full">
          <label>{{ t('strategy.vision') }}</label>
          <Textarea v-model="planForm.vision" rows="3" />
        </div>
        <div class="field full">
          <label>{{ t('strategy.values') }}</label>
          <InputText v-model="planForm.valuesText" placeholder="Exigence, Bienveillance" />
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="planDialog = false" />
        <Button :label="t('common.save')" :loading="saving" @click="savePlan" />
      </template>
    </Dialog>

    <Dialog v-model:visible="goalDialog" modal :header="goalForm.id ? t('strategy.editGoal') : t('strategy.newGoal')" style="width: 32rem">
      <div class="form-grid">
        <div class="field full">
          <label>{{ t('strategy.goalTitle') }} *</label>
          <InputText v-model="goalForm.title" />
        </div>
        <div class="field">
          <label>{{ t('strategy.metric') }} *</label>
          <Select v-model="goalForm.metric" :options="metricOptions" optionLabel="label" optionValue="value" />
        </div>
        <div class="field">
          <label>{{ t('strategy.owner') }}</label>
          <Select v-model="goalForm.owner_staff_id" :options="staffOptions" optionLabel="label" optionValue="value" filter />
        </div>
        <div class="field">
          <label>{{ t('strategy.baseline') }}</label>
          <InputNumber v-model="goalForm.baseline" :maxFractionDigits="1" />
        </div>
        <div class="field">
          <label>{{ t('strategy.target') }} *</label>
          <InputNumber v-model="goalForm.target" :maxFractionDigits="1" />
        </div>
        <div class="field">
          <label>{{ t('strategy.dueOn') }}</label>
          <DatePicker v-model="goalForm.due_on" dateFormat="yy-mm-dd" />
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="goalDialog = false" />
        <Button :label="t('common.save')" :loading="saving" @click="saveGoal" />
      </template>
    </Dialog>

    <Dialog v-model:visible="progressDialog" modal :header="t('strategy.recordProgress')" style="width: 32rem">
      <p class="muted small" style="margin-top: 0">{{ progressGoal?.title }}</p>
      <div class="form-grid">
        <div class="field">
          <label>{{ t('strategy.periodLabel') }} *</label>
          <InputText v-model="progressForm.period" />
        </div>
        <div class="field">
          <label>{{ t('strategy.value') }} *</label>
          <InputNumber v-model="progressForm.value" :maxFractionDigits="1" />
        </div>
        <div class="field full">
          <label>{{ t('strategy.note') }}</label>
          <Textarea v-model="progressForm.note" rows="3" />
        </div>
      </div>
      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="progressDialog = false" />
        <Button :label="t('common.save')" :loading="saving" @click="saveProgress" />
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
import Message from 'primevue/message';
import ProgressBar from 'primevue/progressbar';
import { useToast } from 'primevue/usetoast';
import { api, firstError } from '../api';
import { lookups, ensureLookups } from '../stores/lookups';
import { date } from '../lib/format';

const { t } = useI18n();
const toast = useToast();

const plans = ref([]);
const selectedId = ref(null);
const current = ref(null);
const tab = ref('plan');
const saving = ref(false);
const metrics = ref([]);

const planDialog = ref(false);
const planForm = ref({});
const goalDialog = ref(false);
const goalForm = ref({});
const progressDialog = ref(false);
const progressGoal = ref(null);
const progressForm = ref({});

const review = ref(null);
const reviewPeriod = ref('');

const planOptions = computed(() => plans.value.map((plan) => ({
  label: `${plan.name} · v${plan.version}`,
  value: plan.id,
})));
const metricOptions = computed(() => metrics.value.map((metric) => ({ label: metric.label, value: metric.key })));
const staffOptions = computed(() => (lookups.staff || []).map((member) => ({
  label: `${member.first_name} ${member.last_name}`.trim(),
  value: member.id,
})));

const severityByStatus = {
  draft: 'secondary',
  approved: 'success',
  archived: 'contrast',
  achieved: 'success',
  on_track: 'success',
  at_risk: 'warn',
  off_track: 'danger',
  no_data: 'secondary',
};

function statusSeverity(status) {
  return severityByStatus[status] || 'info';
}

function number(value) {
  return value === null || value === undefined ? '—' : new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 }).format(value);
}

function reportError(e) {
  toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
}

async function loadPlans() {
  const response = await api.get('/strategy/plans');
  plans.value = response.items || [];

  if (!plans.value.length) {
    current.value = null;
    return;
  }

  const next = plans.value.some((plan) => plan.id === selectedId.value) ? selectedId.value : plans.value[0].id;
  await loadPlan(next);
}

async function loadPlan(id) {
  selectedId.value = id;
  current.value = await api.get(`/strategy/plans/${id}`);
  review.value = null;
}

async function selectPlan(id) {
  try {
    await loadPlan(id);
  } catch (e) {
    reportError(e);
  }
}

function openPlan(plan) {
  planForm.value = plan
    ? {
      id: plan.id,
      name: plan.name,
      period_start: plan.period_start ? new Date(plan.period_start) : null,
      period_end: plan.period_end ? new Date(plan.period_end) : null,
      mission: plan.mission,
      vision: plan.vision,
      valuesText: (plan.values || []).join(', '),
    }
    : { id: null, name: '', period_start: null, period_end: null, mission: '', vision: '', valuesText: '' };
  planDialog.value = true;
}

function iso(value) {
  if (!value) return null;
  const day = new Date(value);
  return `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}`;
}

async function savePlan() {
  saving.value = true;
  const payload = {
    name: planForm.value.name,
    period_start: iso(planForm.value.period_start),
    period_end: iso(planForm.value.period_end),
    mission: planForm.value.mission,
    vision: planForm.value.vision,
    values: (planForm.value.valuesText || '').split(',').map((value) => value.trim()).filter(Boolean),
  };

  try {
    if (planForm.value.id) {
      current.value = await api.put(`/strategy/plans/${planForm.value.id}`, payload);
      selectedId.value = current.value.id;
    } else {
      const created = await api.post('/strategy/plans', payload);
      selectedId.value = created.id;
    }
    planDialog.value = false;
    await loadPlans();
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

async function approvePlan() {
  try {
    current.value = await api.post(`/strategy/plans/${current.value.id}/approve`, {});
    await loadPlans();
  } catch (e) {
    reportError(e);
  }
}

async function newVersion() {
  try {
    const copy = await api.post(`/strategy/plans/${current.value.id}/new-version`, {});
    selectedId.value = copy.id;
    await loadPlans();
  } catch (e) {
    reportError(e);
  }
}

function openGoal(goal) {
  goalForm.value = goal
    ? {
      id: goal.id,
      title: goal.title,
      metric: goal.metric,
      baseline: goal.baseline,
      target: goal.target,
      owner_staff_id: goal.owner_staff_id,
      due_on: goal.due_on ? new Date(goal.due_on) : null,
    }
    : { id: null, title: '', metric: 'attendance_rate', baseline: null, target: 100, owner_staff_id: null, due_on: null };
  goalDialog.value = true;
}

async function saveGoal() {
  saving.value = true;
  const payload = {
    title: goalForm.value.title,
    metric: goalForm.value.metric,
    baseline: goalForm.value.baseline,
    target: goalForm.value.target,
    owner_staff_id: goalForm.value.owner_staff_id,
    due_on: iso(goalForm.value.due_on),
  };

  try {
    if (goalForm.value.id) {
      await api.put(`/strategy/goals/${goalForm.value.id}`, payload);
    } else {
      await api.post(`/strategy/plans/${current.value.id}/goals`, payload);
    }
    goalDialog.value = false;
    await loadPlan(current.value.id);
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

function openProgress(goal) {
  progressGoal.value = goal;
  progressForm.value = { period: reviewPeriod.value || '', value: goal.current, note: '' };
  progressDialog.value = true;
}

async function saveProgress() {
  saving.value = true;
  try {
    await api.post(`/strategy/goals/${progressGoal.value.id}/progress`, progressForm.value);
    progressDialog.value = false;
    await loadPlan(current.value.id);
  } catch (e) {
    reportError(e);
  } finally {
    saving.value = false;
  }
}

async function loadReview() {
  try {
    const query = reviewPeriod.value ? `?period=${encodeURIComponent(reviewPeriod.value)}` : '';
    review.value = await api.get(`/strategy/plans/${current.value.id}/review${query}`);
    reviewPeriod.value = review.value.period;
  } catch (e) {
    reportError(e);
  }
}

onMounted(async () => {
  await ensureLookups(['staff', 'terms']);
  try {
    const response = await api.get('/strategy/metrics');
    metrics.value = response.items || [];
    await loadPlans();
  } catch (e) {
    reportError(e);
  }
});
</script>

<style scoped>
.header-actions { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
.card { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 1.1rem 1.25rem; margin-bottom: 1rem; }
.plan-title { display: flex; justify-content: space-between; gap: 1rem; align-items: flex-start; flex-wrap: wrap; }
.plan-title h2 { margin: 0 0 .2rem; font-size: 1.15rem; }
.plan-actions { display: flex; gap: .4rem; align-items: center; flex-wrap: wrap; }
.plan-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-top: 1rem; }
.plan-grid .full { grid-column: 1 / -1; }
.plan-grid p { margin: .2rem 0 0; }
.label { font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: var(--faint); font-weight: 700; }
.chips { display: flex; gap: .35rem; flex-wrap: wrap; margin-top: .3rem; }
.toolbar { margin-bottom: 1rem; }
.review-toolbar { display: flex; gap: .75rem; align-items: flex-end; flex-wrap: wrap; }
.form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
.field { display: flex; flex-direction: column; gap: .25rem; }
.field.full { grid-column: 1 / -1; }
</style>
