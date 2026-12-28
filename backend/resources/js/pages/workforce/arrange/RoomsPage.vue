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
    </template>
    <RefusalNote :reasons="refusals" />
    <StateBlock v-if="house && !mayArrange" state="forbidden" :title="word('notYours')" :body="word('notYoursBody')" />
    <template v-else>
      <WorkforceRegion v-if="!house?.layout" :title="word('stands')" :resource="read" :rows="6" :is-empty="() => !house?.layout" :empty="word('none')">
        <template #empty><UiButton size="sm" @click="read.load()">{{ word('again') }}</UiButton></template>
      </WorkforceRegion>
      <section v-else class="stands" :aria-label="word('stands')">
        <div class="stands__house">
          <h2>{{ word('stands') }}</h2>
          <HousePlan :layout="house.layout" :seats="house.seats" :label="word('stands')" />
        </div>
        <div class="stands__side">
          <div class="stands__version">
            <p>{{ isolateFigures(versionSays(house.version)) }}</p>
            <p class="stands__size">{{ isolateFigures(sizeOf(house.version)) }}</p>
            <q v-if="house.version.note"><bdi>{{ house.version.note }}</bdi></q>
            <ul v-if="notes.length > 0"><li v-for="(one, n) in notes" :key="n">{{ isolateFigures(one.text) }} <small v-if="one.at">{{ isolateFigures(one.at) }}</small></li></ul>
          </div>
          <div class="stands__draft" :class="{ 'stands__draft--open': house.draft }">
            <p v-if="house.draft" role="note">{{ isolateFigures(word('draft', { when: formatDateTime(house.draft.updated_at, locale) })) }}</p>
            <button v-if="mayArrange" type="button" class="stands__go" :disabled="busy" :aria-busy="busy" @click="arrange">{{ word(house.draft ? 'goOn' : 'arrange') }}</button>
          </div>
        </div>
      </section>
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
.way { display: inline-flex; align-items: center; min-height: 40px; padding: 2px 16px; font-size: 14px; font-weight: 600; text-decoration: none; color: var(--text); background: var(--surface); border-radius: 99px; }
.way:hover { color: var(--on-bone); background: var(--bone); }
/* The house as it stands is the page, and what is said of it stands beside it: which version it is, and whether another is being made. */
.stands { display: grid; grid-template-columns: minmax(0, 1fr) 316px; gap: 10px; }
.stands__house { min-width: 0; padding: 20px 26px 34px; border-radius: 28px; background: radial-gradient(75% 70% at 50% 45%, var(--hq-plan-ground-lit), var(--hq-plan-ground)); color: var(--hq-ink); }
.stands__house h2 { margin: 0 0 12px; font-size: 21px; line-height: 1.4; font-weight: 700; }
.stands__side { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
.stands__side p { margin: 0; overflow-wrap: anywhere; }
.stands__version { flex: 1; display: grid; align-content: start; gap: 12px; padding: 22px; border-radius: 28px; font-size: 14.5px; line-height: 1.75; font-weight: 600; background: linear-gradient(165deg, var(--hq-day-a), var(--hq-day-b)); color: var(--hq-on-day); }
.stands__size { font-size: 13.5px; font-weight: 500; }
.stands__version q { padding-block-start: 12px; border-block-start: 1px solid rgb(4 20 29 / 0.22); font-weight: 500; quotes: none; overflow-wrap: anywhere; }
.stands__version ul { display: grid; gap: 6px; margin: 0; padding-inline-start: 18px; font-size: 13.5px; font-weight: 500; }
.stands__draft { display: grid; gap: 14px; }
.stands__draft--open { padding: 22px; border-radius: 28px; font-size: 14.5px; line-height: 1.75; font-weight: 600; background: linear-gradient(165deg, var(--hq-need-a), var(--hq-need-b)); color: var(--hq-on-need); }
.stands__go { min-height: 48px; padding: 6px 20px; font: inherit; font-size: 15px; font-weight: 700; border: 0; border-radius: 99px; cursor: pointer; color: var(--hq-on-need); background: linear-gradient(165deg, var(--hq-need-a), var(--hq-need-b)); transition: scale 160ms; }
.stands__draft--open .stands__go { color: #fff; background: #0b0c0e; }
.stands__go:hover { scale: 1.02; }
.stands__go:focus-visible { outline: 3px solid var(--hq-ink); outline-offset: 2px; }
.stands__go:disabled { cursor: progress; opacity: 0.7; }
@media (max-width: 1099px) { .stands { grid-template-columns: minmax(0, 1fr); } .stands__house { padding: 18px 16px 26px; } .stands__side { order: -1; flex-direction: row; flex-wrap: wrap; } .stands__side > * { flex: 1 1 280px; } }
</style>
