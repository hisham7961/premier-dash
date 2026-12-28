<script setup>
/*
 * What something rests on, for and against. What the reader may not see is named as missing and not
 * passed over. Words of somebody else's page are a quotation, and its address opens in a window of its own.
 */
import { computed } from 'vue';
import ConfidenceNote from './ConfidenceNote.vue';
import FirstFew from '../FirstFew.vue';
import FreshNote from './FreshNote.vue';
import MoneyText from '../MoneyText.vue';
import SaidLines from './SaidLines.vue';
import StandingChip from './StandingChip.vue';
import { countryName } from '../../lib/countries.js';
import { daysOf, sentenceOf, valueOf } from '../../lib/strategy/words.js';
import { decimalsOf } from '../../lib/money.js';
import { formatDate } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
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
            said || from ? kind : null,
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
</script>

<template>
  <div class="evidence">
    <p v-if="sides.length === 0 && !evidence?.withheld" class="evidence__note">{{ word('none') }}</p>
    <section v-for="side in sides" :key="side.role" class="evidence__side">
      <h3>{{ word(`roles.${side.role}`) }}</h3>
      <FirstFew v-slot="{ rows }" :rows="side.rows" :most="most">
        <ul>
          <li v-for="one in rows" :key="one.id">
            <div class="evidence__head">
              <p class="evidence__title"><bdi>{{ isolateFigures(one.title) }}</bdi></p>
              <StandingChip v-if="one.standing" :standing="one.standing" />
            </div>
            <p v-if="one.currency && one.value !== null" class="evidence__value"><MoneyText :value="one.value" :currency="one.currency" :decimals="decimalsOf(one.value)" /></p>
            <p v-else-if="one.written" class="evidence__value num">{{ one.written }}</p>
            <p v-for="(part, at) in one.parts" :key="at" class="evidence__part">
              <bdi>{{ part.name }}</bdi>
              <MoneyText v-if="part.currency" :value="part.value" :currency="part.currency" :decimals="decimalsOf(part.value)" />
              <span v-else class="num">{{ part.written }}</span>
            </p>
            <blockquote v-if="one.quote" dir="auto">{{ one.quote }}</blockquote>
            <p class="evidence__about">
              <span v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</span>
              <FreshNote :as-of="one.observed_at" :stale="one.stale" />
              <a v-if="one.address" :href="one.address" target="_blank" rel="noopener noreferrer" :aria-label="word('goOf', { what: one.title })">{{ word('go') }}</a>
            </p>
            <SaidLines :said="one.limitations ?? []" />
            <ConfidenceNote v-if="one.confidence" :confidence="one.confidence" />
            <slot name="acts" :one="one" />
          </li>
        </ul>
      </FirstFew>
    </section>
    <p v-if="evidence?.withheld" class="evidence__note">{{ word('withheld') }}</p>
  </div>
</template>

<style scoped>
.evidence { display: grid; gap: var(--space-4); }
.evidence__side { min-width: 0; }
.evidence h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.evidence ul { margin: 0; padding: 0; list-style: none; border-block-start: 1px solid var(--border); }
.evidence li { display: grid; gap: var(--space-1); padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.evidence__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-3); }
.evidence__title { flex: 1 1 14rem; min-width: 0; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.evidence__value { justify-self: start; margin: 0; font-size: var(--type-2); font-weight: 500; color: var(--text); font-variant-numeric: tabular-nums; }
.evidence__part { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); font-variant-numeric: tabular-nums; }
.evidence blockquote { margin: 0; padding-inline-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; border-inline-start: 2px solid var(--border-strong); }
.evidence__about { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.evidence__about a { padding-block: var(--space-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.evidence__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (pointer: coarse) { .evidence__about a { padding-block: var(--space-3); } }
</style>
