<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import Button from 'primevue/button';
import ProgressBar from 'primevue/progressbar';
import { api, firstError } from '../api';
import { money, number, attendanceLabels, localeCode } from '../lib/format';
import { auth, can } from '../stores/auth';
import { useToast } from 'primevue/usetoast';

const data = ref(null);
const loading = ref(true);
const toast = useToast();
const router = useRouter();
const canSeeFinance = computed(() => can('finance.view'));
const today = new Date().toLocaleDateString(localeCode(), { weekday: 'long', day: 'numeric', month: 'long' });
const firstName = computed(() => (auth.user?.name || '').split(' ')[0] || '');
const canSeeCompliance = computed(() => can('compliance.view') && !!data.value?.compliance);
const canSeeSupport = computed(() => can('support.view') && !!data.value?.support);
const canSeeDiscipline = computed(() => can('discipline.view') && !!data.value?.discipline);
const canSeeFacilities = computed(() => can('facilities.view') && !!data.value?.facilities);
const canSeeComms = computed(() => can('comms.view') && !!data.value?.comms);
const quickCols = computed(() => (2 + (canSeeFinance.value ? 1 : 0) + (canSeeCompliance.value ? 1 : 0) + (canSeeSupport.value ? 1 : 0) + (canSeeDiscipline.value ? 1 : 0) + (canSeeFacilities.value ? 1 : 0) + (canSeeComms.value ? 1 : 0)));

const attendance = computed(() => {
    const rows = data.value?.attendance_today || {};
    const total = Object.values(rows).reduce((sum, value) => sum + Number(value), 0);
    return { rows, total };
});

const outstandingRatio = computed(() => {
    const finance = data.value?.finance;
    if (!finance || !finance.billed) return 0;
    return Math.min(100, Math.round((finance.outstanding / finance.billed) * 100));
});

onMounted(async () => {
    try {
        data.value = await api.get('/dashboard');
    } catch (e) {
        toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <div class="page">
        <div class="page-head">
            <div>
                <div class="eyebrow">{{ today }}</div>
                <h1>Bonjour, {{ firstName }}.</h1>
                <p>{{ data?.year?.name }} · {{ data?.term?.name || 'Aucun trimestre ouvert' }} — vue consolidée de l’établissement.</p>
            </div>
            <div class="flex gap-2 wrap">
                <Button label="Saisir les présences" icon="pi pi-calendar-clock" size="small" outlined @click="router.push({ name: 'attendance' })" />
                <Button label="Nouvel élève" icon="pi pi-plus" size="small" @click="router.push({ name: 'students' })" />
            </div>
        </div>

        <div class="grid" :class="canSeeFinance ? 'cols-4' : 'cols-3'">
            <div class="card stat">
                <div class="stat-top">
                    <span class="stat-ic ic-brand"><i class="pi pi-users"></i></span>
                    <span class="stat-label">Élèves inscrits</span>
                </div>
                <div class="stat-value">{{ data?.counts?.students ?? '—' }}</div>
                <div class="stat-note">{{ data?.counts?.classes ?? 0 }} classes · {{ data?.counts?.staff ?? 0 }} membres du personnel</div>
            </div>
            <div class="card stat">
                <div class="stat-top">
                    <span class="stat-ic ic-green"><i class="pi pi-check-circle"></i></span>
                    <span class="stat-label">Présences aujourd’hui</span>
                </div>
                <div class="stat-value">{{ attendance.total }}</div>
                <div class="stat-note">
                    <span v-for="(value, key) in attendance.rows" :key="key" class="pill">{{ attendanceLabels[key] || key }} {{ value }}</span>
                    <span v-if="!attendance.total" class="muted">Aucun appel enregistré</span>
                </div>
            </div>
            <div v-if="canSeeFinance" class="card stat">
                <div class="stat-top">
                    <span class="stat-ic ic-amber"><i class="pi pi-wallet"></i></span>
                    <span class="stat-label">Reste à percevoir</span>
                </div>
                <div class="stat-value">{{ money(data?.finance?.outstanding) }}</div>
                <ProgressBar :value="outstandingRatio" :showValue="false" style="height: 6px; margin-top: 12px" />
                <div class="stat-note">{{ outstandingRatio }} % du facturé · {{ money(data?.finance?.collected_this_month) }} ce mois</div>
            </div>
            <div class="card stat">
                <div class="stat-top">
                    <span class="stat-ic ic-violet"><i class="pi pi-inbox"></i></span>
                    <span class="stat-label">À traiter</span>
                </div>
                <div class="stat-value">{{ (data?.pending_validation ?? 0) + (data?.pending_promotions ?? 0) }}</div>
                <div class="stat-note">{{ data?.pending_validation ?? 0 }} évaluations ouvertes · {{ data?.pending_promotions ?? 0 }} décisions en attente</div>
            </div>
        </div>

        <div class="grid cols-2" style="margin-top: 14px">
            <div class="card">
                <div class="flex justify-between items-center" style="margin-bottom: 12px">
                    <h3 class="section-title" style="margin: 0">Effectifs par niveau</h3>
                    <Button label="Structure" text size="small" @click="router.push({ name: 'structure' })" />
                </div>
                <div v-if="data?.enrollment_by_level?.length" class="bars">
                    <div v-for="row in data.enrollment_by_level" :key="row.level" class="bar-row">
                        <span class="bar-label">{{ row.level }}</span>
                        <div class="bar-track">
                            <div class="bar-fill" :style="{ width: Math.min(100, (row.total / Math.max(...data.enrollment_by_level.map((r) => r.total))) * 100) + '%' }"></div>
                        </div>
                        <span class="bar-value mono">{{ row.total }}</span>
                    </div>
                </div>
                <div v-else class="empty">Aucune inscription pour l’année en cours.</div>
            </div>

            <div class="card">
                <div class="flex justify-between items-center" style="margin-bottom: 12px">
                    <h3 class="section-title" style="margin: 0">Activité récente</h3>
                    <Button label="Journal" text size="small" @click="router.push({ name: 'audit' })" />
                </div>
                <div v-if="data?.recent_activity?.length" class="activity">
                    <div v-for="item in data.recent_activity" :key="item.id" class="activity-row">
                        <div class="activity-dot"></div>
                        <div class="grow">
                            <div class="small"><strong>{{ item.causer || 'Système' }}</strong> — {{ item.description }}</div>
                            <div class="hint">{{ item.at }}</div>
                        </div>
                    </div>
                </div>
                <div v-else class="empty">Aucune activité enregistrée.</div>
            </div>
        </div>

        <div class="grid" :class="`cols-${quickCols}`" style="margin-top: 14px">
            <div class="card quick" @click="router.push({ name: 'gradebook' })">
                <i class="pi pi-pencil"></i>
                <div>
                    <strong>Saisie des notes</strong>
                    <div class="hint">Évaluations, verrouillage et validation par classe.</div>
                </div>
            </div>
            <div v-if="canSeeFinance" class="card quick" @click="router.push({ name: 'finance' })">
                <i class="pi pi-wallet"></i>
                <div>
                    <strong>Encaisser un paiement</strong>
                    <div class="hint">{{ data?.finance?.pending_verification ?? 0 }} paiement(s) en attente de vérification.</div>
                </div>
            </div>
            <div v-if="canSeeCompliance" class="card quick" @click="router.push({ name: 'compliance' })">
                <i class="pi pi-shield"></i>
                <div>
                    <strong>Conformité</strong>
                    <div class="hint">
                        {{ data?.compliance?.overdue ?? 0 }} échéance(s) en retard · {{ data?.compliance?.due_soon ?? 0 }} sous 30 jours
                        <span v-if="data?.compliance?.insurance_expiring"> · {{ data.compliance.insurance_expiring }} assurance(s) à renouveler</span>
                    </div>
                </div>
            </div>
            <div v-if="canSeeSupport" class="card quick" @click="router.push({ name: 'services' })">
                <i class="pi pi-heart"></i>
                <div>
                    <strong>Services aux élèves</strong>
                    <div class="hint">
                        {{ data?.support?.reviews_due ?? 0 }} revue(s) de plan à traiter · {{ data?.support?.referrals_open ?? 0 }} orientation(s) ouverte(s)
                    </div>
                </div>
            </div>
            <div v-if="canSeeDiscipline" class="card quick" @click="router.push({ name: 'discipline' })">
                <i class="pi pi-exclamation-triangle"></i>
                <div>
                    <strong>Discipline</strong>
                    <div class="hint">
                        {{ data?.discipline?.open_incidents ?? 0 }} dossier(s) ouvert(s) · {{ data?.discipline?.appeals_open ?? 0 }} appel(s) en cours
                        <span v-if="data?.discipline?.monitored_students"> · {{ data.discipline.monitored_students }} élève(s) à surveiller</span>
                    </div>
                </div>
            </div>
            <div v-if="canSeeFacilities" class="card quick" @click="router.push({ name: 'facilities' })">
                <i class="pi pi-building"></i>
                <div>
                    <strong>Locaux & maintenance</strong>
                    <div class="hint">
                        {{ data?.facilities?.open_orders ?? 0 }} bon(s) ouvert(s) · {{ data?.facilities?.overdue_orders ?? 0 }} en retard
                        <span v-if="data?.facilities?.inspections_due"> · {{ data.facilities.inspections_due }} contrôle(s) sous 30 jours</span>
                    </div>
                </div>
            </div>
            <div v-if="canSeeComms" class="card quick" @click="router.push({ name: 'communications' })">
                <i class="pi pi-send"></i>
                <div>
                    <strong>Communication</strong>
                    <div class="hint">
                        {{ data?.comms?.failed_sends ?? 0 }} envoi(s) échoué(s) · {{ data?.comms?.queued ?? 0 }} en attente
                        <span v-if="data?.comms?.unapproved_templates"> · {{ data.comms.unapproved_templates }} modèle(s) à approuver</span>
                    </div>
                </div>
            </div>
            <div class="card quick" @click="router.push({ name: 'settings' })">
                <i class="pi pi-sliders-h"></i>
                <div>
                    <strong>Règles de l’école</strong>
                    <div class="hint">Barème, promotion, frais et numérotation.</div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.eyebrow { font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: var(--faint); font-weight: 700; margin-bottom: 8px; }
.pill { display: inline-block; margin-right: 6px; margin-top: 4px; padding: 2px 8px; border-radius: 999px; background: var(--sunken); color: var(--ink-soft); font-size: 11.5px; }
.stat-top { display: flex; align-items: center; gap: 10px; }
.stat-ic { width: 30px; height: 30px; flex: 0 0 30px; border-radius: 9px; display: grid; place-items: center; font-size: 12.5px; }
.ic-brand { background: var(--brand-soft); color: var(--brand); }
.ic-green { background: var(--success-soft); color: var(--success); }
.ic-amber { background: var(--warn-soft); color: var(--warn); }
.ic-violet { background: var(--accent-soft); color: var(--accent); }
.bars { display: flex; flex-direction: column; gap: 10px; }
.bar-row { display: grid; grid-template-columns: 82px 1fr 34px; gap: 10px; align-items: center; font-size: 12px; }
.bar-label { color: var(--muted); }
.bar-track { height: 8px; background: var(--sunken); border-radius: 999px; overflow: hidden; }
.bar-fill { height: 100%; background: linear-gradient(90deg, #6a90fc, #3b6ef6); border-radius: 999px; }
.bar-value { text-align: right; font-variant-numeric: tabular-nums; }
.activity { display: flex; flex-direction: column; gap: 14px; }
.activity-row { display: flex; gap: 10px; align-items: flex-start; }
.activity-dot { width: 8px; height: 8px; border-radius: 50%; background: #9db6ff; margin-top: 5px; flex: 0 0 8px; }
.quick { display: flex; gap: 12px; align-items: center; cursor: pointer; transition: box-shadow .16s ease, border-color .16s ease, transform .16s ease; }
.quick:hover { border-color: #c9d6f8; box-shadow: var(--shadow-lift); transform: translateY(-1px); }
.quick .pi { font-size: 16px; color: var(--brand); background: var(--brand-soft); padding: 11px; border-radius: 11px; }
.quick strong { font-size: 13.5px; }
</style>
