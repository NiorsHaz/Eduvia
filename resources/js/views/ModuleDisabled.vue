<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { auth } from '../stores/auth';

const { t } = useI18n();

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
        <h1>{{ t('moduleDisabled.title') }}</h1>
        <p class="muted">
            {{ t('moduleDisabled.message', { module }) }}
        </p>
        <p class="muted">
            {{ t('moduleDisabled.contact') }}
        </p>

        <div style="text-align: left; margin-top: 24px">
            <h2 style="font-size: 14px">{{ t('moduleDisabled.active') }}</h2>
            <ul>
                <li v-for="m in activeModules" :key="m">{{ m }}</li>
            </ul>
            <h2 style="font-size: 14px; margin-top: 12px">{{ t('moduleDisabled.disabled') }}</h2>
            <ul>
                <li v-for="m in disabledModules" :key="m">{{ m }}</li>
            </ul>
        </div>

        <a href="mailto:support@eduvia.mg" class="btn">{{ t('moduleDisabled.support') }}</a>
    </div>
</template>

<style scoped>
.muted { color: var(--faint); }
.btn { display: inline-block; margin-top: 16px; padding: 10px 16px; background: var(--accent); color: #fff; border-radius: 8px; text-decoration: none; }
</style>
