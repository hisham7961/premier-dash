<script setup>
/* What changed at competitors, what may follow, and what was done about it. One of them opened stands alone, with what it may come to for us. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ChangeList from '../../../components/strategy/rivals/ChangeList.vue';
import EffectRecord from '../../../components/strategy/rivals/EffectRecord.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OutlookList from '../../../components/strategy/rivals/OutlookList.vue';
import ResponseList from '../../../components/strategy/rivals/ResponseList.vue';
import ResponseRecord from '../../../components/strategy/rivals/ResponseRecord.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { useI18n } from '../../../i18n/index.js';

const VIEWS = ['changes', 'ahead', 'answers'];
const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const word = (key) => t(`strategy.rivals.changes.${key}`);
const named = (key) => (/^\d+$/.test(route.query[key] ?? '') ? route.query[key] : null);
/** The one that is open: a change, an outlook or an answer. */
const open = computed((before) => (route.name === 'strategy.rivalsChanges' || !before ? ['change', 'outlook', 'response'].map((of) => ({ of, id: named(of) })).find(({ id }) => id !== null) ?? null : before));
const view = computed(() => (open.value ? { change: 'changes', outlook: 'ahead', response: 'answers' }[open.value.of] : VIEWS.includes(route.query.view) ? route.query.view : 'changes'));
const views = computed(() => VIEWS.map((value) => ({ value, label: word(`views.${value}`) })));
const at = (name) => ({ path: route.path, query: { ...(route.query.entity ? { entity: route.query.entity } : {}), ...(name === 'changes' ? {} : { view: name }) } });
</script>

<template>
  <StrategyPage :title="t('strategy.rivals.pages.changes')" :subtitle="word('subtitle')">
    <template #actions><OpenableLink class="way" to="/strategy/competitors">{{ t('strategy.rivals.pages.competitors') }}</OpenableLink></template>
    <div class="tabs"><SegmentedTabs :options="views" :model-value="view" :aria-label="word('view')" @update:model-value="router.push(at($event))" /></div>
    <template v-if="open">
      <OpenableLink class="way" :to="at(view)">{{ word(`all.${view}`) }}</OpenableLink>
      <ResponseRecord v-if="open.of === 'response'" :id="open.id" :key="open.id" />
      <EffectRecord v-else :id="open.id" :key="`${open.of}-${open.id}`" :of="open.of" @chosen="router.push({ ...at('answers'), query: { ...at('answers').query, response: $event.id } })" />
    </template>
    <ChangeList v-else-if="view === 'changes'" />
    <OutlookList v-else-if="view === 'ahead'" />
    <ResponseList v-else />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; width: fit-content; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.tabs { max-width: 100%; overflow-x: auto; }
</style>
