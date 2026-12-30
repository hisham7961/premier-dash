<script setup>
/* The decision center: what waits for somebody, the questions with where each stands, and the requests for a yes. */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BoardInbox from '../../../components/strategy/board/BoardInbox.vue';
import DecisionList from '../../../components/strategy/board/DecisionList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RequestList from '../../../components/strategy/board/RequestList.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { useAuthStore } from '../../../stores/auth.js';
import { useBoardForms, useBoardMaterial } from '../../../composables/useBoardForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';

const VIEWS = ['waits', 'decisions', 'requests'];
const { t } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const word = (key) => t(`strategy.board.center.${key}`);

/** On a phone the ways out stand after the list, so the first matter is near the top. */
const narrow = useNarrow('row');
const mayPrepare = computed(() => auth.can('strategy.prepare'));
const material = useBoardMaterial(() => mayPrepare.value);
const forms = useBoardForms(material);
const dialog = useDialog((answer) => router.push(forms.to(answer)));

const view = computed((before) => (route.path !== '/strategy/decisions' && before ? before : VIEWS.includes(route.query.view) ? route.query.view : 'waits'));
const tabs = computed(() => VIEWS.map((value) => ({ value, label: word(value) })));
/** What narrows one list means nothing in another. The company stays. */
const show = (value) => router.replace({ query: { ...(route.query.entity ? { entity: route.query.entity } : {}), ...(value === 'waits' ? {} : { view: value }) } });
</script>

<template>
  <StrategyPage :title="t('strategy.board.pages.decisions')" :subtitle="word('subtitle')">
    <template v-if="!narrow" #actions>
      <OpenableLink class="way" to="/strategy/war-room">{{ t('strategy.board.pages.warRoom') }}</OpenableLink>
      <UiButton v-if="mayPrepare" @click="dialog.ask(() => forms.begin())">{{ t('strategy.board.form.begin') }}</UiButton>
    </template>
    <div class="tabs"><SegmentedTabs :options="tabs" :model-value="view" :aria-label="word('view')" @update:model-value="show" /></div>
    <BoardInbox v-if="view === 'waits'" :kinds="material.options('kinds')" :may-prepare="mayPrepare" />
    <DecisionList v-else-if="view === 'decisions'" :kinds="material.options('kinds')" />
    <RequestList v-else />
    <div v-if="narrow" class="ways">
      <OpenableLink class="way" to="/strategy/war-room">{{ t('strategy.board.pages.warRoom') }}</OpenableLink>
      <UiButton v-if="mayPrepare" @click="dialog.ask(() => forms.begin())">{{ t('strategy.board.form.begin') }}</UiButton>
    </div>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; padding-inline: var(--space-3); font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
.ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.tabs { max-width: 100%; overflow-x: auto; }
</style>
