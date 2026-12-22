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
import { isAnswered, outcomeTone, rateInWords } from '../../../lib/legalExpansion.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    cell: { type: Object, required: true },
    /** Whether this reader may write down something newer. */
    writable: { type: Boolean, default: false },
});
const emit = defineEmits(['correct']);

const { t, tn, locale } = useI18n();

const words = (row, key) => inLanguage(locale.value, row?.[key], row?.[`${key}_ar`]);
const names = (list) => formatList(list.map(nameIn), locale.value);

const answered = computed(() => isAnswered(props.cell));
const mine = computed(() => (props.cell.outcome === null ? null : props.cell.for_this_study));
/** Where the place itself gives no answer, what was found says more than that none can be drawn from it. */
const reasoned = computed(() => mine.value !== null && props.cell.outcome !== 'unknown');
const parts = computed(() => [...(props.cell.breakdown?.items ?? []), ...(props.cell.breakdown?.unpriceable ?? [])]);
/** Parts quoted in several currencies have no one amount on file, only what they come to. */
const figure = computed(() => props.cell.figure ?? (parts.value.length > 0 ? props.cell.breakdown.total : null));
const known = computed(() => isAvailable(figure.value) || isRange(figure.value));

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

const markets = computed(() => props.cell.for_these_markets);
const aside = computed(() => (markets.value?.set_aside > 0 ? t('legal.expansion.otherMarkets', {
    count: tn('legal.expansion.requirements', markets.value.set_aside),
    markets: names(markets.value.set_aside_named.map((one) => words(one, 'name'))),
}) : null));

/** The conditions that make two answers answers to different questions stand with the answer. */
const NEAR = ['zone', 'entity_form'];
const near = computed(() => (props.cell.holds_under ?? []).filter(({ key }) => NEAR.includes(key)).map((one) => words(one, 'says')));

const facts = computed(() => [
    ...(reasoned.value ? [{ key: 'found', label: t('legal.expansion.source.found'), value: words(props.cell, 'statement') }] : []),
    ...(props.cell.holds_under ?? []).filter(({ key }) => !NEAR.includes(key)).map((one) => ({ key: one.key, label: words(one, 'label'), value: words(one, 'says') })),
    ...(props.cell.assumptions ?? []).map((one, at) => ({ key: `assumed-${at}`, label: t('legal.expansion.source.assumes'), value: inLanguage(locale.value, one.en, one.ar) })),
    { key: 'where', label: t('legal.expansion.source.where'), value: props.cell.source_locator },
    { key: 'who', label: t('legal.expansion.source.standing'), value: props.cell.provenance ? t(`legal.expansion.standing.${props.cell.provenance}`) : null },
]);
const read = computed(() => isolateFigures(t('legal.expansion.source.read', { date: formatDate(props.cell.as_of, locale.value) })));
</script>

<template>
  <p v-if="!answered" class="answer__none">{{ nothing }}</p>
  <div v-else class="answer">
    <StatusChip v-if="mine" :tone="outcomeTone(cell.dimension, mine.outcome)" :label="t(`legal.expansion.answer.${cell.dimension}.${mine.outcome}`)" />
    <p v-if="reasoned" class="answer__says">{{ isolateFigures(words(mine, 'reason')) }}</p>

    <template v-if="figure">
      <p v-if="known" class="answer__figure"><FigureValue :metric="figure" /></p>
      <p v-else-if="cell.native_figure" class="answer__figure"><FigureValue :metric="cell.native_figure" /></p>
      <p v-else class="answer__none">{{ t(figure.reason === 'not_permitted' ? 'legal.risk.withheld' : 'metric.unavailable') }}</p>
      <p v-if="known && cell.native_figure" class="answer__quiet">{{ t('legal.expansion.quoted') }} <FigureValue :metric="cell.native_figure" /></p>
      <p v-else-if="cell.native_figure" class="answer__quiet">{{ isolateFigures(t('legal.expansion.noRate', { date: formatDate(cell.as_of, locale) })) }}</p>
    </template>
    <p v-if="!reasoned && cell.statement" class="answer__says">{{ nameIn(words(cell, 'statement')) }}</p>
    <p v-if="near.length > 0" class="answer__under">{{ names(near) }}</p>

    <ul v-if="markets?.requirements.length > 0" class="answer__list">
      <li v-for="one in markets.requirements" :key="one.statement">
        {{ nameIn(words(one, 'statement')) }}
        <span class="answer__quiet">{{ one.applies_to_all_markets ? t('legal.expansion.everyMarket') : t('legal.expansion.forMarkets', { markets: names(one.triggered_by_named.map((market) => words(market, 'name'))) }) }}</span>
      </li>
    </ul>
    <p v-if="aside" class="answer__quiet">{{ aside }}</p>

    <dl v-if="taxes.length > 0" class="taxes">
      <template v-for="tax in taxes" :key="tax.key">
        <dt>{{ tax.label }}</dt>
        <dd>
          <p v-for="line in tax.lines" :key="line.id">{{ line.says }}</p>
          <p v-if="tax.open.length > 0" class="answer__quiet">{{ t('legal.expansion.notSettled', { rules: names(tax.open) }) }}</p>
        </dd>
      </template>
    </dl>

    <p v-if="!cell.rules && cell.needs_expert_verification" class="answer__quiet">{{ t('legal.expansion.unchecked') }}</p>

    <details class="more">
      <summary>{{ cell.rules ? t('legal.expansion.source.rules') : read }}</summary>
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
            <span class="answer__quiet parts__day">{{ isolateFigures(t('legal.expansion.source.read', { date: formatDate(part.as_of, locale) })) }}</span>
          </li>
        </ul>
        <FactList :facts="facts" />
        <button v-if="writable" type="button" class="more__correct" @click="emit('correct')">{{ t('legal.expansion.correct') }}</button>
      </template>
    </details>
  </div>
</template>

<style scoped>
.answer { display: grid; gap: 6px; justify-items: start; min-width: 0; font-size: 14px; line-height: 1.7; }
.answer p, .answer__none { margin: 0; }
.answer__says { max-width: 34rem; color: var(--text); overflow-wrap: anywhere; }
.answer__figure { font-size: 17px; font-weight: 650; line-height: 1.5; color: var(--text); }
.answer__under { font-size: 13px; font-weight: 600; color: var(--text); }
.answer__quiet { font-size: 13px; color: var(--text-muted); }
.answer__none { font-size: 14px; color: var(--text-muted); }
.answer__list { display: grid; gap: 6px; margin: 0; padding: 0; list-style: none; font-size: 13.5px; }
.answer__list li { padding-inline-start: 10px; border-inline-start: 2px solid var(--border); }
.answer__list .answer__quiet { display: block; }
.taxes { margin: 0; }
.taxes dt { font-size: 13px; color: var(--text-muted); }
.taxes dd { margin: 0 0 8px; font-variant-numeric: tabular-nums; }
.more { width: 100%; font-size: 13px; }
.more summary { padding-block: 4px; color: var(--text-muted); cursor: pointer; }
.more summary:hover { color: var(--text); }
.more[open] > summary { margin-block-end: 6px; }
.more__correct {
    min-height: 32px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--brand-ink);
    font: inherit;
    font-weight: 600;
    cursor: pointer;
}
.more__correct:hover { text-decoration: underline; }
.parts { display: grid; gap: 6px; margin: 0 0 6px; padding: 0; list-style: none; }
.parts li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 12px; padding-block-end: 6px; border-block-end: 1px solid var(--border); }
.parts__cost { font-weight: 600; }
.parts__day { grid-column: 1 / -1; }
</style>
