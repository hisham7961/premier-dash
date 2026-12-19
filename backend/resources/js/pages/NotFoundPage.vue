<script setup>
import StateBlock from '../components/StateBlock.vue';
import { useI18n } from '../i18n/index.js';

const { t } = useI18n();
</script>

<template>
    <div class="nf">
        <StateBlock state="empty" :title="t('states.notFound')" :body="''" :retryable="false" />
        <router-link to="/" class="nf__link">{{ t('nav.dashboard') }}</router-link>
    </div>
</template>

<style scoped>
.nf {
    padding: 48px 20px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
}
.nf__link {
    color: var(--brand-ink);
    font-weight: 600;
    font-size: 14px;
}
</style>
