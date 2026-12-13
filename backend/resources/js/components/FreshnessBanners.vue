<script setup>
/*
 * The three honesty banners, driven by meta.freshness:
 *
 *  - demo:    generated figures, not the business's data. Permanent, never dismissible.
 *  - failing: a data set did not synchronise, so figures may be incomplete.
 *  - stale:   the last successful synchronisation is older than its own cadence allows.
 *
 * None of these is ever hidden to make the dashboard look calmer. Quietly serving stale
 * figures as current is the specific failure this app must not have.
 */
import { computed } from 'vue';
import AlertBanner from './AlertBanner.vue';
import { formatDateTime, formatAge } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    freshness: { type: Object, default: null },
    demoMode: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const isDemo = computed(() => Boolean(props.demoMode || props.freshness?.demo));
const failing = computed(() => props.freshness?.failing_models ?? []);
const isStale = computed(() => props.freshness?.state === 'stale');

const when = computed(() =>
    props.freshness?.data_as_of
        ? `${formatDateTime(props.freshness.data_as_of, locale.value)} (${formatAge(props.freshness.age_seconds, t)})`
        : t('freshness.never'),
);
</script>

<template>
    <div v-if="isDemo || failing.length || isStale" class="banners">
        <AlertBanner v-if="isDemo" tone="warning" icon="D" :title="t('freshness.demo')" :body="t('freshness.demoBody')" />
        <AlertBanner
            v-if="failing.length"
            tone="danger"
            icon="!"
            :title="t('freshness.failing')"
            :body="t('freshness.failingBody', { n: failing.length })"
        />
        <AlertBanner
            v-else-if="isStale"
            tone="warning"
            icon="!"
            :title="t('freshness.stale')"
            :body="t('freshness.staleBody', { when })"
        />
    </div>
</template>

<style scoped>
.banners {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
</style>
