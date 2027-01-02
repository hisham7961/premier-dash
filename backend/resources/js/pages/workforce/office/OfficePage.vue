<script setup>
/*
 * The Virtual Headquarters. The house itself is the page, as a model or as a light plan. What tells of it lies over it on glass:
 * its name, its floors, how everybody stands. Whoever needs somebody has the one block of lime, which grips into its corner; whoever
 * was chosen stands there in its place. Over all houses together nothing is counted, because somebody can work in two of them: what is said
 * there of one house names it. The management view is the same as a list.
 * Everything that is seen comes from one answer of the server and is followed while the page is open.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import CountsBar from '../../../components/workforce/office/CountsBar.vue';
import FigurePanel from '../../../components/workforce/office/FigurePanel.vue';
import FirstDesk from '../../../components/workforce/office/FirstDesk.vue';
import FloorsList from '../../../components/workforce/office/FloorsList.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HousesCard from '../../../components/workforce/office/HousesCard.vue';
import ManagementList from '../../../components/workforce/office/ManagementList.vue';
import MeetingsNow from '../../../components/workforce/office/MeetingsNow.vue';
import NeedsPiece from '../../../components/workforce/office/NeedsPiece.vue';
import NeedsRow from '../../../components/workforce/office/NeedsRow.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OfficeStage from '../../../components/workforce/office/OfficeStage.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageBody from '../../../components/PageBody.vue';
import PeopleCard from '../../../components/workforce/office/PeopleCard.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RollCall from '../../../components/workforce/office/RollCall.vue';
import RoomPanel from '../../../components/workforce/office/RoomPanel.vue';
import SideCard from '../../../components/workforce/office/SideCard.vue';
import SinceWhen from '../../../components/workforce/shared/SinceWhen.vue';
import { STANDINGS, among, needsSomebody, pickedIn } from '../../../lib/workforce/office.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { glide } from '../../../lib/motion.js';
import { pieceOf } from '../../../lib/pieces.js';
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
const isAll = computed(() => isDrawn.value && showsHouses.value && hasHouses.value);
/** All houses as their fronts, each with its name and its count under it: no list says that again beside them. */
const isStreet = computed(() => isAll.value && stage.value?.isModel === false && houses.value.length > 0);
const needs = computed(() => needsSomebody(figures.value));
/** The house stands and nobody works in it: its rooms are shown as they are, with the first step in the place of whoever needs somebody. */
const isNew = computed(() => picture.value !== null && picture.value.layout !== null && picture.value.figures.length === 0);
const isEmpty = computed(() => picture.value !== null && (picture.value.layout === null || (isNew.value && !isDrawn.value)));
const name = computed(() => inLocale(picture.value?.office ?? office.value, 'name', locale.value));
const now = computed(() => (picture.value && !isEmpty.value && !isNew.value && !isAll.value ? isolateFigures(word('now', { n: picture.value.counts.at_work, of: picture.value.counts.employees + picture.value.counts.people })) : null));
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

/*
 * What lies over the house is measured, so that the house keeps to the part that is free, and the corner a card stands in is cut
 * out of the picture. In a small window everything stands beneath one another and nothing is covered.
 */
const GAP = 10;
const [house, head, side, dock] = [ref(null), ref(null), ref(null), ref(null)];
const laid = ref({ rims: {}, form: null, above: null, most: 3, isSmall: false, isLow: false });
/** The names and counts of the floors alone, where what was chosen or a low window needs the room. */
const isBrief = computed(() => chosen.value !== null || list.value !== null || laid.value.isLow);
const isRtl = computed(() => locale.value === 'ar');
/** What the heading and the first two meetings that are on take of the same card. */
const meetingRoom = () => { const on = Math.min(2, picture.value?.gatherings.length ?? 0); return on === 0 ? 0 : 44 + on * 62; };
function measure() {
    if (!house.value?.getBoundingClientRect || !side.value) return;
    const box = house.value.getBoundingClientRect();
    const above = Math.round(box.top + (globalThis.scrollY ?? 0));
    const isOver = getComputedStyle(side.value).position === 'absolute';
    if (!isOver || box.width === 0) { laid.value = { rims: { bottom: 64 }, form: null, above, most: 3, isSmall: box.width > 0 }; return; }
    const card = side.value.lastElementChild?.getBoundingClientRect();
    const beside = side.value.offsetWidth;
    const tools = 14 + (house.value.querySelector('.stage__tools')?.offsetWidth ?? 64) + 12;
    if (isStreet.value) {
        const top = Math.max(head.value?.offsetHeight ?? 0, card ? card.bottom - box.top : 0) + 12;
        laid.value = { above, isSmall: false, most: 3, form: null, rims: { top, bottom: 14, left: isRtl.value ? 0 : tools, right: isRtl.value ? tools : 0 } };
        return;
    }
    const isInCorner = card && Math.abs(card.bottom - box.bottom) < 2;
    laid.value = {
        above, isSmall: false, isLow: box.height < 600,
        // As many of those who need somebody as there is room for beneath the floors, and over a meeting that is on.
        most: Math.max(2, Math.min(6, Math.floor((box.height - (box.height < 600 ? 330 : 470) - meetingRoom()) / 66))),
        rims: { top: (head.value?.offsetHeight ?? 0) + 8, bottom: (dock.value?.$el?.offsetHeight ?? 0) + 22, left: isRtl.value ? beside : tools, right: isRtl.value ? tools : beside },
        form: pieceOf(box.width, box.height, 28, isInCorner ? { be: [card.width + GAP, card.height + GAP] } : {}, isRtl.value),
    };
}
let watching = null;
function follow() {
    watching?.disconnect();
    if (typeof ResizeObserver === 'undefined') return;
    watching = new ResizeObserver(measure);
    for (const one of [house.value, head.value, dock.value?.$el, side.value, ...(side.value?.children ?? [])]) if (one) watching.observe(one);
}
onMounted(follow);
onBeforeUnmount(() => watching?.disconnect());

/** Whoever or whatever was chosen, in the picture or in a list, is shown beside it and gone to. */
function choose(id) {
    pick(picked.value === id && id !== null ? null : id);
    if (id !== null) stage.value?.goTo(id);
    // Under the roll call the card of whoever was pressed may lie below the window.
    if (id !== null && !isDrawn.value) nextTick(() => side.value?.querySelector?.('.hq__panel')?.scrollIntoView?.({ block: 'nearest', behavior: glide() }));
}
function close() {
    pick(null);
    counted.value = null;
}
function open(key) {
    counted.value = key;
    if (key !== null) pick(null);
}
/** From the lime row to who they are: on a phone further down, from the table of all houses back in the house. */
async function showNeeds() {
    showsHouses.value = false;
    close();
    await nextTick();
    const list_ = side.value?.querySelector?.('.hq__needs');
    list_?.scrollIntoView?.({ block: 'start', behavior: glide() });
    list_?.querySelector?.('h2')?.focus({ preventScroll: true });
}
watch([house, side, dock, isStreet, chosen, list, showsHouses, isRtl, covers], () => { follow(); measure(); }, { flush: 'post' });
</script>

<template>
  <PageBody ref="body" class="hq" :class="{ 'hq--full': covers, 'hq--drawn': isDrawn && picture !== null && !isEmpty, 'hq--all': isAll, 'hq--street': isStreet, 'hq--near': (stage?.isModel ?? false) && !showsHouses && (!place.building || chosen !== null) }" :style="laid.above === null ? null : { '--above': `${laid.above + 12}px` }" @keydown.esc="isFull = false">
    <div ref="house" class="hq__house">
      <header ref="head" class="hq__head">
        <h1 :class="{ 'sr-only': !isDrawn }"><bdi>{{ isAll ? word('houses.title') : word('title', { name }) }}</bdi></h1>
        <p v-if="now && isDrawn" class="hq__now">{{ now }}</p>
        <nav v-if="links.length > 0 && (isDrawn || isEmpty) && !isAll" class="hq__links"><OpenableLink v-for="[key, to] in links" :key="key" :to="to">{{ word(key) }}</OpenableLink></nav>
        <p v-if="isOld" class="hq__old" role="status">{{ word('old') }} <SinceWhen :as-of="picture.as_of" :zone="picture.office.zone" stale /> <button type="button" class="hq__again" @click="again">{{ word('again') }}</button></p>
      </header>

      <ResourceState v-if="picture === null" :resource="resource" :rows="8" />
      <NothingYet v-else-if="isEmpty" :text="word(picture.figures.length === 0 ? 'nobodyYet' : 'beingBuilt')"><OpenableLink v-if="picture.figures.length === 0" to="/workforce/studio">{{ word('toStudio') }}</OpenableLink></NothingYet>
      <template v-else>
        <Gripping v-if="!isDrawn" form="step" beside-first :wide="8" :rows="[150, 260]">
          <template #lead="{ grips }"><RollCall :figures="figures" :open="counted" :now="now" :grips="grips" @open="open" /></template>
          <template #beside="{ grips }"><NeedsPiece :people="needs" :gatherings="picture.gatherings" :picked="picked" :grips="grips" @pick="choose" /></template>
        </Gripping>
        <div class="hq__grid" :class="{ 'hq__grid--list': !isDrawn && chosen !== null }">
          <div class="hq__main" :style="isDrawn && laid.form ? { clipPath: `path('${laid.form}')` } : null">
            <OfficeStage v-if="isDrawn" ref="stage" v-model:full="isFull" v-model:houses="showsHouses" :picture="picture" :picked="picked" :place="place" :narrowed="narrowed" :all="hasHouses ? houses : null" :rims="laid.rims" @choose="choose" @place="go" @open="enter" />
            <ManagementList v-else :figures="list?.people ?? figures" :layout="picture.layout" :picked="picked" :zone="picture.office.zone" @pick="choose">
              <nav v-if="links.length > 0" class="hq__links"><OpenableLink v-for="[key, to] in links" :key="key" :to="to">{{ word(key) }}</OpenableLink></nav>
            </ManagementList>
          </div>
          <aside ref="side" class="hq__side">
            <NeedsRow v-if="needs.length > 0 && isDrawn && (isAll || laid.isSmall)" class="hq__lime" :title="isAll ? word('needs.titleIn', { name }) : word('needs.title')" :count="needs.length" @open="showNeeds" />
            <HousesCard v-if="isAll && !isStreet" class="hq__panel" :resource="housesAsked" :houses="houses" :here="`o${picture.office.id}`" @open="enter" />
            <SideCard v-else-if="isDrawn && !isAll" class="hq__floors" :class="{ 'hq__floors--brief': isBrief }" :title="word('floors.label')" look="glass"><FloorsList :layout="picture.layout" :counts="picture.counts" :figures="picture.figures" :gatherings="picture.gatherings" :place="place" :brief="isBrief" @go="(where) => { go(where); stage?.show(where); }" /></SideCard>
            <FigurePanel v-if="!isAll && chosen?.kind === 'figure'" :key="picked" class="hq__panel" :figure="chosen.figure" :zone="picture.office.zone" :old="isOld" @close="close" @changed="again" />
            <RoomPanel v-else-if="!isAll && chosen?.kind === 'room'" :key="picked" class="hq__panel" :room="chosen.room" :picture="picture" @close="close" @pick="choose" />
            <PeopleCard v-else-if="!isAll && list && isDrawn" :key="counted" class="hq__panel" :title="list.title" :people="list.people" :none="word('counts.nobody')" closes @close="close" @pick="choose" />
            <FirstDesk v-else-if="!isAll && isNew" class="hq__panel" />
            <PeopleCard v-else-if="!isAll && isDrawn" class="hq__panel hq__needs" :lime="!laid.isSmall" :title="word('needs.title')" :people="needs" :none="word('needs.none')" :most="laid.most" :needs="needs.length > 0" @pick="choose">
              <MeetingsNow v-if="picture.gatherings.length > 0" :gatherings="picture.gatherings" @pick="choose" />
            </PeopleCard>
          </aside>
          <CountsBar v-if="isDrawn && !isAll && !isNew" ref="dock" class="hq__dock" :figures="figures" :open="counted" :model="stage?.isModel ?? false" @open="open" />
        </div>
        <p v-if="withheld" class="hq__note">{{ word('withheld') }}</p>
      </template>
    </div>
  </PageBody>
</template>

<style scoped>
.hq {
    --above: 176px;
    --side: 316px;
    --hq-round: 28px;
}
.hq.hq { max-width: none; padding-block: var(--space-3) var(--space-3); }
.hq__house { position: relative; display: grid; gap: var(--space-2); min-width: 0; }
.hq__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); color: var(--hq-ink); }
.hq__head h1 { flex-basis: 100%; margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.hq__head p { margin: 0; }
.hq__now { padding: var(--space-2) var(--space-4); font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-lead); color: var(--hq-on-day); background: var(--hq-day); border-radius: var(--corner-pill); }
.hq__old { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); padding: var(--space-1) var(--space-2) var(--space-1) var(--space-4); font-size: var(--type-1); background: var(--hq-card); border-radius: var(--corner-inner); }
.hq__again { min-height: 32px; padding: var(--space-1) var(--space-3); font: inherit; font-weight: var(--weight-name); color: var(--hq-on-chosen); background: var(--hq-chosen); border: 0; border-radius: var(--corner-pill); cursor: pointer; }
.hq__links { display: flex; flex-wrap: wrap; gap: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); }
.hq__links :deep(a) { display: inline-flex; align-items: center; min-height: 36px; padding: var(--space-1) var(--space-4); color: var(--hq-ink); text-decoration: none; background: var(--hq-glass); border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1px var(--hq-glass-rim); }
.hq__links :deep(a:hover) { color: var(--hq-on-chosen); background: var(--hq-chosen); }
.hq__main { min-width: 0; }
.hq__side { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.hq__grid--list { display: grid; grid-template-columns: minmax(0, 1fr) 328px; gap: var(--space-2); align-items: start; }
.hq__grid--list .hq__side { position: sticky; inset-block-start: 76px; max-height: calc(100dvh - 96px); }
.hq__again:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 2px; }
.hq__note { margin: 0; padding-inline: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--hq-muted); }
/* Over everything but a dialog and the way back from it. */
.hq--full.hq--full { position: fixed; inset: 0; z-index: 55; width: auto; margin: 0; padding: 0; overflow: auto; background: var(--hq-paper); }

@media (min-width: 1000px) {
    /* The house has the whole of the page, and the rest lies on it. */
    .hq--drawn .hq__house { height: max(480px, calc(100dvh - var(--above))); }
    .hq--full .hq__house { height: 100dvh; }
    .hq--drawn .hq__grid { position: absolute; inset: 0; }
    .hq--drawn .hq__main { height: 100%; border-radius: var(--hq-round); overflow: hidden; }
    .hq--drawn .hq__head { position: absolute; inset-block-start: 0; inset-inline: 0 var(--side); z-index: 3; padding: var(--space-5) var(--space-5) 0; pointer-events: none; }
    .hq--drawn .hq__head > * { pointer-events: auto; }
    .hq--drawn .hq__side { position: absolute; inset-block: 0; inset-inline-end: 0; width: var(--side); z-index: 3; pointer-events: none; }
    .hq--drawn .hq__side > * { pointer-events: auto; }
    /* Beside the tools, which reach up to it in a low window. */
    .hq--drawn .hq__old { margin-inline-start: var(--space-8); }
    .hq--drawn .hq__floors { flex: 0 1 auto; margin-block-start: var(--space-3); margin-inline-end: var(--space-3); min-height: 150px; }
    .hq--drawn .hq__floors--brief { flex-shrink: 0; }
    /* From near there is wood and glass beneath the name of the house, and not the sky. */
    .hq--near .hq__head h1 { flex: 0 1 auto; margin-inline-end: 40%; padding: var(--space-1) var(--space-4) var(--space-2); font-size: var(--type-4); background: var(--hq-glass); border-radius: var(--corner-tile); box-shadow: inset 0 0 0 1px var(--hq-glass-rim), var(--hq-glass-shade); }
    .hq--drawn .hq__panel { flex: 0 1 auto; margin-block-start: auto; min-height: 0; border-radius: var(--hq-round); }
    .hq--drawn .hq__lime { flex: none; width: auto; margin-block: var(--space-3) 0; margin-inline-end: var(--space-3); }
    .hq--drawn .hq__dock { position: absolute; inset-block-end: 14px; inset-inline: 14px calc(var(--side) + 14px); z-index: 3; }
    .hq--drawn .hq__note { position: absolute; inset-block-end: 4px; inset-inline-start: 24px; z-index: 3; }
    .hq--drawn:has(.hq__note) .hq__dock { inset-block-end: 30px; }
}
@media (min-width: 1000px) and (max-width: 1239px) {
    .hq {
        --side: 284px;
    }
    .hq--drawn .hq__head h1 { font-size: var(--type-4); }
}
@media (max-width: 999px) {
    .hq__grid--list { grid-template-columns: minmax(0, 1fr); }
    .hq__grid { display: grid; gap: var(--space-2); }
    /* The house comes first: who needs somebody in one row, the floors, the house, and after it all that is told of it. */
    .hq--drawn .hq__head, .hq--drawn .hq__grid { display: contents; }
    .hq:not(.hq--all) .hq__head h1 { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    .hq--drawn .hq__old { order: -2; }
    .hq--drawn .hq__lime { order: -1; }
    .hq--drawn .hq__now { order: 2; justify-self: start; }
    .hq--drawn .hq__links { order: 5; }
    .hq--drawn .hq__note { order: 6; }
    .hq--all .hq__head h1 { order: -2; }
    .hq--drawn .hq__main { order: 1; min-width: 0; height: clamp(420px, 64dvh, 680px); border-radius: var(--hq-round); overflow: hidden; }
    .hq__side { display: contents; }
    .hq__grid--list .hq__side { display: grid; position: static; order: -1; max-height: none; }
    .hq__floors { order: 0; }
    .hq--drawn .hq__floors { background: none; box-shadow: none; }
    .hq__floors :deep(.card__head) { display: none; }
    .hq__floors :deep(.card__body) { padding: 0; }
    .hq__panel { order: 3; scroll-margin-block-start: 72px; }
    .hq__dock { order: 4; }
    /* The street is as long as its houses, and the page is what moves. */
    .hq--street .hq__main.hq__main { height: auto; }
    .hq--full .hq__house { padding: var(--space-3); }
    .hq--full.hq--drawn .hq__main { height: calc(100dvh - 190px); }
}
@media (max-width: 699px) { .hq--drawn .hq__main { height: clamp(360px, 52dvh, 520px); margin-inline: calc(-1 * var(--space-4)); border-radius: 0; } }
</style>
