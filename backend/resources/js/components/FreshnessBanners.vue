<script setup>
/*
 * The four honesty banners, driven by meta.freshness:
 *
 *  - demo:        generated figures, not the business's data. Permanent, never dismissible.
 *  - failing:     a data set did not synchronise, so figures may be incomplete.
 *  - neverSynced: a data set has never been read from Odoo at all. The figures resting on it
 *                 are absent, not zero, and that is a different sentence from "stale".
 *  - stale:       the last successful synchronisation is older than its own cadence allows.
 *
 * None of these is ever hidden to make the dashboard look calmer. Quietly serving stale
 * figures as current is the specific failure this app must not have — and quietly serving a
 * zero for a dataset nobody has read is the same failure wearing a number.
 */
import { computed } from 'vue';
import AlertBanner from './AlertBanner.vue';
import { formatDateTime, formatAge } from '../lib/format.js';
import {
    failingModels,
    isDemo as envelopeIsDemo,
    isNeverSynced as envelopeIsNeverSynced,
    neverSyncedCount,
    staleBannerApplies,
} from '../lib/freshness.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    freshness: { type: Object, default: null },
    demoMode: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();

/*
 * Which banner a response earns is decided in lib/freshness.js, where the suite can reach it.
 * Reading `state` alone — as this component used to — loses every fact but the most serious:
 * a response that has never read one dataset and last read another a month ago says both, and
 * the reader is owed both sentences.
 */
const isDemo = computed(() => Boolean(props.demoMode) || envelopeIsDemo(props.freshness));
const failing = computed(() => failingModels(props.freshness));
const isNeverSynced = computed(() => envelopeIsNeverSynced(props.freshness));
const isStale = computed(() => staleBannerApplies(props.freshness));

/* The count is only stated when the server named the datasets. `never_synced` with no names
   at all means nothing has been read whatsoever, which is a different sentence from "two of
   them" and must not be written as "0 data sets". */
const neverSyncedBody = computed(() => {
    const count = neverSyncedCount(props.freshness);

    return count === null ? t('freshness.neverSyncedBodyAll') : tn('freshness.neverSyncedBody', count);
});

const when = computed(() =>
    props.freshness?.data_as_of
        ? `${formatDateTime(props.freshness.data_as_of, locale.value)} (${formatAge(props.freshness.age_seconds, tn)})`
        : t('freshness.never'),
);
</script>

<template>
    <div v-if="isDemo || failing.length || isNeverSynced || isStale" class="banners">
        <AlertBanner v-if="isDemo" tone="warning" icon="D" :title="t('freshness.demo')" :body="t('freshness.demoBody')" />
        <AlertBanner
            v-if="isNeverSynced"
            tone="danger"
            icon="!"
            :title="t('freshness.neverSynced')"
            :body="neverSyncedBody"
        />
        <AlertBanner
            v-if="failing.length"
            tone="danger"
            icon="!"
            :title="t('freshness.failing')"
            :body="tn('freshness.failingBody', failing.length)"
        />
        <AlertBanner
            v-if="isStale"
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
