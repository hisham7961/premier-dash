<script setup>
/* The weights behind the scores of the tower: what counts how much, who changed it and why, and other weights to be approved. */
import { computed } from 'vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Split from '../../../components/marks/Split.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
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
const mayPropose = computed(() => useAuthStore().can('strategy.administer'));
const dialog = useDialog(() => read.load());

const HUES = ['violet', 'azure', 'teal', 'amber', 'orchid', 'sky', 'coral', 'graphite'];
const shares = (one) => one.parts.map((part, at) => ({ key: part.key, name: inLocale(part, 'name', locale.value), value: String(part.weight), hue: HUES[at % HUES.length], said: word('partWeight', { part: inLocale(part, 'name', locale.value), weight: part.weight }) }));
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
  <ResourceState v-if="read.data.value === null" :resource="read" page />
  <EnterprisePage v-else :title="word('pages.weights')" :subtitle="word('weightsSay')">
    <StateBlock v-if="scores.length === 0" state="empty" :title="word('noScores')" />
    <TileGrid v-else>
      <Tile v-for="(one, at) in scores" :key="one.key" :title="inLocale(one, 'name', locale)" :rank="at === 0 ? 'lead' : null" :wide="at === 0 || (at === scores.length - 1 && at % 2 === 1) ? 12 : 6" class="score">
        <template v-if="mayPropose && one.proposal === null" #acts><UiButton size="sm" variant="secondary" @click="propose(one)">{{ word('propose') }}</UiButton></template>
        <div v-if="one.proposal" class="score__waits on-signal">
          <span>{{ word('waits', { by: one.proposal.by ?? word('somebody') }) }}</span>
          <OpenableLink v-if="one.proposal.approval_id" :to="`${requestAt(one.proposal.approval_id)}?entity=${scope.id}`">{{ word('openRequest') }}</OpenableLink>
        </div>
        <!-- What counts how much is a whole and its parts: the band shows it, the names under it say it. -->
        <Split class="score__band" :parts="shares(one)" :label="inLocale(one, 'name', locale)" :height="at === 0 ? 112 : 64" />
        <ul class="score__parts"><li v-for="part in shares(one)" :key="part.key" :class="`hue-${part.hue}`"><i aria-hidden="true" />{{ part.said }}</li></ul>
        <p class="quiet">{{ word('version', { version: one.version }) }}. {{ word('least', { percent: `${one.least_coverage}%` }) }}</p>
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
.quiet { max-inline-size: 90ch; margin: 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
</style>
