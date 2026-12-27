<script setup>
/*
 * That the legal officer made a record, or moved it on: when, what it was doing, and the run it was in.
 * What it makes is a draft or a suggestion, so how the record stood when it left it is said beside it.
 */
import { computed } from 'vue';
import OpenableLink from '../OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `from_the_officer` on a record, null for one it had no part in. */
    trace: { type: Object, default: null },
});

const { t, locale } = useI18n();
const line = computed(() => t(`legal.officer.mark.${props.trace.part.code === 'moved' ? 'moved' : 'made'}`, {
    date: formatDate(props.trace.at, locale.value), step: asWritten(said(props.trace.because, locale.value)),
}));
</script>

<template>
  <p v-if="trace" class="mark">
    <span>{{ isolateFigures(line) }}</span>
    <StatusChip v-if="trace.stands_as" :label="said(trace.stands_as, locale)" />
    <OpenableLink :to="trace.run.to">{{ t('legal.officer.mark.run') }}</OpenableLink>
  </p>
</template>

<style scoped>
.mark { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.mark a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
