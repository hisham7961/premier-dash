<script setup>
import StateBlock from '../components/StateBlock.vue';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';

const { t } = useI18n();
const auth = useAuthStore();
</script>

<template>
    <div class="nf">
        <StateBlock page state="empty" :title="t('states.notFound')" :body="''" :retryable="false" />
        <router-link to="/" class="nf__link">{{ t(auth.isFromOutside ? 'legal.portal.title' : 'nav.dashboard') }}</router-link>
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
