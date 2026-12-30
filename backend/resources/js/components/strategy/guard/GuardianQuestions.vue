<script setup>
/*
 * What a guardian asks, and what its last look came to for each: found, nothing, or why it could not be told. From which point on it tells stands
 * beside each as a bead on a short scale with the usual limit in the middle, so that one that was moved is seen to stand apart. Under them the
 * looks one after the other, a dot for each finding. Where a reader may not see what came of a question, that is said once for all of them.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { plainOf, spanOf } from '../../../lib/strategy/guard.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    guardian: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.guardian.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const latest = computed(() => props.guardian.latest ?? null);
const checks = computed(() => latest.value?.checks ?? []);

/** What the state of a question is told by: found is full, nothing is in order, and what could not be told is open. */
const LOOKS = { found: 'found', failed: 'failed', held: 'failed', nothing: 'well', good: 'well' };
function resultOf(question) {
    if (!question.is_asked) return { look: 'open', label: word('leftOut') };
    if (question.set_aside) return { look: 'failed', label: word('setAside') };
    const check = checks.value.find((one) => one.question === question.key);

    return check ? { look: LOOKS[check.state] ?? 'open', label: check.state === 'found' && check.count > 1 ? tn('strategy.guard.guardian.countedOf', check.count) : said(check.state_said), why: said(check.why), state: check.state } : { look: 'open', label: word('notLooked') };
}
/** A tenth of the usual limit and ten times that are the ends of the scale: that is how far one may be moved. */
const placeOf = ({ value, usual }) => (Number(usual) > 0 && Number(value) > 0 ? Math.min(100, Math.max(0, 50 + Math.log10(Number(value) / Number(usual)) * 50)) : 50);
const all = computed(() => props.guardian.settings.questions.map((one) => ({
    key: one.key, name: said(one.name), result: resultOf(one),
    limits: one.limits.map((limit) => ({ key: limit.key, name: said(limit.name), value: plainOf(limit.value, locale.value), at: placeOf(limit), usual: limit.value === limit.usual ? null : word('usual', { value: plainOf(limit.usual, locale.value) }) })),
})));
const ORDER = ['found', 'failed', 'open', 'well'];
const rows = computed(() => all.value.filter(({ result }) => result.state !== 'withheld').sort((one, other) => ORDER.indexOf(one.result.look) - ORDER.indexOf(other.result.look)));
/** What came of these is not open to this reader; what they ask and from when they tell is. */
const withheld = computed(() => all.value.filter(({ result }) => result.state === 'withheld'));
const groups = computed(() => [{ key: 'told', rows: rows.value }, { key: 'withheld', says: word('questionsWithheld'), rows: withheld.value }].filter((one) => one.rows.length > 0));
/** What held the whole look back stands above the questions, which were then not asked. */
const held = computed(() => checks.value.filter((one) => one.question === null));

const looks = computed(() => [...props.guardian.runs].reverse().map((one) => ({
    id: one.id, found: one.counts.withheld > 0 ? null : one.counts.found ?? 0,
    says: inOneLine([formatDateTime(one.started_at, locale.value), one.counts.withheld > 0 ? word('countedWithheld') : tn('strategy.guard.guardian.countedOf', one.counts.found ?? 0)], locale.value),
})));
const drawsLooks = computed(() => looks.value.length > 1 && looks.value.some(({ found }) => found !== null));
const most = computed(() => Math.max(...looks.value.map(({ found }) => found ?? 0)));
/** So many dots stand over each other; past them the number stands on the column. */
const TALL = 6;
const about = computed(() => (latest.value ? [formatDateTime(latest.value.started_at, locale.value), latest.value.days ? word('overDays', { days: spanOf(latest.value.days, locale.value) }) : null].filter(Boolean) : [t('strategy.guard.guardians.never')]));
</script>

<template>
  <Tile rank="lead" class="asks" :title="word('questions')" :period="inOneLine(about, locale)" :wide="12" :grips="grips">
    <p v-for="(one, index) in held" :key="index" class="asks__held"><strong>{{ said(one.state_said) }}</strong> {{ said(one.why) }}</p>
    <template v-for="group in groups" :key="group.key">
    <p v-if="group.says" class="asks__held">{{ group.says }}</p>
    <ul class="asks__rows">
      <li v-for="row in group.rows" :key="row.key" :class="`is-${row.result.look}`">
        <i class="asks__mark" aria-hidden="true" />
        <span class="asks__what"><strong>{{ row.name }}</strong><span v-if="!group.says">{{ row.result.label }}</span><small v-if="row.result.why">{{ isolateFigures(row.result.why) }}</small></span>
        <ul v-if="row.limits.length > 0" class="asks__limits" :aria-label="word('limitsOf')">
          <li v-for="one in row.limits" :key="one.key"><span>{{ one.name }}</span><b>{{ isolateFigures(one.value) }}</b><i class="scale" aria-hidden="true"><i :style="{ '--at': one.at }" :class="{ 'is-moved': one.usual }" /></i><small v-if="one.usual">{{ isolateFigures(one.usual) }}</small></li>
        </ul>
        <small v-else class="asks__limits">{{ word('noLimits') }}</small>
      </li>
    </ul>
    </template>
    <figure v-if="drawsLooks" class="looks">
      <figcaption>{{ word('looksSoFar') }} <small>{{ tn('strategy.guard.guardian.looksCount', looks.length) }}</small></figcaption>
      <ol :style="{ '--tall': Math.min(most, TALL) }">
        <li v-for="one in looks" :key="one.id" :title="one.says"><span class="sr-only">{{ one.says }}</span><small v-if="one.found > TALL" aria-hidden="true">{{ formatNumber(one.found, { locale }) }}</small><i v-for="n in Math.min(one.found ?? 0, TALL)" :key="n" aria-hidden="true" /><i v-if="!one.found" class="is-none" aria-hidden="true" /></li>
      </ol>
      <p aria-hidden="true"><span>{{ formatDate(guardian.runs.at(-1).started_at, locale) }}</span><span>{{ formatDate(guardian.runs[0].started_at, locale) }}</span></p>
    </figure>
  </Tile>
</template>

<style scoped>
.asks p { margin: 0; }
.asks .asks__held { margin-block-end: var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.asks ul, .looks ol { margin: 0; padding: 0; list-style: none; }
.asks__rows > li { display: grid; grid-template-columns: 16px minmax(0, 1fr) minmax(0, 17rem); gap: 0 var(--space-4); padding-block: var(--space-4); }
.asks__rows > li + li { border-block-start: 1px solid var(--line); }
.asks__mark { width: 16px; height: 16px; margin-block-start: var(--space-1); border: 2.5px solid var(--text-3); border-radius: var(--corner-pill); }
.is-found .asks__mark { border-color: var(--amber); background: var(--amber); }
.is-failed .asks__mark { border-color: var(--coral); background: var(--coral); }
.is-well .asks__mark { border-color: var(--teal); background: var(--teal); }
.asks__what strong { display: block; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.asks__what span { font-size: var(--type-2); line-height: var(--leading-body); }
.is-found .asks__what span { color: var(--amber-ink); }
.asks__what small { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.asks__limits { align-self: center; font-size: var(--type-1); color: var(--text-2); }
.asks__limits li { display: grid; grid-template-columns: minmax(0, 1fr) auto 72px; align-items: center; gap: 0 var(--space-3); line-height: var(--leading-read); }
.asks__limits b { font-weight: var(--weight-figure); color: var(--text); font-variant-numeric: tabular-nums; }
.asks__limits small { grid-column: 1 / -1; font-size: var(--type-1); color: var(--text-3); }
.scale { position: relative; height: 12px; direction: ltr; }
.scale::before { content: ''; position: absolute; inset: 5px 0 auto; height: 2px; background: var(--line); }
.scale::after { content: ''; position: absolute; left: 50%; inset-block-start: 1px; width: 1px; height: 10px; background: var(--text-3); }
.scale i { position: absolute; z-index: 1; left: calc(var(--at) * 1%); inset-block-start: 2px; width: 8px; height: 8px; translate: -50% 0; border-radius: var(--corner-pill); background: var(--text-2); }
.scale i.is-moved { background: var(--violet); }
/* Time runs from left to right in both languages. */
.looks { margin: auto 0 0; padding-block-start: var(--space-4); }
.looks figcaption { font-size: var(--type-2); font-weight: var(--weight-name); }
.looks small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.looks ol { display: flex; align-items: flex-end; gap: var(--space-1); min-height: calc(var(--tall, 1) * 15px + var(--space-3)); direction: ltr; border-block-end: 1px solid var(--line); }
.looks li { display: flex; flex: 1; flex-direction: column; align-items: center; gap: var(--space-1); padding-block-end: var(--space-1); }
.looks li i { width: 12px; height: 12px; border-radius: var(--corner-pill); background: var(--amber); }
.looks li i.is-none { background: none; border: 2px solid var(--text-3); }
.looks > p { display: flex; justify-content: space-between; padding-block-start: var(--space-1); direction: ltr; font-size: var(--type-1); color: var(--text-3); }
@media (max-width: 760px) {
    .asks__rows > li { grid-template-columns: 16px minmax(0, 1fr); }
    .asks__limits { grid-column: 2; align-self: start; margin-block-start: var(--space-2); }
}
</style>
