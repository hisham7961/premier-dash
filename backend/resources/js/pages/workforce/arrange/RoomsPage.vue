<script setup>
/*
 * The house of the office as it stands: its plan, who sits where, what is kept by hand, and the rooms kept to be used
 * again. From here one goes on to arrange it, which is a draft until it is published.
 */
import { computed, shallowRef, watch } from 'vue';
import { useRouter } from 'vue-router';
import HousePlan from '../../../components/workforce/arrange/HousePlan.vue';
import ModesPart from '../../../components/workforce/arrange/ModesPart.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import RoomSetsPart from '../../../components/workforce/arrange/RoomSetsPart.vue';
import SeatsPart from '../../../components/workforce/arrange/SeatsPart.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { namesIn } from '../../../lib/workforce/arrange.js';
import { useAct } from '../../../composables/useAct.js';
import { useHouseWords } from '../../../composables/useHouseWords.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.arrange.rooms.${key}`, values);
const router = useRouter();
const office = useWorkforceApi();
const { versionSays, sizeOf } = useHouseWords();
const { busy, refusals, run } = useAct();

const read = useWorkforceResource((ask) => ask('/layout'));
/** What an act gave back holds until the next answer. */
const house = shallowRef(null);
watch(read.data, (answer) => { if (answer) house.value = answer.data; }, { immediate: true });
const changed = (now) => { if (now?.layout) house.value = now; else read.load(); };
const mayArrange = computed(() => house.value?.may.arrange === true);
const sets = useWorkforceResource((ask) => ask('/room-sets'), { ready: () => mayArrange.value });
const names = computed(() => (house.value?.layout ? namesIn(house.value.layout, locale.value) : new Map()));
const notes = computed(() => [
    ...house.value.told.map((one) => ({ text: inLocale(one, 'text', locale.value), at: one.at && formatDateTime(one.at, locale.value) })),
    ...house.value.empty_rooms.map((one) => ({ text: word('empty', { room: asWritten(names.value.get(one.room) ?? inLocale(one, 'label', locale.value)), since: formatDate(one.since, locale.value), until: formatDate(one.until, locale.value) }) })),
]);

const arrange = () => run(async () => {
    if (house.value.draft === null) await office.post('/layout/draft', {});
    await router.push('/workforce/rooms/arrange');
});
</script>

<template>
  <WorkforcePage :title="t('workforce.arrange.pages.rooms')" :subtitle="word('subtitle')">
    <template v-if="house?.layout && mayArrange" #actions>
      <OpenableLink class="way" to="/workforce/rooms/versions">{{ t('workforce.arrange.pages.versions') }}</OpenableLink>
      <UiButton variant="primary" :loading="busy" @click="arrange">{{ word(house.draft ? 'goOn' : 'arrange') }}</UiButton>
    </template>
    <RefusalNote :reasons="refusals" />
    <StateBlock v-if="house && !mayArrange" state="forbidden" :title="word('notYours')" :body="word('notYoursBody')" />
    <template v-else>
      <WorkforceRegion :title="word('stands')" :resource="read" :rows="6" :is-empty="() => !house?.layout" :empty="word('none')">
        <template #empty><UiButton size="sm" @click="read.load()">{{ word('again') }}</UiButton></template>
        <div v-if="house?.layout" class="stands">
          <p class="stands__version">{{ isolateFigures(`${versionSays(house.version)} ${sizeOf(house.version)}`) }}<q v-if="house.version.note"><bdi>{{ house.version.note }}</bdi></q></p>
          <p v-if="house.draft" class="stands__draft" role="note">{{ isolateFigures(word('draft', { when: formatDateTime(house.draft.updated_at, locale) })) }}</p>
          <ul v-if="notes.length > 0" class="stands__notes"><li v-for="(one, n) in notes" :key="n">{{ isolateFigures(one.text) }} <small v-if="one.at">{{ isolateFigures(one.at) }}</small></li></ul>
          <HousePlan :layout="house.layout" :seats="house.seats" :label="word('stands')" />
        </div>
      </WorkforceRegion>
      <template v-if="house?.layout">
        <SeatsPart :house="house" :names="names" @changed="changed" />
        <ModesPart :house="house" :names="names" @changed="changed" />
        <WorkforceRegion v-if="!sets.data.value" :title="t('workforce.arrange.sets.title')" :resource="sets" :rows="2" />
        <RoomSetsPart v-else :sets="sets.data.value.data" @changed="sets.load()" />
      </template>
    </template>
  </WorkforcePage>
</template>

<style scoped>
.way { align-self: center; font-size: var(--type-1); font-weight: 500; }
.stands { display: grid; gap: var(--space-3); }
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.stands__version { color: var(--text-muted); }
.stands__version q { display: block; color: var(--text); quotes: none; }
.stands__draft { padding: var(--space-2) var(--space-3); border-inline-start: 3px solid var(--warning); background: var(--warning-tint); }
.stands__notes { margin: 0; padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-read); }
.stands__notes small { color: var(--text-muted); }
</style>
