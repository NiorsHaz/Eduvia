<script setup>
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import Select from 'primevue/select';
import Button from 'primevue/button';
import Dialog from 'primevue/dialog';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';
import Message from 'primevue/message';
import { auth, logout, can, changePassword, persistLocale } from '../stores/auth';
import { resetLookups, currentYear } from '../stores/lookups';
import { school, schoolInitials, hydrateSchool, loadSchoolIdentity } from '../stores/school';
import { locales, setLocale } from '../i18n';
import { firstError, getSelectedSchool, setSelectedSchool } from '../api';
import { localeCode } from '../lib/format';

const { t, locale } = useI18n();
const router = useRouter();
const route = useRoute();
const menuOpen = ref(false);
const passwordForm = ref({ current: '', next: '', confirm: '' });
const passwordError = ref('');
const passwordSaving = ref(false);
const passwordRequired = computed(() => !!auth.user?.must_change_password);

hydrateSchool(auth.user?.school);
if (!school.name) loadSchoolIdentity();

const year = computed(() => currentYear());
const roleLabel = computed(() => auth.user?.roles?.[0] || '');

const availableSchools = computed(() => auth.user?.schools || []);
const showSchoolSelector = computed(() => availableSchools.value.length > 1);
const selectedSchoolSlug = ref(getSelectedSchool() || availableSchools.value[0]?.slug || '');

function changeSchool(slug) {
    if (!slug || slug === getSelectedSchool()) return;
    setSelectedSchool(slug);
    window.location.reload();
}

// Route names and navigation keys differ for a few screens; the breadcrumb
// must use the navigation key or it prints the raw i18n key.
const CRUMB_KEYS = { student: 'students', reportcards: 'reportcards', communications: 'comms', services: 'support' };
const crumbKey = computed(() => CRUMB_KEYS[route.name] || route.name);
const initials = computed(() => (auth.user?.name || '?').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase());

const nav = computed(() => [
    { group: t('nav.groups.portal'), items: [
        { name: 'portal', label: t('nav.portal'), icon: 'pi pi-home', permission: 'portal.view', module: 'portal' },
    ] },
    { group: t('nav.groups.school'), items: [
        { name: 'dashboard', label: t('nav.dashboard'), icon: 'pi pi-th-large', permission: 'dashboard.view' },
        { name: 'students', label: t('nav.students'), icon: 'pi pi-users', permission: 'students.view', module: 'people' },
        { name: 'guardians', label: t('nav.guardians'), icon: 'pi pi-id-card', permission: 'guardians.view', module: 'people' },
        { name: 'staff', label: t('nav.staff'), icon: 'pi pi-briefcase', permission: 'staff.view', module: 'people' },
        { name: 'attendance', label: t('nav.attendance'), icon: 'pi pi-calendar-clock', permission: 'attendance.view', module: 'attendance' },
        { name: 'services', label: t('nav.support'), icon: 'pi pi-heart', permission: 'support.view', module: 'support' },
        { name: 'discipline', label: t('nav.discipline'), icon: 'pi pi-exclamation-triangle', permission: 'discipline.view', module: 'discipline' },
        { name: 'safety', label: t('nav.safety'), icon: 'pi pi-shield', permission: 'safety.view', module: 'safety' },
        { name: 'activities', label: t('nav.activities'), icon: 'pi pi-star', permission: 'activities.view', module: 'activities' },
        { name: 'timetable', label: t('nav.timetable'), icon: 'pi pi-calendar', permission: 'timetable.view', module: 'academics' },
    ] },
    { group: t('nav.groups.academics'), items: [
        { name: 'gradebook', label: t('nav.gradebook'), icon: 'pi pi-pencil', permission: 'grading.view', module: 'academics' },
        { name: 'results', label: t('nav.results'), icon: 'pi pi-chart-bar', permission: 'results.view', module: 'academics' },
        { name: 'reportcards', label: t('nav.reportcards'), icon: 'pi pi-file-pdf', permission: 'results.view', module: 'academics' },
    ] },
    { group: t('nav.groups.admin'), items: [
        { name: 'finance', label: t('nav.finance'), icon: 'pi pi-wallet', permission: 'finance.view', module: 'finance' },
        { name: 'structure', label: t('nav.structure'), icon: 'pi pi-sitemap', permission: 'academics.view', module: 'academics' },
        { name: 'governance', label: t('nav.governance'), icon: 'pi pi-flag', permission: 'governance.view', module: 'compliance' },
        { name: 'strategy', label: t('nav.strategy'), icon: 'pi pi-compass', permission: 'strategy.view', module: 'strategy' },
        { name: 'equity', label: t('nav.equity'), icon: 'pi pi-users', permission: 'equity.view', module: 'equity' },
        { name: 'compliance', label: t('nav.compliance'), icon: 'pi pi-shield', permission: 'compliance.view', module: 'compliance' },
        { name: 'facilities', label: t('nav.facilities'), icon: 'pi pi-building', permission: 'facilities.view', module: 'facilities' },
        { name: 'communications', label: t('nav.comms'), icon: 'pi pi-send', permission: 'comms.view', module: 'comms' },
        { name: 'conferences', label: t('nav.conferences'), icon: 'pi pi-calendar-plus', permission: 'conferences.manage', module: 'comms' },
        { name: 'settings', label: t('nav.rules'), icon: 'pi pi-sliders-h', permission: 'settings.view', module: 'settings' },
        { name: 'users', label: t('nav.users'), icon: 'pi pi-user-plus', permission: 'users.manage', module: 'admin' },
        { name: 'audit', label: t('nav.audit'), icon: 'pi pi-history', permission: 'audit.view', module: 'admin' },
    ] },
].map((group) => ({ ...group, items: group.items.filter((item) => can(item.permission) && (!item.module || (auth.user?.modules || []).includes(item.module))) })).filter((group) => group.items.length));

async function submitPassword() {
    passwordError.value = '';

    if (passwordForm.value.next.length < 8) {
        passwordError.value = t('shell.passwordTooShort');
        return;
    }

    if (passwordForm.value.next !== passwordForm.value.confirm) {
        passwordError.value = t('shell.passwordMismatch');
        return;
    }

    passwordSaving.value = true;
    try {
        await changePassword(passwordForm.value.current, passwordForm.value.next);
        // Reload so every screen fetches again now that the account is unlocked.
        window.location.reload();
    } catch (e) {
        passwordError.value = firstError(e);
    } finally {
        passwordSaving.value = false;
    }
}

async function signOut() {
    await logout();
    resetLookups();
    router.push({ name: 'login' });
}

function changeLocale(code) {
    setLocale(code);
    locale.value = code;
    persistLocale(code);
}

function go(name) {
    menuOpen.value = false;
    router.push({ name });
}
</script>

<template>
    <div class="app-shell">
        <aside class="app-sidebar" :class="{ open: menuOpen }">
            <div class="side-brand">
                <div class="side-mark">{{ schoolInitials }}</div>
                <div>
                    <div class="side-name">{{ school.name || '—' }}</div>
                    <div class="side-sub">{{ t('appName') }}</div>
                </div>
            </div>

            <nav class="side-nav">
                <div v-for="group in nav" :key="group.group" class="nav-group">
                    <div class="nav-group-label">{{ group.group }}</div>
                    <button
                        v-for="item in group.items"
                        :key="item.name"
                        class="nav-item"
                        :class="{ active: route.name === item.name || (item.name === 'students' && route.name === 'student') }"
                        @click="go(item.name)"
                    >
                        <i :class="item.icon"></i>
                        <span>{{ item.label }}</span>
                    </button>
                </div>
            </nav>

            <div class="side-foot">
                <div class="year-chip">
                    <span class="dot"></span>
                    <div class="grow">
                        <div class="year-label">{{ t('shell.yearLabel') }}</div>
                        <div class="year-name">{{ year?.name || '—' }}</div>
                    </div>
                </div>
            </div>
        </aside>

        <div v-if="menuOpen" class="side-backdrop" @click="menuOpen = false"></div>

        <div class="app-main">
            <header class="app-topbar">
                <Button icon="pi pi-bars" text rounded class="menu-btn" :aria-label="t('shell.menu')" @click="menuOpen = !menuOpen" />
                <div class="crumb">
                    <span class="muted small">{{ t('appName') }}</span>
                    <i class="pi pi-angle-right small muted"></i>
                    <strong class="small">{{ t(`nav.${crumbKey}`) }}</strong>
                </div>
                <div class="grow"></div>
                <Select v-if="showSchoolSelector" v-model="selectedSchoolSlug" :options="availableSchools" optionLabel="name" optionValue="slug" size="small" class="school-select" @update:modelValue="changeSchool" />
                <div class="top-pill">{{ new Date().toLocaleDateString(localeCode(), { weekday: 'short', day: '2-digit', month: 'short' }) }}</div>
                <Select :modelValue="locale" :options="locales" optionLabel="label" optionValue="code" size="small" class="lang-select" @update:modelValue="changeLocale" />
                <div class="top-user">
                    <div class="avatar" aria-hidden="true">{{ initials }}</div>
                    <div class="top-user-text">
                        <span class="user-name">{{ auth.user?.name }}</span>
                        <span class="user-role">{{ t(`roles.${roleLabel}`) }}</span>
                    </div>
                    <Button icon="pi pi-sign-out" text rounded severity="secondary" :aria-label="t('shell.signOut')" @click="signOut" />
                </div>
            </header>

            <main class="app-content">
                <router-view />
            </main>
        </div>

        <Dialog
            :visible="passwordRequired"
            modal
            :closable="false"
            :closeOnEscape="false"
            :draggable="false"
            :header="t('shell.changePasswordTitle')"
            :style="{ width: '460px' }"
        >
            <Message v-if="passwordError" severity="error" :closable="false" class="mb">{{ passwordError }}</Message>
            <p class="hint" style="margin-top: 0">
                {{ t('shell.changePasswordIntro') }}
            </p>
            <div class="form-grid" style="grid-template-columns: 1fr">
                <div class="field">
                    <label>{{ t('shell.currentPassword') }} *</label>
                    <Password v-model="passwordForm.current" :feedback="false" toggleMask inputClass="w-full" />
                </div>
                <div class="field">
                    <label>{{ t('shell.newPassword') }} *</label>
                    <Password v-model="passwordForm.next" :feedback="false" toggleMask inputClass="w-full" />
                </div>
                <div class="field">
                    <label>{{ t('shell.confirmPassword') }} *</label>
                    <Password v-model="passwordForm.confirm" :feedback="false" toggleMask inputClass="w-full" />
                </div>
            </div>
            <template #footer>
                <Button :label="t('shell.changePassword')" icon="pi pi-lock" :loading="passwordSaving" @click="submitPassword" />
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.app-shell { display: flex; min-height: 100vh; background: var(--canvas); }
.mb { margin-bottom: 12px; }

.app-sidebar {
    width: 250px; flex: 0 0 250px; background: var(--sidebar); color: var(--ink);
    border-right: 1px solid var(--line);
    display: flex; flex-direction: column; padding: 16px 12px 14px; position: sticky; top: 0; height: 100vh; z-index: 30;
}
.side-brand { display: flex; gap: 10px; align-items: center; padding: 6px 8px 22px; }
.side-mark {
    width: 34px; height: 34px; border-radius: 10px; flex: 0 0 34px;
    background: linear-gradient(145deg, #5b86ff, #2b57d8); color: #fff;
    display: grid; place-items: center; font-weight: 800; font-size: 12.5px; letter-spacing: .01em;
    box-shadow: 0 8px 16px -10px rgba(43, 87, 216, .9);
}
.side-name { font-weight: 700; font-size: 13.5px; color: var(--ink); line-height: 1.25; }
.side-sub { font-size: 11px; color: var(--faint); }

.side-nav { flex: 1; overflow-y: auto; padding: 0 2px; overscroll-behavior: contain; }
.nav-group { margin-bottom: 12px; }
.nav-group-label { font-size: 10px; letter-spacing: .12em; text-transform: uppercase; color: #a2a9bb; font-weight: 700; padding: 10px 12px 6px; }
.nav-item {
    width: 100%; display: flex; gap: 10px; align-items: center; background: transparent; border: none;
    color: #4b5468; padding: 8px 12px; margin-bottom: 2px; border-radius: 9px; font-size: 13px; font-weight: 500;
    cursor: pointer; text-align: left; font-family: inherit; touch-action: manipulation;
    transition: background .14s ease, color .14s ease;
}
.nav-item i { font-size: 13px; color: #8b93a8; width: 16px; text-align: center; transition: color .14s ease; }
.nav-item:hover { background: #f4f6fb; color: var(--ink); }
.nav-item.active {
    background: var(--brand); color: #fff; font-weight: 600;
    box-shadow: 0 10px 18px -12px rgba(59, 110, 246, .95);
}
.nav-item.active i { color: #fff; }

.side-foot { border-top: 1px solid var(--line); padding-top: 12px; }
.year-chip { display: flex; align-items: center; gap: 9px; background: var(--sunken); border-radius: 10px; padding: 9px 11px; }
.year-chip .dot { width: 7px; height: 7px; border-radius: 50%; background: #00c07a; flex: 0 0 7px; }
.year-label { font-size: 10px; letter-spacing: .08em; text-transform: uppercase; color: var(--faint); font-weight: 700; }
.year-name { font-size: 12.5px; font-weight: 600; color: var(--ink-soft); }

.app-main { flex: 1; min-width: 0; display: flex; flex-direction: column; }
.app-topbar {
    height: 64px; display: flex; align-items: center; gap: 12px; padding: 0 26px;
    background: #fff; border-bottom: 1px solid var(--line);
    position: sticky; top: 0; z-index: 20;
}
.crumb { display: flex; align-items: center; gap: 8px; min-width: 0; }
.crumb strong { font-size: 13px; font-weight: 600; }
.top-pill {
    font-size: 12px; color: #5d6678; background: var(--sunken);
    border-radius: 999px; padding: 5px 12px; white-space: nowrap;
}
.top-user { display: flex; align-items: center; gap: 8px; padding-left: 12px; margin-left: 2px; border-left: 1px solid var(--line); }
.avatar {
    width: 32px; height: 32px; border-radius: 50%; flex: 0 0 32px;
    background: linear-gradient(145deg, #5b86ff, #2f5ee6); color: #fff;
    display: grid; place-items: center; font-size: 11px; font-weight: 700;
}
.top-user-text { display: flex; flex-direction: column; line-height: 1.25; min-width: 0; }
.user-name { font-size: 12.5px; font-weight: 600; color: var(--ink); max-width: 150px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.user-role { font-size: 11px; color: var(--faint); }
.menu-btn { display: none; }
.app-content { flex: 1; }
.lang-select { min-width: 112px; }
.side-backdrop { display: none; }

@media (max-width: 1000px) {
    .app-sidebar {
        position: fixed; left: 0; top: 0; transform: translateX(-100%);
        transition: transform .2s ease; box-shadow: 0 0 40px rgba(22, 31, 56, .12);
    }
    .app-sidebar.open { transform: translateX(0); }
    .side-backdrop { display: block; position: fixed; inset: 0; background: rgba(20, 27, 45, .35); z-index: 25; }
    .menu-btn { display: inline-flex; }
    .app-topbar { padding: 0 14px; gap: 8px; }
    .top-pill, .top-user-text { display: none; }
    .top-user { padding-left: 8px; }
}

@media (max-width: 640px) {
    .crumb { display: none; }
    .lang-select { min-width: 96px; }
}
</style>
