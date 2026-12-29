<script setup>
/*
 * The control tower of one company: what waits for this reader beside the sales of these days, and the four questions the
 * center answers as four wide panels. In each what presses first leads with its figure and the others are lines beside it;
 * one that is well is quiet. What nothing is known of is named under its question and never drawn as calm.
 */
import { computed, ref } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import Course from '../../charts/Course.vue';
import Rose from '../../current/Rose.vue';
import Legend from '../../marks/Legend.vue';
import PageComing from '../../layout/PageComing.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import NoteLine from '../../ui/NoteLine.vue';
import Weave from '../../current/Weave.vue';
import CenterRegion from '../CenterRegion.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableName from '../../OpenableName.vue';
import ResourceState from '../../ResourceState.vue';
import TowerCard from '../TowerCard.vue';
import UiButton from '../../UiButton.vue';
import WaitingList from './WaitingList.vue';
import { cardsOf, lineOf } from '../../../lib/strategy/office.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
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
const questions = computed(() => tower.value.questions.map(({ key, name, cards }) => {
    const { known, unknown } = cardsOf(cards);

    return {
        key, name: sentenceOf(name, locale.value), known,
        unknown: unknown.map((card) => ({ key: card.key, name: sentenceOf(card.title, locale.value), to: card.link, says: sentenceOf(card.said, locale.value) })),
    };
}));
/** The day the tower is of is said under it, and another only by whatever is older. */
provideUsual(() => (tower.value?.questions ?? []).flatMap(({ cards }) => cards.map((card) => ({ as_of: card.as_of }))), () => tower.value?.days.to ?? null);

/* The tower as threads: a card a thread, from the question it answers to how it stands. A question has no colour: only an answer has. */
const STANDS = [['act', 'coral'], ['watch', 'amber'], ['plain', 'sky'], ['good', 'teal'], ['unknown', 'graphite']];
const states = computed(() => STANDS.map(([key, hue]) => ({ key, hue, name: t(`current.states.${key}`), isUnsure: key === 'unknown' })));
const groups = computed(() => (tower.value?.questions ?? []).map(({ key, name, cards }) => ({
    key, name: sentenceOf(name, locale.value), hue: 'graphite',
    rows: cards.map((card) => ({ key: card.key, name: sentenceOf(card.title, locale.value), held: card.count === null || card.count === undefined || (card.count === 0 && card.state === 'unknown') ? null : formatNumber(card.count, { locale: locale.value }), to: card.link, state: STANDS.some(([one]) => one === card.state) ? card.state : 'unknown', says: isolateFigures(sentenceOf(card.said, locale.value) ?? '') })),
})));
const threads = computed(() => groups.value.reduce((sum, { rows }) => sum + rows.length, 0));

/* A question nothing was reported to has no thread, and that is said where the threads are. */
const silent = computed(() => groups.value.filter(({ rows }) => rows.length === 0).map(({ name }) => name));

/* What the threads come to, counted from the cards the server sent. */
const heldBy = (state) => formatNumber(groups.value.reduce((sum, { rows }) => sum + rows.filter((one) => one.state === state).length, 0), { locale: locale.value });
const tells = computed(() => t('current.pressing', { act: heldBy('act'), watch: heldBy('watch'), n: formatNumber(threads.value, { locale: locale.value }) }));

/* What other parts of the center say in their own answers. A part that is closed to this reader leaves its place out. */
const opens = useOpenable();
const health = useStrategyResource((ask) => ask('/strategic-health'));
const score = computed(() => health.data.value?.data ?? null);
const petals = computed(() => (score.value?.score?.parts ?? []).map((part) => ({ key: part.key, name: sentenceOf(score.value.names?.[part.key], locale.value) ?? part.key, weight: part.weight, value: part.value, why: sentenceOf(part.missing, locale.value) })));
const PETAL = ['teal', 'violet', 'azure', 'amber', 'orchid', 'sky', 'coral'];
const nearPart = ref(null);
const guard = useStrategyResource((ask) => ask('/guard'));
const GRAVE = [['critical', 'coral'], ['high', 'amber'], ['medium', 'petrol'], ['low', 'graphite']];
const cases = computed(() => { const open = guard.data.value?.data?.open; return open ? GRAVE.map(([key, hue]) => ({ key, hue, name: t(`strategy.parts.severity.${key}`), value: open[key] ?? 0 })) : []; });
const allCases = computed(() => cases.value.reduce((sum, { value }) => sum + value, 0));
const board = useStrategyResource((ask) => ask('/opportunities/board'));
const stages = computed(() => { const rows = (board.data.value?.data ?? []).filter(({ total }) => total > 0); const top = Math.max(1, ...rows.map(({ total }) => total)); return rows.map((one) => ({ key: one.stage.value, name: sentenceOf(one.stage.label, locale.value), total: one.total, share: one.total / top })); });
const aims = useStrategyResource((ask) => ask('/objectives'));
const AIM = { on_track: 'teal', ahead: 'aqua', reached: 'aqua', behind: 'coral', not_known: 'graphite' };
const lines = computed(() => (aims.data.value?.data ?? []).flatMap(({ scorecard }) => scorecard?.lines ?? []).slice(0, 5).map((one) => ({ key: one.key, name: one.name, state: sentenceOf(one.state.label, locale.value), hue: AIM[one.state.value] ?? 'sky', reached: one.reached_percent?.value ?? null })));
const board7 = useStrategyResource((ask) => ask('/decisions'));
const decisions = computed(() => (board7.data.value?.data ?? []).slice(0, 5).map((one) => ({ key: one.id, title: one.title?.[locale.value] ?? one.title?.en, state: sentenceOf(one.state_name, locale.value), when: one.decide_by ? formatDate(one.decide_by, locale.value) : t('current.noDay'), isDated: Boolean(one.decide_by), hue: GRAVE.find(([key]) => key === one.severity)?.[1] ?? 'mute', to: one.link })));

/* The books day by day, as the tower sent them. A day it does not know is a gap, and the sentence for it stands beneath. */
const courses = computed(() => (tower.value?.lines ?? []).flatMap((line) => line.lines.map((one, n) => {
    const read_ = lineOf(one.points, line.grain, t, locale.value);

    return {
        key: `${line.id}-${n}`, name: [sentenceOf(line.title, locale.value), one.name].filter(Boolean).join(', '), isKnown: read_.isKnown, currency: read_.currency,
        points: read_.points.map(({ bucket }, at) => ({ key: bucket, name: formatDate(bucket, locale.value), short: at % Math.ceil(read_.points.length / 8) === 0 ? formatNumber(Number(bucket.slice(8, 10)), { locale: locale.value }) : '' })),
        values: read_.points.map(({ value }) => value),
        gaps: read_.gaps.map(({ count, days, why }) => tn('strategy.office.brief.gap', count, { n: formatNumber(count, { locale: locale.value }), days, why })),
    };
})));
const short = (value) => (value === null || value === undefined ? t('metric.unavailable') : formatDecimal(String(value), { compact: true, decimals: 0, locale: locale.value }));
const about = computed(() => word('madeAt', { at: formatDateTime(tower.value.made_at, locale.value), days: daysOf({ start: tower.value.days.from, end: tower.value.days.to }, locale.value) }));
</script>

<template>
  <ResourceState :resource="read" :rows="8">
    <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :wide="9" :reach="0" :rows="[260, 200]" @retry="again" /></template>
    <div v-if="tower" class="tower-page">
      <AlertBanner v-if="tower.parts_failed > 0" tone="warning" :body="tn('strategy.office.tower.failed', tower.parts_failed)" />

      <TileGrid>
        <Tile class="great" rank="lead" :title="t('current.pressures')" :wide="9">
          <template #acts><slot name="days" /></template>
          <p v-if="threads > 0" class="great__tells">{{ isolateFigures(tells) }}</p>
          <div class="great__way"><Weave :label="t('current.pressuresNote')" :groups="groups" :states="states" /></div>
          <p v-if="silent.length > 0" class="great__silent"><template v-if="threads > 0">{{ isolateFigures(silent.join(' ')) }} </template>{{ word('nothing') }}</p>
        </Tile>
        <WaitingList class="wait" :waiting="tower.waiting" />
      </TileGrid>

      <TileGrid>
        <Tile v-if="petals.length" :title="t('current.score')" :period="t('current.scoreNow')" :wide="5" to="/strategy/health">
          <div class="rosy">
            <Rose v-model:near="nearPart" :label="t('current.score')" :parts="petals" :hues="PETAL" :size="206"><b class="num rosy__score">{{ score.score.value === null ? '—' : formatNumber(score.score.value, { locale, decimals: 1 }) }}</b><small>/ 100</small></Rose>
            <ul class="rosy__parts">
              <li v-for="(part, n) in petals" :key="part.key" :class="{ 'is-quiet': nearPart !== null && nearPart !== part.key }" :title="part.why" @pointerenter="nearPart = part.key" @pointerleave="nearPart = null"><i :class="{ 'is-none': part.value === null }" :style="{ '--a': `var(--${PETAL[n % 7]}-a)`, '--b': `var(--${PETAL[n % 7]}-b)` }" /><span>{{ part.name }}</span><b class="num">{{ part.value === null ? t('current.states.unknown') : formatNumber(part.value, { locale, decimals: 0 }) }}</b></li>
            </ul>
          </div>
        </Tile>
        <Tile v-else-if="health.isLoading.value" :title="t('current.score')" :wide="5" loading />
        <Tile v-if="allCases > 0" :title="t('current.openCases')" :wide="3" to="/strategy/incidents">
          <p class="say"><strong class="num">{{ formatNumber(allCases, { locale }) }}</strong></p>
          <div class="pile" aria-hidden="true"><template v-for="one in cases" :key="one.key"><i v-for="n in Math.min(120, one.value)" :key="n" :style="{ '--a': `var(--${one.hue}-a)`, '--b': `var(--${one.hue}-b)` }" /></template></div>
          <Legend class="grave" :items="cases" kind="count" />
        </Tile>
        <Tile v-else-if="guard.isLoading.value" :title="t('current.openCases')" :wide="3" loading />
        <Tile v-if="lines.length" :title="t('current.reached')" :wide="4" to="/strategy/objectives">
          <ul class="aims">
            <li v-for="one in lines" :key="one.key">
              <span dir="auto">{{ one.name }}</span><b class="num">{{ one.reached === null ? one.state : `${formatNumber(one.reached, { locale, decimals: 1 })}%` }}</b>
              <i class="aims__way" :class="{ 'is-none': one.reached === null }" aria-hidden="true"><i :style="{ inlineSize: `${Math.min(100, Math.max(0, Number(one.reached ?? 0)))}%`, '--a': `var(--${one.hue}-a)`, '--b': `var(--${one.hue}-b)` }" /></i>
            </li>
          </ul>
        </Tile>
        <Tile v-else-if="aims.isLoading.value" :title="t('current.reached')" :wide="4" loading />
      </TileGrid>

      <TileGrid>
        <Tile v-for="course in courses" :key="course.key" :title="course.name" :period="course.currency" :wide="courses.length > 1 ? 6 : 5">
          <Course v-if="course.isKnown" :label="course.name" :steps="course.points" :lines="[{ key: 'line', name: t('current.daily'), values: course.values }]" :currency="course.currency" hue="sky" area shape="soft" :height="300" />
          <NoteLine :notes="[tower.lines_are_of ? word('linesOf', { day: formatDate(tower.lines_are_of, locale) }) : null, ...course.gaps].filter(Boolean)" />
        </Tile>
        <Tile v-if="courses.length === 0" :title="word('linesTitle')" :wide="5"><NothingYet :text="word('noLines')" /></Tile>
        <Tile v-if="stages.length" :title="t('current.stages')" :wide="3" to="/strategy/pipeline">
          <ul class="steps"><li v-for="one in stages" :key="one.key"><span>{{ one.name }}</span><i><i :style="{ inlineSize: `${one.share * 100}%` }" /></i><b class="num">{{ formatNumber(one.total, { locale }) }}</b></li></ul>
        </Tile>
        <Tile v-if="decisions.length" :title="t('current.decisions')" :wide="4" to="/strategy/decisions">
          <ol class="decide">
            <li v-for="one in decisions" :key="one.key" :style="{ '--a': `var(--${one.hue}-a)`, '--b': `var(--${one.hue}-b)` }"><component :is="opens(one.to) ? 'router-link' : 'span'" :to="opens(one.to) ?? undefined" dir="auto">{{ one.title }}</component><small>{{ one.state }}<bdi :class="{ 'is-dated': one.isDated }">{{ one.when }}</bdi></small></li>
          </ol>
        </Tile>
      </TileGrid>

      <!-- The threads again, each with what the server says of it: for whoever wants to read them, and shut until then. -->
      <FoldedPart v-if="threads > 0" :label="t('current.inWords')" :says="isolateFigures(tells)">
      <div class="questions">
        <CenterRegion v-for="one in questions" :key="one.key" :title="one.name">
          <NothingYet v-if="one.known.length + one.unknown.length === 0" :text="word('nothing')" />
          <div v-if="one.known.length > 0" class="matters"><div>
            <TowerCard v-for="card in one.known" :key="card.key" :card="card" />
          </div></div>
          <section v-if="one.unknown.length > 0" class="unknown">
            <h3>{{ word('unknown') }}</h3>
            <ul>
              <li v-for="card in one.unknown" :key="card.key"><OpenableName :to="card.to">{{ card.name }}</OpenableName><span v-if="card.says">{{ isolateFigures(card.says) }}</span></li>
            </ul>
          </section>
        </CenterRegion>
      </div>
      </FoldedPart>

      <div class="made">
        <p>{{ isolateFigures(about) }}</p>
        <UiButton size="sm" variant="ghost" :loading="read.isLoading.value" @click="workOutAgain">{{ word('again') }}</UiButton>
      </div>
    </div>
  </ResourceState>
</template>

<style scoped>
.tower-page, .questions { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.great__tells { margin: calc(-1 * var(--space-2)) 0 var(--space-3); font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.great__silent { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 899px) { .great__tells { margin-block-start: var(--space-3); } }
.great__way { overflow-x: auto; overflow-y: clip; }
@media (min-width: 900px) { .great__way { overflow: visible; } }
.rosy { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-4); }
.rosy__score { font-size: var(--type-4); font-weight: var(--weight-lead); }
.rosy small { font-size: var(--type-0); color: var(--text-3); }
.rosy__parts, .aims, .steps, .decide { flex: 1 1 150px; display: grid; gap: var(--space-2); min-width: 0; margin: 0; padding: 0; list-style: none; font-size: var(--type-0); color: var(--text-2); }
.rosy__parts li { display: flex; align-items: center; gap: var(--space-2); transition: opacity var(--time-base); }
.rosy__parts i { flex: none; inline-size: 11px; block-size: 11px; border-radius: var(--corner-mark); background: linear-gradient(180deg, var(--a), var(--b)); }
.rosy__parts .is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 4px); box-shadow: inset 0 0 0 1px var(--hatch); }
.rosy__parts span { min-width: 0; line-height: var(--leading-head); }
.rosy__parts b { flex: none; margin-inline-start: auto; color: var(--text); font-size: var(--type-1); }
.is-quiet { opacity: 0.35; }
.say { margin: calc(-1 * var(--space-2)) 0 var(--space-2); }
.say strong { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.pile { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.pile i { inline-size: 13px; block-size: 13px; border-radius: var(--corner-mark); background: linear-gradient(180deg, var(--a), var(--b)); box-shadow: inset 0 1.5px 0 -0.5px var(--shine); }
.aims { gap: var(--space-3); }
.aims li { display: grid; grid-template-columns: 1fr auto; gap: var(--space-1) var(--space-2); }
.aims span { min-width: 0; line-height: var(--leading-body); text-align: start; overflow-wrap: anywhere; }
.aims b { color: var(--text); }
.aims__way { grid-column: 1 / -1; block-size: 13px; border-radius: var(--corner-inner); background: color-mix(in srgb, var(--text) 8%, transparent); }
.aims__way.is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 6px); }
.aims__way i { display: block; block-size: 100%; border-radius: var(--corner-inner); background: linear-gradient(180deg, var(--a), var(--b)); box-shadow: inset 0 2px 0 -0.5px var(--shine); }
/* From nought, in true proportion: the figure stands at the end of the row, so no bar has to be longer than it is to hold it. */
.steps li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); }
.steps span { min-width: 0; line-height: var(--leading-head); }
.steps b { order: 1; color: var(--text); font-size: var(--type-2); }
.steps li > i { order: 2; grid-column: 1 / -1; block-size: 14px; border-radius: var(--corner-inner); background: color-mix(in srgb, var(--text) 8%, transparent); }
.steps i i { display: block; block-size: 100%; border-radius: var(--corner-inner); background: linear-gradient(180deg, var(--aqua-a), var(--teal-b)); }
.decide { gap: 0; }
.decide li { position: relative; display: grid; gap: var(--space-1); padding-block: var(--space-2); padding-inline-start: var(--space-5); }
.decide li::before { content: ''; position: absolute; inset-inline-start: 0; inset-block-start: 11px; inline-size: 11px; block-size: 11px; border-radius: var(--corner-pill); background: linear-gradient(180deg, var(--a), var(--b)); }
.decide li:not(:last-child)::after { content: ''; position: absolute; inset-inline-start: 5px; inset-block: 25px -8px; inline-size: 1.5px; background: var(--line); }
.decide :is(a, li > span) { color: var(--text); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); text-decoration: none; text-align: start; overflow-wrap: anywhere; }
.decide a:hover { text-decoration: underline; }
.decide small { display: flex; justify-content: space-between; gap: var(--space-2); font-size: var(--type-0); color: var(--text-3); }
.decide .is-dated { color: var(--watch); font-weight: var(--weight-name); }
@media (min-width: 1100px) { .wait { grid-column: span 3; } }
.matters { container-type: inline-size; }
.matters > div { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4) var(--space-5); }
@container (min-width: 30rem) { .matters > div { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.unknown h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-3); }
.unknown ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.unknown li { display: grid; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.unknown li > :first-child { justify-self: start; font-size: var(--type-2); color: var(--text-2); }
.matters + .unknown { margin-block-start: var(--space-6); }
.made { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); padding-inline: var(--space-2); }
.made p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.made > :last-child { margin-inline-start: auto; }
/* The longest question stands beside two; the last one lies beneath them with its matters next to each other. */
@media (min-width: 1100px) {
    .questions { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .questions > :first-child:nth-last-child(4) { grid-row: span 2; }
    .questions > :nth-child(4) { grid-column: 1 / -1; }
}
@container (min-width: 60rem) { .matters > div { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
</style>
