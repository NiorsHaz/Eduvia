import { createApp } from 'vue';
import PrimeVue from 'primevue/config';
import Aura from '@primevue/themes/aura';
import { definePreset } from '@primevue/themes';
import ToastService from 'primevue/toastservice';
import ConfirmationService from 'primevue/confirmationservice';

import App from './App.vue';
import router from './router';
import { i18n } from './i18n';
import 'primeicons/primeicons.css';
import '../css/app.css';

const Eduvia = definePreset(Aura, {
    semantic: {
        primary: {
            50: '#eef3ff',
            100: '#dde7ff',
            200: '#c1d3ff',
            300: '#98b6ff',
            400: '#6a90fc',
            500: '#3b6ef6',
            600: '#2b57d8',
            700: '#2446b3',
            800: '#223d8f',
            900: '#1f356f',
            950: '#151f42',
        },
        borderRadius: {
            none: '0',
            xs: '4px',
            sm: '6px',
            md: '9px',
            lg: '12px',
            xl: '18px',
        },
        focusRing: {
            width: '2px',
            style: 'solid',
            color: '{primary.color}',
            offset: '2px',
            shadow: 'none',
        },
    },
    components: {
        button: {
            root: {
                borderRadius: '10px',
                paddingX: '0.95rem',
                paddingY: '0.55rem',
                label: { fontWeight: '600' },
            },
        },
        datatable: {
            headerCell: { background: '#fbfbfe', color: '#7d8498', hoverColor: '#1b2030' },
            bodyCell: { borderColor: '#f0f2f8' },
            row: { hoverBackground: '#f7f9ff' },
        },
        tabs: {
            tablist: { background: 'transparent', borderColor: '#e9ebf3' },
            tab: {
                padding: '0.8rem 0.1rem',
                margin: '0 1.4rem -1px 0',
                color: '#6b7285',
                hoverColor: '#1b2030',
                activeColor: '{primary.color}',
                fontWeight: '600',
            },
            activeBar: { height: '2px', background: '{primary.color}' },
        },
        selectbutton: {
            root: { borderRadius: '999px' },
        },
        togglebutton: {
            root: { borderRadius: '999px' },
            content: { borderRadius: '999px', padding: '0.3rem 0.85rem' },
        },
        dialog: {
            root: { borderRadius: '16px' },
        },
    },
});

const app = createApp(App);

app.use(router);
app.use(i18n);
app.use(PrimeVue, {
    ripple: true,
    theme: {
        preset: Eduvia,
        options: {
            darkModeSelector: 'none',
            cssLayer: false,
            prefix: 'p',
        },
    },
});
app.use(ToastService);
app.use(ConfirmationService);

app.mount('#app');
