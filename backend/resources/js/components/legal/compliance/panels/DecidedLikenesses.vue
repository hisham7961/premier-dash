<script setup>
/*
 * What somebody decided about each similar name: who it was compared with, what was decided, by whom,
 * when and why.
 *
 * A party confirmed to be the listed one stands first and stays marked until somebody takes the mark
 * off and says why. Its risk is opened and closed on the register of risks. A name set aside is said
 * to be somebody else, and never to be clear.
 */
import { computed } from 'vue';
import FoldedPart from '../../FoldedPart.vue';
import PageSection from '../../../PageSection.vue';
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
});

const { t, locale } = useI18n();
const auth = useAuthStore();

/** What still asks something of somebody, before what was set aside. */
const standing = computed(() => props.decisions.filter((one) => one.marked || one.adjudication === 'inconclusive'));
const settled = computed(() => props.decisions.filter((one) => !standing.value.includes(one)));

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
  <PageSection :title="t('legal.compliance.screening.decided')">
    <template v-for="group in [{ key: 'standing', rows: standing, folded: false }, { key: 'settled', rows: settled, folded: true }]" :key="group.key">
      <component
        :is="group.folded ? FoldedPart : 'div'"
        v-if="group.rows.length > 0"
        :label="group.folded ? t('legal.compliance.screening.settled', { n: formatNumber(group.rows.length, { locale }) }) : undefined"
      >
        <ul class="said">
          <li v-for="one in group.rows" :key="one.id">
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
  </PageSection>
</template>

<style scoped>
.said {
    container-type: inline-size;
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.said li { display: grid; gap: var(--space-2) var(--space-4); padding: var(--space-3) var(--space-4); }
.said li + li { border-block-start: 1px solid var(--border); }
.said p { margin: 0; }
.said__what { min-width: 0; max-width: 46rem; }
.said__who { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.said__name { font-weight: 500; overflow-wrap: anywhere; }
.said__as { font-size: var(--type-1); color: var(--text-muted); }
.said__line { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.said__why {
    margin: var(--space-1) 0;
    padding-inline-start: var(--space-3);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text);
    overflow-wrap: anywhere;
    border-inline-start: 2px solid var(--border-strong);
}
.said__go { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.said__acts { display: flex; flex-wrap: wrap; align-content: start; gap: var(--space-2); }
@container (min-width: 33rem) {
    .said li { grid-template-columns: minmax(0, 1fr) auto; }
    .said__acts { max-width: 15rem; justify-content: flex-end; }
}
</style>
