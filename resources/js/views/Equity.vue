<template>
  <div>
    <div class="page-header">
      <div>
        <h1>{{ t('equity.title') }}</h1>
        <p class="muted subtitle">{{ t('equity.subtitle') }}</p>
      </div>
      <div class="header-actions">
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
        <Button :label="t('common.export')" icon="pi pi-download" outlined @click="exportCsv" />
      </div>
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
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DataTable from 'primevue/datatable';
import Column from 'primevue/column';
import Button from 'primevue/button';
import Select from 'primevue/select';
import Message from 'primevue/message';
import Tag from 'primevue/tag';
import { useToast } from 'primevue/usetoast';
import { api, getToken, firstError } from '../api';
import { lookups, ensureLookups } from '../stores/lookups';

const { t } = useI18n();
const toast = useToast();

const dimension = ref('gender');
const termId = ref(null);
const report = ref(null);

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

onMounted(async () => {
  await ensureLookups(['terms']);
  await load();
});
</script>

<style scoped>
.page-header { display: flex; justify-content: space-between; gap: 1rem; align-items: flex-start; flex-wrap: wrap; }
.subtitle { margin: .2rem 0 0; }
.header-actions { display: flex; gap: .5rem; align-items: center; flex-wrap: wrap; }
.card { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 1.1rem 1.25rem; margin-bottom: 1rem; }
.card h2 { margin: 0 0 .75rem; font-size: 1.02rem; }
.summary { display: flex; gap: 2.5rem; flex-wrap: wrap; }
.summary div { display: flex; flex-direction: column; gap: .2rem; }
.summary strong { font-size: 1.15rem; }
.label { font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: var(--faint); font-weight: 700; }
.alert { display: flex; gap: .75rem; align-items: flex-start; padding: .5rem 0; border-top: 1px solid var(--line); }
.alert:first-of-type { border-top: 0; }
</style>
