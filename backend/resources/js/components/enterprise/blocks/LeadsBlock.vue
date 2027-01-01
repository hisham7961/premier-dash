<script setup>
/* What somebody can do from here. An act is judged on the page it leads to; one whose page is not this reader's is left out. */
import { computed } from 'vue';
import NothingYet from '../../legal/NothingYet.vue';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, locale } = useI18n();
const opens = useOpenable();
const leads = computed(() => props.block.leads.filter(({ link }) => opens(link)));
</script>

<template>
  <ul v-if="leads.length > 0" class="leads" :class="{ 'leads--one': leads.length === 1 }">
    <li v-for="lead in leads" :key="lead.key">
      <router-link :to="lead.link" class="lead"><span class="lead__title">{{ sentenceOf(lead.title, locale) }}</span><span v-if="lead.says" class="lead__says">{{ isolateFigures(sentenceOf(lead.says, locale)) }}</span></router-link>
    </li>
  </ul>
  <NothingYet v-else :text="t('enterprise.ground.noLeads')" />
</template>

<style scoped>
/* Ways out stand beside each other at the foot of a page: a row of names, each with its line, and no list a screen tall. */
.leads { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 250px), 1fr)); gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)) calc(-1 * var(--space-2)); padding: 0; list-style: none; }
.lead { display: grid; align-content: start; min-block-size: 48px; block-size: 100%; padding: var(--space-3); border-radius: var(--corner-inner); color: var(--text); font-size: var(--type-1); line-height: var(--leading-body); text-decoration: none; transition: background-color var(--time-quick) var(--spring); }
/* One way out is one line: its name, and what it does beside it. */
.leads--one { grid-template-columns: minmax(0, 1fr); margin-block-start: calc(-1 * var(--space-3)); }
.leads--one .lead { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-4); }
.leads--one .lead__says { font-size: var(--type-1); }
.lead:hover { background: var(--up); }
.lead__title { font-weight: var(--weight-name); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
.lead:hover .lead__title { text-decoration-color: currentColor; }
.lead__says { color: var(--text-3); font-size: var(--type-0); }
</style>
