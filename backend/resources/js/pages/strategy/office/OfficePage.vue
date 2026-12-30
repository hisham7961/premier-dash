<script setup>
/*
 * The executive office: the morning meeting over a brief. The one that is open is shown, or the one the address names,
 * and otherwise the way to open one. A meeting is its holder's alone.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import MeetingRoom from '../../../components/strategy/office/MeetingRoom.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WriteBrief from '../../../components/strategy/office/WriteBrief.vue';
import { formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const center = useStrategyApi();
const { busy, refusals, error, run } = useAct();
const word = (key, values) => t(`strategy.office.office.${key}`, values);
const { filters, address, set } = useAddressFilters(['meeting']);

const read = useStrategyResource((ask) => ask('/office/meetings'));
const meetings = computed(() => read.data.value?.data ?? []);
const running = computed(() => meetings.value.find(({ ended_at: ended }) => !ended) ?? null);
const chosen = computed(() => (/^[1-9]\d*$/.test(filters.value.meeting) ? Number(filters.value.meeting) : running.value?.id ?? null));
const earlier = computed(() => meetings.value.filter(({ id }) => id !== chosen.value).map((one) => ({
    key: one.id, name: sentenceOf(one.brief.title, locale.value), to: address({ meeting: one.id }),
    about: [one.ended_at ? word('ended', { at: formatDateTime(one.ended_at, locale.value) }) : word('opened', { at: formatDateTime(one.opened_at, locale.value) })],
})));

const language = ref(locale.value);
const languages = computed(() => ['ar', 'en'].map((value) => ({ value, label: t(`strategy.office.settings.languages.${value}`) })));
const hasNoBrief = computed(() => error.value?.payload?.problems?.includes('no_brief_yet') === true);
const open = () => run(async () => {
    const { data } = await center.post('/office/meetings', { language: language.value });
    await set({ meeting: data.id });
    read.load();
});
</script>

<template>
  <StrategyPage :title="t('strategy.office.pages.office')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="6">
      <div class="office">
        <MeetingRoom v-if="chosen !== null" :id="chosen" @ended="read.load()" @leave="set({ meeting: null })"><Tile v-if="earlier.length > 0" :title="word('earlier')" :wide="4"><RowList bare :rows="earlier" /></Tile></MeetingRoom>
        <!-- Nobody met yet: the way in is all there is, and it has the window. -->
      <StateBlock v-if="meetings.length === 0" state="empty" shape="reading" :title="word('start')" :body="word('startBody')" :retryable="false">
        <form class="start" @submit.prevent="open">
          <UiField :label="word('language')" for-id="meeting-language"><UiSelect id="meeting-language" v-model="language" :options="languages" /></UiField>
          <UiButton type="submit" variant="primary" :loading="busy">{{ word('open') }}</UiButton>
        </form>
        <RefusalNote :reasons="refusals" />
        <WriteBrief v-if="hasNoBrief" @written="open" />
      </StateBlock>
      <CenterRegion v-else-if="running === null" :title="word('start')" :subtitle="word('startBody')">
          <form class="start" @submit.prevent="open">
            <UiField :label="word('language')" for-id="meeting-language"><UiSelect id="meeting-language" v-model="language" :options="languages" /></UiField>
            <UiButton type="submit" variant="primary" :loading="busy">{{ word('open') }}</UiButton>
          </form>
          <RefusalNote :reasons="refusals" />
          <WriteBrief v-if="hasNoBrief" @written="open" />
        </CenterRegion>
        <CenterRegion v-if="chosen === null && earlier.length > 0" :title="word('earlier')"><RowList :rows="earlier" /></CenterRegion>
      </div>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.office { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.start { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3); }
</style>
