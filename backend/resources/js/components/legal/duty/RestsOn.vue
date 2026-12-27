<script setup>
/* What a duty rests on today, how long that still holds, and what waits for a decision. */
import { formatDate } from '../../../lib/format.js';
import { comma, lastsFor, said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** A line of the status report. */
    duty: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
</script>

<template>
  <span class="rests">
    <template v-if="duty.rests_on">
      <span>{{ t(`legal.duty.evidenceKind.${duty.rests_on.kind}`) }}<template v-if="duty.rests_on.occurred_on">{{ comma(locale) }}<bdi>{{ formatDate(duty.rests_on.occurred_on, locale) }}</bdi></template></span>
      <span v-if="duty.rests_on.standing.code !== 'stands'" class="rests__warn">{{ said(duty.rests_on.standing, locale) }}</span>
      <span v-else-if="duty.rests_on.freshness.running_out" class="rests__warn figures">{{ lastsFor(duty.rests_on.freshness, { t, tn }) }}</span>
    </template>
    <!-- A duty that does not apply waits for no evidence. -->
    <span v-else class="rests__none">{{ duty.status === 'not_applicable' ? '—' : t('legal.duty.nothingAccepted') }}</span>
    <span v-if="duty.evidence_awaiting > 0" class="rests__wait figures">{{ tn('legal.duty.awaiting', duty.evidence_awaiting) }}</span>
  </span>
</template>

<style scoped>
.rests { display: inline-grid; gap: var(--space-1); }
.rests__none, .rests__wait { color: var(--text-muted); }
.rests__wait, .rests__warn { font-size: var(--type-0); line-height: var(--leading-body); }
.rests__warn { font-weight: 500; color: var(--warning-text); }
</style>
