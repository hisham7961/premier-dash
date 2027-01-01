<script setup>
/*
 * The control tower of one company: every matter as a thread from its question to how it stands, and then told by how it stands. What
 * calls for action comes first and in full, what is watched is a line of its own, what is well is quiet, and each names the question it
 * answers. A state has one colour in all of them. What nothing is known of is named with its reason and never drawn as calm.
 */
import { computed, ref } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import Rose from '../../current/Rose.vue';
import Legend from '../../marks/Legend.vue';
import Posts from '../../marks/Posts.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import NoteLine from '../../ui/NoteLine.vue';
import Weave from '../../current/Weave.vue';
import NothingYet from '../../legal/NothingYet.vue';
import ResourceState from '../../ResourceState.vue';
import TowerCard from '../TowerCard.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import UnknownMatters from './UnknownMatters.vue';
import WaitingList from './WaitingList.vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { cardsOf, lineOf } from '../../../lib/strategy/office.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatDate, formatDateTime, formatDay, formatList, formatNumber } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { isolateFigures } from '../../figureText.js';
import { provideUsual } from '../../../composables/useUsual.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ days: { type: Number, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.office.tower.${key}`, values);

/** It is kept for some minutes. Asked for once more by hand, it is worked out from what is there now. */
let anew = false;
const read = useStrategyResource((ask) => {
    const params = { days: props.days, ...(anew ? { again: 1 } : {}) };
    anew = false;

    return ask('/office/tower', params);
}, { also: () => props.days });
function workOutAgain() {
    anew = true;
    read.load();
}

const tower = computed(() => read.data.value?.data ?? null);
/** The cards of all four questions, each with the question it answers, and by how they stand. */
const cards = computed(() => tower.value.questions.flatMap(({ name, cards: own }) => own.map((card) => ({ card, asks: sentenceOf(name, locale.value) }))));
const standing = (...found) => cardsOf(cards.value.map(({ card }) => card)).known.filter(({ state }) => found.includes(state)).map((card) => cards.value.find((one) => one.card === card));
const acts = computed(() => standing('act'));
const watched = computed(() => standing('watch'));
/** Whatever is in no hurry, a state this page has no word for included. */
const calm = computed(() => { const loud = [...acts.value, ...watched.value]; return cards.value.filter((one) => one.card.state !== 'unknown' && !loud.includes(one)); });
const unknown = computed(() => cardsOf(cards.value.map(({ card }) => card)).unknown.map((card) => ({ key: card.key, name: sentenceOf(card.title, locale.value), to: card.link, says: sentenceOf(card.said, locale.value) })));
/** The day the tower is of is said under it, and another only by whatever is older. */
provideUsual(() => (tower.value?.questions ?? []).flatMap(({ cards }) => cards.map((card) => ({ as_of: card.as_of }))), () => tower.value?.days.to ?? null);

/* The tower as threads: a card a thread, from the question it answers to how it stands. */
const STANDS = [['act', 'coral'], ['watch', 'amber'], ['plain', 'sky'], ['good', 'teal'], ['unknown', 'graphite']];
/* What the number of a card counts, in a word. */
const UNITS = new Set(['know.profile', 'office.critical', 'enterprise.money', 'enterprise.sources', 'presence.sites', 'look.candidates', 'look.coverage', 'rivals.changes', 'look.changes', 'guard.incidents', 'markets.new', 'markets.gaps', 'chances.open', 'group.capital', 'plans.goals', 'board.decisions', 'spend.pages']);
const states = computed(() => STANDS.map(([key, hue]) => ({ key, hue, name: t(`current.states.${key}`), isUnsure: key === 'unknown' })));
const groups = computed(() => (tower.value?.questions ?? []).map(({ key, name, cards }) => ({
    key, name: sentenceOf(name, locale.value),
    rows: cards.map((card) => ({ key: card.key, name: sentenceOf(card.title, locale.value), held: card.count === null || card.count === undefined || (card.count === 0 && card.state === 'unknown') ? null : formatNumber(card.count, { locale: locale.value }), unit: UNITS.has(card.key) ? t(`current.held.${card.key.replace('.', '_')}`) : null, to: card.link, state: STANDS.some(([one]) => one === card.state) ? card.state : 'unknown', says: isolateFigures(sentenceOf(card.said, locale.value) ?? '') })),
})));
const threads = computed(() => groups.value.reduce((sum, { rows }) => sum + rows.length, 0));

/* What the threads come to, counted from the cards the server sent. */
const heldBy = (state) => formatNumber(groups.value.reduce((sum, { rows }) => sum + rows.filter((one) => one.state === state).length, 0), { locale: locale.value });
const has = (state) => groups.value.some(({ rows }) => rows.some((one) => one.state === state));
/** That none of them calls for action is said of those something is known of: how many are not known stands right behind it. */
const tells = computed(() => `${t('current.pressing', { act: heldBy('act'), watch: heldBy('watch'), n: formatNumber(threads.value, { locale: locale.value }) })}${!has('act') && has('unknown') ? `. ${t('current.states.unknown')}: ${heldBy('unknown')}` : ''}`);
/** A question nothing was reported to has no thread, and is named: that is no good news. */
const silent = computed(() => (threads.value > 0 ? groups.value.filter(({ rows }) => rows.length === 0).map(({ name }) => name) : []));

/* What other parts of the center say in their own answers. A part that is closed to this reader leaves its place out. They stand under
 * the first window. The two that take the server about as long as the tower begin right behind it; those it answers at once wait for the
 * tower, so that what the page is opened for is not held up by them. */
const opens = useOpenable();
const behindTheTower = { ready: () => read.state.value !== 'idle' };
const afterTheTower = { ready: () => !['idle', 'loading'].includes(read.state.value) };
const health = useStrategyResource((ask) => ask('/strategic-health'), behindTheTower);
const score = computed(() => health.data.value?.data ?? null);
const petals = computed(() => (score.value?.score?.parts ?? []).map((part) => ({ key: part.key, name: sentenceOf(score.value.names?.[part.key], locale.value) ?? part.key, weight: part.weight, value: part.value, why: sentenceOf(part.missing, locale.value) })));
const PETAL = ['teal', 'violet', 'azure', 'amber', 'orchid', 'sky', 'coral'];
const nearPart = ref(null);
const guard = useStrategyResource((ask) => ask('/guard'), behindTheTower);
const GRAVE = [['critical', 'coral'], ['high', 'amber'], ['medium', 'petrol'], ['low', 'graphite']];
const cases = computed(() => { const open = guard.data.value?.data?.open; return open ? GRAVE.map(([key, hue]) => ({ key, hue, name: t(`strategy.parts.severity.${key}`), value: open[key] ?? 0 })) : []; });
const allCases = computed(() => cases.value.reduce((sum, { value }) => sum + value, 0));
const board = useStrategyResource((ask) => ask('/opportunities/board'), afterTheTower);
const stages = computed(() => { const rows = (board.data.value?.data ?? []).filter(({ total }) => total > 0); const top = Math.max(1, ...rows.map(({ total }) => total)); return rows.map((one) => ({ key: one.stage.value, name: sentenceOf(one.stage.label, locale.value), total: one.total, share: one.total / top })); });
const aims = useStrategyResource((ask) => ask('/objectives'), afterTheTower);
const AIM = { on_track: 'teal', ahead: 'aqua', reached: 'aqua', behind: 'coral', not_known: 'graphite' };
const lines = computed(() => (aims.data.value?.data ?? []).flatMap(({ scorecard }) => scorecard?.lines ?? []).slice(0, 5).map((one) => ({ key: one.key, name: one.name, state: sentenceOf(one.state.label, locale.value), hue: AIM[one.state.value] ?? 'sky', reached: one.reached_percent?.value ?? null })));
const board7 = useStrategyResource((ask) => ask('/decisions'), afterTheTower);
/** A piece under the first window whose answer did not come is named, with the way to ask for it again. */
const lost = computed(() => [[health, 'score'], [guard, 'openCases'], [board, 'stages'], [aims, 'reached'], [board7, 'decisions']].filter(([{ state }]) => ['error', 'offline'].includes(state.value)).map(([its, key]) => ({ its, name: t(`current.${key}`) })));
const decisions = computed(() => (board7.data.value?.data ?? []).slice(0, 5).map((one) => ({ key: one.id, title: one.title?.[locale.value] ?? one.title?.en, state: inOneLine([sentenceOf(one.state_name, locale.value), one.severity ? t(`strategy.parts.severity.${one.severity}`) : null], locale.value), when: one.decide_by ? formatDate(one.decide_by, locale.value) : t('current.noDay'), isDated: Boolean(one.decide_by), hue: GRAVE.find(([key]) => key === one.severity)?.[1] ?? 'mute', to: one.link })));

/* The books day by day, as the tower sent them. A day it does not know is a gap, and the sentence for it stands beneath. */
const courses = computed(() => (tower.value?.lines ?? []).flatMap((line) => line.lines.map((one, n) => {
    const read_ = lineOf(one.points, line.grain, t, locale.value);

    return {
        key: `${line.id}-${n}`, name: inOneLine([sentenceOf(line.title, locale.value), one.name], locale.value), isKnown: read_.isKnown, currency: read_.currency,
        points: read_.points.map(({ bucket }, at) => ({ key: bucket, name: formatDate(bucket, locale.value), short: at === 0 || at === read_.points.length - 1 || Number(bucket.slice(8, 10)) === 1 ? formatDay(bucket, locale.value) : formatNumber(Number(bucket.slice(8, 10)), { locale: locale.value }), value: read_.points[at].value })),
        gaps: read_.gaps.map(({ count, days, why }) => tn('strategy.office.brief.gap', count, { n: formatNumber(count, { locale: locale.value }), days, why })),
    };
})));
const short = (value) => (value === null || value === undefined ? t('metric.unavailable') : formatDecimal(String(value), { compact: true, decimals: 0, locale: locale.value }));
/** A brief that brought no line is still named with its day. */
const noLines = computed(() => [tower.value.lines_are_of ? word('linesOf', { day: formatDate(tower.value.lines_are_of, locale.value) }) : null, word('noLines')].filter(Boolean).join(' '));
/** Everybody asked has answered and nothing waits: that is a line, and the threads have the width. */
const isCalm = computed(() => { const { first, count, has_more: more, parts_that_could_not_say: silent } = tower.value.waiting; return first.length === 0 && !count && !more && !silent; });
/** No open case and no goal stand beside the strength of the position. */
const isAlone = computed(() => !guard.isLoading.value && allCases.value === 0 && !aims.isLoading.value && lines.value.length === 0);
/** Something of the chances or the decisions stands beside the days of the books. */
const hasBeside = computed(() => board.isLoading.value || board7.isLoading.value || stages.value.length > 0 || decisions.value.length > 0);
const isLong = computed(() => unknown.value.length > 4);
const about = computed(() => word('madeAt', { at: formatDateTime(tower.value.made_at, locale.value), days: daysOf({ start: tower.value.days.from, end: tower.value.days.to }, locale.value) }));
</script>

<template>
  <!-- Where there is no answer the lead that holds the choice of days is not there either, and other days may well answer. -->
  <div v-if="['error', 'offline'].includes(read.state.value)" class="days"><slot name="days" /></div>
  <ResourceState :resource="read" :rows="8">
    <div v-if="tower" class="tower-page">
      <AlertBanner v-if="tower.parts_failed > 0" tone="warning" :body="tn('strategy.office.tower.failed', tower.parts_failed)" />

      <TileGrid>
        <Tile class="great" rank="lead" :title="t('current.pressures')" :wide="isCalm ? 12 : 9">
          <template #acts><slot name="days" /></template>
          <p v-if="threads > 0" class="great__tells">{{ isolateFigures(tells) }}</p>
          <div class="great__way"><Weave :label="t('current.pressuresNote')" :groups="groups" :states="states" /></div>
        </Tile>
        <WaitingList v-if="!isCalm" class="wait" :waiting="tower.waiting" />
      </TileGrid>
      <p v-if="silent.length > 0" class="calm"><UiIcon name="info" :size="18" /><span><b>{{ formatList(silent, locale) }}</b> {{ word('nothing') }}</span></p>
      <p v-if="isCalm" class="calm"><UiIcon name="done" :size="18" />{{ t('strategy.office.waiting.none') }}</p>

      <TileGrid>
        <Tile v-if="cards.length === 0" :title="t('current.calls')" :wide="12"><NothingYet :text="word('nothing')" /></Tile>
        <Tile v-if="acts.length" :title="t('current.calls')" :wide="12">
          <div class="matters matters--five"><TowerCard v-for="one in acts" :key="one.card.key" :card="one.card" :asks="one.asks" told /></div>
        </Tile>
      </TileGrid>

      <TileGrid>
        <Tile v-if="petals.length" :title="t('current.score')" :period="t('current.scoreNow')" :wide="isAlone ? 12 : 5" tint="teal" to="/strategy/health">
          <div class="rosy">
            <Rose v-model:near="nearPart" :label="t('current.score')" :parts="petals" :hues="PETAL" :size="206"><b class="num rosy__score">{{ score.score.value === null ? '—' : formatNumber(score.score.value, { locale, decimals: 1 }) }}</b><small>/ 100</small></Rose>
            <ul class="rosy__parts">
              <li v-for="(part, n) in petals" :key="part.key" :class="{ 'is-quiet': nearPart !== null && nearPart !== part.key }" @pointerenter="nearPart = part.key" @pointerleave="nearPart = null"><i :class="{ 'is-none': part.value === null }" :style="{ '--a': `var(--${PETAL[n % 7]}-a)`, '--b': `var(--${PETAL[n % 7]}-b)` }" /><span>{{ part.name }}<small v-if="part.value === null && part.why">{{ isolateFigures(part.why) }}</small></span><b class="num">{{ part.value === null ? t('current.states.unknown') : formatNumber(part.value, { locale, decimals: 0 }) }}</b></li>
            </ul>
          </div>
          <NoteLine v-if="score.score.value === null && score.score.why_none" :notes="[sentenceOf(score.score.why_none, locale)]" />
        </Tile>
        <Tile v-else-if="health.isLoading.value" :title="t('current.score')" :wide="5" loading />
        <Tile v-if="allCases > 0" :title="t('current.openCases')" :wide="3" tint="coral" to="/strategy/incidents">
          <p class="say"><strong class="num">{{ formatNumber(allCases, { locale }) }}</strong></p>
          <div class="pile" aria-hidden="true"><template v-for="one in cases" :key="one.key"><i v-for="n in Math.min(120, one.value)" :key="n" :style="{ '--a': `var(--${one.hue}-a)`, '--b': `var(--${one.hue}-b)` }" /></template></div>
          <Legend class="grave" :items="cases" kind="count" />
        </Tile>
        <Tile v-else-if="guard.isLoading.value" :title="t('current.openCases')" :wide="3" loading />
        <Tile v-if="lines.length" :class="{ single: petals.length > 0 === allCases > 0 }" :title="t('current.reached')" :wide="4" tint="lime" to="/strategy/objectives">
          <ul class="aims">
            <li v-for="one in lines" :key="one.key">
              <span><bdi>{{ one.name }}</bdi><small v-if="one.reached !== null">{{ one.state }}</small></span><b class="num">{{ one.reached === null ? one.state : `${formatNumber(one.reached, { locale, decimals: 1 })}%` }}</b>
              <i class="aims__way" :class="{ 'is-none': one.reached === null }" aria-hidden="true"><i :style="{ inlineSize: `${Math.min(100, Math.max(0, Number(one.reached ?? 0)))}%`, '--a': `var(--${one.hue}-a)`, '--b': `var(--${one.hue}-b)` }" /></i>
            </li>
          </ul>
        </Tile>
        <Tile v-else-if="aims.isLoading.value" :title="t('current.reached')" :wide="4" loading />
      </TileGrid>

      <TileGrid>
        <Tile v-for="course in courses" :key="course.key" :title="course.name" :period="course.currency" :wide="courses.length > 1 ? 6 : hasBeside ? 5 : 12" tint="violet">
          <Posts v-if="course.isKnown" :label="course.name" :items="course.points" :currency="course.currency" hue="violet" ends :feet="false" :height="300" />
          <NoteLine :notes="[tower.lines_are_of ? word('linesOf', { day: formatDate(tower.lines_are_of, locale) }) : null, ...course.gaps].filter(Boolean)" />
        </Tile>
        <Tile v-if="courses.length === 0 && hasBeside" :title="word('linesTitle')" :wide="5"><NothingYet :text="noLines" /></Tile>
        <Tile v-if="stages.length" :title="t('current.stages')" :wide="3" tint="aqua" to="/strategy/pipeline">
          <ul class="steps"><li v-for="one in stages" :key="one.key"><span>{{ one.name }}</span><i aria-hidden="true"><i :style="{ inlineSize: `${(one.share * 100).toFixed(2)}%` }" /></i><b class="num">{{ formatNumber(one.total, { locale }) }}</b></li></ul>
        </Tile>
        <Tile v-if="decisions.length" :class="{ single: Math.max(1, courses.length) % 2 === (stages.length ? 1 : 0) }" :title="t('current.decisions')" :wide="4" tint="amber" to="/strategy/decisions">
          <ol class="decide">
            <li v-for="one in decisions" :key="one.key" :style="{ '--a': `var(--${one.hue}-a)`, '--b': `var(--${one.hue}-b)` }"><component :is="opens(one.to) ? 'router-link' : 'span'" :to="opens(one.to) ?? undefined" dir="auto">{{ one.title }}</component><small>{{ one.state }}<bdi :class="{ 'is-dated': one.isDated }">{{ one.when }}</bdi></small></li>
          </ol>
        </Tile>
      </TileGrid>

      <AlertBanner v-if="lost.length > 0" tone="warning" :body="word('lost', { names: formatList(lost.map(({ name }) => name), locale) })"><template #actions><UiButton size="sm" @click="lost.forEach(({ its }) => its.load())">{{ t('app.retry') }}</UiButton></template></AlertBanner>
      <p v-if="courses.length === 0 && !hasBeside" class="calm"><UiIcon name="info" :size="18" /><span><b>{{ word('linesTitle') }}</b> {{ isolateFigures(noLines) }}</span></p>

      <TileGrid>
        <Tile v-if="watched.length" :title="t('current.watched')" :wide="calm.length + (isLong ? 0 : unknown.length) ? 6 : 12">
          <div class="matters matters--lines"><TowerCard v-for="one in watched" :key="one.card.key" :card="one.card" :asks="one.asks" line /></div>
        </Tile>
        <Tile v-if="calm.length || (unknown.length && !isLong)" :title="calm.length ? t('current.calm') : word('unknown')" :wide="watched.length ? 6 : 12">
          <div v-if="calm.length" class="matters matters--lines"><TowerCard v-for="one in calm" :key="one.card.key" :card="one.card" :asks="one.asks" line /></div>
          <section v-if="unknown.length && !isLong" class="unknown">
            <h3 v-if="calm.length">{{ word('unknown') }}</h3>
            <UnknownMatters :rows="unknown" />
          </section>
        </Tile>
        <!-- Many of them stand in columns across the page, or the piece beside them would be as tall and say nothing. -->
        <Tile v-if="isLong" :title="word('unknown')" :wide="12"><UnknownMatters :rows="unknown" /></Tile>
      </TileGrid>

      <div class="made">
        <p>{{ isolateFigures(about) }}</p>
        <UiButton size="sm" variant="ghost" :loading="read.isLoading.value" @click="workOutAgain">{{ word('again') }}</UiButton>
      </div>
    </div>
  </ResourceState>
</template>

<style scoped>
.tower-page { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.days { display: flex; justify-content: flex-end; margin-block-end: var(--space-2); }
.great__tells { margin: 0 0 var(--space-3); font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.great__way { overflow-x: auto; overflow-y: clip; }
/* Beside a longer list of what waits the threads stand in the middle of the room left to them. */
@media (min-width: 1100px) { .great__way { margin-block: auto; } }
@media (min-width: 900px) { .great__tells { margin-block-start: calc(-1 * var(--space-2)); } .great__way { overflow: visible; } }
.calm { display: flex; align-items: center; gap: var(--space-2); margin: 0; padding: var(--space-1) var(--space-3); color: var(--text-2); }
.calm b { font-weight: var(--weight-name); color: var(--text); }
.rosy { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-4); }
.rosy__score { font-size: var(--type-4); font-weight: var(--weight-lead); }
.rosy small { font-size: var(--type-0); color: var(--text-3); }
.rosy__parts, .aims, .steps, .decide { flex: 1 1 150px; display: grid; gap: var(--space-2); min-width: 0; margin: 0; padding: 0; list-style: none; font-size: var(--type-0); color: var(--text-2); }
.rosy__parts { grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); column-gap: var(--space-7); }
.rosy__parts li { display: flex; align-items: center; gap: var(--space-2); }
.rosy__parts i { flex: none; inline-size: 11px; block-size: 11px; border-radius: var(--corner-mark); background: linear-gradient(180deg, var(--a), var(--b)); }
.rosy__parts .is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 4px); box-shadow: inset 0 0 0 1px var(--hatch); }
.rosy__parts span { min-width: 0; line-height: var(--leading-head); }
.rosy__parts small { display: block; color: var(--text-3); }
.rosy__parts b { flex: none; margin-inline-start: auto; color: var(--text); font-size: var(--type-1); }
.is-quiet i { opacity: 0.35; }
.is-quiet, .is-quiet b { color: var(--text-3); }
.say { margin: calc(-1 * var(--space-2)) 0 var(--space-2); }
.say strong { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.pile { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.pile i { inline-size: 13px; block-size: 13px; border-radius: var(--corner-mark); background: linear-gradient(180deg, var(--a), var(--b)); box-shadow: inset 0 1.5px 0 -0.5px var(--shine); }
.aims { gap: var(--space-3); }
.aims li { display: grid; grid-template-columns: 1fr auto; gap: var(--space-1) var(--space-2); }
.aims span { line-height: var(--leading-head); overflow-wrap: anywhere; }
.aims small { display: block; color: var(--text-3); }
.aims b { color: var(--text); }
.aims__way { grid-column: 1 / -1; block-size: 13px; border-radius: var(--corner-inner); background: color-mix(in srgb, var(--text) 8%, transparent); }
.aims__way.is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 6px); }
.aims__way i { display: block; block-size: 100%; border-radius: var(--corner-inner); background: linear-gradient(180deg, var(--a), var(--b)); box-shadow: inset 0 2px 0 -0.5px var(--shine); }
.steps li { display: grid; grid-template-columns: minmax(5.5em, auto) minmax(0, 1fr) 2.2em; align-items: center; gap: var(--space-2); }
.steps { grid-template-columns: minmax(0, 1fr); }
.steps span { inline-size: 7.5em; line-height: var(--leading-head); }
.steps li > i { display: block; border-inline-start: 1.5px solid var(--rest-lit); }
.steps i i { display: block; block-size: 22px; border-start-end-radius: var(--corner-mark); border-end-end-radius: var(--corner-mark); background: var(--aqua-hue); }
.steps b { text-align: end; color: var(--text); font-size: var(--type-1); }
.decide { gap: 0; }
.decide li { position: relative; display: grid; gap: var(--space-1); padding-block: var(--space-2); padding-inline-start: var(--space-5); }
.decide li::before { content: ''; position: absolute; inset-inline-start: 0; inset-block-start: 11px; inline-size: 11px; block-size: 11px; border-radius: var(--corner-pill); background: linear-gradient(180deg, var(--a), var(--b)); }
.decide li:not(:last-child)::after { content: ''; position: absolute; inset-inline-start: 5px; inset-block: 25px -8px; inline-size: 1.5px; background: var(--line); }
.decide :is(a, li > span) { color: var(--text); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-head); text-decoration: none; overflow-wrap: anywhere; }
.decide a:hover { text-decoration: underline; }
.decide small { display: flex; justify-content: space-between; gap: var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.decide .is-dated { color: var(--watch); font-weight: var(--weight-name); }
@media (min-width: 1100px) { .wait { grid-column: span 3; } }
.matters { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 19rem), 1fr)); gap: var(--space-5) var(--space-6); }
/* Five of them stand in one line of a desk. */
@media (min-width: 1240px) { .matters--five { grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); } }
.matters--lines { grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr)); gap: var(--space-4) var(--space-5); }
.unknown h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-3); }
.matters + .unknown { margin-block-start: var(--space-6); }
.made { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); padding-inline: var(--space-2); }
.made p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.made > :last-child { margin-inline-start: auto; }
/* In two columns a tile with nothing beside it takes the row. */
@media (min-width: 720px) and (max-width: 1099px) { :is(.single, .wait) { grid-column: 1 / -1; } }
</style>
