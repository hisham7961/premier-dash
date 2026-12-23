<script setup>
/*
 * "Last updated 4 min ago, refreshed every 15 min" — the line under the hero metric.
 *
 * Over several accounts it is the age of the oldest, and says so; the date of each is in the title.
 */
import { computed } from 'vue';
import { asWritten } from '../lib/bilingual.js';
import { formatAge, formatDateTime, formatFacts } from '../lib/format.js';
import { accountsOf } from '../lib/freshness.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    freshness: { type: Object, default: null },
    onDark: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();

const age = computed(() => formatAge(props.freshness?.age_seconds ?? null, tn));
const accounts = computed(() => accountsOf(props.freshness));
const several = computed(() => accounts.value.length > 1);
const exact = computed(() =>
    several.value
        ? accounts.value
              .map(({ name, data_as_of: at }) => `${asWritten(name)}: ${at ? formatDateTime(at, locale.value) : t('freshness.never')}`)
              .join('\n')
        : formatDateTime(props.freshness?.data_as_of, locale.value),
);
const oldest = computed(() => (several.value ? tn('freshness.oldestOf', accounts.value.length) : null));
const cadence = computed(() => {
    // Each account has its own, and one that is switched off has none.
    if (several.value) return null;
    const seconds = props.freshness?.next_sync_in_seconds;
    if (!seconds || seconds <= 0) return null;
    return tn('freshness.every', Math.max(1, Math.round(seconds / 60)));
});
</script>

<template>
    <p class="fresh" :class="{ 'fresh--dark': onDark }" :title="exact">
        {{ formatFacts([`${t('freshness.lastUpdated')} ${age}`, oldest, cadence], locale) }}
    </p>
</template>

<style scoped>
.fresh {
    margin: 0;
    font-size: 12.5px;
    line-height: 16px;
    color: var(--text-muted);
}
.fresh--dark {
    color: var(--text-on-brand-muted);
}
</style>
