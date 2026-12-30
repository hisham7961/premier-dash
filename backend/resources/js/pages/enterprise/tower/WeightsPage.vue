<script setup>
/*
 * The weights behind the scores of the tower: what counts how much, who changed it and why, and other weights to be approved.
 *
 * What makes the health of a company is weighed otherwise for each kind of company, out of the same areas: those lie under each
 * other on the piece that leads, an area in one colour through all of them. A score of parts of its own has a piece of its own.
 */
import { computed } from 'vue';
import AsTable from '../../../components/enterprise/AsTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Split from '../../../components/marks/Split.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import WaitingOpening from '../../../components/enterprise/opening/WaitingOpening.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { strategy } from '../../../api/strategy.js';
import { requestAt } from '../../../lib/strategy/board.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.tower.${key}`, values);
const { scope } = useEnterpriseView();
/** They are kept where all scores of a company are, so they are read and proposed there. */
const read = useEnterpriseResource((ask, signal) => strategy.get(scope.value, '/score-models', {}, signal));
const scores = computed(() => (read.data.value?.data ?? []).filter(({ key }) => key.startsWith('tower.')));
/** What comes is waited for in its own shape. */
const isWaiting = computed(() => read.data.value === null && ['idle', 'loading'].includes(read.state.value));
const mayPropose = computed(() => useAuthStore().can('strategy.administer'));
const dialog = useDialog(() => read.load());

const KINDS = 'tower.health.';
const HUES = ['violet', 'azure', 'teal', 'amber', 'orchid', 'sky', 'coral', 'graphite'];
const kinds = computed(() => { const many = scores.value.filter(({ key }) => key.startsWith(KINDS)); return many.length > 1 ? many : []; });
const others = computed(() => scores.value.filter((one) => !kinds.value.includes(one)));
/** The areas in the order of the score that has most of them, so that one keeps its colour and its place from kind to kind. */
const areas = computed(() => {
    const found = new Map();
    [...kinds.value].sort((a, b) => b.parts.length - a.parts.length).forEach(({ parts }) => parts.forEach((part) => found.has(part.key) || found.set(part.key, inLocale(part, 'name', locale.value))));

    return [...found].map(([key, name], at) => ({ key, name, hue: HUES[at % HUES.length] }));
});
const inOrder = (one) => (kinds.value.includes(one) ? areas.value.flatMap(({ key }) => one.parts.filter((part) => part.key === key)) : one.parts);
const hueOf = (one, part, at) => (kinds.value.includes(one) ? areas.value.find(({ key }) => key === part.key).hue : HUES[at % HUES.length]);
const standing = (one) => `${word('version', { version: one.version })}. ${word('least', { percent: `${one.least_coverage}%` })}`;
/** What every kind says alike is said once under them. */
const alike = computed(() => (new Set(kinds.value.map(standing)).size === 1 ? standing(kinds.value[0]) : null));
const table = computed(() => ({
    columns: [{ key: 'name', label: word('kind') }, ...areas.value.map(({ key, name }) => ({ key, label: name })), { key: 'least', label: word('coverage') }],
    rows: kinds.value.map((one) => ({ id: one.key, name: inLocale(one, 'name', locale.value), least: `${one.least_coverage}%`, ...Object.fromEntries(one.parts.map(({ key, weight }) => [key, String(weight)])) })),
}));
const shares = (one) => inOrder(one).map((part, at) => ({ key: part.key, name: inLocale(part, 'name', locale.value), value: String(part.weight), hue: hueOf(one, part, at), said: word('partWeight', { part: inLocale(part, 'name', locale.value), weight: part.weight }) }));
/** The first where nothing leads over it, and the last of an odd number, lie across the page. */
const isAcross = (at) => { const first = kinds.value.length === 0 ? 1 : 0; return at < first || (at === others.value.length - 1 && (at - first) % 2 === 0); };
const changes = (one) => one.history.map((its) => word('changed', { version: its.version, by: its.by ?? word('somebody'), when: formatDate(its.since, locale.value), why: its.because }));
const propose = (one) => dialog.ask({
    title: word('propose'), action: word('propose'), body: word('proposeMeans'), said: word('proposed'),
    held: { ...Object.fromEntries(one.parts.map(({ key, weight }) => [`w:${key}`, weight])), least_coverage: one.least_coverage },
    fields: [
        ...one.parts.map((part) => ({ key: `w:${part.key}`, type: 'number', label: inLocale(part, 'name', locale.value), required: true })),
        { key: 'least_coverage', type: 'number', label: word('leastField'), required: true }, { key: 'because', type: 'long', label: word('why'), required: true, wide: true },
    ],
    send: (body) => strategy.draft(scope.value.id, `score-models/${one.key}/proposals`, {
        weights: Object.fromEntries(one.parts.map(({ key }) => [key, body[`w:${key}`]])), least_coverage: body.least_coverage, because: body.because,
    }),
});
</script>

<template>
  <EnterprisePage v-if="isWaiting" :title="word('pages.weights')" :subtitle="word('weightsSay')"><WaitingOpening pair /></EnterprisePage>
  <ResourceState v-else-if="read.data.value === null" :resource="read" page />
  <EnterprisePage v-else :title="word('pages.weights')" :subtitle="word('weightsSay')">
    <StateBlock v-if="scores.length === 0" state="empty" :title="word('noScores')" />
    <TileGrid v-else>
      <Tile v-if="kinds.length > 0" rank="lead" :title="word('kinds')" :wide="12">
        <ul class="kinds__keys"><li v-for="one in areas" :key="one.key" :class="`hue-${one.hue}`"><i aria-hidden="true" />{{ one.name }}</li></ul>
        <ol class="kinds">
          <li v-for="one in kinds" :key="one.key">
            <h3 class="kinds__name">{{ inLocale(one, 'name', locale) }}</h3>
            <Split class="score__band kinds__band" :parts="shares(one)" :label="inLocale(one, 'name', locale)" :height="52" />
            <UiButton v-if="mayPropose && one.proposal === null" class="kinds__act" size="sm" variant="secondary" :aria-label="`${word('propose')}: ${inLocale(one, 'name', locale)}`" @click="propose(one)">{{ word('propose') }}</UiButton>
            <div v-if="one.proposal" class="score__waits kinds__more on-signal">
              <span>{{ word('waits', { by: one.proposal.by ?? word('somebody') }) }}</span>
              <OpenableLink v-if="one.proposal.approval_id" :to="`${requestAt(one.proposal.approval_id)}?entity=${scope.id}`">{{ word('openRequest') }}</OpenableLink>
            </div>
            <p v-if="!alike" class="quiet kinds__more">{{ standing(one) }}</p>
            <p v-for="line in changes(one)" :key="line" class="quiet kinds__more">{{ line }}</p>
          </li>
        </ol>
        <p v-if="alike" class="quiet">{{ alike }}</p>
        <AsTable :columns="table.columns" :rows="table.rows" />
      </Tile>
      <Tile v-for="(one, at) in others" :key="one.key" :title="inLocale(one, 'name', locale)" :rank="kinds.length === 0 && at === 0 ? 'lead' : null" :wide="isAcross(at) ? 12 : 6" class="score">
        <template v-if="mayPropose && one.proposal === null" #acts><UiButton size="sm" variant="secondary" @click="propose(one)">{{ word('propose') }}</UiButton></template>
        <div v-if="one.proposal" class="score__waits on-signal">
          <span>{{ word('waits', { by: one.proposal.by ?? word('somebody') }) }}</span>
          <OpenableLink v-if="one.proposal.approval_id" :to="`${requestAt(one.proposal.approval_id)}?entity=${scope.id}`">{{ word('openRequest') }}</OpenableLink>
        </div>
        <!-- What counts how much is a whole and its parts: the band shows it, the names under it say it. -->
        <Split class="score__band" :parts="shares(one)" :label="inLocale(one, 'name', locale)" :height="kinds.length === 0 && at === 0 ? 112 : 64" />
        <ul class="score__parts"><li v-for="part in shares(one)" :key="part.key" :class="`hue-${part.hue}`"><i aria-hidden="true" />{{ part.said }}</li></ul>
        <p class="quiet">{{ standing(one) }}</p>
        <p v-for="line in changes(one)" :key="line" class="quiet">{{ line }}</p>
      </Tile>
    </TileGrid>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
/* The band's own names are said under it with their weights, and once. */
.score__band :deep(.split__names) { display: none; }
.score__band { margin-block: var(--space-2) var(--space-4); }
.score__parts { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 190px), 1fr)); gap: var(--space-2) var(--space-4); margin: 0 0 var(--space-4); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.score__parts li { display: flex; align-items: baseline; gap: var(--space-2); }
.score__parts i { flex: none; inline-size: 10px; block-size: 10px; border-radius: var(--corner-mark); background: var(--hue); }
.score__waits { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-4); margin-block-end: var(--space-3); padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--signal); color: var(--on-signal); font-size: var(--type-1); line-height: var(--leading-body); }
.score__waits :deep(a) { display: inline-flex; align-items: center; min-block-size: 36px; color: inherit; font-weight: var(--weight-name); }
.kinds__keys { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0 0 var(--space-4); padding: 0; list-style: none; color: var(--text-2); font-size: var(--type-1); }
.kinds__keys li { display: flex; align-items: center; gap: var(--space-2); }
.kinds__keys i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); background: var(--hue); }
.kinds { display: grid; grid-template-columns: fit-content(15rem) minmax(0, 1fr) auto; gap: var(--space-3) var(--space-4); margin: 0 0 var(--space-4); padding: 0; list-style: none; }
.kinds > li { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; gap: var(--space-2) var(--space-4); align-items: center; }
.kinds__name { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.kinds .kinds__band { margin: 0; }
.kinds__more { grid-column: 2 / -1; margin-block: 0; }
@media (max-width: 760px) {
    .kinds { grid-template-columns: minmax(0, 1fr) auto; row-gap: var(--space-5); }
    .kinds__band, .kinds .kinds__more { grid-column: 1 / -1; }
    .kinds__band { grid-row: 2; }
}
.quiet { max-inline-size: 90ch; margin: 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
</style>
