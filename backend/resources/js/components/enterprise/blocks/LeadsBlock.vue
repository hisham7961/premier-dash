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
  <ul v-if="leads.length > 0" class="leads">
    <li v-for="lead in leads" :key="lead.key">
      <router-link :to="lead.link" class="lead"><span class="lead__title">{{ sentenceOf(lead.title, locale) }}</span><span v-if="lead.says" class="lead__says">{{ isolateFigures(sentenceOf(lead.says, locale)) }}</span></router-link>
    </li>
  </ul>
  <NothingYet v-else :text="t('enterprise.ground.noLeads')" />
</template>

<style scoped>
.leads { overflow: hidden; margin: 0; padding: 0; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.leads li + li { border-block-start: 1px solid var(--border); }
.lead { display: grid; gap: 1px; min-height: 48px; align-content: center; padding: 10px 16px; font-size: 0.875rem; line-height: 1.6; color: var(--text); text-decoration: none; }
.lead:hover { background: var(--surface-sunken); }
.lead:focus-visible { outline: 2px solid var(--brand-500); outline-offset: -3px; }
.lead__title { font-weight: 600; color: var(--brand-ink); }
.lead__says { font-size: 0.8125rem; color: var(--text-muted); }
</style>
