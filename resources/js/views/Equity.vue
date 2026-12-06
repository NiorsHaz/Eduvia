<template>
  <div>
    <div class="page-header">
      <div>
        <h1>{{ t('equity.title') }}</h1>
        <p class="muted subtitle">{{ t('equity.subtitle') }}</p>
      </div>
    </div>

    <Tabs v-model:value="tab">
      <TabList>
        <Tab value="report">{{ t('equity.tabReport') }}</Tab>
        <Tab value="flags">{{ t('equity.tabFlags') }}</Tab>
      </TabList>

      <TabPanels>
        <TabPanel value="report">
          <div class="card report-toolbar">
            <Select
              v-model="dimension"
              :options="dimensionOptions"
              optionLabel="label"
              optionValue="value"
              @update:modelValue="load"
            />
            <Select
              v-model="termId"
              :options="termOptions"
              optionLabel="label"
              optionValue="value"
              :placeholder="t('equity.allTerms')"
              showClear
              @update:modelValue="load"
            />
            <div class="grow"></div>
            <Button :label="t('common.export')" icon="pi pi-download" outlined @click="exportCsv" />
          </div>

          <Message v-if="!report" severity="info" :closable="false">{{ t('common.loading') }}</Message>

          <template v-else>
            <div class="card summary">
              <div>
                <span class="label">{{ t('equity.population') }}</span>
                <strong>{{ report.population.students }}</strong>
              </div>
              <div>
                <span class="label">{{ t('equity.dimension') }}</span>
                <strong>{{ report.dimension_label }}</strong>
              </div>
              <div>
                <span class="label">{{ t('equity.minGroup') }}</span>
                <strong>{{ report.thresholds.min_group }}</strong>
              </div>
            </div>

            <div class="card">
              <h2>{{ t('equity.alerts') }}</h2>
              <Message v-if="!report.alerts.length" severity="success" :closable="false">{{ t('equity.noAlerts') }}</Message>
              <div v-for="(alert, index) in report.alerts" :key="index" class="alert">
                <Tag
                  :value="alert.kind === 'ratio' ? `× ${alert.ratio}` : `− ${alert.gap_points} pts`"
                  severity="warn"
                />
                <div>
                  <div><strong>{{ alert.group }}</strong> · {{ alert.metric_label }}</div>
                  <div class="muted small">
                    {{ number(alert.group_value) }} {{ alert.unit }}
                    ({{ alert.group_numerator }} / {{ alert.group_denominator }})
                    · {{ t('equity.reference') }} {{ number(alert.reference_value) }} {{ alert.unit }}
                    ({{ alert.reference_numerator }} / {{ alert.reference_denominator }})
                  </div>
                </div>
              </div>
            </div>

            <div v-for="metric in rateMetrics" :key="metric.key" class="card">
              <h2>{{ metric.label }}</h2>
              <DataTable :value="rowsFor(metric.key)" dataKey="key" stripedRows size="small">
                <Column field="label" :header="t('equity.group')" />
                <Column :header="t('equity.students')">
                  <template #body="{ data }">{{ data.suppressed ? '—' : data.students }}</template>
                </Column>
                <Column :header="t('equity.numerator')">
                  <template #body="{ data }">{{ data.numerator }}</template>
                </Column>
                <Column :header="t('equity.denominator')">
                  <template #body="{ data }">{{ data.denominator }}</template>
                </Column>
                <Column :header="t('equity.value')">
                  <template #body="{ data }">
                    <Tag v-if="data.suppressed" :value="t('equity.insufficient')" severity="secondary" />
                    <template v-else>{{ number(data.value) }} <span class="muted small">{{ metric.unit }}</span></template>
                  </template>
                </Column>
                <Column :header="t('equity.vsReference')">
                  <template #body="{ data }">
                    {{ data.difference === null ? '—' : (data.difference > 0 ? '+' : '') + number(data.difference) }}
                  </template>
                </Column>
              </DataTable>
            </div>

            <p class="muted small">{{ t('equity.aggregateNote') }}</p>
          </template>
        </TabPanel>

        <TabPanel value="flags">
          <div class="card">
            <div class="report-toolbar">
              <h2 class="flags-title">{{ t('equity.flagsTitle') }}</h2>
              <div class="grow"></div>
              <Button
                v-if="canManage"
                :label="t('equity.newFlag')"
                icon="pi pi-plus"
                @click="openFlag"
              />
            </div>

            <DataTable :value="flags" dataKey="id" stripedRows size="small">
              <Column :header="t('equity.student')">
                <template #body="{ data }">
                  <div>{{ data.student_name || '—' }}</div>
                  <div class="muted small">{{ data.student_number }}</div>
                </template>
              </Column>
              <Column :header="t('equity.flagType')">
                <template #body="{ data }">{{ t(`equity.flagTypes.${data.type}`) }}</template>
              </Column>
              <Column :header="t('equity.flagNote')">
                <template #body="{ data }">
                  <span class="muted">{{ data.note || '—' }}</span>
                </template>
              </Column>
              <Column :header="t('equity.confidential')">
                <template #body="{ data }">
                  <Tag v-if="data.confidential" :value="t('equity.confidential')" severity="secondary" />
                  <span v-else>—</span>
                </template>
              </Column>
              <Column :header="t('equity.status')">
                <template #body="{ data }">
                  <Tag
                    :value="data.is_active ? t('equity.active') : t('equity.revoked')"
                    :severity="data.is_active ? 'success' : 'secondary'"
                  />
                </template>
              </Column>
              <Column field="created_by" :header="t('equity.createdBy')" />
              <Column :header="t('equity.createdAt')">
                <template #body="{ data }">{{ data.created_at || '—' }}</template>
              </Column>
              <Column :header="t('common.actions')">
                <template #body="{ data }">
                  <Button
                    v-if="canManage && data.is_active"
                    icon="pi pi-times"
                    text
                    rounded
                    severity="danger"
                    :aria-label="t('equity.revoke')"
                    @click="revokeFlag(data)"
                  />
                </template>
              </Column>
              <template #empty>{{ t('equity.noFlags') }}</template>
            </DataTable>

            <p class="muted small flags-note">{{ t('equity.flagsNote') }}</p>
          </div>
        </TabPanel>
      </TabPanels>
    </Tabs>

    <Dialog
      v-model:visible="flagDialog"
      modal
      :header="t('equity.newFlag')"
      :style="{ width: '540px' }"
    >
      <Message v-if="flagError" severity="error" :closable="false" class="flag-error">{{ flagError }}</Message>

      <div class="flag-grid">
        <div class="span-2">
          <label for="flag-student">{{ t('equity.student') }} *</label>
          <Select
            id="flag-student"
            v-model="flagForm.student_id"
            :options="studentOptions"
            optionLabel="label"
            optionValue="value"
            filter
            fluid
            :placeholder="t('equity.selectStudent')"
          />
        </div>
        <div>
          <label for="flag-type">{{ t('equity.flagType') }} *</label>
          <Select
            id="flag-type"
            v-model="flagForm.type"
            :options="typeOptions"
            optionLabel="label"
            optionValue="value"
            fluid
          />
        </div>
        <div class="check-row">
          <ToggleSwitch v-model="flagForm.confidential" inputId="flag-confidential" />
          <label for="flag-confidential" class="inline">{{ t('equity.confidential') }}</label>
        </div>
        <div class="span-2">
          <label for="flag-note">{{ t('equity.flagNote') }}</label>
          <Textarea id="flag-note" v-model="flagForm.note" rows="3" autoResize fluid />
        </div>
      </div>

      <template #footer>
        <Button :label="t('common.cancel')" severity="secondary" text @click="flagDialog = false" />
        <Button :label="t('common.save')" :loading="flagSaving" @click="saveFlag" />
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
import Select from 'primevue/select';
import Dialog from 'primevue/dialog';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import ToggleSwitch from 'primevue/toggleswitch';
import { useToast } from 'primevue/usetoast';
import { api, getToken, firstError } from '../api';
import { can } from '../stores/auth';
import { lookups, ensureLookups } from '../stores/lookups';

const { t } = useI18n();
const toast = useToast();

const tab = ref('report');

const dimension = ref('gender');
const termId = ref(null);
const report = ref(null);

const flags = ref([]);
const flagDialog = ref(false);
const flagSaving = ref(false);
const flagError = ref('');
const studentOptions = ref([]);
const flagForm = ref({ student_id: null, type: 'support_needs', note: '', confidential: true });

const canManage = computed(() => can('equity.manage'));

const FLAG_TYPES = ['support_needs', 'disability', 'language', 'financial_hardship'];

const typeOptions = computed(() => FLAG_TYPES.map((type) => ({
    value: type,
    label: t(`equity.flagTypes.${type}`),
})));

const dimensionOptions = computed(() => ['gender', 'level', 'category', 'flag'].map((key) => ({
    value: key,
    label: t(`equity.dimensions.${key}`),
})));

const termOptions = computed(() => (lookups.terms || []).map((term) => ({
    value: term.id,
    label: term.name,
})));

const rateMetrics = computed(() => {
    const definitions = Object.fromEntries((report.value?.metrics || []).map((metric) => [metric.key, metric]));
    return ['attendance', 'pass_rate', 'discipline', 'exclusions', 'fee_waivers'].map((key) => ({
        key,
        label: t(`equity.metrics.${key}`),
        unit: definitions[key]?.unit || '',
    }));
});

function number(value) {
    return value === null || value === undefined
        ? '—'
        : new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 1 }).format(value);
}

function rowsFor(key) {
    if (!report.value) return [];
    const reference = report.value.population.metrics[key]?.value ?? null;

    return report.value.groups.map((group) => {
        const metric = group.metrics[key];
        const value = metric.suppressed ? null : metric.value;

        return {
            key: group.key,
            label: group.label,
            students: group.students,
            suppressed: group.suppressed,
            numerator: metric.numerator,
            denominator: metric.denominator,
            value,
            difference: value !== null && reference !== null ? Math.round((value - reference) * 10) / 10 : null,
        };
    });
}

async function load() {
    try {
        report.value = await api.get('/equity/report', {
            dimension: dimension.value,
            term_id: termId.value,
        });
    } catch (error) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(error), life: 5000 });
    }
}

async function exportCsv() {
    try {
        const query = new URLSearchParams({ dimension: dimension.value });
        if (termId.value) query.append('term_id', termId.value);

        const response = await fetch(`/api/v1/equity/export?${query.toString()}`, {
            headers: { Authorization: `Bearer ${getToken()}`, Accept: 'text/csv' },
        });

        if (!response.ok) throw new Error('Export impossible.');

        const blob = await response.blob();
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `equite-${dimension.value}.csv`;
        link.click();
        URL.revokeObjectURL(link.href);
    } catch (error) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(error), life: 4000 });
    }
}

async function loadFlags() {
    try {
        const response = await api.get('/equity/flags');
        flags.value = response.items || [];
    } catch (error) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(error), life: 5000 });
    }
}

async function loadStudents() {
    if (studentOptions.value.length) return;

    try {
        const response = await api.get('/students', { per_page: 300, status: 'enrolled' });
        studentOptions.value = (response.data || []).map((student) => ({
            label: `${student.first_name} ${student.last_name} — ${student.student_number}`,
            value: student.id,
        }));
    } catch (error) {
        /* The picker stays empty; equity.view holders also hold students.view. */
    }
}

function openFlag() {
    flagError.value = '';
    flagForm.value = { student_id: null, type: 'support_needs', note: '', confidential: true };
    loadStudents();
    flagDialog.value = true;
}

async function saveFlag() {
    flagError.value = '';

    if (!flagForm.value.student_id) {
        flagError.value = t('equity.selectStudent');
        return;
    }

    flagSaving.value = true;

    try {
        await api.post('/equity/flags', flagForm.value);
        toast.add({ severity: 'success', summary: t('equity.flagSaved'), life: 2500 });
        flagDialog.value = false;
        await loadFlags();
    } catch (error) {
        flagError.value = firstError(error);
    } finally {
        flagSaving.value = false;
    }
}

async function revokeFlag(flag) {
    if (!window.confirm(t('equity.revokeConfirm'))) return;

    try {
        await api.delete(`/equity/flags/${flag.id}`);
        toast.add({ severity: 'success', summary: t('equity.flagRevoked'), life: 2500 });
        await loadFlags();
    } catch (error) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(error), life: 5000 });
    }
}

onMounted(async () => {
    await ensureLookups(['terms']);
    await Promise.all([load(), loadFlags()]);
});
</script>

<style scoped>
.page-header { display: flex; justify-content: space-between; gap: 1rem; align-items: flex-start; flex-wrap: wrap; }
.subtitle { margin: .2rem 0 1rem; }
.card { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 1.1rem 1.25rem; margin-bottom: 1rem; }
.card h2 { margin: 0 0 .75rem; font-size: 1.02rem; }
.summary { display: flex; gap: 2.5rem; flex-wrap: wrap; }
.summary div { display: flex; flex-direction: column; gap: .2rem; }
.summary strong { font-size: 1.15rem; }
.label { font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: var(--faint); font-weight: 700; }
.alert { display: flex; gap: .75rem; align-items: flex-start; padding: .5rem 0; border-top: 1px solid var(--line); }
.alert:first-of-type { border-top: 0; }
.report-toolbar { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
.report-toolbar h2.flags-title { margin: 0; }
.grow { flex: 1; }
.flags-note { margin: .9rem 0 0; }
.flag-error { margin-bottom: .9rem; }
.flag-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .85rem 1rem; align-items: end; }
.flag-grid .span-2 { grid-column: 1 / -1; }
.flag-grid label { display: block; font-size: 12px; font-weight: 600; margin-bottom: .35rem; }
.flag-grid label.inline { margin: 0; font-weight: 500; }
.check-row { display: flex; align-items: center; gap: .5rem; padding-bottom: .55rem; }

@media (max-width: 640px) {
    .flag-grid { grid-template-columns: 1fr; }
    .flag-grid .span-2 { grid-column: auto; }
}
</style>
