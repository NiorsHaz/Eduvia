import { reactive } from 'vue';
import { api } from '../api';

export const lookups = reactive({
    years: [],
    levels: [],
    tracks: [],
    subjects: [],
    terms: [],
    classes: [],
    staff: [],
    feeCategories: [],
    studentCategories: [],
    paymentMethods: [],
    rooms: [],
    buildings: [],
    departments: [],
    assessmentTypes: [],
    discountPrograms: [],
    expenseCategories: [],
    roles: [],
    gradingScales: [],
});

// Reference list slug (as declared in each route's `meta.lookups`) → store key.
const ENDPOINTS = {
    'academic-years': ['years', '/reference/academic-years'],
    levels: ['levels', '/reference/levels'],
    tracks: ['tracks', '/reference/tracks'],
    subjects: ['subjects', '/reference/subjects'],
    staff: ['staff', '/reference/staff'],
    'fee-categories': ['feeCategories', '/reference/fee-categories'],
    'student-categories': ['studentCategories', '/reference/student-categories'],
    'payment-methods': ['paymentMethods', '/reference/payment-methods'],
    rooms: ['rooms', '/reference/rooms'],
    buildings: ['buildings', '/reference/buildings'],
    departments: ['departments', '/reference/departments'],
    'assessment-types': ['assessmentTypes', '/reference/assessment-types'],
    discounts: ['discountPrograms', '/reference/discounts'],
    'expense-categories': ['expenseCategories', '/reference/expense-categories'],
    'grading-scales': ['gradingScales', '/reference/grading-scales'],
};

const loaded = new Set();
const inFlight = new Map();

const unwrap = (response) => (Array.isArray(response) ? response : response?.data ?? []);

/** Terms and classes belong to the current academic year, so resolve it first. */
function loadYearScoped(name) {
    return async () => {
        await ensureLookups(['academic-years']);
        const year = currentYear();
        if (!year) return [];

        return name === 'terms'
            ? api.get('/reference/terms', { per_page: 100, academic_year_id: year.id })
            : api.get('/classes', { academic_year_id: year.id });
    };
}

async function load(name) {
    if (loaded.has(name)) return;

    const pending = inFlight.get(name);
    if (pending) return pending;

    const scoped = name === 'terms' || name === 'classes';
    const endpoint = ENDPOINTS[name];
    if (!scoped && !endpoint) return;

    const request = (scoped ? loadYearScoped(name)() : api.get(endpoint[1], { per_page: 500 }))
        .then((response) => {
            lookups[scoped ? name : endpoint[0]] = unwrap(response);
            loaded.add(name);
        })
        .catch(() => {
            // A failed list stays empty; the screen keeps working without it.
            loaded.add(name);
        })
        .finally(() => inFlight.delete(name));

    inFlight.set(name, request);

    return request;
}

/**
 * Fetch only the reference lists a screen actually renders. Already-loaded and
 * in-flight lists are reused, so navigation never repeats a request.
 */
export async function ensureLookups(names = []) {
    await Promise.all([...new Set(names)].map(load));

    return lookups;
}

export function resetLookups() {
    loaded.clear();
    inFlight.clear();
    Object.keys(lookups).forEach((key) => {
        lookups[key] = [];
    });
}

export const currentYear = () => lookups.years.find((y) => y.is_current) || lookups.years[0] || null;

export const levelLabel = (id) => lookups.levels.find((l) => l.id === id)?.name || '';

export const subjectLabel = (id) => lookups.subjects.find((s) => s.id === id)?.name || '';

export const className = (id) => {
    const classroom = lookups.classes.find((c) => c.id === id);
    if (!classroom) return '';

    const level = classroom.level || lookups.levels.find((l) => l.id === classroom.level_id);
    const code = level?.code || level?.name || '';

    return `${code} ${classroom.name}`.trim();
};

export const staffName = (id) => {
    const member = lookups.staff.find((s) => s.id === id);

    return member ? `${member.first_name} ${member.last_name}` : '';
};
