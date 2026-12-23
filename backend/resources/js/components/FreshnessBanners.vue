<script setup>
/*
 * The honesty banners, driven by meta.freshness:
 *
 *  - demo:         generated figures, not the business's data. Permanent, never dismissible.
 *  - never_synced: a data set has never been read from Odoo at all. The figures resting on it
 *                  are absent, not zero, and that is a different sentence from "stale".
 *  - failing:      a data set did not synchronise, so figures may be incomplete.
 *  - switched_off: somebody switched the account off, and its figures stand as they were last read.
 *  - stale:        the last successful synchronisation is older than its own cadence allows.
 *
 * None of these is ever hidden to make the dashboard look calmer. Quietly serving stale
 * figures as current is the specific failure this app must not have — and quietly serving a
 * zero for a dataset nobody has read is the same failure wearing a number.
 *
 * Which of them a response earns, and of which account, is decided in lib/freshness.js, where the
 * suite can reach it.
 */
import { computed } from 'vue';
import AlertBanner from './AlertBanner.vue';
import { asWritten } from '../lib/bilingual.js';
import { formatDateTime, formatAge } from '../lib/format.js';
import { bannersOf, failingModels, neverSyncedCount } from '../lib/freshness.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    freshness: { type: Object, default: null },
    demoMode: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();

const LOOKS = {
    demo: { tone: 'warning', icon: 'D', title: 'demo' },
    never_synced: { tone: 'danger', icon: '!', title: 'neverSynced' },
    failing: { tone: 'danger', icon: '!', title: 'failing' },
    switched_off: { tone: 'info', icon: 'i', title: 'switchedOff' },
    stale: { tone: 'warning', icon: '!', title: 'stale' },
};

const when = (envelope) =>
    envelope?.data_as_of
        ? `${formatDateTime(envelope.data_as_of, locale.value)} (${formatAge(envelope.age_seconds, tn)})`
        : t('freshness.never');

/* The count is only stated when the server named the datasets. `never_synced` with no names
   at all means nothing has been read whatsoever, which is a different sentence from "two of
   them" and must not be written as "0 data sets". */
function neverSyncedBody(envelope, account) {
    const count = neverSyncedCount(envelope);

    // Beside another account the figures are not blank: they are without what this one holds.
    if (account !== null) {
        return count === null ? t('freshness.neverSyncedOfBodyAll') : tn('freshness.neverSyncedOfBody', count);
    }

    return count === null ? t('freshness.neverSyncedBodyAll') : tn('freshness.neverSyncedBody', count);
}

function body({ kind, account, envelope }) {
    switch (kind) {
        case 'demo':
            return t(account === null ? 'freshness.demoBody' : 'freshness.demoOfBody');
        case 'never_synced':
            return neverSyncedBody(envelope, account);
        case 'failing':
            return tn('freshness.failingBody', failingModels(envelope).length);
        case 'switched_off':
            return t('freshness.switchedOffBody', { when: when(envelope) });
        default:
            return t(account === null ? 'freshness.staleBody' : 'freshness.staleOfBody', { when: when(envelope) });
    }
}

const banners = computed(() =>
    bannersOf(props.freshness, Boolean(props.demoMode)).map((banner) => {
        const { tone, icon, title } = LOOKS[banner.kind];
        const what = t(`freshness.${title}`);

        return {
            key: `${banner.kind}:${banner.account ?? ''}`,
            tone,
            icon,
            title: banner.account ? t('freshness.ofAccount', { what, account: asWritten(banner.account) }) : what,
            body: body(banner),
        };
    }),
);
</script>

<template>
    <div v-if="banners.length" class="banners">
        <AlertBanner
            v-for="banner in banners"
            :key="banner.key"
            :tone="banner.tone"
            :icon="banner.icon"
            :title="banner.title"
            :body="banner.body"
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
