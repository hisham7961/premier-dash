<script setup>
/*
 * The house of the office as it stands: its plan, who sits where, what is kept by hand, and the rooms kept to be used
 * again. From here one goes on to arrange it, which is a draft until it is published.
 */
import { computed, shallowRef, watch } from 'vue';
import { useRouter } from 'vue-router';
import DotCount from '../../../components/layout/DotCount.vue';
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
/** Nobody works here yet: the free desks are what there is to say, and whom to bring to them. */
const isUnmanned = computed(() => house.value?.seats.length === 0);
/** A dot for each desk, a ring where nobody sits. The names of both stand in the list. */
const seated = computed(() => house.value?.seats.filter(({ seat }) => seat).length ?? 0);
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
            <div v-if="isUnmanned" class="stands__nobody">
              <DotCount class="stands__dots" :count="0" :of="house.version.desks" large />
              <p>{{ t('workforce.arrange.seats.nobody') }}</p>
              <OpenableLink class="stands__bring" to="/workforce/studio/new">{{ t('workforce.studio.begin') }}</OpenableLink>
            </div>
            <DotCount v-else class="stands__dots stands__desks" :count="seated" :of="house.version.desks" :large="6" />
          </div>
          <div class="stands__draft" :class="{ 'stands__draft--open': house.draft }">
            <p v-if="house.draft" role="note">{{ isolateFigures(word('draft', { when: formatDateTime(house.draft.updated_at, locale) })) }}</p>
            <button v-if="mayArrange" type="button" class="stands__go" :disabled="busy" @click="arrange">{{ word(house.draft ? 'goOn' : 'arrange') }}</button>
          </div>
        </div>
      </section>
      <template v-if="house?.layout">
        <SeatsPart v-if="!isUnmanned" :house="house" :names="names" @changed="changed" />
        <ModesPart :house="house" :names="names" @changed="changed" />
        <WorkforceRegion v-if="!sets.data.value" :title="t('workforce.arrange.sets.title')" :resource="sets" :rows="2" />
        <p v-else-if="sets.data.value.data.length === 0" class="nosets">{{ t('workforce.arrange.sets.none') }}</p>
        <RoomSetsPart v-else :sets="sets.data.value.data" @changed="sets.load()" />
      </template>
    </template>
  </WorkforcePage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; padding: var(--space-1) var(--space-4); font-size: var(--type-2); font-weight: var(--weight-name); text-decoration: none; color: var(--text); background: var(--surface); border-radius: var(--corner-pill); }
.way:hover { color: var(--on-bone); background: var(--bone); }
/* The house as it stands is the page, and what is said of it stands beside it: which version it is, and whether another is being made. */
.stands {
    --tall: max(380px, calc(100dvh - 428px));
    display: grid; grid-template-columns: minmax(0, 1fr) 316px; gap: var(--space-2); }
.stands__house { min-width: 0; padding: var(--space-5) var(--space-5) var(--space-6); border-radius: var(--corner-tile); background: var(--hq-plan-sky); color: var(--hq-ink); }
.stands__house h2 { margin: 0 0 var(--space-3); font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.stands__side { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; }
.stands__side p { margin: 0; overflow-wrap: anywhere; }
.stands__version { flex: 1; display: flex; flex-direction: column; gap: var(--space-3); padding: var(--space-5); border-radius: var(--corner-tile); font-size: var(--type-2); line-height: var(--leading-read); font-weight: var(--weight-name); background: var(--hq-day); color: var(--hq-on-day); }
.stands__size { font-size: var(--type-1); font-weight: 500; }
.stands__version q { padding-block-start: var(--space-3); border-block-start: 1px solid currentColor; font-weight: 500; quotes: none; overflow-wrap: anywhere; }
.stands__version ul { display: grid; gap: var(--space-2); margin: 0; padding-inline-start: var(--space-4); font-size: var(--type-1); font-weight: 500; }
/* The number of the version, as large as the block has room. */
.stands__dots { --hue: var(--hq-on-day); --text-3: var(--hq-on-day); }
.stands__desks { margin-block-start: auto; padding-block-start: var(--space-3); }
.stands__nobody { display: grid; justify-items: start; gap: var(--space-4); margin-block-start: auto; font-size: var(--type-4); line-height: var(--leading-head); }
.stands__bring { display: inline-flex; align-items: center; min-height: 44px; padding: 0 var(--space-5); border-radius: var(--corner-pill); font-size: var(--type-1); text-decoration: none; color: var(--hq-day-a); background: var(--hq-on-day); }
.nosets { margin: 0; padding: var(--space-2) var(--space-5) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.stands__draft { display: grid; gap: var(--space-3); }
.stands__draft--open { padding: var(--space-5); border-radius: var(--corner-tile); font-size: var(--type-2); line-height: var(--leading-read); font-weight: var(--weight-name); background: var(--hq-need); color: var(--hq-on-need); }
.stands__go { min-height: 48px; padding: var(--space-2) var(--space-5); font: inherit; font-size: var(--type-2); font-weight: var(--weight-lead); border: 0; border-radius: var(--corner-pill); cursor: pointer; color: var(--hq-on-need); background: var(--hq-need); transition: scale var(--time-quick); }
.stands__draft--open .stands__go { color: var(--hq-need-a); background: var(--hq-on-need); }
.stands__go:hover { scale: 1.02; }
.stands__go:focus-visible { outline: 3px solid var(--hq-ink); outline-offset: 2px; }
.stands__go:disabled { cursor: progress; opacity: 0.7; }
@media (max-width: 1099px) { .stands__desks { display: none; } .stands { --tall: 4000px; grid-template-columns: minmax(0, 1fr); } .stands__house { padding: var(--space-4) var(--space-4) var(--space-5); } .stands__side { order: -1; flex-direction: row; flex-wrap: wrap; } .stands__side > * { flex: 1 1 280px; } }
</style>
