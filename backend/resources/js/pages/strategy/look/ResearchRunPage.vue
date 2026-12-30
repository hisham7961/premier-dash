<script setup>
/*
 * One research. From its words to its finds leads: a bead for each search that was sent, each page that was read and everything that was found.
 * What may be done with it, or where its finds are, stands on the signal, and what it used of what it was allowed beside that. Then every search
 * with its words beside the sites that were read, and who asked for it.
 */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactGrid from '../../../components/legal/FactGrid.vue';
import GapsNote from '../../../components/strategy/GapsNote.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RunFlow from '../../../components/strategy/look/RunFlow.vue';
import SentWords from '../../../components/strategy/look/SentWords.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import WhoWorksOn from '../../../components/workforce/shared/WhoWorksOn.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { paidOf, whereOf } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useRoute } from 'vue-router';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const route = useRoute();
const id = computed((before) => route.params.run ?? before);
const run = useStrategyResource((ask) => ask(`/research/runs/${id.value}`), { also: () => id.value });
const one = computed(() => run.data.value?.data ?? null);
useWhileUnderWay(() => ['waiting', 'running'].includes(one.value?.state.code), () => run.load());

const word = (key, values) => t(`strategy.look.run.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const at = (value) => (value ? formatDateTime(value, locale.value) : null);

const acts = computed(() => {
    if (!auth.can('strategy.manage_watchlists')) return [];
    const { code } = one.value.state;

    return [
        ...(['paused', 'failed', 'stopped'].includes(code) ? [{ key: 'again', label: word('again'), main: true, said: word('goesOn') }] : []),
        ...(['waiting', 'running', 'paused'].includes(code) ? [{ key: 'stop', label: word('stop'), danger: true, body: word('stopNote'), said: word('stopped') }] : []),
    ];
});
const act = (key) => center.post(`/research/runs/${id.value}/${key}`, {});

const units = computed(() => Object.keys(one.value.limits).filter((unit) => ['searches', 'pages', 'sites', 'renders'].includes(unit)).map((unit) => {
    const isKnown = one.value.taken[unit] !== undefined || unit !== 'sites';

    return { key: unit, label: t(`strategy.look.units.${unit}`), value: isKnown ? word('of', { n: count(one.value.taken[unit] ?? 0), most: count(one.value.limits[unit]) }) : word('upTo', { most: count(one.value.limits[unit]) }), share: isKnown ? Math.min(100, ((one.value.taken[unit] ?? 0) / Math.max(1, one.value.limits[unit])) * 100) : null };
}));
const facts = computed(() => [
    { key: 'by', label: word('by'), value: one.value.asked_by?.name ?? t('strategy.look.research.askedByItself'), sentence: one.value.asked_by === null },
    { key: 'started', label: word('started'), value: at(one.value.started_at), sentence: true },
    { key: 'ended', label: word('ended'), value: at(one.value.ended_at), sentence: true },
    { key: 'stopped_by', label: word('stoppedBy'), value: one.value.stopped_by?.name },
    { key: 'words', label: word('words'), value: one.value.aim.words?.length ? one.value.aim.words.join(locale.value === 'ar' ? '، ' : ', ') : null },
    { key: 'countries', label: word('countries'), value: one.value.aim.countries?.length ? formatList(one.value.aim.countries.map((code) => countryName(code, locale.value)), locale.value) : null, sentence: true },
    { key: 'profile', label: word('profile'), value: one.value.profile_version === null ? null : word('version', { n: count(one.value.profile_version) }), sentence: true },
]);
const found = computed(() => one.value.found.filter(({ count: n }) => n > 0).map(({ strength, count: n }) => ({ key: strength.code, label: word('each', { what: said(strength, locale.value), n: count(n) }) })));

/** A bead for each step, search and page apart, and one for each find by how well it fits. */
const flow = computed(() => {
    const beads = (kinds) => one.value.steps_in_order.filter(({ kind }) => kinds(kind.code)).map(({ state }) => state.code);
    const [searches, pages] = [beads((code) => code === 'search'), beads((code) => code !== 'search')];
    const done = (some) => some.filter((state) => state === 'done').length;
    const part = (key, name, some) => ({ key, name: word(name), count: count(done(some)), of: done(some) < some.length ? word('of', { n: count(done(some)), most: count(some.length) }) : null, beads: some });
    const total = one.value.found.reduce((sum, { count: n }) => sum + n, 0);

    return [
        ...(searches.length > 0 ? [part('searches', 'sent', searches)] : []), ...(pages.length > 0 ? [part('pages', 'readPages', pages)] : []),
        { key: 'found', name: word('finds'), count: count(total), of: total > 0 ? formatList(found.value.map(({ label }) => label), locale.value) : null, beads: one.value.found.flatMap(({ strength, count: n }) => Array(Math.min(12, n)).fill(strength.code)) },
    ];
});
const isUnderWay = computed(() => ['waiting', 'running', 'paused'].includes(one.value.state.code));

/** What is so for nearly every step is said once, over them; a step says only what is its own. */
const cameTo = (step) => (step.state.code === 'done' ? null : said(step.state, locale.value));
const isSearch = ({ search }) => Boolean(search);
const sent = computed(() => {
    const some = one.value.steps_in_order.filter(isSearch);

    return some.length === 0 ? [] : [{ key: 'sent', name: null, notes: [], searches: some.map((step) => ({
        key: step.position, words: step.search.words, origin: step.search.origin, isAmiss: Boolean(step.reason),
        about: [
            [whereOf(step.search, locale.value), step.search.state.code === 'answered' ? tn('strategy.look.run.hits', step.search.hits.length, { n: count(step.search.hits.length) }) : said(step.came_to, locale.value), cameTo(step)].filter(Boolean).join('. '),
            said(step.reason, locale.value),
            step.search.cost ? word('paid', { sum: paidOf({ [step.search.currency]: step.search.cost }, locale.value) }) : null,
        ].filter(Boolean),
    })) }];
});
/** What was read, by what came of it: the pages that say the same stand together. */
const read = computed(() => {
    const some = new Map();
    for (const step of one.value.steps_in_order.filter((each) => !isSearch(each))) {
        const says = [...new Set([said(step.kind, locale.value), said(step.came_to, locale.value), cameTo(step), said(step.reason, locale.value)].filter(Boolean))];
        const key = says.join('. ');
        some.set(key, { key, says: says[1] ?? says[0], more: says.slice(2).join('. '), code: step.state.code, pages: [...(some.get(key)?.pages ?? []), { key: step.position, name: step.address ?? said(step.kind, locale.value) }] });
    }

    return [...some.values()];
});
const title = computed(() => t('strategy.look.research.one', { kind: said(one.value.kind, locale.value), day: formatDate(one.value.asked_on, locale.value) }));
</script>

<template>
  <RecordState page :resource="run" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="title">
      <WhoWorksOn kind="study" :which="one.id" />
      <Gripping form="step" :rows="[176, 176]" :wide="8">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('way')" :period="one.steps_over < one.steps ? word('steps', { over: count(one.steps_over), all: count(one.steps) }) : null" :wide="12" :grips="grips"><RunFlow :parts="flow" :label="word('way')" /></Tile></template>
        <template #beside="{ grips }">
          <Tile rank="signal" :title="found.length > 0 ? word('found') : word('next')" :wide="12" :grips="grips">
            <div class="next">
              <p class="next__state">{{ found.length > 0 && one.state.code === 'finished' ? formatList(found.map(({ label }) => label), locale) : said(one.state, locale) }}</p>
              <p v-if="one.reason">{{ said(one.reason, locale) }}</p>
              <p v-if="one.again_at">{{ isolateFigures(word('againAt', { when: at(one.again_at) })) }}</p>
              <p v-if="found.length === 0">{{ word(isUnderWay ? 'nothingYet' : 'nothingFound') }}</p>
              <OpenableLink v-else class="way" :to="{ path: '/strategy/finds', query: { run_id: String(one.id) } }">{{ word('toFinds') }}</OpenableLink>
              <DecisionBar :acts="acts" :act="act" @done="run.load()" />
            </div>
          </Tile>
        </template>
        <Tile :title="word('limits')" hue="sky" :wide="12">
          <dl class="limits"><div v-for="unit in units" :key="unit.key"><dt>{{ unit.label }}</dt><dd>{{ isolateFigures(unit.value) }}</dd><i v-if="unit.share !== null" aria-hidden="true"><i :style="{ inlineSize: `${unit.share}%` }" /></i></div><div><dt>{{ word('cost') }}</dt><dd>{{ isolateFigures(paidOf(one.cost, locale) ?? word('nothing')) }}</dd></div></dl>
        </Tile>
      </Gripping>
      <p v-if="one.is_exploratory" class="note">{{ t('strategy.look.exploratory') }}</p>
      <GapsNote v-if="one.is_exploratory && one.gaps.length > 0" :gaps="one.gaps" />

      <div class="steps">
        <CenterRegion v-if="sent.length > 0" :title="t('strategy.look.searches.title')"><SentWords :groups="sent" /></CenterRegion>
        <CenterRegion v-if="read.length > 0" :title="word('readTitle')">
          <ul class="read"><li v-for="some in read" :key="some.key"><h3><i :class="`is-${some.code}`" aria-hidden="true" />{{ isolateFigures(some.says) }}</h3><p v-if="some.more">{{ isolateFigures(some.more) }}</p><bdi v-for="page in some.pages" :key="page.key">{{ page.name }}</bdi></li></ul>
        </CenterRegion>
      </div>
      <CenterRegion :title="word('about')"><FactGrid :facts="facts" /></CenterRegion>
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.next { display: grid; gap: var(--space-2); justify-items: start; }
.next p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.next .next__state { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-2); font-weight: var(--weight-name); color: inherit; }
.limits { display: grid; gap: var(--space-2); margin: auto 0 0; }
.limits > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); font-size: var(--type-1); }
.limits dd { margin: 0; font-weight: var(--weight-figure); }
.limits > div > i { grid-column: 1 / -1; display: block; block-size: 9px; border-radius: var(--corner-mark); background: color-mix(in srgb, currentColor 16%, transparent); }
.limits i i { display: block; block-size: 100%; border-radius: inherit; background: currentColor; }
.steps { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.steps > :deep(*) { min-inline-size: 0; margin: 0; }
@media (min-width: 1240px) { .steps:has(> :nth-child(2)) { grid-template-columns: minmax(0, 8fr) minmax(0, 4fr); } }
.read { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.read li { display: grid; justify-items: start; gap: var(--space-1); font-size: var(--type-2); line-height: var(--leading-read); }
.read h3 { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.read p { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.read bdi { overflow-wrap: anywhere; }
.read i { inline-size: 14px; block-size: 14px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--amber-hue) 0 3px, transparent 3px 6px); box-shadow: inset 0 0 0 1.5px var(--amber-hue); }
.read .is-done { background: linear-gradient(var(--sky-lit), var(--sky-deep)); box-shadow: none; }
</style>
