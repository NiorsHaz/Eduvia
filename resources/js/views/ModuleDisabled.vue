<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { auth } from '../stores/auth';

const route = useRoute();
const module = computed(() => route.params.module || 'module');

const activeModules = computed(() => auth.user?.modules || []);
const disabledModules = computed(() => {
    const all = auth.user?.all_modules || [];
    const active = new Set(activeModules.value);
    return all.filter((m) => !active.has(m));
});
</script>

<template>
    <div class="page" style="max-width: 640px; margin: 60px auto; text-align: center">
        <h1>Module non disponible</h1>
        <p class="muted">
            Le module <strong>{{ module }}</strong> n'est pas activé pour votre école.
        </p>
        <p class="muted">
            Contactez votre administrateur ou le support pour l'activer.
        </p>

        <div style="text-align: left; margin-top: 24px">
            <h2 style="font-size: 14px">Modules actifs</h2>
            <ul>
                <li v-for="m in activeModules" :key="m">{{ m }}</li>
            </ul>
            <h2 style="font-size: 14px; margin-top: 12px">Modules désactivés</h2>
            <ul>
                <li v-for="m in disabledModules" :key="m">{{ m }}</li>
            </ul>
        </div>

        <a href="mailto:support@eduvia.mg" class="btn">Contacter le support</a>
    </div>
</template>

<style scoped>
.muted { color: var(--faint); }
.btn { display: inline-block; margin-top: 16px; padding: 10px 16px; background: var(--accent); color: #fff; border-radius: 8px; text-decoration: none; }
</style>
