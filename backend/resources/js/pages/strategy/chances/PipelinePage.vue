<script setup>
/*
 * What the company could do next, from the first sign to what was learned: by the stage each is at, as a list,
 * and what came of those that ended. A place in the order never stands without how much is known.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ChanceBoard from '../../../components/strategy/chances/ChanceBoard.vue';
import ChanceLessons from '../../../components/strategy/chances/ChanceLessons.vue';
import ChanceList from '../../../components/strategy/chances/ChanceList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import { useAuthStore } from '../../../stores/auth.js';
import { useChanceChoices, useChanceForms } from '../../../composables/useChanceForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

/** Each of them takes the choice between them into the row of what narrows it. */
const SHOWN = { board: ChanceBoard, list: ChanceList, lessons: ChanceLessons };
const VIEWS = Object.keys(SHOWN);
const { t } = useI18n();
const narrow = useNarrow('row');
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const word = (key) => t(`strategy.chances.pipeline.${key}`);

const mayWrite = computed(() => auth.can('strategy.prepare'));
const forms = useChanceForms(useChanceChoices(() => mayWrite.value));
const dialog = useDialog((answer) => { if (answer?.data) router.push(`/strategy/pipeline/${answer.data.id}`); });

const view = computed((before) => (route.path !== '/strategy/pipeline' && before ? before : VIEWS.includes(route.query.view) ? route.query.view : 'board'));
const tabs = computed(() => VIEWS.map((value) => ({ value, label: word(`views.${value}`) })));
/** What narrows one view means nothing in another. The company and the country are of the frame and stay. */
const show = (value) => router.replace({ query: { ...Object.fromEntries(['entity', 'country'].filter((name) => route.query[name]).map((name) => [name, route.query[name]])), ...(value === 'board' ? {} : { view: value }) } });
</script>

<template>
  <StrategyPage :title="t('strategy.chances.pages.pipeline')" :subtitle="word('subtitle')">
    <template #ways>
      <OpenableLink class="way" to="/strategy/papers">{{ t('strategy.chances.pages.papers') }}</OpenableLink>
    </template>
    <template v-if="!narrow" #actions>
      <UiButton v-if="mayWrite" variant="primary" @click="dialog.ask(() => forms.begin())">{{ t('strategy.chances.form.begin') }}</UiButton>
    </template>
    <component :is="SHOWN[view]" v-bind="view === 'board' ? { mayWrite } : {}"><div class="parts">
      <SegmentedTabs class="tabs" :options="tabs" :model-value="view" :aria-label="word('view')" @update:model-value="show" />
      <UiButton v-if="narrow && mayWrite" class="sign" variant="primary" :aria-label="t('strategy.chances.form.begin')" :title="t('strategy.chances.form.begin')" @click="dialog.ask(() => forms.begin())"><UiIcon name="plus" :size="20" /></UiButton>
    </div></component>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.tabs { max-width: 100%; }
/* In a hand what begins an opportunity is a mark at the end of the parts of the page, for the bar holds two choices there. */
.parts { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); min-width: 0; }
.parts > .tabs { flex: 0 1 auto; min-width: 0; }
.sign { flex: none; inline-size: 44px; block-size: 44px; padding: 0; border-radius: var(--corner-pill); }
@media (max-width: 640px) { .parts { flex: 1 1 100%; } }
</style>
