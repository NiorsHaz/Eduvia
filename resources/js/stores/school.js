import { computed, reactive } from 'vue';
import { api } from '../api';

/** The school's own name/logo, shared by the shell, login screen and printed views. */
export const school = reactive({
    name: '',
    logoPath: null,
});

export const schoolInitials = computed(() => {
    const words = school.name.split(/\s+/).filter(Boolean);
    const initials = words.map((word) => word[0]).slice(0, 2).join('').toUpperCase();

    return initials || '·';
});

export function hydrateSchool(identity) {
    if (!identity) return;

    if (identity.name) school.name = identity.name;
    school.logoPath = identity.logo_path ?? null;
}

/** Signed-out screens call this; authenticated shells hydrate from /auth/me. */
export async function loadSchoolIdentity() {
    if (school.name) return school;

    try {
        hydrateSchool(await api.get('/school-profile/public'));
    } catch (error) {
        /* keep the empty name rather than blocking the login form */
    }

    return school;
}
