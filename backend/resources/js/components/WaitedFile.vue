<script setup>
/* How a file stands that a worker is writing: waiting, being written, ready, or stopped and why. */
import { computed } from 'vue';
import { isolateFigures } from './figureText.js';
import { useOpenable } from '../composables/useOpenable.js';
import { inLocale } from '../lib/bilingual.js';
import { formatNumber } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** The row of the file, as `useWaitedFile` keeps it. */
    file: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const waits = computed(() => ['queued', 'running'].includes(props.file.status));
const failed = computed(() => props.file.status === 'failed');
const said = computed(() => [
    t(`exports.waited.${props.file.status}`, {}, props.file.status),
    props.file.progress_rows > 0 && waits.value ? isolateFigures(t('exports.progressRows', { n: formatNumber(props.file.progress_rows, { locale: locale.value }) })) : null,
    waits.value ? null : inLocale(props.file, 'error', locale.value),
].filter(Boolean).join(' '));
// Where the files stand is a page of its own, and the file waited for stays here without it.
const openable = useOpenable();
</script>

<template>
  <div class="waited" :class="{ 'waited--failed': failed }" :role="failed ? 'alert' : 'status'">
    <p>{{ said }}</p>
    <p v-if="waits" class="waited__stay">
      {{ isolateFigures(tn('exports.waited.stay', file.hours, { n: formatNumber(file.hours, { locale }) })) }}
      <RouterLink v-if="openable({ name: 'exports' })" :to="{ name: 'exports' }">{{ t('exports.title') }}</RouterLink>
    </p>
  </div>
</template>

<style scoped>
.waited { padding: var(--space-3) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); border-radius: var(--corner-inner); background: var(--info-tint); }
.waited--failed { background: var(--danger-tint); }
.waited p { margin: 0; }
.waited__stay { color: var(--text-2); }
</style>
