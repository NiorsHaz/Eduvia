<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';
import Message from 'primevue/message';
import { login } from '../stores/auth';
import { resetLookups } from '../stores/lookups';
import { school, schoolInitials, loadSchoolIdentity } from '../stores/school';
import { firstError } from '../api';
import { setLocale, locales } from '../i18n';

const router = useRouter();
const { t, locale } = useI18n();
const identifier = ref('admin@school.mg');
const password = ref('Password123!');
const loading = ref(false);
const error = ref('');

onMounted(() => {
    loadSchoolIdentity();
});

async function submit() {
    error.value = '';
    loading.value = true;
    try {
        resetLookups();
        await login(identifier.value, password.value);
        router.push({ name: 'dashboard' });
    } catch (e) {
        error.value = firstError(e);
    } finally {
        loading.value = false;
    }
}

function changeLocale(code) {
    setLocale(code);
    locale.value = code;
}
</script>

<template>
    <div class="login-shell">
        <div class="login-panel">
            <div class="brand">
                <div class="brand-mark">{{ schoolInitials }}</div>
                <div>
                    <div class="brand-name">{{ school.name || '—' }}</div>
                    <div class="brand-sub">{{ t('appName') }}</div>
                </div>
            </div>

            <h1>Connexion à l’espace d’administration</h1>
            <p class="muted">Gestion des élèves, de la scolarité et des finances.</p>

            <Message v-if="error" severity="error" :closable="false" class="mb">{{ error }}</Message>

            <form @submit.prevent="submit" class="form">
                <div class="field">
                    <label>Email ou téléphone</label>
                    <InputText v-model="identifier" autocomplete="username" placeholder="admin@school.mg" required />
                </div>
                <div class="field">
                    <label>Mot de passe</label>
                    <Password v-model="password" :feedback="false" toggleMask inputClass="w-full" required />
                </div>
                <Button type="submit" label="Se connecter" icon="pi pi-arrow-right" iconPos="right" :loading="loading" class="submit" />
            </form>

            <div class="login-foot">
                <div class="demo">
                    <div class="small muted">Comptes de démonstration — mot de passe <span class="mono">Password123!</span></div>
                    <div class="small"><strong>admin@school.mg</strong> · directeur, enseignant, comptable et parent disponibles</div>
                </div>
                <div class="langs">
                    <button v-for="l in locales" :key="l.code" class="lang" :class="{ on: locale === l.code }" type="button" @click="changeLocale(l.code)">
                        {{ l.label }}
                    </button>
                </div>
            </div>
        </div>

        <aside class="login-aside">
            <div class="aside-inner">
                <div class="eyebrow">Blueprint v1.1 · 2026-2027</div>
                <h2>Chaque règle de l’école est configurable.</h2>
                <p>Barèmes, promotion, frais, pénalités et numérotation des reçus sont des données, pas du code. Les résultats validés conservent la politique qui les a produits.</p>
                <ul>
                    <li><i class="pi pi-check-circle"></i> Dossiers élèves, tuteurs vérifiés et inscriptions</li>
                    <li><i class="pi pi-check-circle"></i> Notes, délibérations et bulletins versionnés</li>
                    <li><i class="pi pi-check-circle"></i> Caisse, reçus sans rupture et reversements contrôlés</li>
                </ul>
            </div>
        </aside>
    </div>
</template>

<style scoped>
.login-shell { min-height: 100vh; display: grid; grid-template-columns: minmax(0, 520px) minmax(0, 1fr); background: var(--canvas); }
.login-panel { padding: 52px 60px; display: flex; flex-direction: column; background: #fff; border-right: 1px solid var(--line); }
.brand { display: flex; gap: 12px; align-items: center; margin-bottom: 44px; }
.brand-mark {
    width: 40px; height: 40px; border-radius: 11px;
    background: linear-gradient(145deg, #5b86ff, #2b57d8); color: #fff;
    display: grid; place-items: center; font-weight: 800; font-size: 13px; letter-spacing: .02em;
    box-shadow: 0 12px 22px -14px rgba(43, 87, 216, .95);
}
.brand-name { font-weight: 700; font-size: 14px; }
.brand-sub { font-size: 12px; color: var(--faint); }
h1 { font-size: 27px; letter-spacing: -.03em; margin-bottom: 8px; }
.form { display: flex; flex-direction: column; gap: 16px; margin-top: 24px; }
.submit { justify-content: center; margin-top: 4px; }
.mb { margin-bottom: 14px; }
.login-foot { margin-top: auto; display: flex; flex-direction: column; gap: 12px; padding-top: 32px; }
.demo { border: 1px solid var(--line); border-radius: 12px; padding: 12px 14px; background: var(--sunken); }
.langs { display: flex; gap: 6px; }
.lang {
    border: 1px solid var(--line); background: #fff; border-radius: 999px;
    padding: 5px 12px; font-size: 12px; color: var(--muted); cursor: pointer; font-family: inherit;
    transition: border-color .14s ease, color .14s ease, background .14s ease;
}
.lang:hover { border-color: var(--line-strong); color: var(--ink); }
.lang.on { border-color: #c3d3fe; color: var(--brand-strong); background: var(--brand-soft); font-weight: 600; }

.login-aside {
    background: radial-gradient(900px 520px at 85% 5%, #e3ebff 0%, #eef3ff 42%, #f7f9ff 100%);
    color: var(--ink); display: flex; align-items: center; padding: 64px;
    position: relative; overflow: hidden;
}
.login-aside::after {
    content: ''; position: absolute; right: -120px; bottom: -140px;
    width: 380px; height: 380px; border-radius: 50%;
    background: radial-gradient(circle, rgba(59, 110, 246, .16), transparent 70%);
}
.aside-inner { max-width: 520px; position: relative; z-index: 1; }
.eyebrow { text-transform: uppercase; letter-spacing: .14em; font-size: 11px; color: var(--brand-strong); font-weight: 700; margin-bottom: 18px; }
.login-aside h2 { font-size: 34px; line-height: 1.16; letter-spacing: -.035em; margin-bottom: 16px; }
.login-aside p { color: #4f5872; line-height: 1.65; }
.login-aside ul { list-style: none; padding: 0; margin: 30px 0 0; display: flex; flex-direction: column; gap: 12px; }
.login-aside li {
    display: flex; gap: 10px; align-items: center; color: var(--ink-soft); font-size: 13.5px;
    background: rgba(255, 255, 255, .72); border: 1px solid rgba(195, 211, 254, .8);
    border-radius: 12px; padding: 12px 14px; backdrop-filter: blur(2px);
}
.login-aside .pi { color: var(--brand); }
@media (max-width: 900px) {
    .login-shell { grid-template-columns: 1fr; }
    .login-aside { display: none; }
    .login-panel { padding: 32px 24px; border-right: none; }
}
</style>
