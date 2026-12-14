<script setup>
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import Button from 'primevue/button';
import ToggleSwitch from 'primevue/toggleswitch';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';

const { t } = useI18n();
const email = ref('');
const password = ref('');
const token = ref(sessionStorage.getItem('platform_token') || '');
const authed = ref(!!token.value);
const schools = ref([]);
const auditLogs = ref([]);
const error = ref('');

async function platformRequest(path, { method = 'GET', body } = {}) {
    const res = await fetch('/api/v1/platform' + path, {
        method,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            Authorization: `Bearer ${token.value}`,
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    const payload = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(payload.message || 'Erreur');
    return payload;
}

async function login() {
    error.value = '';
    try {
        const res = await fetch('/api/v1/platform/login', {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ email: email.value, password: password.value }),
        });
        const payload = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(payload.message || 'Erreur');
        token.value = payload.token;
        sessionStorage.setItem('platform_token', token.value);
        authed.value = true;
        email.value = '';
        password.value = '';
        load();
    } catch (e) {
        error.value = e.message;
    }
}

function logout() {
    sessionStorage.removeItem('platform_token');
    token.value = '';
    authed.value = false;
    schools.value = [];
}

async function load() {
    error.value = '';
    try {
        schools.value = await platformRequest('/schools');
        const auditPayload = await platformRequest('/audit-logs');
        auditLogs.value = auditPayload.data || auditPayload;
    } catch (e) {
        error.value = e.message;
        if (e.message === 'Unauthenticated.') logout();
    }
}

async function loadAuditLogs() {
    try {
        const payload = await platformRequest('/audit-logs');
        auditLogs.value = payload.data || payload;
    } catch (e) {
        /* ignore */
    }
}

async function toggle(school, module) {
    try {
        await platformRequest(`/schools/${school.id}/modules/${module.module}`, {
            method: 'PUT',
            body: { enabled: module.enabled },
        });
        loadAuditLogs();
    } catch (e) {
        module.enabled = !module.enabled;
        error.value = e.message;
    }
}

async function setStatus(school, status) {
    try {
        await platformRequest(`/schools/${school.id}`, { method: 'PUT', body: { status } });
        school.status = status;
        loadAuditLogs();
    } catch (e) {
        error.value = e.message;
    }
}

onMounted(() => {
    if (authed.value) load();
});
</script>

<template>
    <div class="page" style="max-width: 1100px; margin: 0 auto; padding: 24px">
        <h1>{{ t('platform.title') }}</h1>

        <div v-if="!authed" class="card" style="max-width: 420px">
            <div class="field">
                <label>{{ t('platform.email') }}</label>
                <InputText v-model="email" type="email" style="width: 100%" @keyup.enter="login" />
            </div>
            <div class="field" style="margin-top: 10px">
                <label>{{ t('platform.password') }}</label>
                <Password v-model="password" :feedback="false" toggleMask inputClass="w-full" @keyup.enter="login" />
            </div>
            <Button :label="t('platform.enter')" icon="pi pi-lock" @click="login" style="margin-top: 12px" />
            <p v-if="error" class="hint" style="color: #c0392b">{{ error }}</p>
        </div>

        <div v-else>
            <div class="flex justify-between items-center" style="margin-bottom: 16px">
                <span class="hint">{{ t('platform.connected') }}</span>
                <Button :label="t('platform.logout')" icon="pi pi-sign-out" severity="secondary" text @click="logout" />
            </div>
            <p v-if="error" class="hint" style="color: #c0392b">{{ error }}</p>

            <div v-for="school in schools" :key="school.id" class="card" style="margin-bottom: 16px">
                <div class="flex justify-between items-center" style="margin-bottom: 10px">
                    <div>
                        <h3 style="margin: 0">{{ school.name }}</h3>
                        <div class="hint">{{ school.slug }} · {{ school.status }} · {{ t('platform.trialUntil') }} {{ school.trial_ends_at }}</div>
                    </div>
                    <select :value="school.status" @change="setStatus(school, $event.target.value)" style="padding: 6px">
                        <option value="trial">trial</option>
                        <option value="active">active</option>
                        <option value="read_only">read_only</option>
                        <option value="suspended">suspended</option>
                        <option value="closed">closed</option>
                    </select>
                </div>
                <div class="settings-list">
                    <div v-for="module in school.modules" :key="module.module" class="setting-row">
                        <div class="setting-copy">
                            <div class="setting-label">{{ module.label }}</div>
                            <div class="hint">{{ module.module }}</div>
                        </div>
                        <ToggleSwitch v-model="module.enabled" @change="toggle(school, module)" />
                    </div>
                </div>
            </div>

            <div class="card" style="margin-top: 24px">
                <h3 style="margin-top: 0">{{ t('platform.audit') }}</h3>
                <div v-if="!auditLogs.length" class="hint">{{ t('platform.noAudit') }}</div>
                <div v-for="log in auditLogs" :key="log.id" class="setting-row">
                    <div class="setting-copy">
                        <div class="setting-label">{{ log.action }}</div>
                        <div class="hint">
                            {{ log.target_type }} #{{ log.target_id }} ·
                            {{ log.user?.name || t('platform.system') }} ·
                            {{ new Date(log.created_at).toLocaleString() }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
.card { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 16px; }
.settings-list { display: flex; flex-direction: column; }
.setting-row { display: flex; justify-content: space-between; align-items: center; gap: 20px; padding: 8px 0; border-bottom: 1px solid var(--line); }
.setting-row:last-child { border-bottom: none; }
.setting-label { font-size: 13px; font-weight: 600; }
.hint { font-size: 12px; color: var(--faint); }
.field { display: flex; flex-direction: column; gap: 6px; }
</style>
