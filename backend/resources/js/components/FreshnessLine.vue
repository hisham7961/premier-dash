<script setup>
/* "Last updated 4 min ago • refreshed every 15 min" — the line under the hero metric. */
import { computed } from 'vue';
import { formatAge, formatDateTime } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    freshness: { type: Object, default: null },
    onDark: { type: Boolean, default: false },
});

const { t, locale } = useI18n();

const age = computed(() => formatAge(props.freshness?.age_seconds ?? null, t));
const exact = computed(() => formatDateTime(props.freshness?.data_as_of, locale.value));
const cadence = computed(() => {
    const seconds = props.freshness?.next_sync_in_seconds;
    if (!seconds || seconds <= 0) return null;
    return t('freshness.every', { n: Math.max(1, Math.round(seconds / 60)) });
});
</script>

<template>
    <p class="fresh" :class="{ 'fresh--dark': onDark }" :title="exact">
        {{ t('freshness.lastUpdated') }} {{ age }}<template v-if="cadence"> &middot; {{ cadence }}</template>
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
    color: rgba(255, 255, 255, 0.66);
}
</style>
