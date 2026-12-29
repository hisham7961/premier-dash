<script setup>
/*
 * What somebody decided about each similar name: who it was compared with, what was decided, by whom,
 * when and why.
 *
 * It draws no ground of its own: what still asks something stands on a block of coral, what is settled on the sheet, folded. A party
 * confirmed to be the listed one stays marked until somebody takes the mark off and says why. Its risk is opened and closed on the register of risks. A name set aside is said
 * to be somebody else, and never to be clear.
 */
import FoldedPart from '../../FoldedPart.vue';
import StatusChip from '../../../StatusChip.vue';
import UiButton from '../../../UiButton.vue';
import { compliance as api } from '../../../../api/endpoints.js';
import { formatDateTime, formatNumber } from '../../../../lib/format.js';
import { isolateFigures } from '../../../figureText.js';
import { listCalled, quoted, toneOf, wordFor } from '../../../../lib/compliance.js';
import { liftFields, riskFields } from '../../../../lib/complianceForms.js';
import { useAuthStore } from '../../../../stores/auth.js';
import { useI18n } from '../../../../i18n/index.js';

const props = defineProps({
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    /** `meta.decisions` and `meta.words` of the comparisons. */
    decisions: { type: Array, required: true },
    words: { type: Object, required: true },
    /** They are settled: behind a line that says how many. */
    folded: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const auth = useAuthStore();

/** One whose mark was taken off is no longer said in the colour of one that stands. */
const toneFor = (one) => (one.lifted ? 'neutral' : toneOf(one.adjudication));

const lines = (one) => [
    t('legal.compliance.screening.listedAs', { name: quoted(one.name_on_list), reference: quoted(one.reference), list: listCalled(one.list, { t, locale: locale.value }) }),
    t('legal.compliance.screening.decidedBy', { name: quoted(one.decided_by), when: formatDateTime(one.decided_at, locale.value) }),
    ...(one.times > 1 ? [t('legal.compliance.screening.times', { n: formatNumber(one.times, { locale: locale.value }) })] : []),
    ...(one.marked && !one.open_risk_id ? [t('legal.compliance.screening.noRisk')] : []),
];

const recordRisk = (one) => props.actions.ask({
    title: t('legal.compliance.screening.riskTitle'),
    note: t('legal.compliance.screening.riskNote', { name: quoted(one.subject_label) }),
    fields: riskFields(t, props.words),
    save: (values) => api.riskOfMatch(props.entity, one.id, values),
    saveLabel: t('legal.compliance.screening.recordRisk'),
});
const lift = (one) => props.actions.ask({
    title: t('legal.compliance.screening.liftTitle'),
    note: t('legal.compliance.screening.liftNote', { name: quoted(one.subject_label) }),
    fields: liftFields(t),
    save: (values) => api.liftMatch(props.entity, one.id, values),
    saveLabel: t('legal.compliance.screening.lift'),
});
</script>

<template>
  <component :is="folded ? FoldedPart : 'div'" :label="folded ? t('legal.compliance.screening.settled', { n: formatNumber(decisions.length, { locale }) }) : undefined">
    <ul class="said">
      <li v-for="one in decisions" :key="one.id">
        <div class="said__what">
          <p class="said__who">
            <bdi class="said__name">{{ one.subject_label }}</bdi>
            <span class="said__as">{{ wordFor(words.subject_kinds, one.subject_kind, locale) }}</span>
            <StatusChip :tone="toneFor(one)" :label="wordFor(words.adjudications, one.adjudication, locale)" />
          </p>
          <p v-for="line in lines(one)" :key="line" class="said__line">{{ isolateFigures(line) }}</p>
          <blockquote class="said__why" dir="auto">{{ one.reason }}</blockquote>
          <template v-if="one.lifted">
            <p class="said__line">{{ isolateFigures(t('legal.compliance.screening.liftedBy', { name: quoted(one.lifted.by), when: formatDateTime(one.lifted.at, locale) })) }}</p>
            <blockquote class="said__why" dir="auto">{{ one.lifted.reason }}</blockquote>
          </template>
          <router-link v-if="one.open_risk_id ?? one.risk_id" class="said__go" :to="`/legal/risks/${one.open_risk_id ?? one.risk_id}?entity=${entity}`">{{ t('legal.compliance.listed.risk') }}</router-link>
        </div>
        <div v-if="one.marked" class="said__acts">
          <UiButton v-if="!one.open_risk_id && actions.mayWrite.value" size="sm" variant="primary" @click="recordRisk(one)">{{ t('legal.compliance.screening.recordRisk') }}</UiButton>
          <UiButton v-if="auth.can('legal.approve_actions')" size="sm" variant="ghost" @click="lift(one)">{{ t('legal.compliance.screening.lift') }}</UiButton>
        </div>
      </li>
    </ul>
  </component>
</template>

<style scoped>
.said { container-type: inline-size; display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.said li { display: grid; gap: var(--space-2) var(--space-4); }
.said p { margin: 0; }
.said__what { min-width: 0; max-width: 46rem; }
.said__who { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.said__name { font-weight: var(--weight-name); overflow-wrap: anywhere; }
.said__as { font-size: var(--type-1); color: var(--text-2); }
.said__line { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.said__why {
    margin: var(--space-1) 0;
    padding-inline-start: var(--space-3);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text);
    overflow-wrap: anywhere;
    border-inline-start: 2px solid currentcolor;
}
.said__go { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration-line: underline; }
.said__acts { display: flex; flex-wrap: wrap; align-content: start; gap: var(--space-2); }
@container (min-width: 33rem) {
    .said li { grid-template-columns: minmax(0, 1fr) auto; }
    .said__acts { max-width: 15rem; justify-content: flex-end; }
}
</style>
