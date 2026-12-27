<script setup>
/* From when something is, and that it no longer holds where that is so. A day that is not known says so. */
import { computed } from 'vue';
import { formatDate } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    asOf: { type: String, default: null },
    /** `out_of_date`, `corrected`, or true where the server only says that it is old. */
    stale: { type: [String, Boolean], default: null },
});

const { t, locale } = useI18n();
const says = computed(() => {
    const when = props.asOf ? t('strategy.parts.fresh.asOf', { day: formatDate(props.asOf, locale.value) }) : t('strategy.parts.fresh.unknown');
    if (!props.stale) return when;

    return t(props.stale === 'corrected' ? 'strategy.parts.evidence.corrected' : 'strategy.parts.fresh.old', { when });
});
</script>

<template>
  <span class="fresh" :class="{ 'fresh--old': stale }">{{ isolateFigures(says) }}</span>
</template>

<style scoped>
.fresh { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.fresh--old { font-weight: 500; color: var(--warning-text); }
</style>
