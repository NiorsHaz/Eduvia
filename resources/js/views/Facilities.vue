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
import InputNumber from 'primevue/inputnumber';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import DatePicker from 'primevue/datepicker';
import Message from 'primevue/message';
import { useToast } from 'primevue/usetoast';
import { api, firstError } from '../api';
import { can } from '../stores/auth';
import { lookups } from '../stores/lookups';
import { date, money } from '../lib/format';

const toast = useToast();
const writable = computed(() => can('facilities.manage'));
const tab = ref('orders');
const saving = ref(false);

const orderCategories = [
    { label: 'Réparation', value: 'repair' },
    { label: 'Nettoyage', value: 'cleaning' },
    { label: 'Sécurité', value: 'safety' },
    { label: 'Électricité', value: 'electrical' },
    { label: 'Plomberie', value: 'plumbing' },
    { label: 'Mobilier', value: 'furniture' },
    { label: 'Autre', value: 'other' },
];

const priorities = [
    { label: 'Basse', value: 'low' },
    { label: 'Normale', value: 'normal' },
    { label: 'Urgente', value: 'urgent' },
];

const statusLabels = { open: 'Ouvert', assigned: 'Assigné', in_progress: 'En cours', done: 'Terminé', verified: 'Réceptionné' };
const statusClass = { open: 'danger', assigned: 'warn', in_progress: 'warn', done: 'gray', verified: '' };
const priorityLabels = { low: 'Basse', normal: 'Normale', urgent: 'Urgente' };
const priorityClass = { low: 'gray', normal: '', urgent: 'danger' };

const assetTypes = [
    { label: 'Extincteurs', value: 'fire_extinguisher' },
    { label: 'Groupe électrogène', value: 'generator' },
    { label: 'Chaudière', value: 'boiler' },
    { label: 'Toiture', value: 'roof' },
    { label: 'Château d’eau', value: 'water_tank' },
    { label: 'Ascenseur', value: 'lift' },
    { label: 'Laboratoire', value: 'laboratory' },
    { label: 'Autre', value: 'other' },
];

const frequencies = [
    { label: 'Hebdomadaire', value: 'weekly' },
    { label: 'Mensuelle', value: 'monthly' },
    { label: 'Trimestrielle', value: 'termly' },
    { label: 'Annuelle', value: 'annual' },
];

const inspectionTypes = [
    { label: 'Incendie', value: 'fire' },
    { label: 'Électrique', value: 'electrical' },
    { label: 'Eau', value: 'water' },
    { label: 'Structure', value: 'structural' },
    { label: 'Laboratoire', value: 'lab' },
];

const assetCategories = [
    { label: 'Mobilier', value: 'furniture' },
    { label: 'Appareil', value: 'device' },
    { label: 'Manuel', value: 'textbook' },
    { label: 'Sport', value: 'sports' },
    { label: 'Autre', value: 'other' },
];

const assetStatuses = [
    { label: 'En service', value: 'in_service' },
    { label: 'En réparation', value: 'in_repair' },
    { label: 'Retiré', value: 'retired' },
];

const labelOf = (options, value) => options.find((option) => option.value === value)?.label || value || '—';

const iso = (value) => {
    if (!value) return null;
    const d = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(d.getTime())) return null;
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const staffOptions = computed(() => lookups.staff.map((s) => ({
    label: `${s.first_name} ${s.last_name}`.trim(),
    value: s.id,
})));

const roomOptions = computed(() => lookups.rooms.map((r) => ({ label: r.name, value: r.id })));
const buildingOptions = computed(() => lookups.buildings.map((b) => ({ label: b.name, value: b.id })));

function reportError(e) {
    toast.add({ severity: 'error', summary: 'Erreur', detail: firstError(e), life: 5000 });
}

/* ---- Work orders ---------------------------------------------------- */
const orders = ref([]);
const orderDialog = ref(false);
const orderForm = ref({});
const orderError = ref('');
const transitionDialog = ref(false);
const transitionOrder = ref(null);
const transitionForm = ref({});
const transitionError = ref('');

async function loadOrders() {
    try {
        orders.value = await api.get('/facilities/work-orders');
    } catch (e) {
        reportError(e);
    }
}

function openOrder() {
    orderError.value = '';
    orderForm.value = {
        title: '',
        category: 'repair',
        priority: 'normal',
        room_id: null,
        building_id: null,
        assigned_staff_id: null,
        due_on: null,
        cost_amount: null,
        description: '',
    };
    orderDialog.value = true;
}

async function saveOrder() {
    saving.value = true;
    orderError.value = '';
    try {
        await api.post('/facilities/work-orders', {
            title: orderForm.value.title,
            category: orderForm.value.category,
            priority: orderForm.value.priority,
            room_id: orderForm.value.room_id,
            building_id: orderForm.value.building_id,
            assigned_staff_id: orderForm.value.assigned_staff_id,
            due_on: iso(orderForm.value.due_on),
            cost_amount: orderForm.value.cost_amount,
            description: orderForm.value.description || null,
        });
        toast.add({ severity: 'success', summary: 'Bon de travail ouvert', life: 2500 });
        orderDialog.value = false;
        await loadOrders();
    } catch (e) {
        orderError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

function openTransition(order) {
    transitionError.value = '';
    transitionOrder.value = order;
    transitionForm.value = {
        assigned_staff_id: order.assigned_staff_id,
        due_on: order.due_on ? new Date(order.due_on) : null,
        cost_amount: order.cost_amount,
        completion_note: '',
        verification_note: '',
    };
    transitionDialog.value = true;
}

async function saveTransition() {
    const order = transitionOrder.value;
    const to = order.next_status;
    const payload = { to };

    if (to === 'assigned') payload.assigned_staff_id = transitionForm.value.assigned_staff_id;
    if (to === 'done') {
        payload.completion_note = transitionForm.value.completion_note;
        payload.cost_amount = transitionForm.value.cost_amount;
        payload.due_on = iso(transitionForm.value.due_on);
    }
    if (to === 'verified') payload.verification_note = transitionForm.value.verification_note;

    saving.value = true;
    transitionError.value = '';
    try {
        await api.post(`/facilities/work-orders/${order.id}/transition`, payload);
        toast.add({ severity: 'success', summary: 'Bon de travail mis à jour', life: 2500 });
        transitionDialog.value = false;
        await loadOrders();
    } catch (e) {
        transitionError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

/* ---- Preventive maintenance ----------------------------------------- */
const maintenance = ref([]);
const maintainDialog = ref(false);
const maintainForm = ref({});
const maintainError = ref('');

async function loadMaintenance() {
    try {
        maintenance.value = await api.get('/facilities/maintenance');
    } catch (e) {
        reportError(e);
    }
}

function openMaintenance() {
    maintainError.value = '';
    maintainForm.value = {
        title: '',
        asset_type: 'generator',
        asset_ref: '',
        room_id: null,
        frequency: 'monthly',
        next_due_on: null,
        assigned_staff_id: null,
        notes: '',
    };
    maintainDialog.value = true;
}

async function saveMaintenance() {
    saving.value = true;
    maintainError.value = '';
    try {
        await api.post('/facilities/maintenance', {
            title: maintainForm.value.title,
            asset_type: maintainForm.value.asset_type,
            asset_ref: maintainForm.value.asset_ref || null,
            room_id: maintainForm.value.room_id,
            frequency: maintainForm.value.frequency,
            next_due_on: iso(maintainForm.value.next_due_on),
            assigned_staff_id: maintainForm.value.assigned_staff_id,
            notes: maintainForm.value.notes || null,
        });
        toast.add({ severity: 'success', summary: 'Tâche planifiée', life: 2500 });
        maintainDialog.value = false;
        await loadMaintenance();
    } catch (e) {
        maintainError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

async function toggleMaintenance(task) {
    try {
        await api.put(`/facilities/maintenance/${task.id}`, { is_active: !task.is_active });
        await loadMaintenance();
    } catch (e) {
        reportError(e);
    }
}

/* ---- Inspections ----------------------------------------------------- */
const inspections = ref([]);
const inspectionDialog = ref(false);
const inspectionForm = ref({});
const inspectionError = ref('');

async function loadInspections() {
    try {
        inspections.value = await api.get('/facilities/inspections');
    } catch (e) {
        reportError(e);
    }
}

function openInspection() {
    inspectionError.value = '';
    inspectionForm.value = {
        type: 'fire',
        authority: '',
        inspected_on: new Date(),
        findings: '',
        next_due_on: null,
    };
    inspectionDialog.value = true;
}

async function saveInspection() {
    saving.value = true;
    inspectionError.value = '';
    try {
        await api.post('/facilities/inspections', {
            type: inspectionForm.value.type,
            authority: inspectionForm.value.authority || null,
            inspected_on: iso(inspectionForm.value.inspected_on),
            findings: inspectionForm.value.findings || null,
            next_due_on: iso(inspectionForm.value.next_due_on),
        });
        toast.add({ severity: 'success', summary: 'Contrôle enregistré', life: 2500 });
        inspectionDialog.value = false;
        await loadInspections();
    } catch (e) {
        inspectionError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

/* ---- Assets ---------------------------------------------------------- */
const assets = ref([]);
const assetDialog = ref(false);
const assetForm = ref({});
const assetError = ref('');
const editingAsset = ref(null);

async function loadAssets() {
    try {
        assets.value = await api.get('/facilities/assets');
    } catch (e) {
        reportError(e);
    }
}

function openAsset(asset = null) {
    editingAsset.value = asset?.id || null;
    assetError.value = '';
    assetForm.value = asset
        ? {
            tag: asset.tag,
            name: asset.name,
            category: asset.category,
            room_id: asset.room_id,
            assigned_to_staff_id: asset.assigned_to_staff_id,
            purchase_on: asset.purchase_on ? new Date(asset.purchase_on) : null,
            warranty_until: asset.warranty_until ? new Date(asset.warranty_until) : null,
            status: asset.status,
            value_amount: asset.value_amount,
            notes: asset.notes || '',
        }
        : {
            tag: '',
            name: '',
            category: 'furniture',
            room_id: null,
            assigned_to_staff_id: null,
            purchase_on: null,
            warranty_until: null,
            status: 'in_service',
            value_amount: null,
            notes: '',
        };
    assetDialog.value = true;
}

async function saveAsset() {
    const payload = {
        tag: assetForm.value.tag,
        name: assetForm.value.name,
        category: assetForm.value.category,
        room_id: assetForm.value.room_id,
        assigned_to_staff_id: assetForm.value.assigned_to_staff_id,
        purchase_on: iso(assetForm.value.purchase_on),
        warranty_until: iso(assetForm.value.warranty_until),
        status: assetForm.value.status,
        value_amount: assetForm.value.value_amount,
        notes: assetForm.value.notes || null,
    };

    saving.value = true;
    assetError.value = '';
    try {
        if (editingAsset.value) await api.put(`/facilities/assets/${editingAsset.value}`, payload);
        else await api.post('/facilities/assets', payload);
        toast.add({ severity: 'success', summary: 'Inventaire mis à jour', life: 2500 });
        assetDialog.value = false;
        await loadAssets();
    } catch (e) {
        assetError.value = firstError(e);
    } finally {
        saving.value = false;
    }
}

/* ---- Utilisation ----------------------------------------------------- */
const utilisation = ref({ items: [], weekly_available_hours: 40, average_utilisation: 0 });

async function loadUtilisation() {
    try {
        utilisation.value = await api.get('/facilities/utilisation');
    } catch (e) {
        reportError(e);
    }
}

onMounted(() => {
    Promise.all([loadOrders(), loadMaintenance(), loadInspections(), loadAssets(), loadUtilisation()]);
});
</script>

<template>
    <div class="page">
        <div class="page-head">
            <div>
                <h1>Locaux et maintenance</h1>
                <p>Bons de travail, entretien préventif, contrôles techniques et inventaire du matériel.</p>
            </div>
        </div>

        <Tabs v-model:value="tab">
            <TabList>
                <Tab value="orders">Bons de travail <span v-if="orders.filter((o) => o.overdue).length" class="tab-badge">{{ orders.filter((o) => o.overdue).length }}</span></Tab>
                <Tab value="maintenance">Préventif</Tab>
                <Tab value="inspections">Contrôles</Tab>
                <Tab value="assets">Inventaire</Tab>
                <Tab value="utilisation">Occupation</Tab>
            </TabList>

            <TabPanels>
                <TabPanel value="orders">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Bons de travail</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Nouveau bon" icon="pi pi-plus" size="small" @click="openOrder" />
                        </div>
                        <DataTable :value="orders" dataKey="id" size="small" stripedRows emptyMessage="Aucun bon de travail">
                            <Column header="Travail">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.title }}</div>
                                    <div class="hint">{{ labelOf(orderCategories, data.category) }} · {{ data.location }}</div>
                                </template>
                            </Column>
                            <Column header="Priorité">
                                <template #body="{ data }">
                                    <span class="badge" :class="priorityClass[data.priority]">{{ priorityLabels[data.priority] }}</span>
                                </template>
                            </Column>
                            <Column header="Statut">
                                <template #body="{ data }">
                                    <span class="badge" :class="statusClass[data.status]">{{ statusLabels[data.status] }}</span>
                                </template>
                            </Column>
                            <Column header="Assigné à">
                                <template #body="{ data }">{{ data.assigned_staff || '—' }}</template>
                            </Column>
                            <Column header="Échéance">
                                <template #body="{ data }">
                                    <span class="mono">{{ data.due_on ? date(data.due_on) : '—' }}</span>
                                    <div v-if="data.overdue" class="hint" style="color: var(--danger)">En retard de {{ data.days_overdue }} j</div>
                                </template>
                            </Column>
                            <Column header="Coût">
                                <template #body="{ data }">{{ data.cost_amount ? money(data.cost_amount) : '—' }}</template>
                            </Column>
                            <Column v-if="writable" header="" style="width: 120px">
                                <template #body="{ data }">
                                    <Button v-if="data.next_status" :label="statusLabels[data.next_status]" size="small" text @click="openTransition(data)" />
                                    <i v-else class="pi pi-check-circle" style="color: var(--success)"></i>
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel value="maintenance">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Entretien préventif</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Planifier une tâche" icon="pi pi-plus" size="small" @click="openMaintenance" />
                        </div>
                        <DataTable :value="maintenance" dataKey="id" size="small" stripedRows emptyMessage="Aucune tâche planifiée">
                            <Column header="Tâche">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.title }}</div>
                                    <div class="hint">{{ labelOf(assetTypes, data.asset_type) }}<span v-if="data.asset_ref"> · {{ data.asset_ref }}</span></div>
                                </template>
                            </Column>
                            <Column header="Fréquence">
                                <template #body="{ data }">{{ labelOf(frequencies, data.frequency) }}</template>
                            </Column>
                            <Column header="Prochaine échéance">
                                <template #body="{ data }">
                                    <span class="mono">{{ date(data.next_due_on) }}</span>
                                    <span v-if="data.overdue" class="badge danger">En retard</span>
                                    <span v-else-if="data.due_soon" class="badge warn">Bientôt</span>
                                </template>
                            </Column>
                            <Column header="Responsable">
                                <template #body="{ data }">{{ data.assigned_staff || '—' }}</template>
                            </Column>
                            <Column header="Actif">
                                <template #body="{ data }">
                                    <span class="badge" :class="data.is_active ? '' : 'gray'">{{ data.is_active ? 'Actif' : 'Suspendu' }}</span>
                                </template>
                            </Column>
                            <Column v-if="writable" header="" style="width: 110px">
                                <template #body="{ data }">
                                    <Button :label="data.is_active ? 'Suspendre' : 'Activer'" size="small" text @click="toggleMaintenance(data)" />
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel value="inspections">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Contrôles techniques</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Enregistrer un contrôle" icon="pi pi-plus" size="small" @click="openInspection" />
                        </div>
                        <DataTable :value="inspections" dataKey="id" size="small" stripedRows emptyMessage="Aucun contrôle enregistré">
                            <Column header="Type"><template #body="{ data }">{{ labelOf(inspectionTypes, data.type) }}</template></Column>
                            <Column header="Organisme"><template #body="{ data }">{{ data.authority || '—' }}</template></Column>
                            <Column header="Réalisé le"><template #body="{ data }"><span class="mono">{{ date(data.inspected_on) }}</span></template></Column>
                            <Column header="Prochaine échéance">
                                <template #body="{ data }">
                                    <span class="mono">{{ data.next_due_on ? date(data.next_due_on) : '—' }}</span>
                                    <span v-if="data.overdue" class="badge danger">En retard</span>
                                    <span v-else-if="data.due_soon" class="badge warn">Bientôt</span>
                                </template>
                            </Column>
                            <Column header="Constats"><template #body="{ data }"><span class="small">{{ data.findings || '—' }}</span></template></Column>
                            <Column header="Calendrier">
                                <template #body="{ data }">
                                    <span v-if="data.compliance_item_id" class="badge">Conformité</span>
                                    <span v-else class="muted small">—</span>
                                </template>
                            </Column>
                        </DataTable>
                        <p class="hint">Une prochaine échéance renseignée est automatiquement ajoutée au calendrier de conformité.</p>
                    </div>
                </TabPanel>

                <TabPanel value="assets">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Inventaire du matériel</h3>
                            <div class="grow"></div>
                            <Button v-if="writable" label="Ajouter un bien" icon="pi pi-plus" size="small" @click="openAsset()" />
                        </div>
                        <DataTable :value="assets" dataKey="id" size="small" stripedRows emptyMessage="Aucun bien inventorié">
                            <Column header="Étiquette"><template #body="{ data }"><span class="mono">{{ data.tag }}</span></template></Column>
                            <Column header="Bien">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.name }}</div>
                                    <div class="hint">{{ labelOf(assetCategories, data.category) }}</div>
                                </template>
                            </Column>
                            <Column header="Local"><template #body="{ data }">{{ data.room || '—' }}</template></Column>
                            <Column header="Détenteur"><template #body="{ data }">{{ data.assigned_staff || '—' }}</template></Column>
                            <Column header="Garantie">
                                <template #body="{ data }">
                                    <span class="mono">{{ data.warranty_until ? date(data.warranty_until) : '—' }}</span>
                                    <span v-if="data.warranty_expiring" class="badge warn">Expire</span>
                                </template>
                            </Column>
                            <Column header="Valeur"><template #body="{ data }">{{ data.value_amount ? money(data.value_amount) : '—' }}</template></Column>
                            <Column header="État">
                                <template #body="{ data }">
                                    <span class="badge" :class="{ 'gray': data.status === 'retired', 'warn': data.status === 'in_repair' }">{{ labelOf(assetStatuses, data.status) }}</span>
                                </template>
                            </Column>
                            <Column v-if="writable" header="" style="width: 90px">
                                <template #body="{ data }">
                                    <Button label="Modifier" size="small" text @click="openAsset(data)" />
                                </template>
                            </Column>
                        </DataTable>
                    </div>
                </TabPanel>

                <TabPanel value="utilisation">
                    <div class="card">
                        <div class="toolbar">
                            <h3 class="section-title">Occupation des salles</h3>
                            <div class="grow"></div>
                            <span class="hint">Semaine de {{ utilisation.weekly_available_hours }} h · moyenne {{ utilisation.average_utilisation }} %</span>
                        </div>
                        <DataTable :value="utilisation.items" dataKey="room_id" size="small" stripedRows emptyMessage="Aucune salle active">
                            <Column header="Salle">
                                <template #body="{ data }">
                                    <div class="strong">{{ data.room }}</div>
                                    <div class="hint">{{ data.room_type }}</div>
                                </template>
                            </Column>
                            <Column header="Capacité"><template #body="{ data }">{{ data.capacity ?? '—' }}</template></Column>
                            <Column header="Heures / semaine"><template #body="{ data }"><span class="mono">{{ data.booked_hours }} h</span></template></Column>
                            <Column header="Occupation">
                                <template #body="{ data }">
                                    <div class="usage">
                                        <div class="usage-track"><div class="usage-fill" :style="{ width: Math.min(100, data.utilisation_percent) + '%' }"></div></div>
                                        <span class="mono">{{ data.utilisation_percent }} %</span>
                                    </div>
                                </template>
                            </Column>
                            <Column header="Places-heures / semaine">
                                <template #body="{ data }">{{ data.seat_hours ?? '—' }}</template>
                            </Column>
                        </DataTable>
                        <p class="hint">L’occupation confronte la capacité de chaque salle aux créneaux de l’emploi du temps de l’année en cours.</p>
                    </div>
                </TabPanel>
            </TabPanels>
        </Tabs>

        <!-- New work order -->
        <Dialog v-model:visible="orderDialog" modal header="Nouveau bon de travail" :style="{ width: '620px' }">
            <Message v-if="orderError" severity="error" :closable="false" class="mb">{{ orderError }}</Message>
            <div class="form-grid">
                <div class="field span-2"><label>Travail *</label><InputText v-model="orderForm.title" fluid /></div>
                <div class="field"><label>Catégorie *</label><Select v-model="orderForm.category" :options="orderCategories" optionLabel="label" optionValue="value" fluid /></div>
                <div class="field"><label>Priorité</label><Select v-model="orderForm.priority" :options="priorities" optionLabel="label" optionValue="value" fluid /></div>
                <div class="field"><label>Salle</label><Select v-model="orderForm.room_id" :options="roomOptions" optionLabel="label" optionValue="value" filter showClear fluid /></div>
                <div class="field"><label>Bâtiment</label><Select v-model="orderForm.building_id" :options="buildingOptions" optionLabel="label" optionValue="value" showClear fluid /></div>
                <div class="field"><label>Assigné à</label><Select v-model="orderForm.assigned_staff_id" :options="staffOptions" optionLabel="label" optionValue="value" filter showClear fluid /></div>
                <div class="field"><label>Échéance</label><DatePicker v-model="orderForm.due_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>Coût estimé (Ar)</label><InputNumber v-model="orderForm.cost_amount" :min="0" fluid /></div>
                <div class="field span-2"><label>Description</label><Textarea v-model="orderForm.description" rows="3" autoResize fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="orderDialog = false" />
                <Button label="Ouvrir le bon" icon="pi pi-check" :loading="saving" @click="saveOrder" />
            </template>
        </Dialog>

        <!-- Transition -->
        <Dialog v-model:visible="transitionDialog" modal :header="`Passer à « ${statusLabels[transitionOrder?.next_status] || ''} »`" :style="{ width: '560px' }">
            <Message v-if="transitionError" severity="error" :closable="false" class="mb">{{ transitionError }}</Message>
            <div v-if="transitionOrder" class="form-grid">
                <div class="field span-2">
                    <div class="strong">{{ transitionOrder.title }}</div>
                    <div class="hint">{{ transitionOrder.location }} · {{ statusLabels[transitionOrder.status] }} → {{ statusLabels[transitionOrder.next_status] }}</div>
                </div>
                <template v-if="transitionOrder.next_status === 'assigned'">
                    <div class="field span-2">
                        <label>Personne en charge *</label>
                        <Select v-model="transitionForm.assigned_staff_id" :options="staffOptions" optionLabel="label" optionValue="value" filter fluid />
                    </div>
                </template>
                <template v-if="transitionOrder.next_status === 'done'">
                    <div class="field span-2"><label>Note de clôture *</label><Textarea v-model="transitionForm.completion_note" rows="3" autoResize fluid /></div>
                    <div class="field"><label>Coût réel (Ar)</label><InputNumber v-model="transitionForm.cost_amount" :min="0" fluid /></div>
                    <div class="field"><label>Échéance</label><DatePicker v-model="transitionForm.due_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                </template>
                <template v-if="transitionOrder.next_status === 'verified'">
                    <div class="field span-2"><label>Note de vérification *</label><Textarea v-model="transitionForm.verification_note" rows="3" autoResize fluid /></div>
                </template>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="transitionDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveTransition" />
            </template>
        </Dialog>

        <!-- Maintenance task -->
        <Dialog v-model:visible="maintainDialog" modal header="Planifier une tâche d’entretien" :style="{ width: '600px' }">
            <Message v-if="maintainError" severity="error" :closable="false" class="mb">{{ maintainError }}</Message>
            <div class="form-grid">
                <div class="field span-2"><label>Tâche *</label><InputText v-model="maintainForm.title" fluid /></div>
                <div class="field"><label>Équipement *</label><Select v-model="maintainForm.asset_type" :options="assetTypes" optionLabel="label" optionValue="value" fluid /></div>
                <div class="field"><label>Référence</label><InputText v-model="maintainForm.asset_ref" fluid /></div>
                <div class="field"><label>Fréquence *</label><Select v-model="maintainForm.frequency" :options="frequencies" optionLabel="label" optionValue="value" fluid /></div>
                <div class="field"><label>Prochaine échéance *</label><DatePicker v-model="maintainForm.next_due_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>Salle</label><Select v-model="maintainForm.room_id" :options="roomOptions" optionLabel="label" optionValue="value" showClear fluid /></div>
                <div class="field"><label>Responsable</label><Select v-model="maintainForm.assigned_staff_id" :options="staffOptions" optionLabel="label" optionValue="value" filter showClear fluid /></div>
                <div class="field span-2"><label>Notes</label><Textarea v-model="maintainForm.notes" rows="2" autoResize fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="maintainDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveMaintenance" />
            </template>
        </Dialog>

        <!-- Inspection -->
        <Dialog v-model:visible="inspectionDialog" modal header="Contrôle technique" :style="{ width: '600px' }">
            <Message v-if="inspectionError" severity="error" :closable="false" class="mb">{{ inspectionError }}</Message>
            <div class="form-grid">
                <div class="field"><label>Type *</label><Select v-model="inspectionForm.type" :options="inspectionTypes" optionLabel="label" optionValue="value" fluid /></div>
                <div class="field"><label>Organisme</label><InputText v-model="inspectionForm.authority" fluid /></div>
                <div class="field"><label>Réalisé le *</label><DatePicker v-model="inspectionForm.inspected_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>Prochaine échéance</label><DatePicker v-model="inspectionForm.next_due_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field span-2"><label>Constats</label><Textarea v-model="inspectionForm.findings" rows="3" autoResize fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="inspectionDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveInspection" />
            </template>
        </Dialog>

        <!-- Asset -->
        <Dialog v-model:visible="assetDialog" modal :header="editingAsset ? 'Modifier le bien' : 'Ajouter un bien'" :style="{ width: '600px' }">
            <Message v-if="assetError" severity="error" :closable="false" class="mb">{{ assetError }}</Message>
            <div class="form-grid">
                <div class="field"><label>Étiquette *</label><InputText v-model="assetForm.tag" fluid /></div>
                <div class="field"><label>Catégorie *</label><Select v-model="assetForm.category" :options="assetCategories" optionLabel="label" optionValue="value" fluid /></div>
                <div class="field span-2"><label>Désignation *</label><InputText v-model="assetForm.name" fluid /></div>
                <div class="field"><label>Local</label><Select v-model="assetForm.room_id" :options="roomOptions" optionLabel="label" optionValue="value" showClear fluid /></div>
                <div class="field"><label>Détenteur</label><Select v-model="assetForm.assigned_to_staff_id" :options="staffOptions" optionLabel="label" optionValue="value" filter showClear fluid /></div>
                <div class="field"><label>Acquis le</label><DatePicker v-model="assetForm.purchase_on" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>Garantie jusqu’au</label><DatePicker v-model="assetForm.warranty_until" dateFormat="dd/mm/yy" showIcon fluid /></div>
                <div class="field"><label>État</label><Select v-model="assetForm.status" :options="assetStatuses" optionLabel="label" optionValue="value" fluid /></div>
                <div class="field"><label>Valeur (Ar)</label><InputNumber v-model="assetForm.value_amount" :min="0" fluid /></div>
                <div class="field span-2"><label>Notes</label><Textarea v-model="assetForm.notes" rows="2" autoResize fluid /></div>
            </div>
            <template #footer>
                <Button label="Annuler" text severity="secondary" @click="assetDialog = false" />
                <Button label="Enregistrer" icon="pi pi-check" :loading="saving" @click="saveAsset" />
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.mb { margin-bottom: 12px; }
.usage { display: flex; align-items: center; gap: 8px; min-width: 120px; }
.usage-track { flex: 1; height: 6px; background: var(--sunken); border-radius: 999px; overflow: hidden; }
.usage-fill { height: 100%; background: linear-gradient(90deg, #6a90fc, #3b6ef6); border-radius: 999px; }
</style>
