<script setup>
/*
 * The first screen of a page: what it is about, large, and beside it what needs somebody.
 *
 *     <LeadArea :finding="…" :label="…" period="Dec 2026" :metric="net" :facts="[{ key, label, metric, kind }]" to="/pnl">
 *         <Columns … />                         the drawing the figure stands on
 *         <template #beside><NeedsYou … /></template>
 *     </LeadArea>
 *
 * The tile is named for what it holds, always by `label`, in two or three words. `finding` is the sentence the answer
 * allows ("Of every 100 dinars 15.8 were left"): it reads UNDER the figure, quietly, and is never the heading -- the
 * owner settled that on 28 December. The figure takes the largest step that has room. Slots: `change` under the
 * reading, `acts` in the head, `others` one or two pieces in the row under what stands beside.
 *
 * `form` lets the two grip into each other (`Gripping`): `step` where `NeedsYou` stands beside, `bay` where one block of colour
 * rises into the foot of the lead. Whatever stands beside takes the slot's `grips`. With `across` the drawing of a `bay` runs over the
 * whole width and the piece rises only beside `foot`: for a course whose end is what the page is about.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import ChangeBadge from '../ChangeBadge.vue';
import FigureText from '../ui/FigureText.vue';
import Gripping from './Gripping.vue';
import StateBlock from '../StateBlock.vue';
import Tile from './Tile.vue';
import { useOpenable } from '../../composables/useOpenable.js';
import { isAvailable, isRange, unavailableText } from '../../lib/metric.js';
import { whyMissing } from '../../lib/figureNotes.js';
import NoteLine from '../ui/NoteLine.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    finding: { type: String, default: null },
    period: { type: String, default: null },
    metric: { type: Object, default: null },
    kind: { type: String, default: 'money' },
    /** Words where the answer is no figure. */
    statement: { type: String, default: null },
    /** The words are all there is to say, and nothing is drawn or stands beside them: `StateBlock` says them, with what `begin` holds to do about it. */
    nothing: Boolean,
    /** What stands beside the figure: { key, label, metric, kind, tone?, to?, change? } or { key, label, text, isWord? }. Three or four. With `to` a count opens what it counted; `change` says how far it moved, as `ChangeBadge` takes it. */
    facts: { type: Array, default: () => [] },
    /** The page says by itself why one of them is not known. */
    factsTold: Boolean,
    to: { type: [String, Object], default: null },
    /** What stands beside is read before the figure, and on a phone stands above it: what is confirmed wrong. */
    besideFirst: Boolean,
    form: { type: String, default: null }, // step | bay
    /** The least heights of the two rows, where they grip. */
    rows: { type: Array, default: undefined },
    /** How far the piece beside rises into the foot, in a `bay`: as high as what it holds needs. */
    reach: { type: Number, default: undefined },
    across: Boolean,
    even: Boolean,
});

const { t, locale } = useI18n();
const openable = useOpenable();
/** The currency is written once, by the figure that leads; a fact in another one, or beside a range, writes its own. */
const isSaid = (metric) => isAvailable(props.metric) && !isRange(props.metric) && metric?.currency === props.metric.currency;
const isKnown = computed(() => props.statement === null && (isAvailable(props.metric) || isRange(props.metric)));
/** What a reader may not see is not unknown: the refusal itself stands there. */
const isClosed = computed(() => props.metric?.reason === 'not_permitted');
/** What is not known leads with its word, in the place of the figure, and why stands under it. */
const whyNone = computed(() => {
    const why = isKnown.value || isClosed.value || props.statement !== null ? null : unavailableText(props.metric, t, locale.value);

    return why === t('metric.unavailable') ? null : why;
});
/** Why a fact is not known, each reason once with the names it holds for, unless the figure that leads carries the same sentence. */
const factsSay = computed(() => (props.factsTold ? [] : whyMissing(props.facts.filter(({ text }) => text === undefined), { t, locale: locale.value }, [isKnown.value ? null : props.metric])
    .filter((line) => !props.finding || !line.endsWith(props.finding))));
/** A count or a share of five figures at most has room for the largest step in a hand as well, where an amount has not. */
const isShort = computed(() => props.statement === null && ['count', 'percent'].includes(props.kind) && isAvailable(props.metric) && Math.abs(Number(props.metric.value)) < 100000);
</script>

<template>
  <StateBlock v-if="nothing" state="empty" leads :over="[label, period].filter(Boolean).join(' ')" :title="statement" :body="finding ?? ''" :retryable="false"><slot name="begin" /></StateBlock>
  <Gripping v-else :form="form ?? 'plain'" :wide="form === 'bay' ? 4 : 7" :rows="rows" :reach="reach" :even="even" :beside-first="besideFirst" class="area" :class="{ 'area--across': across, 'area--alone': !$slots.beside, 'area--plain': !form, 'area--after': besideFirst }">
    <template #lead="{ grips }">
    <Tile class="area__lead" rank="lead" :title="label" :period="period" :to="to" :wide="12" :grips="grips">
      <template v-if="$slots.acts" #acts><slot name="acts" /></template>
      <div class="area__top">
        <div class="area__answer">
          <p class="area__figure big" :class="{ 'area__figure--words': !isKnown, 'area__figure--short': isShort }">
            <template v-if="statement !== null">{{ statement }}</template>
            <FigureText v-else :metric="metric" :kind="kind" :reason="isClosed" />
          </p>
          <p v-if="whyNone" class="area__reading">{{ whyNone }}</p>
          <div v-if="$slots.change" class="area__change"><slot name="change" /></div>
          <p v-if="finding" class="area__reading">{{ finding }}</p>
          <NoteLine v-if="factsSay.length > 0" class="area__why" :notes="factsSay" />
        </div>
        <dl v-if="facts.length > 0" class="area__facts">
          <div v-for="fact in facts" :key="fact.key">
            <dt>{{ fact.label }}</dt>
            <!--
                A fact says the word for what is missing, not the sentence behind it: where one hole in a chain stops
                three figures at once, three copies of the same paragraph are the loudest thing on the page. The figure
                that leads carries the sentence, and another reason than its own stands under it once, with their names.
            -->
            <dd class="big" :class="[fact.tone ? `area__fact--${fact.tone}` : null, { 'area__fact--word': fact.isWord }]">
              <template v-if="fact.text !== undefined">{{ fact.text }}</template>
              <component :is="fact.to && openable(fact.to) ? RouterLink : 'span'" v-else v-bind="fact.to && openable(fact.to) ? { to: openable(fact.to) } : {}"><span v-if="fact.to && openable(fact.to)" class="sr-only">{{ fact.label }}{{ ' ' }}</span><FigureText :metric="fact.metric" :kind="fact.kind ?? 'money'" :show-currency="!isSaid(fact.metric)" /></component>
              <ChangeBadge v-if="fact.change" class="area__moved" v-bind="fact.change" />
            </dd>
          </div>
        </dl>
      </div>
      <div v-if="$slots.default" class="area__drawing"><slot /></div>
      <div v-if="$slots.foot" class="area__foot"><slot name="foot" /></div>
    </Tile>
    </template>
    <template v-if="$slots.beside" #beside="{ grips }"><slot name="beside" :grips="grips" /></template>
    <template v-if="$slots.others" #default><slot name="others" /></template>
  </Gripping>
</template>

<style scoped>
.area__lead { container-type: inline-size; }
.area__lead :deep(.tile__body) { display: flex; flex-direction: column; }
.area__top { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-4) var(--space-6); }
.area__answer { flex: 1 1 auto; min-width: 0; }
/* What the figure means, under it, never over it: a reading, not a heading. */
.area__reading { max-width: 46ch; margin: var(--space-2) 0 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.area__figure { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.area__figure--words { max-width: 32ch; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.area__change { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin-block-start: var(--space-2); color: var(--text-3); font-size: var(--type-1); }
/* What stands beside the figure: each under its name, in a row. The room between holds them apart, and no rule does. */
.area__facts { display: flex; flex-wrap: wrap; gap: var(--space-4) var(--space-6); margin: 0; font-size: var(--type-1); }
.area__facts > div { min-width: 0; }
.area__facts dt { color: var(--text-2); font-weight: var(--weight-text); }
.area__facts dd { margin: var(--space-1) 0 0; font-size: var(--figure-middle); }
.area__facts a { color: inherit; text-decoration: none; }
.area__facts a:hover { text-decoration: underline; }
.area__facts :deep(.fig__none) { font-size: var(--type-3); font-weight: var(--weight-word); }
.area__facts .area__fact--word { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-word); color: var(--text-2); }
.area__fact--danger { color: var(--critical); }
.area__fact--warning { color: var(--watch); }
.area__facts .area__moved { display: flex; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: var(--weight-text); }
/* Under the figure, where why it is not known itself would stand: the facts are laid out otherwise on many a page, and it names them. */
.area__why { max-width: 46ch; margin-block-start: var(--space-2); }
.area__drawing { margin-block-start: auto; padding-block-start: var(--space-5); }
.area__foot { margin-block-start: var(--space-3); }
.area__figure--short { font-size: var(--figure-lead); }
@container (min-width: 480px) { .area__figure:not(.area__figure--words, .area__figure--short) { font-size: var(--type-6); } }
@container (min-width: 700px) { .area__figure:not(.area__figure--words) { font-size: var(--type-7); } }

/*
 * Where a neighbour rises into the foot, the drawing begins right under the figure, and the figures beside it stand over the neighbour, a
 * line each: its name at the start, the figure at the end. So neither of the two waits for the other to end.
 */
.is-gripping.gripping--bay:not(.area--across) .area__lead :deep(.tile__body) { display: grid; grid-template-columns: minmax(0, 1fr) calc(var(--clear) - var(--space-6)); grid-template-rows: auto minmax(0, 1fr); column-gap: var(--space-6); }
.is-gripping.gripping--bay:not(.area--across) .area__top { display: contents; }
.is-gripping.gripping--bay:not(.area--across) .area__answer { grid-area: 1 / 1; }
.is-gripping.gripping--bay:not(.area--across) .area__drawing { grid-area: 2 / 1; align-self: end; padding-inline-end: 0; }
.is-gripping.gripping--bay:not(.area--across) .area__facts { grid-area: 1 / 2 / 3 / 3; display: grid; grid-auto-rows: minmax(0, 1fr); gap: 0; margin-block-end: calc(var(--rise) + var(--frame-gap)); }
.is-gripping.gripping--bay:not(.area--across) .area__facts > div { display: flex; flex-wrap: wrap; align-items: center; align-content: center; justify-content: space-between; gap: 0 var(--space-4); }
.is-gripping.gripping--bay:not(.area--across) .area__facts > div + div { border-block-start: 1px solid var(--line); }
.is-gripping.gripping--bay:not(.area--across) .area__facts dt { font-size: var(--type-2); }
.is-gripping.gripping--bay:not(.area--across) .area__facts dd { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); }

.is-gripping.gripping--bay:not(.area--across) .area__facts dd.area__fact--word { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }

/* Across: the figures beside it in one row over the course, and at its foot what is said of it, clear of the piece that rises. */
.is-gripping.area--across .area__drawing { padding-block-start: var(--space-4); }
.is-gripping.area--across .area__facts > div:not(.area__fact--word) dd { font-size: var(--type-4); }
.is-gripping.area--across .area__foot { min-block-size: calc(var(--rise) - var(--space-4)); padding-inline-end: var(--clear); }

/* Not in each other: the lead two parts of three, and what stands beside ends on its line. */
.area--plain :deep(> .gripping__beside) { display: flex; flex-direction: column; gap: var(--space-2); }
.area--plain :deep(> .gripping__beside > .tile:last-child:not(:first-child)) { flex: 1 1 auto; }
@media (min-width: 1100px) { .area--plain:not(.area--alone) { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } .area--plain.area--after :deep(> .gripping__lead) { order: -1; } }
</style>
