import { reactive } from 'vue';
import { api, setToken, getToken, getSelectedSchool, setSelectedSchool } from '../api';
import { setLocale } from '../i18n';

export const auth = reactive({
    user: null,
    loading: true,
});

function syncSelectedSchool(user) {
    const schools = user?.schools || [];
    if (!schools.length) return;
    const current = getSelectedSchool();
    const valid = schools.some((s) => s.slug === current);
    if (!valid) setSelectedSchool(schools[0].slug);
}

export async function fetchMe() {
    if (!getToken()) {
        auth.loading = false;
        return null;
    }
    try {
        auth.user = await api.get('/auth/me');
        if (auth.user?.locale) setLocale(auth.user.locale);
        syncSelectedSchool(auth.user);
    } catch (error) {
        auth.user = null;
    } finally {
        auth.loading = false;
    }
    return auth.user;
}

export async function login(identifier, password) {
    const result = await api.post('/auth/login', { identifier, password, device_name: 'web' });
    setToken(result.token);
    auth.user = result.user;
    if (auth.user?.locale) setLocale(auth.user.locale);
    syncSelectedSchool(auth.user);
    return result.user;
}

export async function changePassword(currentPassword, password) {
    await api.post('/auth/password', {
        current_password: currentPassword,
        password,
        password_confirmation: password,
    });
    return fetchMe();
}

export async function persistLocale(locale) {
    if (!auth.user) return;
    try {
        await api.put('/auth/locale', { locale });
        auth.user.locale = locale;
    } catch (error) {
        /* keep the local choice even if the profile update fails */
    }
}

export async function logout() {
    try {
        await api.post('/auth/logout');
    } catch (error) {
        /* token may already be invalid */
    }
    setToken(null);
    setSelectedSchool(null);
    auth.user = null;
}

const PERMISSION_MODULE = {
    students: 'people', guardians: 'people', staff: 'people',
    attendance: 'attendance', timetable: 'academics',
    activities: 'activities',
    comms: 'comms', announcements: 'comms', conferences: 'comms',
    compliance: 'compliance', governance: 'compliance',
    discipline: 'discipline',
    equity: 'equity',
    facilities: 'facilities',
    finance: 'finance',
    grading: 'academics', results: 'academics', reportcards: 'academics', structure: 'academics',
    support: 'support', services: 'support',
    safety: 'safety',
    strategy: 'strategy',
    settings: 'settings', users: 'admin', audit: 'admin',
    portal: 'portal', dashboard: 'core',
};

export function can(permission) {
    if (!auth.user) return false;
    if (auth.user.roles?.includes('super_admin')) return true;
    if (!(auth.user.permissions || []).includes(permission)) return false;
    const resource = String(permission).split('.')[0];
    const moduleKey = PERMISSION_MODULE[resource];
    if (moduleKey && !(auth.user.modules || []).includes(moduleKey)) return false;
    return true;
}
