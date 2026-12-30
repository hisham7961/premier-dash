<script setup>
/*
 * What something rests on: what speaks for it beside what speaks against it, so that the weight of each side is seen before
 * a line is read. What the reader may not see is named as missing and not passed over. Words of somebody else's page are a
 * quotation, and its address opens in a window of its own.
 *
 * What most of it rests on, and how sure most of it is, is said once at the end; a word beside a line is of that line.
 */
import { computed } from 'vue';
import ConfidenceNote from './ConfidenceNote.vue';
import FirstFew from '../FirstFew.vue';
import FreshNote from './FreshNote.vue';
import MoneyText from '../MoneyText.vue';
import SaidLines from './SaidLines.vue';
import NoteMark from '../ui/NoteMark.vue';
import StandingChip from './StandingChip.vue';
import UsualLine from './UsualLine.vue';
import { countryName } from '../../lib/countries.js';
import { daysOf, sentenceOf, sentencesOf, valueOf } from '../../lib/strategy/words.js';
import { decimalsOf } from '../../lib/money.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { provideUsual } from '../../composables/useUsual.js';
import { theUsual } from '../../lib/sameForAll.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `{ rows, withheld }`, as `EvidenceAnswer` of the server sends it. */
    evidence: { type: Object, default: null },
    /** How many of each side are in view until somebody asks for the others. */
    most: { type: Number, default: 5 },
});

const { t, locale } = useI18n();
const ROLES = ['supports', 'contradicts', 'context'];

const word = (key, values) => t(`strategy.parts.evidence.${key}`, values);
/** Only an address of the web is a link, whatever a page said its address is. */
const addressOf = (one) => (/^https?:\/\//i.test(one.address ?? '') ? one.address : null);
const hostOf = (address) => { try { return new URL(address).host; } catch { return null; } };

function read(one) {
    const [said, source] = [sentenceOf(one.said, locale.value), sentenceOf(one.source, locale.value)];
    const [address, kind] = [addressOf(one), word(`kinds.${one.kind}`)];
    const from = source ?? (address ? hostOf(address) : null);
    const days = one.happened_from ? daysOf({ start: one.happened_from, end: one.happened_to ?? one.happened_from }, locale.value) : null;

    return {
        ...one,
        address,
        // One that is not known is named under the limitations, with the reason.
        parts: (one.parts ?? []).filter((part) => part.value !== null).map((part) => ({ ...part, written: valueOf(part.value, one.unit, locale.value) })),
        title: said ?? from ?? kind,
        about: [
            // What was seen on a public page says with its standing what kind of source it is.
            (said || from) && !(one.kind === 'public_observation' && one.standing === 'observed_public') ? kind : null,
            said ? from : null,
            one.page ? word('page', { n: one.page }) : null,
            one.place ? countryName(one.place, locale.value) : null,
            days ? word('about', { days }) : null,
            one.published_on ? word('published', { day: formatDate(one.published_on, locale.value) }) : null,
        ].filter(Boolean),
        written: one.value === null || one.value === undefined || one.currency ? null : valueOf(one.value, one.unit, locale.value),
    };
}

const sides = computed(() => ROLES.map((role) => ({
    role,
    rows: (props.evidence?.rows ?? []).filter((one) => (ROLES.includes(one.role) ? one.role : 'context') === role).map(read),
})).filter(({ rows }) => rows.length > 0));
const count = (number) => formatNumber(number, { locale: locale.value });

const usual = provideUsual(() => (props.evidence?.rows ?? []).map((one) => ({ standing: one.standing, as_of: null })));
/** How sure most of it is. The reasons stay to be read, each beside the name of what it is a reason about. */
const usualLevel = computed(() => theUsual((props.evidence?.rows ?? []).map((one) => one.confidence?.level ?? null)));
const isUsualLevel = (one) => usualLevel.value !== null && one.confidence.level === usualLevel.value;
const because = computed(() => (usualLevel.value === null ? [] : sides.value.flatMap(({ rows }) => rows).filter((one) => one.confidence && isUsualLevel(one))
    .map((one) => ({ id: one.id, title: one.title, reasons: sentencesOf(one.confidence.because ?? [], locale.value) })).filter(({ reasons }) => reasons.length > 0)));
</script>

<template>
  <div class="evidence" :class="{ 'evidence--sides': sides.filter(({ role }) => role !== 'context').length > 1 }">
    <p v-if="sides.length === 0 && !evidence?.withheld" class="evidence__note">{{ word('none') }}</p>
    <section v-for="side in sides" :key="side.role" class="evidence__side" :class="`evidence__side--${side.role}`">
      <h3>{{ word(`roles.${side.role}`) }} <span class="evidence__count num">{{ count(side.rows.length) }}</span></h3>
      <FirstFew v-slot="{ rows }" :rows="side.rows" :most="most">
        <ul>
          <li v-for="one in rows" :key="one.id">
            <p class="evidence__title"><bdi>{{ isolateFigures(one.title) }}</bdi></p>
            <p v-if="one.currency && one.value !== null" class="evidence__value"><MoneyText :value="one.value" :currency="one.currency" :decimals="decimalsOf(one.value)" /></p>
            <p v-else-if="one.written" class="evidence__value num">{{ one.written }}</p>
            <p v-for="(part, at) in one.parts" :key="at" class="evidence__part">
              <bdi>{{ part.name }}</bdi>
              <MoneyText v-if="part.currency" :value="part.value" :currency="part.currency" :decimals="decimalsOf(part.value)" />
              <span v-else class="num">{{ part.written }}</span>
            </p>
            <blockquote v-if="one.quote" dir="auto">{{ one.quote }}</blockquote>
            <p class="evidence__about">
              <StandingChip v-if="one.standing" :standing="one.standing" />
              <span v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</span>
              <FreshNote :as-of="one.observed_at" :stale="one.stale" />
              <a v-if="one.address" :href="one.address" target="_blank" rel="noopener noreferrer" :aria-label="word('goOf', { what: one.title })">{{ word('go') }}</a>
            </p>
            <SaidLines :said="one.limitations ?? []" />
            <ConfidenceNote v-if="one.confidence && !isUsualLevel(one)" :confidence="one.confidence" />
            <slot name="acts" :one="one" />
          </li>
        </ul>
      </FirstFew>
    </section>
    <div v-if="usual.standing || usualLevel || evidence?.withheld" class="evidence__foot">
      <UsualLine :usual="usual" />
      <template v-if="usualLevel">
        <NoteMark v-if="because.length > 0" :title="t('strategy.parts.confidence.says', { level: t(`strategy.parts.confidence.${usualLevel}`) })">
          <p v-for="one in because" :key="one.id"><b>{{ isolateFigures(one.title) }}</b> {{ isolateFigures(one.reasons.join(' ')) }}</p>
        </NoteMark>
        <p v-else class="evidence__note">{{ t('strategy.parts.confidence.says', { level: t(`strategy.parts.confidence.${usualLevel}`) }) }}</p>
      </template>
      <p v-if="evidence?.withheld" class="evidence__note">{{ word('withheld') }}</p>
    </div>
  </div>
</template>

<style scoped>
.evidence { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5) var(--space-6); }
.evidence__side { min-width: 0; }
.evidence h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-head); font-weight: 500; color: var(--text); }
.evidence__count { font-weight: 400; color: var(--text-3); }
.evidence ul { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.evidence li { display: grid; align-content: start; gap: var(--space-1); min-width: 0; }
/* What may be done with one stands under it, at its start. */
.evidence li > :deep(button) { justify-self: start; }
.evidence__title { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 400; color: var(--text); overflow-wrap: anywhere; }
.evidence__value { justify-self: start; margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: 400; color: var(--text); font-variant-numeric: tabular-nums; }
.evidence__part { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-4); margin: 0; max-width: 28rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); font-variant-numeric: tabular-nums; }
.evidence blockquote { margin: 0; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text-2); overflow-wrap: anywhere; quotes: '“' '”'; text-align: -webkit-match-parent; text-align: match-parent; }
.evidence blockquote:lang(ar), .evidence blockquote[dir='rtl'] { quotes: '«' '»'; }
.evidence blockquote::before { content: open-quote; }
.evidence blockquote::after { content: close-quote; }
.evidence__about { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.evidence__about a { padding-block: var(--space-1); color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
.evidence__about a:hover { text-decoration-color: currentColor; }
.evidence__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.evidence__foot { display: grid; gap: var(--space-1); grid-column: 1 / -1; }
/* For and against stand opposite each other, and what is read beside them runs under both; one side alone sets what it holds in columns. */
@media (min-width: 900px) {
    .evidence--sides { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .evidence__side--context, .evidence:not(.evidence--sides) .evidence__side { grid-column: 1 / -1; }
    .evidence__side--context ul, .evidence:not(.evidence--sides) ul { grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr)); column-gap: var(--space-6); }
}
@media (pointer: coarse) { .evidence__about a { padding-block: var(--space-3); } }
</style>
