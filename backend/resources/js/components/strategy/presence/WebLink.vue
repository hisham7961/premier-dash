<script setup>
/* A public page, opened in a window of its own. Only an address of the web is a link, whatever was kept as one. */
import { computed } from 'vue';
import { useI18n } from '../../../i18n/index.js';
import { webAddress } from '../../../lib/strategy/look.js';

const props = defineProps({
    address: { type: String, default: null },
    /** What stands on it, where that is not its address. */
    label: { type: String, default: null },
});
const { t } = useI18n();
const to = computed(() => webAddress(props.address));
const short = computed(() => (props.address ?? '').replace(/^https?:\/\/(www\.)?/i, '').replace(/\/$/, ''));
</script>

<template>
  <a v-if="to" class="web" :href="to" target="_blank" rel="noopener noreferrer" :aria-label="t('strategy.parts.evidence.goOf', { what: label ?? short })"><bdi>{{ label ?? short }}</bdi></a>
  <bdi v-else-if="label ?? address" class="plain">{{ label ?? short }}</bdi>
</template>

<style scoped>
.web { font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
.plain { overflow-wrap: anywhere; }
</style>
