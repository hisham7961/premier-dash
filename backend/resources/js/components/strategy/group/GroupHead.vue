<script setup>
/*
 * What stands on top of every page about several companies: its sister pages, which companies the answer holds,
 * who of those asked for is not in it and why, and that nothing on it is added up.
 */
import { computed } from 'vue';
import ListNotes from '../../legal/ListNotes.vue';
import ModuleTabs from '../../legal/ModuleTabs.vue';
import OpenableName from '../../OpenableName.vue';
import { callsBy, pageOf } from '../../../lib/strategy/group.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ companies, left_out, said }` of the answer, or null until there is one. */
    scope: { type: Object, default: null },
});

const { t, locale } = useI18n();
const TABS = { portfolio: '', portfolioCompare: '/compare', portfolioCapital: '/capital', portfolioRecords: '/records' };
const tabs = computed(() => Object.entries(TABS).map(([key, path]) => ({ to: `/strategy/portfolio${path}`, label: t(`strategy.group.tabs.${key}`) })));
const called = computed(() => callsBy(props.scope, locale.value));
const notes = computed(() => sentencesOf([...(props.scope?.left_out ?? []).map(({ said }) => said), ...(props.scope?.said ?? [])], locale.value));
</script>

<template>
  <div class="head">
    <ModuleTabs :tabs="tabs" :label="t('strategy.group.tabs.label')" />
    <section v-if="scope" class="head__who" :aria-label="t('strategy.group.scope.inView')">
      <p>
        <span class="head__label">{{ t('strategy.group.scope.inView') }}</span>
        <span v-for="one in scope.companies" :key="one.id" class="head__one"><OpenableName :to="pageOf('/strategy/knowledge', one.id)"><bdi>{{ called(one.id) }}</bdi></OpenableName></span>
      </p>
      <ListNotes :notes="notes" />
    </section>
  </div>
</template>

<style scoped>
.head { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.head__who p { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-read); }
.head__label { color: var(--text-muted); }
.head__one { font-weight: 500; color: var(--text); }
</style>
