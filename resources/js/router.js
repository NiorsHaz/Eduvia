import { createRouter, createWebHistory } from 'vue-router';
import { auth, fetchMe, can } from './stores/auth';
import { getToken } from './api';
import { ensureLookups } from './stores/lookups';

const routes = [
    { path: '/login', name: 'login', component: () => import('./views/Login.vue'), meta: { public: true } },
    { path: '/platform', name: 'platform', component: () => import('./views/Platform.vue'), meta: { public: true } },
    {
        path: '/',
        component: () => import('./layout/AppLayout.vue'),
        children: [
            { path: '', name: 'dashboard', component: () => import('./views/Dashboard.vue'), meta: { permission: 'dashboard.view' } },
            { path: 'portal', name: 'portal', component: () => import('./views/Portal.vue'), meta: { permission: 'portal.view' } },
            { path: 'students', name: 'students', component: () => import('./views/Students.vue'), meta: { permission: 'students.view', lookups: ['classes', 'student-categories'] } },
            { path: 'students/:id', name: 'student', component: () => import('./views/StudentDetail.vue'), meta: { permission: 'students.view', lookups: ['classes'] } },
            { path: 'guardians', name: 'guardians', component: () => import('./views/Guardians.vue'), meta: { permission: 'guardians.view' } },
            { path: 'staff', name: 'staff', component: () => import('./views/Staff.vue'), meta: { permission: 'staff.view' } },
            { path: 'structure', name: 'structure', component: () => import('./views/Structure.vue'), meta: { permission: 'academics.view' } },
            {
                path: 'timetable',
                name: 'timetable',
                component: () => import('./views/Timetable.vue'),
                meta: { permission: 'timetable.view', lookups: ['classes', 'rooms', 'staff', 'subjects'] },
            },
            { path: 'attendance', name: 'attendance', component: () => import('./views/Attendance.vue'), meta: { permission: 'attendance.view', lookups: ['classes', 'terms'] } },
            {
                path: 'gradebook',
                name: 'gradebook',
                component: () => import('./views/Gradebook.vue'),
                meta: { permission: 'grading.view', lookups: ['classes', 'terms', 'assessment-types'] },
            },
            { path: 'results', name: 'results', component: () => import('./views/Results.vue'), meta: { permission: 'results.view', lookups: ['classes', 'terms'] } },
            { path: 'report-cards', name: 'reportcards', component: () => import('./views/ReportCards.vue'), meta: { permission: 'results.view', lookups: ['classes', 'terms'] } },
            {
                path: 'finance',
                name: 'finance',
                component: () => import('./views/Finance.vue'),
                meta: { permission: 'finance.view', lookups: ['levels', 'fee-categories', 'payment-methods', 'discounts', 'expense-categories'] },
            },
            { path: 'settings', name: 'settings', component: () => import('./views/Settings.vue'), meta: { permission: 'settings.view', lookups: ['levels', 'subjects', 'grading-scales'] } },
            { path: 'governance', name: 'governance', component: () => import('./views/Governance.vue'), meta: { permission: 'governance.view', lookups: ['staff'] } },
            { path: 'compliance', name: 'compliance', component: () => import('./views/Compliance.vue'), meta: { permission: 'compliance.view', lookups: ['staff'] } },
            { path: 'services', name: 'services', component: () => import('./views/StudentServices.vue'), meta: { permission: 'support.view', lookups: ['staff'] } },
            { path: 'discipline', name: 'discipline', component: () => import('./views/Discipline.vue'), meta: { permission: 'discipline.view', lookups: ['classes', 'terms', 'staff'] } },
            { path: 'safety', name: 'safety', component: () => import('./views/Safety.vue'), meta: { permission: 'safety.view', lookups: ['staff'] } },
            { path: 'facilities', name: 'facilities', component: () => import('./views/Facilities.vue'), meta: { permission: 'facilities.view', lookups: ['rooms', 'buildings', 'staff'] } },
            { path: 'activities', name: 'activities', component: () => import('./views/Activities.vue'), meta: { permission: 'activities.view', lookups: ['staff', 'terms'] } },
            { path: 'communications', name: 'communications', component: () => import('./views/Communications.vue'), meta: { permission: 'comms.view', lookups: ['classes', 'levels'] } },
            { path: 'conferences', name: 'conferences', component: () => import('./views/Conferences.vue'), meta: { permission: 'conferences.manage', lookups: ['staff', 'terms'] } },
            { path: 'strategy', name: 'strategy', component: () => import('./views/Strategy.vue'), meta: { permission: 'strategy.view', lookups: ['staff', 'terms'] } },
            { path: 'equity', name: 'equity', component: () => import('./views/Equity.vue'), meta: { permission: 'equity.view', lookups: ['terms'] } },
            { path: 'users', name: 'users', component: () => import('./views/Users.vue'), meta: { permission: 'users.manage' } },
            { path: 'audit', name: 'audit', component: () => import('./views/Audit.vue'), meta: { permission: 'audit.view' } },
        ],
    },
    { path: '/module-disabled/:module', name: 'module-disabled', component: () => import('./views/ModuleDisabled.vue') },
    { path: '/:pathMatch(.*)*', redirect: '/' },
];

const ROUTE_MODULE = {
    portal: 'portal',
    students: 'people', student: 'people', guardians: 'people', staff: 'people',
    attendance: 'attendance', timetable: 'academics',
    services: 'support', discipline: 'discipline', safety: 'safety', activities: 'activities',
    gradebook: 'academics', results: 'academics', reportcards: 'academics',
    finance: 'finance', structure: 'academics', governance: 'compliance', strategy: 'strategy',
    equity: 'equity', compliance: 'compliance', facilities: 'facilities',
    communications: 'comms', conferences: 'comms',
    settings: 'settings', users: 'admin', audit: 'admin',
};

const router = createRouter({
    history: createWebHistory(),
    routes,
});

router.beforeEach(async (to) => {
    if (to.meta.public) return true;

    if (!getToken()) return { name: 'login' };

    if (!auth.user) await fetchMe();
    if (!auth.user) return { name: 'login' };

    if (to.meta.permission && !can(to.meta.permission)) {
        // Families hold portal.view and nothing else: sending them to the dashboard
        // would bounce straight back here and loop.
        return can('portal.view') ? { name: 'portal' } : { name: 'dashboard' };
    }

    const moduleKey = to.meta.module || ROUTE_MODULE[to.name];
    if (moduleKey && !(auth.user?.modules || []).includes(moduleKey)) {
        return { name: 'module-disabled', params: { module: moduleKey } };
    }

    // Load only the reference lists this screen declares (plus the year shown in the
    // sidebar) instead of every list in the application on first paint.
    await ensureLookups(['academic-years', ...(to.meta.lookups || [])]);

    return true;
});

export default router;
