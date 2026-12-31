<script setup>
/*
 * What a reader would ask about one company, each question with what is on record of it already: how its duties stand, the tax duty that
 * comes first, what nobody recorded, and the risks that are open. A question is pressed to have it answered in full; where nothing can be
 * asked it is a heading over the same figures, and each of them leads to its page.
 *
 * Whoever may not read the duties or the risks is offered the question without a figure.
 */
import { computed } from 'vue';
import DaysAway from '../DaysAway.vue';
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatMonthOfYear, formatNumber } from '../../../lib/format.js';
import { pieceName, placeAndPeriod, said } from '../../../lib/legalDuty.js';
import { inLocale } from '../../../lib/bilingual.js';

const props = defineProps({
    entity: { type: Number, required: true },
    /** The questions the server offers about a company: `[{ intent, label }]`. Empty while they are on their way. */
    offered: { type: Array, default: () => [] },
    /** The answers of the state of the law and of the register of risks, or null: on the way, or not this reader's. */
    report: { type: Object, default: null },
    risks: { type: Object, default: null },
    /** One of them is still on its way. */
    coming: { type: Boolean, default: false },
    /** Nothing can be asked at all. */
    closed: { type: Boolean, default: false },
    /** A question is being answered. */
    busy: { type: Boolean, default: false },
    /** Under each other beside a conversation, which offers the questions itself: without them and without their drawings. */
    beside: { type: Boolean, default: false },
});
const emit = defineEmits(['ask']);

const { t, tn, locale } = useI18n();
const words = (key, values) => t(`legal.workspace.open.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const at = (path, query = {}) => ({ path, query: { ...query, entity: props.entity } });

/** What is asked for each question, in the order they are read, and its matter. */
const MATTERS = [['standing', 'teal'], ['due', 'sky'], ['missing', 'amber'], ['risks', 'coral']];
/** How a duty that applies can stand, the worst first, and the hue of its dot. */
const STANDS = [['non_compliant', 'coral'], ['at_risk', 'amber'], ['under_review', 'sky'], ['pending', 'open'], ['compliant', 'teal']];
const HUE_OF = { ...Object.fromEntries(STANDS), unknown: 'open', not_applicable: 'open' };
/** More of one thing than this is no longer read as single ones. */
const MOST = 60;

const standing = computed(() => {
    const counts = props.report?.counts;
    if (!counts) return null;
    const kinds = STANDS.map(([status, hue]) => ({ status, hue, n: counts[status] ?? 0 })).filter(({ n }) => n > 0);

    if (!(counts.applicable > 0)) return { says: words('noDuty'), to: at('/legal/status') };

    return {
        figure: count(counts.compliant), says: isolateFigures(tn('legal.workspace.open.met', counts.applicable, { n: count(counts.applicable) })), to: at('/legal/status'),
        dots: counts.applicable <= MOST ? kinds.flatMap(({ status, hue, n }) => Array.from({ length: n }, (_, i) => ({ key: `${status}${i}`, hue }))) : [],
        kinds: kinds.map(({ status, hue, n }) => ({ key: status, hue, n: count(n), name: t(`legal.status.${status}`), to: at('/legal/status', { status }) })),
    };
});

/** The duties of a tax that have a day, along their days. */
const dated = computed(() => (props.report?.rows ?? []).filter(({ topic, due_on: on, status }) => /_tax$/.test(topic) && on && status !== 'not_applicable').toSorted((a, b) => a.due_on.localeCompare(b.due_on)));
const due = computed(() => {
    if (!props.report) return null;
    const next = dated.value.find(({ status }) => status !== 'compliant');
    if (!next) return { says: words('noTax'), to: at('/legal/tax') };

    const today = props.report.today;
    const days = [...dated.value.map(({ due_on: on }) => on), today].map((day) => Date.parse(`${day}T00:00:00Z`));
    const [from, to] = [Math.min(...days), Math.max(...days)];
    const place = (day) => (from === to ? 50 : ((Date.parse(`${day}T00:00:00Z`) - from) / (to - from)) * 100);

    return {
        on: next.due_on, day: formatNumber(Number(next.due_on.slice(8, 10)), { locale: locale.value }), month: `${formatMonthOfYear(next.due_on, locale.value)} ${next.due_on.slice(0, 4)}`,
        says: said(next.title, locale.value), more: placeAndPeriod(inLocale(next.jurisdiction ?? {}, 'name', locale.value), next.period_key, { t, locale: locale.value }), to: at(`/legal/status/${next.id}`),
        beads: dated.value.map(({ id, due_on: on, status }) => ({ key: id, at: place(on), hue: HUE_OF[status] })), now: place(today),
        ends: [...new Set([dated.value[0].due_on, dated.value.at(-1).due_on])].map((day) => formatDate(day, locale.value)),
        // The same days in words, for whoever does not see them.
        told: formatList(dated.value.map(({ due_on: on, status }) => `${formatDate(on, locale.value)}: ${t(`legal.status.${status}`)}`), locale.value),
    };
});

const missing = computed(() => {
    const lacks = props.report?.missing;
    if (!lacks) return null;
    // Where no rule was put to the company yet, that nothing is missing would read as a clean answer.
    if (props.report.counts?.total === 0) return { says: words('notKnown'), to: at('/legal/status') };
    if (!(lacks.pieces_missing > 0)) return { says: words('nothingMissing'), to: at('/legal/status') };

    return {
        figure: count(lacks.pieces_missing), says: isolateFigures(tn('legal.workspace.open.missing', lacks.pieces_missing)), to: at('/legal/status'),
        more: lacks.obligations_unknown > 0 ? isolateFigures(tn('legal.workspace.open.undecided', lacks.obligations_unknown, { n: count(lacks.obligations_unknown) })) : null,
        names: lacks.items.slice(0, 3).map((piece, i) => ({ key: i, name: pieceName(piece, { t, locale: locale.value }) })),
    };
});

const risks = computed(() => {
    const told = props.risks;
    if (!Number.isInteger(told?.open)) return null;
    if (told.open === 0) return { says: words('noRisk'), to: at('/legal/risks') };
    const first = told.always_shown?.[0] ?? null;

    return {
        figure: count(told.open), says: isolateFigures(tn('legal.workspace.open.risks', told.open)), to: at('/legal/risks'),
        strokes: told.open <= MOST ? Array.from({ length: told.open }, (_, i) => i < (told.critical ?? 0)) : [],
        note: told.critical > 0 ? isolateFigures(tn('legal.workspace.open.critical', told.critical, { n: count(told.critical) })) : null,
        first: first && { name: inLocale(first, 'title', locale.value), to: at(`/legal/risks/${first.id}`) },
    };
});

const known = { standing, due, missing, risks };
const labels = computed(() => Object.fromEntries(props.offered.map(({ intent, label }) => [intent, label])));
const matters = computed(() => MATTERS.filter(([intent]) => props.offered.length === 0 || labels.value[intent]).map(([intent, hue]) => ({ intent, hue, label: labels.value[intent] ?? null, ...known[intent].value })));
/** A reader who may read none of it is offered the questions alone. */
const isTold = computed(() => props.coming || MATTERS.some(([intent]) => known[intent].value !== null));
</script>

<template>
  <ul class="matters" :class="{ 'matters--beside': beside, 'matters--bare': !isTold }" :style="{ '--across': matters.length }">
    <li v-for="one in matters" :key="one.intent" :class="`hue-${one.hue}`" class="matter">
      <h3 class="matter__asks">
        <button v-if="one.label && !closed && !beside" type="button" class="matter__ask" :class="`block--${one.hue}`" :disabled="busy" @click="emit('ask', one.intent)">{{ one.label }}</button>
        <template v-else>{{ one.label }}</template>
      </h3>
      <template v-if="one.says">
        <p v-if="one.figure || one.on" class="matter__figure">
          <OpenableName :to="one.to" class="matter__way"><bdi>{{ one.figure ?? one.day }}</bdi></OpenableName>
          <span v-if="one.on" class="matter__when"><bdi>{{ one.month }}</bdi><DaysAway :on="one.on" class="matter__away" /></span>
          <span v-else class="matter__says">{{ one.says }}</span>
        </p>
        <p v-else class="matter__word"><OpenableName :to="one.to" class="matter__way">{{ one.says }}</OpenableName></p>

        <div v-if="!beside && one.dots?.length" class="dots" aria-hidden="true"><i v-for="dot in one.dots" :key="dot.key" :class="`dot--${dot.hue}`" /></div>
        <ul v-if="!beside && one.kinds" class="kinds"><li v-for="kind in one.kinds" :key="kind.key"><i :class="`dot--${kind.hue}`" aria-hidden="true" /><OpenableName :to="kind.to" class="matter__link">{{ kind.name }}</OpenableName><bdi>{{ kind.n }}</bdi></li></ul>

        <div v-if="!beside && one.beads" class="days" dir="ltr" role="img" :aria-label="one.told">
          <span class="days__now" :style="{ insetInlineStart: `${one.now}%` }" />
          <i v-for="bead in one.beads" :key="bead.key" :class="`dot--${bead.hue}`" :style="{ insetInlineStart: `${bead.at}%` }" />
        </div>
        <p v-if="!beside && one.ends" class="days__ends" dir="ltr" aria-hidden="true"><bdi v-for="end in one.ends" :key="end">{{ end }}</bdi></p>
        <p v-if="one.on" class="matter__more"><bdi>{{ inOneLine([one.says, one.more], locale) }}</bdi></p>

        <ul v-if="!beside && one.names" class="names"><li v-for="piece in one.names" :key="piece.key"><bdi>{{ piece.name }}</bdi></li></ul>
        <p v-if="one.more && !one.on" class="matter__more">{{ one.more }}</p>

        <div v-if="!beside && one.strokes?.length" class="strokes" aria-hidden="true"><i v-for="(isCritical, i) in one.strokes" :key="i" :class="{ 'is-critical': isCritical }" /></div>
        <p v-if="one.note" class="matter__more">{{ one.note }}<template v-if="one.first">{{ ' ' }}<OpenableName :to="one.first.to" class="matter__link"><bdi>{{ one.first.name }}</bdi></OpenableName></template></p>
      </template>
      <div v-else-if="coming" class="matter__coming" :class="`matter__coming--${one.intent}`"><span class="sr-only">{{ t('states.loading') }}</span></div>
    </li>
  </ul>
</template>

<style scoped>
.matters, .kinds, .names { margin: 0; padding: 0; list-style: none; }
.matters { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.matter { position: relative; display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-3); min-width: 0; padding-block-start: var(--space-4); }
.matter::before { content: ''; position: absolute; inset-block-start: 0; inset-inline: 0; block-size: 3px; border-radius: var(--corner-mark); background: var(--hue); }
.matter__asks { margin: 0; min-height: 40px; display: flex; align-items: center; color: var(--text); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.matter__ask { min-height: 40px; padding: var(--space-2) var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--hue); color: var(--on); font: inherit; text-align: start; cursor: pointer; transition: transform var(--time-quick) var(--spring); }
.matter__ask:active { transform: scale(0.98); }
.matter__ask:disabled { background: var(--fill-b); color: var(--text-2); cursor: progress; }
.matter__figure { display: flex; align-items: center; gap: var(--space-3); min-height: 56px; margin: 0; }
.matter__figure > .matter__way { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); font-variant-numeric: tabular-nums; }
.matter__way { color: var(--text); text-decoration: none; }
a.matter__way:hover { text-decoration: underline; text-underline-offset: 6px; text-decoration-thickness: 2px; }
.matter__when { display: grid; gap: var(--space-1); color: var(--text); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.matter__when > :last-child { font-size: var(--type-1); }
.matter__says { max-width: 22ch; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.matter__word { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); text-wrap: balance; }
.matter__more { margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.matter__link { color: inherit; text-decoration: underline; text-decoration-color: var(--control); text-underline-offset: 4px; }
.matter__coming { display: block; block-size: 220px; border-radius: var(--corner-inner); background: var(--fill-b); }

.dots { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.dots i, .kinds i, .days i { flex: none; border-radius: var(--corner-pill); background: var(--dot, transparent); }
.dots i { inline-size: 20px; block-size: 20px; }
.dot--coral { --dot: var(--coral-hue); }
.dot--amber { --dot: var(--amber-hue); }
.dot--sky { --dot: var(--sky-hue); }
.dot--teal { --dot: var(--teal-hue); }
.dot--open { box-shadow: inset 0 0 0 2px var(--text-3); }
.kinds { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.kinds li { display: flex; align-items: center; gap: var(--space-2); }
.kinds i { inline-size: 8px; block-size: 8px; }
.kinds .matter__link { text-decoration-color: transparent; }
.kinds .matter__link:hover { text-decoration-color: currentcolor; }

.days { position: relative; block-size: 44px; margin-inline: var(--space-3); }
.days::before { content: ''; position: absolute; inset-inline: 0; inset-block-start: 21px; block-size: 2px; background: var(--control); }
.days i { position: absolute; inset-block-start: 11px; inline-size: 22px; block-size: 22px; translate: -50% 0; }
.days .dot--open { background: var(--fill-b); box-shadow: inset 0 0 0 2px var(--text-2); }
.days__now { position: absolute; inset-block: 0; inline-size: 2px; margin-inline-start: -1px; border-radius: var(--corner-pill); background: var(--lime-hue); }
.days__ends { display: flex; justify-content: space-between; margin: 0; color: var(--text-3); font-size: var(--type-0); }

.names { display: grid; gap: var(--space-2); }
.names li { padding: var(--space-2) var(--space-3); border: 1px dashed var(--hue); border-radius: var(--corner-small); color: var(--text); font-size: var(--type-1); line-height: var(--leading-body); }

.strokes { display: flex; align-items: flex-end; gap: var(--space-1); block-size: 56px; }
.strokes i { flex: 1 1 0; max-inline-size: 12px; block-size: 50%; border-radius: var(--corner-mark); background: color-mix(in srgb, var(--hue) 45%, var(--fill-b)); }
.strokes .is-critical { block-size: 100%; background: var(--hue); }

/* In a hand the four of them are read on one way down, so each is as low as what it says. */
@media (max-width: 719px) {
    .matter:not(:has(.matter__ask)) .matter__asks { min-height: 1lh; }
    .matter { gap: var(--space-2); }
    .matter__figure { min-height: 48px; }
    .dots { gap: var(--space-1); }
    .dots i { inline-size: 16px; block-size: 16px; }
    .names { display: flex; flex-wrap: wrap; }
    .names li { padding-block: var(--space-1); }
    .strokes { block-size: 40px; }
    /* What comes has the height it will have, so that nothing under it moves. */
    .matters:not(.matters--beside) .matter__coming { block-size: 157px; }
    .matters:not(.matters--beside) .matter__coming--standing { block-size: 132px; }
    .matters:not(.matters--beside) .matter__coming--risks { block-size: 148px; }
}
.matters--bare .matter { gap: 0; }
.matters--beside { gap: var(--space-4); }
.matters--beside .matter { gap: var(--space-2); }
.matters--beside .matter__coming { block-size: 72px; }

@media (min-width: 720px) { .matters:not(.matters--beside) { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-6) var(--space-5); } }
@media (min-width: 1080px) { .matters:not(.matters--beside) { grid-template-columns: repeat(var(--across), minmax(0, 1fr)); } }
</style>
