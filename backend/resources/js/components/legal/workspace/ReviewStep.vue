<script setup>
/*
 * One step of a review: which executive took it, what it read and from where, what it found, the
 * rules it rests on, and the work and the requests it left for a person.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import FirstFew from '../../FirstFew.vue';
import FoldedPart from '../FoldedPart.vue';
import RowList from '../RowList.vue';
import StatusChip from '../../StatusChip.vue';
import { engineOf, STEP_TONES } from '../../../lib/executiveReviews.js';
import { figureNotes } from '../../../lib/figureNotes.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { isAvailable, rangeOf } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    step: { type: Object, required: true },
    /** Which it is, counted from one. */
    at: { type: Number, required: true },
    entity: { type: Number, required: true },
    /** Whether the review asked the specialists for words. One that did not has none to miss. */
    worded: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const words = (key, values) => t(`legal.workspace.review.${key}`, values);
const day = (date) => formatDate(date, locale.value);
const told = (one) => said(one, locale.value);

/** A step that was withheld or never reached has its name, its state and why. */
const reached = computed(() => !props.step.withheld && props.step.engine !== undefined);
const why = computed(() => told(props.step.withheld ? props.step.withheld_because : props.step.why));

const figures = computed(() => props.step.figures.map((figure, at) => ({
    id: at,
    label: figure.on ? words('on', { what: told(figure.label), date: day(figure.on) }) : told(figure.label),
    about: told(figure.about),
    book: figure.company?.name ?? null,
    basis: told(figure.basis),
    engine: engineOf(figure.engine, { t, locale: locale.value }),
    kind: figure.kind,
    metric: figure.amount,
})));
/** Said on every line only where the lines differ. */
const differs = (key) => new Set(figures.value.map((figure) => figure[key])).size > 1;
const columns = computed(() => [
    { key: 'label', label: words('figure'), primary: true },
    ...(figures.value.some((figure) => figure.book) ? [{ key: 'book', label: words('book') }] : []),
    { key: 'basis', label: words('basis') },
    { key: 'amount', label: words('amount'), numeric: true },
]);
/** What the step rests on, behind a line that says how much of it there is and how much of it nobody could give. */
const behind = computed(() => {
    const missing = figures.value.filter(({ metric }) => !isAvailable(metric) && !rangeOf(metric)).length;
    const parts = [['figures', figures.value.length], ['figuresMissing', missing], ['rulesBehind', props.step.rule_versions.length]]
        .filter(([, n]) => n > 0).map(([key, n]) => tn(`legal.workspace.review.${key}`, n));

    return parts.length > 0 ? words('behind', { what: formatList(parts, locale.value) }) : null;
});
const notes = computed(() => figureNotes(figures.value, { t, locale: locale.value, basis: true }));

const FOUND = { open: 'warning', unknown: 'info' };
const findings = computed(() => props.step.findings.map((finding, at) => ({
    key: at,
    text: told(finding),
    to: finding.href,
    company: finding.company?.name ?? null,
    tone: FOUND[finding.tone] ?? null,
    state: FOUND[finding.tone] ? words(`tone.${finding.tone}`) : null,
})));

/** What a closed step says of itself: how much it found open, how much it could not know, and what it left for a person. */
const sums = computed(() => (reached.value ? [
    ...Object.keys(FOUND).map((tone) => [words(`tone.${tone}`), props.step.findings.filter((one) => one.tone === tone).length]),
    [words('made'), props.step.made.length],
].filter(([, n]) => n > 0).map(([what, n]) => words('counted', { what, n: formatNumber(n, { locale: locale.value }) })) : []));

/** The one company all of it was found in, said with the step and not on every line. */
const whose = computed(() => {
    const names = new Set(findings.value.map(({ company }) => company));

    return names.size === 1 && findings.value.length > 1 ? [...names][0] : null;
});
const under = computed(() => [told(props.step.role), ...(reached.value ? [engineOf(props.step.engine, { t, locale: locale.value }), told(props.step.basis), whose.value] : [])].filter(Boolean));

const ruleOf = (id) => told(props.step.rule_versions.find((rule) => rule.id === id));
const made = computed(() => props.step.made.map((one) => ({
    key: `${one.kind.code}:${one.id}`,
    name: told(one.title),
    to: one.href,
    about: [
        told(one.kind),
        one.due_on && words('due', { date: day(one.due_on) }),
        ruleOf(one.rule_version_id) && words('forVersion', { rule: asWritten(ruleOf(one.rule_version_id)) }),
        words(one.new ? 'fresh' : 'held'),
    ],
    state: told(one.state),
    tone: 'info',
})));
</script>

<template>
  <li class="step">
    <details :open="step.state.code !== 'done'">
      <summary class="step__head">
        <h3 class="step__name">{{ isolateFigures(words('step', { n: formatNumber(at, { locale }), name: told(step.title) })) }}</h3>
        <span class="step__sums">
          <span v-for="sum in sums" :key="sum">{{ isolateFigures(sum) }}</span>
          <StatusChip v-if="step.state.code !== 'done'" :tone="STEP_TONES[step.state.code]" :label="told(step.state)" />
          <span v-else class="sr-only">{{ told(step.state) }}</span>
        </span>
      </summary>
      <div class="step__within">
        <p class="step__under"><span v-for="one in under" :key="one">{{ isolateFigures(one) }}</span></p>
        <p v-if="why" class="step__why">{{ isolateFigures(why) }}</p>

        <template v-if="reached">
          <FirstFew v-if="findings.length > 0" v-slot="{ rows }" :rows="findings" :most="8">
          <ul class="found">
            <li v-for="one in rows" :key="one.key" class="found__one">
              <StatusChip v-if="one.state" :tone="one.tone" :label="one.state" />
              <span class="found__text">
                <router-link v-if="one.to" :to="one.to">{{ isolateFigures(one.text) }}</router-link>
                <template v-else>{{ isolateFigures(one.text) }}</template>
                <bdi v-if="one.company && whose === null" class="quiet found__whose">{{ one.company }}</bdi>
              </span>
            </li>
          </ul>
          </FirstFew>
          <p v-if="step.findings_not_listed > 0" class="quiet step__more">{{ isolateFigures(tn('legal.workspace.review.foundMore', step.findings_not_listed, { n: formatNumber(step.findings_not_listed, { locale }) })) }}</p>

          <FoldedPart v-if="behind" class="step__part" :label="behind">
            <div v-if="figures.length > 0" class="step__table">
              <DataTable :columns="columns" :rows="figures">
                <template #cell-label="{ row }">
                  <span class="step__figure">{{ isolateFigures(row.label) }}</span>
                  <span v-if="row.about" class="quiet step__of">{{ isolateFigures(row.about) }}</span>
                  <span v-if="differs('engine') && row.engine" class="quiet step__of">{{ isolateFigures(row.engine) }}</span>
                </template>
                <template #cell-amount="{ row }"><FigureValue :metric="row.metric" :kind="row.kind" /></template>
              </DataTable>
            </div>
            <ul v-if="notes.length > 0" class="step__notes">
              <li v-for="note in notes" :key="note.text">
                <strong v-if="!note.all">{{ formatList(note.labels, locale) }}</strong>
                {{ isolateFigures(note.text) }}
              </li>
            </ul>

            <section v-if="step.rule_versions.length > 0" class="step__part">
              <h4 class="step__heading">{{ words('rules') }}</h4>
              <ul class="step__rules">
                <li v-for="rule in step.rule_versions" :key="rule.id"><router-link :to="rule.href"><bdi>{{ told(rule) }}</bdi></router-link></li>
              </ul>
            </section>
          </FoldedPart>
          <section v-if="made.length > 0" class="step__part">
            <h4 class="step__heading">{{ words('made') }}</h4>
            <FirstFew v-slot="{ rows }" :rows="made" :most="6"><RowList :rows="rows" /></FirstFew>
          </section>

          <p v-if="worded && step.words" class="step__words">
            <router-link v-if="step.words.conversation_id" :to="{ path: '/legal/workspace', query: { entity, conversation: step.words.conversation_id } }">{{ words('words') }}</router-link>
            <span v-else class="quiet">{{ told(step.words) }}</span>
          </p>
        </template>
      </div>
    </details>
  </li>
</template>

<style scoped>
.step { min-width: 0; }
.step__head { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-3); min-height: 52px; cursor: pointer; }
.step__sums { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.step__head:hover .step__name { text-decoration: underline; text-underline-offset: 3px; }
.step__within { padding-block: var(--space-2) var(--space-6); padding-inline-start: var(--space-6); }
@media (max-width: 640px) { .step__head { grid-template-columns: auto minmax(0, 1fr); } .step__sums { grid-column: 2; justify-content: flex-start; } }
.step__name { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.step__under { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.step__why { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.step__part { margin-block-start: var(--space-3); }
.step__heading { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text-2); }
/* Within a step its table stands on the line of the text over it. */
.step__table { --table-inset: 0; }
.step__figure { display: block; overflow-wrap: anywhere; }
.step__of { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
.step__notes { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.step__notes strong { font-weight: 500; color: var(--text-2); }
.step__more { margin: var(--space-2) 0 0; font-size: var(--type-1); }
.step__rules { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.step__words { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.found { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.found__one { display: flex; align-items: baseline; gap: var(--space-2); }
.found__text { min-width: 0; overflow-wrap: anywhere; }
.found__whose { display: block; }
.quiet { color: var(--text-3); }
</style>
