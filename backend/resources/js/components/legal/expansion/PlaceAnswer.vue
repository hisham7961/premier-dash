<script setup>
/*
 * What one place says on one subject: the answer to this study, what it rests on, and where it was
 * read.
 *
 * What a reader compares is on show. Where it came from, its parts and what it assumes are one press
 * away, in every cell in the same order.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import FigureValue from '../../FigureValue.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { formsInWords, isAnswered, lengthInWords, outcomeTone, penaltyInWords, rateInWords, textOnFile } from '../../../lib/legalExpansion.js';
import { inLanguage, nameIn, SEVERITY_TONES } from '../../../lib/legalRisk.js';
import { isAvailable, isRange, unavailableText } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    cell: { type: Object, required: true },
    /** Whether this reader may write down something newer. */
    writable: { type: Boolean, default: false },
});
const emit = defineEmits(['correct']);

const { t, tn, locale } = useI18n();
const opens = useOpenable();

const words = (row, key) => inLanguage(locale.value, row?.[key], row?.[`${key}_ar`]);
const names = (list) => formatList(list.map(nameIn), locale.value);

const answered = computed(() => isAnswered(props.cell));
const mine = computed(() => (props.cell.outcome === null ? null : props.cell.for_this_study));
/** Where the place itself gives no answer, what was found says more than that none can be drawn from it. */
const reasoned = computed(() => mine.value !== null && props.cell.outcome !== 'unknown');
/** The way out is read step by step, in order. Its steps are not also listed as parts of a cost. */
const steps = computed(() => props.cell.steps ?? []);
const priced = computed(() => steps.value.some(({ cost }) => isAvailable(cost) || cost.reason === 'not_permitted'));
const parts = computed(() => (steps.value.length > 0 ? [] : [...(props.cell.breakdown?.items ?? []), ...(props.cell.breakdown?.unpriceable ?? [])]));
/** Parts quoted in several currencies have no one amount on file, only what they come to. */
const figure = computed(() => props.cell.figure ?? (parts.value.length > 0 || steps.value.length > 0 ? props.cell.breakdown?.total : null));
const known = computed(() => isAvailable(figure.value) || isRange(figure.value));
const noFigure = computed(() => ({
    not_permitted: t('legal.risk.withheld'),
    not_yet_measured: unavailableText(figure.value, t, locale.value),
}[figure.value?.reason] ?? t('metric.unavailable')));
const takes = computed(() => lengthInWords(props.cell.takes, { t, tn, locale: locale.value }));
const risks = computed(() => props.cell.risks ?? []);

/** Why nothing stands here, in as few words as a cell has room for. */
const nothing = computed(() => {
    const why = props.cell.unavailable?.reason;
    if (props.cell.rules) return t(`legal.expansion.none.${props.cell.dimension}`);

    return t(`legal.expansion.none.${why}`, {}, t('legal.expansion.none.not_yet_measured'));
});

const taxes = computed(() => (props.cell.rules?.groups ?? []).filter(({ state }) => state !== 'silent').map((group) => ({
    key: group.tax,
    label: words(group, 'label'),
    lines: group.lines.map((line) => ({
        id: line.rule_version_id,
        says: line.rate ? rateInWords(line, { t, tn, locale: locale.value }) : nameIn(words(line, 'title')),
        title: words(line, 'title'),
        depends: line.depends_on.map((one) => words(one, 'label')),
    })),
    open: group.not_settled.map((one) => words(one, 'title')),
})));
const silent = computed(() => (props.cell.rules?.groups ?? []).filter(({ state }) => state === 'silent').map((group) => words(group, 'label')));

/** What the rules say form by form. It stands beside what somebody found about the place as a whole. */
const forms = computed(() => formsInWords(props.cell, { locale: locale.value }));
const unsettledForms = computed(() => (props.cell.by_form?.unsettled ?? []).map((one) => words(one, 'title')));

const markets = computed(() => props.cell.for_these_markets);
const aside = computed(() => (markets.value?.set_aside > 0 ? t('legal.expansion.otherMarkets', {
    count: tn('legal.expansion.requirements', markets.value.set_aside),
    markets: names(markets.value.set_aside_named.map((one) => words(one, 'name'))),
}) : null));

/** The conditions that make two answers answers to different questions stand with the answer. */
const NEAR = ['zone', 'entity_form'];
const near = computed(() => (props.cell.holds_under ?? []).filter(({ key }) => NEAR.includes(key)).map((one) => words(one, 'says')));

/** The official text on file it was read in, where whoever wrote it down named one, and whether that was accepted. */
const text = computed(() => (props.cell.source ? textOnFile(props.cell.source, locale.value) : null));

const facts = computed(() => [
    ...(reasoned.value ? [{ key: 'found', label: t('legal.expansion.source.found'), value: words(props.cell, 'statement') }] : []),
    ...(props.cell.holds_under ?? []).filter(({ key }) => !NEAR.includes(key)).map((one) => ({ key: one.key, label: words(one, 'label'), value: words(one, 'says') })),
    ...(props.cell.assumptions ?? []).map((one, at) => ({ key: `assumed-${at}`, label: t('legal.expansion.source.assumes'), value: inLanguage(locale.value, one.en, one.ar) })),
    { key: 'where', label: t('legal.expansion.source.where'), value: props.cell.source_locator },
    { key: 'text', label: t('legal.expansion.source.text'), value: text.value?.name, note: text.value?.standing, to: text.value && opens(props.cell.source.to) },
    { key: 'who', label: t('legal.expansion.source.standing'), value: props.cell.provenance ? t(`legal.expansion.standing.${props.cell.provenance}`) : null },
]);
const readOn = (day) => isolateFigures(t('legal.expansion.source.read', { date: formatDate(day, locale.value) }));
</script>

<template>
  <p v-if="!answered" class="answer__none">{{ nothing }}</p>
  <div v-else class="answer">
    <StatusChip v-if="mine" :tone="outcomeTone(cell.dimension, mine.outcome)" :label="t(`legal.expansion.answer.${cell.dimension}.${mine.outcome}`)" />
    <p v-if="reasoned" class="answer__says">{{ isolateFigures(words(mine, 'reason')) }}</p>

    <template v-if="figure">
      <p v-if="known" class="answer__figure"><FigureValue :metric="figure" /></p>
      <p v-else-if="cell.native_figure" class="answer__figure"><FigureValue :metric="cell.native_figure" /></p>
      <p v-else class="answer__none">{{ noFigure }}</p>
      <p v-if="known && cell.native_figure" class="answer__quiet">{{ t('legal.expansion.quoted') }} <FigureValue :metric="cell.native_figure" /></p>
      <p v-else-if="cell.native_figure" class="answer__quiet">{{ isolateFigures(t('legal.expansion.noRate', { date: formatDate(cell.as_of, locale) })) }}</p>
    </template>
    <p v-if="takes" :class="cell.takes.reason ? 'answer__quiet' : 'answer__says'">{{ takes }}</p>
    <p v-if="!reasoned && cell.statement" class="answer__says">{{ nameIn(words(cell, 'statement')) }}</p>
    <p v-if="near.length > 0" class="answer__under">{{ names(near) }}</p>

    <ul v-if="markets?.requirements.length > 0" class="answer__list">
      <li v-for="one in markets.requirements" :key="one.statement">
        {{ nameIn(words(one, 'statement')) }}
        <span class="answer__quiet">{{ one.applies_to_all_markets ? t('legal.expansion.everyMarket') : t('legal.expansion.forMarkets', { markets: names(one.triggered_by_named.map((market) => words(market, 'name'))) }) }}</span>
      </li>
    </ul>
    <p v-if="aside" class="answer__quiet">{{ aside }}</p>

    <ul v-if="risks.length > 0" class="answer__list">
      <li v-for="(one, at) in risks" :key="at">
        <span class="risk__head">
          <StatusChip :tone="SEVERITY_TONES[one.severity]" :label="t(`legal.risk.severity.${one.severity}`)" />
          {{ words(one, 'category_label') }}
        </span>
        {{ nameIn(words(one, 'statement')) }}
        <span v-if="one.penalty" class="answer__quiet">{{ penaltyInWords(one.penalty, { t, locale }) }}</span>
        <span class="answer__quiet">{{ t('legal.expansion.source.where') }}: <bdi>{{ one.source_locator }}</bdi></span>
      </li>
    </ul>

    <dl v-if="taxes.length > 0" class="taxes">
      <template v-for="tax in taxes" :key="tax.key">
        <dt>{{ tax.label }}</dt>
        <dd>
          <p v-for="line in tax.lines" :key="line.id">{{ line.says }}</p>
          <p v-if="tax.open.length > 0" class="answer__quiet">{{ t('legal.expansion.notSettled', { rules: names(tax.open) }) }}</p>
        </dd>
      </template>
    </dl>

    <template v-if="forms.length > 0">
      <p class="answer__quiet">{{ t('legal.expansion.byForm') }}</p>
      <dl class="taxes">
        <template v-for="form in forms" :key="form.id">
          <dt><router-link :to="{ name: 'legal.rule', params: { version: form.id } }"><bdi>{{ form.name }}</bdi></router-link></dt>
          <dd>
            <p v-for="limit in form.limits" :key="limit.key">{{ limit.text }}</p>
            <p class="answer__quiet">{{ form.answer }}</p>
          </dd>
        </template>
      </dl>
    </template>
    <p v-if="unsettledForms.length > 0" class="answer__quiet">{{ t('legal.expansion.notSettled', { rules: names(unsettledForms) }) }}</p>

    <p v-if="cell.statement && cell.needs_expert_verification" class="answer__quiet">{{ t('legal.expansion.unchecked') }}</p>

    <details v-if="cell.rules || cell.statement" class="more">
      <summary>{{ cell.rules ? t('legal.expansion.source.rules') : readOn(cell.as_of) }}</summary>
      <template v-if="cell.rules">
        <ul class="answer__list">
          <template v-for="tax in taxes" :key="tax.key">
            <li v-for="line in tax.lines" :key="line.id">
              {{ nameIn(line.title) }}
              <span v-if="line.depends.length > 0" class="answer__quiet">{{ t('legal.expansion.turnsOn', { questions: names(line.depends) }) }}</span>
            </li>
          </template>
        </ul>
        <p v-if="silent.length > 0" class="answer__quiet">{{ t('legal.expansion.taxesUnsaid', { taxes: names(silent) }) }}</p>
      </template>
      <template v-else>
        <ul v-if="parts.length > 0" class="parts">
          <li v-for="part in parts" :key="part.label">
            {{ nameIn(words(part, 'label')) }}
            <span class="parts__cost"><FigureValue :metric="part.native_figure" /></span>
            <span class="answer__quiet parts__day">{{ readOn(part.as_of) }}</span>
          </li>
        </ul>
        <ol v-if="steps.length > 0" class="parts steps" :aria-label="t('legal.expansion.steps')">
          <li v-for="(step, at) in steps" :key="at">
            <span>{{ nameIn(words(step, 'label')) }}</span>
            <span v-if="isAvailable(step.cost)" class="parts__cost"><FigureValue :metric="step.cost" /></span>
            <span v-else-if="priced" class="answer__quiet">{{ t(step.cost.reason === 'not_permitted' ? 'legal.risk.withheld' : 'legal.expansion.noCost') }}</span>
            <span class="answer__quiet parts__day">
              <span v-if="step.days">{{ isolateFigures(tn('legal.expansion.stepDays', step.days)) }}</span>
              <span>{{ readOn(step.as_of) }}</span>
            </span>
          </li>
        </ol>
        <FactList :facts="facts" />
        <button v-if="writable" type="button" class="more__correct" @click="emit('correct')">{{ t('legal.expansion.correct') }}</button>
      </template>
    </details>
  </div>
</template>

<style scoped>
.answer { display: grid; gap: var(--space-2); justify-items: start; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.answer p, .answer__none { margin: 0; }
.answer__says { max-width: 34rem; color: var(--text); overflow-wrap: anywhere; }
.answer__figure { font-size: var(--type-3); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.answer__under { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.answer__quiet { font-size: var(--type-1); color: var(--text-muted); }
.answer__none { font-size: var(--type-1); color: var(--text-muted); }
.answer__list { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.answer__list li { padding-inline-start: var(--space-3); border-inline-start: 2px solid var(--border); }
.answer__list .answer__quiet { display: block; }
.risk__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin-block-end: var(--space-1); color: var(--text-muted); }
.taxes { margin: 0; }
.taxes dt { font-size: var(--type-1); color: var(--text-muted); }
.taxes dt a { color: var(--brand-ink); text-decoration-line: underline; }
.taxes dd { margin: 0 0 var(--space-2); font-variant-numeric: tabular-nums; }
.more { width: 100%; font-size: var(--type-1); }
.more summary { padding-block: var(--space-1); color: var(--text-muted); cursor: pointer; }
.more summary:hover { color: var(--text); }
.more[open] > summary { margin-block-end: var(--space-2); }
.more__correct {
    min-height: 32px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--brand-ink);
    font: inherit;
    font-weight: 500;
    cursor: pointer;
}
.more__correct:hover { text-decoration: underline; }
.parts { display: grid; gap: var(--space-2); margin: 0 0 var(--space-2); padding: 0; list-style: none; }
.parts li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-3); padding-block-end: var(--space-2); border-block-end: 1px solid var(--border); }
.parts__cost { font-weight: 500; }
.parts__day { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); grid-column: 1 / -1; }
.steps { counter-reset: step; }
.steps li { grid-template-columns: 1.5em minmax(0, 1fr) auto; }
.steps li::before { counter-increment: step; content: counter(step) '.'; color: var(--text-muted); }
.steps .parts__day { grid-column: 2 / -1; }
</style>
