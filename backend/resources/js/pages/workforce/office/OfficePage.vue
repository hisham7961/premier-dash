<script setup>
/*
 * The Virtual Headquarters. In the middle of it is the house itself, as a model or as a light plan; beside it its
 * floors and whoever was chosen; beneath it how everybody stands. The management view is the same as a list.
 * Everything that is seen comes from one answer of the server and is followed while the page is open.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import CountsBar from '../../../components/workforce/office/CountsBar.vue';
import FigurePanel from '../../../components/workforce/office/FigurePanel.vue';
import FloorsList from '../../../components/workforce/office/FloorsList.vue';
import HousesCard from '../../../components/workforce/office/HousesCard.vue';
import ManagementList from '../../../components/workforce/office/ManagementList.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OfficeStage from '../../../components/workforce/office/OfficeStage.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageBody from '../../../components/PageBody.vue';
import PeopleCard from '../../../components/workforce/office/PeopleCard.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RoomPanel from '../../../components/workforce/office/RoomPanel.vue';
import SideCard from '../../../components/workforce/office/SideCard.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import { STANDINGS, among, needsSomebody, pickedIn, sitIn } from '../../../lib/workforce/office.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useHouses } from '../../../composables/useHouses.js';
import { useI18n } from '../../../i18n/index.js';
import { useOfficePicture } from '../../../composables/useOfficePicture.js';
import { useOfficePlace } from '../../../composables/useOfficePlace.js';
import { useWorkforceView } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.office.${key}`, values);
const { office, view, picked, pick, valueOf, isNarrowed } = useWorkforceView();
const stage = ref(null);
const { picture, resource, isOld, again } = useOfficePicture((errand) => stage.value?.bring(errand));
const { place, go, showsHouses } = useOfficePlace(picture, picked);
const { hasHouses, resource: housesAsked, houses, open: enter } = useHouses(showsHouses);

const isDrawn = computed(() => view.value !== 'management');
const isFull = ref(false);
const counted = ref(null);
const figures = computed(() => (picture.value ? among(picture.value.figures, { department: valueOf('department'), role: valueOf('role') }) : []));
/** The rooms of those the page is narrowed to. The house stays whole, the others step back in it. */
const narrowed = computed(() => (isNarrowed.value ? [...new Set(figures.value.map((one) => one.room ?? one.desk?.room).filter(Boolean))] : null));
const chosen = computed(() => pickedIn(picture.value, picked.value));
const list = computed(() => {
    const standing = STANDINGS.find(({ key }) => key === counted.value);

    return standing ? { title: word(`standings.${standing.key}`), people: figures.value.filter(({ state }) => standing.states.includes(state)) } : null;
});
const needs = computed(() => needsSomebody(figures.value));
const isEmpty = computed(() => picture.value !== null && (picture.value.layout === null || picture.value.figures.length === 0));
const name = computed(() => inLocale(picture.value?.office ?? office.value, 'name', locale.value));
const withheld = computed(() => figures.value.some((one) => one.is_withheld));
const links = computed(() => [['may.arrange', '/workforce/rooms'], ['may.meet', '/workforce/meetings']].filter(([key]) => picture.value?.office.may.includes(key.slice(4))));

/* What lies behind the full screen is not walked into with the keys. A dialog over it is. */
const body = ref(null);
function stay({ target }) {
    const page = body.value?.$el;
    if (page && !page.contains(target) && !target.closest?.('[role="dialog"], .ask')) page.querySelector('.stage__tools button')?.focus();
}
const covers = computed(() => isFull.value && isDrawn.value);
watch(covers, (so) => document[so ? 'addEventListener' : 'removeEventListener']('focusin', stay));
onBeforeUnmount(() => document.removeEventListener('focusin', stay));

/** Whoever or whatever was chosen, in the picture or in a list, is shown beside it and gone to. */
function choose(id) {
    pick(picked.value === id && id !== null ? null : id);
    if (id !== null) stage.value?.goTo(id);
}
function close() {
    pick(null);
    counted.value = null;
}
function open(key) {
    counted.value = key;
    if (key !== null) pick(null);
}
</script>

<template>
  <PageBody ref="body" class="hq" :class="{ 'hq--full': covers }" @keydown.esc="isFull = false">
    <header class="hq__head">
      <h1 class="t-h2"><bdi>{{ word('title', { name }) }}</bdi></h1>
      <p v-if="picture && !isEmpty" class="hq__now">{{ isolateFigures(word('now', { n: picture.counts.at_work, of: picture.counts.employees + picture.counts.people })) }}</p>
      <p v-if="isOld" class="hq__old" role="status">{{ word('old') }} <SinceWhen :as-of="picture.as_of" :zone="picture.office.zone" stale /> <button type="button" class="hq__again" @click="again">{{ word('again') }}</button></p>
      <nav v-if="links.length > 0" class="hq__links"><OpenableLink v-for="[key, to] in links" :key="key" :to="to">{{ word(key) }}</OpenableLink></nav>
    </header>

    <ResourceState v-if="picture === null" :resource="resource" :rows="8" />
    <NothingYet v-else-if="isEmpty" :text="word(picture.figures.length === 0 ? 'nobodyYet' : 'beingBuilt')"><OpenableLink v-if="picture.figures.length === 0" to="/workforce/studio">{{ word('toStudio') }}</OpenableLink></NothingYet>
    <template v-else>
      <CountsBar v-if="!isDrawn" :figures="figures" :open="counted" @open="open" />
      <div class="hq__grid" :class="{ 'hq__grid--list': !isDrawn }">
        <div class="hq__main">
          <OfficeStage v-if="isDrawn" ref="stage" v-model:full="isFull" v-model:houses="showsHouses" :picture="picture" :picked="picked" :place="place" :narrowed="narrowed" :all="hasHouses ? houses : null" @choose="choose" @place="go" @open="enter" />
          <ManagementList v-else :figures="list?.people ?? figures" :layout="picture.layout" :picked="picked" :zone="picture.office.zone" @pick="choose" />
        </div>
        <aside class="hq__side">
          <HousesCard v-if="isDrawn && showsHouses && hasHouses" class="hq__floors" :resource="housesAsked" :houses="houses" :here="`o${picture.office.id}`" @open="enter" />
          <SideCard v-else-if="isDrawn" class="hq__floors" :title="word('floors.label')"><FloorsList :layout="picture.layout" :counts="picture.counts" :gatherings="picture.gatherings" :place="place" :brief="chosen !== null || list !== null" @go="(where) => { go(where); stage?.show(where); }" /></SideCard>
          <FigurePanel v-if="chosen?.kind === 'figure'" :key="picked" class="hq__panel" :figure="chosen.figure" :zone="picture.office.zone" :old="isOld" @close="close" @changed="again" />
          <RoomPanel v-else-if="chosen?.kind === 'room'" :key="picked" class="hq__panel" :room="chosen.room" :picture="picture" @close="close" @pick="choose" />
          <PeopleCard v-else-if="list && isDrawn" :key="counted" class="hq__panel" :title="list.title" :people="list.people" :none="word('counts.nobody')" closes @close="close" @pick="choose" />
          <PeopleCard v-else-if="!(isDrawn && showsHouses)" class="hq__panel hq__needs" :title="word('needs.title')" :people="needs" :none="word('needs.none')" :most="6" @pick="choose">
            <section v-if="picture.gatherings.length > 0" class="hq__meetings">
              <h3>{{ word('needs.meetings') }}</h3>
              <button v-for="one in picture.gatherings" :key="one.id" type="button" class="hq__meeting" :disabled="!one.room" @click="choose(one.room)"><bdi>{{ one.subject ?? word('panel.meetingClosed') }}</bdi><small>{{ isolateFigures(tn('workforce.office.needs.sit', sitIn(one))) }}</small></button>
            </section>
          </PeopleCard>
        </aside>
      </div>
      <CountsBar v-if="isDrawn" :figures="figures" :open="counted" :model="stage?.isModel ?? false" @open="open" />
      <p v-if="withheld" class="hq__note">{{ word('withheld') }}</p>
    </template>
  </PageBody>
</template>

<style scoped>
/* How much of the window stands over and under the picture: less where the navigation is beside it. */
.hq {
    --above: 354px;
}
.hq.hq { display: grid; gap: var(--space-3); max-width: 1760px; padding: var(--space-3) var(--space-4) var(--space-5); }
/*
 * The model and the plan keep the light of the office. What stands round them is of the Control Room like every other
 * page: its tiles, its ink, and bone for what is chosen.
 */
.hq__head, .hq__note, .hq__side, .hq > :deep(.counts), .hq__main > :deep(:not(.stage)), .hq__main :deep(.tools) {
    --hq-card: var(--tile); --hq-ink: var(--text); --hq-muted: var(--text-2); --hq-line: transparent; --hq-edge: var(--edge); --hq-tint: var(--up);
    --hq-teal: var(--bone); --hq-on-teal: var(--on-bone); --hq-teal-ink: var(--text); --hq-brass: var(--text-3);
}
.hq__side > :deep(.card), .hq > :deep(.counts) { border-radius: var(--corner-tile); }
.hq__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); }
.hq__head h1 { margin: 0; }
.hq__head p { margin: 0; }
.hq__now { font-size: var(--type-2); color: var(--hq-muted); }
.hq__old { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-1); }
.hq__again { min-height: 32px; padding: var(--space-1) var(--space-3); font: inherit; font-weight: 500; color: var(--hq-teal-ink); background: none; border: 1px solid var(--hq-edge); border-radius: var(--corner-inner); cursor: pointer; }
.hq__links { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin-inline-start: auto; font-size: var(--type-1); font-weight: 500; }
.hq__links :deep(a) { color: var(--hq-teal-ink); }
.hq__grid { display: grid; grid-template-columns: minmax(0, 1fr) 328px; gap: var(--space-3); }
.hq__main { min-width: 0; }
.hq__side { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.hq__grid:not(.hq__grid--list) { grid-template-rows: minmax(0, 1fr); height: clamp(520px, calc(100dvh - var(--above)), 940px); }
@media (min-width: 1760px) {
    .hq {
        --above: 304px;
    }
}
.hq__grid:not(.hq__grid--list) .hq__side { min-height: 0; }
.hq__floors { flex: 0 0 auto; max-height: 50%; }
.hq__floors:last-child { flex: 0 1 auto; max-height: 100%; }
.hq__panel { flex: 1 1 0; min-height: 200px; }
.hq__needs { flex: 0 1 auto; }
.hq__grid--list { align-items: start; }
.hq__grid--list .hq__panel { flex: 0 1 auto; }
.hq__grid--list .hq__side { position: sticky; inset-block-start: 76px; max-height: calc(100dvh - 96px); }
.hq__meetings { display: grid; gap: var(--space-2); margin-block-start: var(--space-3); }
.hq__meetings h3 { margin: 0; font-size: var(--type-0); font-weight: 500; color: var(--hq-muted); }
.hq__meeting { display: grid; gap: 0; width: 100%; padding: var(--space-3) var(--space-3); font: inherit; font-size: var(--type-1); font-weight: 500; text-align: start; color: var(--hq-ink); background: var(--hq-tint); border: 0; border-radius: var(--corner-inner); cursor: pointer; overflow-wrap: anywhere; }
.hq__meeting:disabled { cursor: default; }
.hq__meeting small { font-size: var(--type-0); font-weight: 500; color: var(--hq-muted); }
.hq__meeting:focus-visible, .hq__again:focus-visible { outline: 2px solid var(--hq-teal-ink); outline-offset: 2px; }
.hq__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--hq-muted); }
/* Over everything but a dialog and the way back from it. */
.hq--full.hq--full { position: fixed; inset: 0; z-index: 55; grid-template-rows: auto minmax(0, 1fr) auto; width: auto; max-width: none; margin: 0; padding: var(--space-4) var(--space-4); overflow: auto; background: var(--hq-paper); }
.hq--full .hq__grid { height: auto; min-height: 0; }
@media (max-width: 899px) {
    .hq.hq { gap: var(--space-2); }
    .hq__grid, .hq__grid:not(.hq__grid--list) { grid-template-columns: minmax(0, 1fr); grid-template-rows: none; height: auto; gap: var(--space-2); }
    .hq__grid:not(.hq__grid--list) .hq__main { order: 1; height: clamp(400px, 62dvh, 640px); margin-inline: calc(-1 * var(--space-4)); }
    .hq__side { display: contents; }
    .hq__grid--list .hq__side { display: grid; position: static; order: -1; max-height: none; }
    .hq__floors { order: 0; max-height: none; background: none; border: 0; }
    .hq__floors :deep(.card__head) { display: none; }
    .hq__floors :deep(.card__body) { padding: 0; }
    .hq__panel { order: 2; min-height: 0; }
    .hq--full .hq__grid.hq__grid .hq__main { height: calc(100dvh - 190px); }
}
</style>
