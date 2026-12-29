<script setup>
/* The three papers a group's reports rest on, each with the version in force, or what is missing until one is approved. */
import { computed } from 'vue';
import Tile from '../layout/Tile.vue';
import { asWritten } from '../../lib/bilingual.js';
import { GOVERNS } from '../../lib/consolidation.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const { id, group } = useGroup();
const word = (key, params) => t(`consolidation.overview.${key}`, params);

const papers = computed(() => Object.entries(GOVERNS).map(([kind, what]) => {
    const paper = group.value.governs[what];

    return {
        key: kind,
        name: t(`consolidation.tabs.${kind}`),
        to: `/finance/consolidation/${id.value}/${kind}`,
        version: paper ? formatNumber(paper.number, { locale: locale.value }) : null,
        says: paper ? word('inForceSince', { from: formatDate(paper.effective_from, locale.value), name: asWritten(paper.decided_by) }) : word(`none.${kind}`),
    };
}));
</script>

<template>
  <Tile :title="word('governs')" :wide="12">
    <ul class="papers">
      <li v-for="paper in papers" :key="paper.key">
        <router-link :to="paper.to"><span class="papers__version big" :class="{ 'papers__version--none': paper.version === null }"><span class="sr-only">{{ word('versionWord') }}</span>{{ paper.version ?? '–' }}</span><span class="papers__name"><b>{{ paper.name }}</b><small>{{ paper.says }}</small></span></router-link>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
/* The three papers share the height of the piece between them. */
ul.papers { display: grid; flex: 1 1 auto; grid-auto-rows: 1fr; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.papers a { display: flex; align-items: center; gap: var(--space-4); min-block-size: 56px; color: inherit; text-decoration: none; }
.papers a:hover b { text-decoration: underline; text-underline-offset: 4px; }
.papers__version { flex: none; display: grid; place-items: center; inline-size: 52px; block-size: 52px; border-radius: var(--corner-small); background: var(--violet-fill); color: var(--violet-on); font-size: var(--type-4); font-weight: var(--weight-lead); }
.papers li:nth-child(1) .papers__version { background: var(--azure-fill); color: var(--azure-on); }
.papers li:nth-child(3) .papers__version { background: var(--aqua-fill); color: var(--aqua-on); }
.papers li .papers__version--none { background: none; box-shadow: inset 0 0 0 2px var(--edge); color: var(--text-3); }
.papers__name { display: grid; min-inline-size: 0; line-height: var(--leading-head); }
.papers__name b { font-size: var(--type-2); font-weight: var(--weight-name); }
.papers__name small { font-size: var(--type-1); color: var(--text-3); }
</style>
