<script setup>
import { computed } from 'vue';
import { useRoute } from 'vue-router';

const route = useRoute();
const module = computed(() => route.params.module || 'module');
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
        <a href="mailto:support@eduvia.mg" class="btn">Contacter le support</a>
    </div>
</template>

<style scoped>
.muted { color: var(--faint); }
.btn { display: inline-block; margin-top: 16px; padding: 10px 16px; background: var(--accent); color: #fff; border-radius: 8px; text-decoration: none; }
</style>
