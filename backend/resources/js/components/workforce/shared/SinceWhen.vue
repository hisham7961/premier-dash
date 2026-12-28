<script setup>
/* Since when something is so, when it was last heard of, and as of when it was read: only the moments that are known, and in words when they are too old. */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    since: { type: String, default: null },
    heard: { type: String, default: null },
    asOf: { type: String, default: null },
    /** When something was made or said, and is over. */
    on: { type: String, default: null },
    /** The clock it is told by, where that is another than the one of the office in view. */
    zone: { type: String, default: undefined },
    /** The server says it is older than it should be. */
    stale: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const lines = computed(() => {
    const said = ['on', 'since', 'heard', 'asOf'].filter((name) => props[name]).map((name) => t(`workforce.parts.when.${name}`, { when: formatDateTime(props[name], locale.value, props.zone) }));

    return [...(said.length > 0 ? said : [t('workforce.parts.when.unknown')]), ...(props.stale ? [t('workforce.parts.when.stale')] : [])];
});
</script>

<template>
  <span class="when" :class="{ 'when--old': stale }"><template v-for="line in lines" :key="line"><span>{{ isolateFigures(line) }}</span>{{ ' ' }}</template></span>
</template>

<style scoped>
.when { display: inline-flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.when--old { color: var(--warning-text); }
</style>
