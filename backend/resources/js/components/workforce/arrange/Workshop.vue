<script setup>
/*
 * The workshop: the office in the middle, beside it what can be added, what is chosen, the floors and the building, and
 * over it whether everything is kept. Arranging furniture asks for a wide window; in a narrow one it is looked at.
 */
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { useRouter } from 'vue-router';
import ArrangeStage from './ArrangeStage.vue';
import BuildingPart from './BuildingPart.vue';
import CataloguePart from './CataloguePart.vue';
import ChosenPanel from './ChosenPanel.vue';
import DraftStands from './DraftStands.vue';
import FloorsPart from './FloorsPart.vue';
import KeysHelp from './KeysHelp.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import ProblemList from './ProblemList.vue';
import PublishDialog from './PublishDialog.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import StageBar from './StageBar.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { namesIn, sittersOf } from '../../../lib/workforce/arrange.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useHouseWords } from '../../../composables/useHouseWords.js';
import { useI18n } from '../../../i18n/index.js';
import { useOfficeDraft } from '../../../composables/useOfficeDraft.js';
import { useUiStore } from '../../../stores/ui.js';
import { useUnsaved } from '../../../composables/useUnsaved.js';
import { useWorkforceApi, useWorkforceView } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    house: { type: Object, required: true },
    choices: { type: Object, required: true },
    sets: { type: Array, required: true },
    departments: { type: Array, required: true },
    draft: { type: Object, required: true },
});
const emit = defineEmits(['again']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.arrange.workshop.${key}`, values);
const router = useRouter();
const ui = useUiStore();
const office = useWorkforceApi();
const { office: inView } = useWorkforceView();
const { versionSays } = useHouseWords();
const dialog = useDialog();

const stage = ref(null);
const tools = shallowRef(null);
const layout = shallowRef(props.draft.layout);
const problems = shallowRef(props.draft.problems);
const taken = shallowRef(null);
const steps = ref({ undo: 0, redo: 0 });
const place = ref({ building: false, floor: props.draft.layout.floors[0].id });
const ownSets = shallowRef(props.sets);
const said = ref('');
const [as, look, snap, whole, tab] = [ref('model'), ref('arrange'), ref(true), ref(false), ref('add')];
const cannotDraw = ref(false);
const isPublishing = ref(false);
let isHeld = false;

/* ── What is kept ─────────────────────────────────────────────────────────────────────── */

const kept = useOfficeDraft((next) => { if (!isHeld) { tools.value?.take(next); layout.value = tools.value?.layout() ?? next; } });
kept.hold(props.draft);
/** Going to another page what waits is still sent. A closed window sends nothing any more. */
useUnsaved(() => ['offline', 'refused'].includes(kept.state.value), () => kept.isUnkept.value);

function changed(next, found, step) {
    layout.value = next;
    problems.value = found;
    steps.value = { undo: step.undo, redo: step.redo };
    said.value = t(`workforce.arrange.workshop.did.${step.what}`, {}, '');
    kept.changed(next);
}
function picked(what) {
    taken.value = what;
    if (what !== null) tab.value = 'chosen';
}
/** After each change the panel shows the thing as it is now. */
watch(layout, () => { if (taken.value !== null) taken.value = tools.value?.find(taken.value.id) ?? null; });

/* ── The words ────────────────────────────────────────────────────────────────────────── */

const names = computed(() => namesIn(layout.value, locale.value));
const sitters = computed(() => sittersOf(props.house.seats));
const listed = (list) => list.map((one) => ({ value: one.key, label: inLocale(one, 'label', locale.value) }));
const words = computed(() => ({
    furniture: listed(props.choices.furniture), rooms: listed(props.choices.rooms), walls: listed(props.choices.walls), finishes: listed(props.choices.finishes), tints: listed(props.choices.tints),
    departments: props.departments.filter(({ closed_at: closed }) => !closed).map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) })),
}));
const saying = ({ code }) => t(`workforce.arrange.problems.${code}`, {}, '') || t('workforce.arrange.problems.other');
/** Where a problem is, as somebody would say it: the piece, and the room it stands in. */
function placeOf({ id, on }) {
    const at = tools.value?.find(on === 'seat' ? id.split(':')[0] : id);
    if (!at) return names.value.get(id) ?? '';
    const piece = at.piece ? words.value.furniture.find(({ value }) => value === at.piece.kind)?.label : null;

    return [piece, names.value.get(at.room ?? at.floor)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
}

/* ── What is asked first ──────────────────────────────────────────────────────────────── */

const inside = (id) => { const at = tools.value.find(id); return at.kind === 'piece' ? [at.piece] : at.kind === 'room' ? at.value.pieces ?? [] : []; };
function remove(id = null) {
    const ids = id === null ? tools.value.chosen() : [id];
    if (ids.length === 0) return;
    const pieces = new Set(ids.flatMap(inside).map((piece) => piece.id));
    const people = props.house.seats.filter(({ seat }) => seat && pieces.has(seat.split(':')[0])).map(({ key }) => asWritten(inLocale(sitters.value.get(key), 'name', locale.value)));
    if (people.length === 0 && tools.value.find(ids[0]).kind !== 'floor') { tools.value.remove(ids); return; }
    const more = people.length - 4;
    const who = isolateFigures([people.slice(0, 4).join(locale.value === 'ar' ? '، ' : ', '), more > 0 ? tn('workforce.arrange.workshop.removeMore', more, { n: formatNumber(more) }) : ''].filter(Boolean).join(' '));
    dialog.ask({
        title: word('removeTitle', { name: asWritten(names.value.get(ids[0]) ?? words.value.furniture.find(({ value }) => value === tools.value.find(ids[0]).piece?.kind)?.label) }),
        body: people.length > 0 ? word('removeSits', { who }) : word('removeBody'), action: t('workforce.arrange.panel.remove'), danger: true, said: word('did.removed'),
        send: async () => { tools.value.remove(ids); },
    });
}
function giveBack() {
    const { id } = taken.value;
    dialog.ask({
        title: t('workforce.arrange.hand.giveBackTitle', { name: asWritten(names.value.get(id)) }), body: t('workforce.arrange.hand.giveBackBody'), action: t('workforce.arrange.hand.giveBack'), said: t('workforce.arrange.hand.given'),
        send: async () => { tools.value.set(id, { hand: false }); await kept.flush(); },
    });
}
/** A room is kept as the house has it, so what is a draft has to be published first: the server says which. */
function keepAsSet() {
    const { id } = taken.value;
    dialog.ask({
        title: word('keepTitle', { name: asWritten(names.value.get(id)) }), body: word('keepBody'), action: t('workforce.arrange.panel.keepAsSet'), said: word('keptSet'),
        fields: [{ key: 'name', type: 'both', label: t('workforce.arrange.sets.name'), required: 'either' }],
        send: async (body) => { const { data } = await office.post('/room-sets', { room: id, ...body }); ownSets.value = [...ownSets.value, data]; },
    });
}
const drop = () => dialog.ask({ title: word('dropTitle'), about: asWritten(inLocale(inView.value, 'name', locale.value)), body: word('dropBody'), action: word('drop'), danger: true, said: word('dropped'), send: () => kept.drop(), after: () => router.push('/workforce/rooms') });

/* ── Publishing ───────────────────────────────────────────────────────────────────────── */

const since = shallowRef(null);
async function askToPublish() {
    await kept.flush();
    if (kept.isUnkept.value) return;
    since.value = kept.draft.value.published_since;
    isPublishing.value = true;
}
async function publish(note) {
    try {
        await kept.publish({ seen: since.value?.number ?? props.house.version.number, note });
    } catch (error) {
        // Somebody published while this was being read: theirs is shown, and the next press says that it was seen.
        if (error?.payload?.problems?.includes('another_was_published')) since.value = (await kept.read()).published_since;
        throw error;
    }
}
async function published() { isPublishing.value = false; ui.toast(word('published')); await router.push('/workforce/rooms'); }

/* ── The window ───────────────────────────────────────────────────────────────────────── */

const wide = typeof window !== 'undefined' && window.matchMedia ? window.matchMedia('(min-width: 1000px)') : { matches: true };
const isWide = ref(wide.matches !== false || !('media' in wide));
const measure = () => { isWide.value = wide.matches; };
const smaller = (event) => { if (event.key === 'Escape' && whole.value && !event.defaultPrevented) whole.value = false; };
onMounted(() => { wide.addEventListener?.('change', measure); window.addEventListener('keydown', smaller); });
onBeforeUnmount(() => { wide.removeEventListener?.('change', measure); window.removeEventListener('keydown', smaller); });
const how = computed(() => (isWide.value ? look.value : look.value === 'arrange' ? 'day' : look.value));
const trouble = () => { cannotDraw.value = true; tools.value = null; as.value = 'plan'; };
const other = (value) => { tools.value = null; taken.value = null; look.value = 'arrange'; steps.value = { undo: 0, redo: 0 }; as.value = value; };
const placed = (now) => { place.value = now.floor === null ? { ...place.value, building: now.building } : now; };
const tabs = computed(() => ['add', 'chosen', 'floors', 'building'].map((value) => ({ value, label: word(`tab.${value}`) })));
const drawnAs = computed(() => `${as.value} ${isWide.value}`);
</script>

<template>
  <div class="shop" :class="{ 'shop--whole': whole }">
    <DraftStands :state="kept.state.value" :refusals="kept.refusals.value" :at="kept.draft.value.updated_at" :since="kept.draft.value.published_since" :since-says="kept.draft.value.published_since ? versionSays(kept.draft.value.published_since) : null" @again="kept.again()" @load="emit('again')" @undo="tools?.undo()">
      <UiButton size="sm" variant="danger-quiet" @click="drop">{{ word('drop') }}</UiButton>
      <UiButton size="sm" variant="primary" :disabled="problems.length > 0" @click="askToPublish">{{ word('publish') }}</UiButton>
    </DraftStands>
    <p v-if="!isWide" class="shop__note" role="note">{{ word('narrow') }} <router-link to="/workforce/rooms#seats">{{ word('toSeats') }}</router-link></p>
    <p v-if="cannotDraw" class="shop__note" role="note">{{ word('cannotDraw') }}</p>
    <ProblemList :problems="problems" :saying="saying" :place-of="placeOf" @go="(id) => tools?.goTo(id)" />
    <div class="shop__work">
      <div class="shop__stage">
        <StageBar
          class="shop__bar"
          v-model:look="look" v-model:snap="snap" v-model:whole="whole" :as="as" :can-draw="!cannotDraw" :wide="isWide" :ready="tools !== null" :steps="steps" @as="other"
          @undo="tools?.undo()" @redo="tools?.redo()" @nearer="(by) => stage?.nearer(by)" @turn="(by) => stage?.turnBy(by)" @home="stage?.whole()"
        />
        <ArrangeStage
          :key="drawnAs" ref="stage" class="shop__picture" :layout="layout" :seats="house.seats" :names="names" :as="as" :look="how" :floor="place.floor" :snap="snap" :office="inView" :saying="saying"
          @change="changed" @problems="(list) => { problems = list; }" @pick="picked" @place="placed" @ready="(ready) => { tools = ready; }" @trouble="trouble" @held="(yes) => { isHeld = yes; }" @remove="remove()"
        />
        <SegmentedTabs v-if="layout.floors.length > 1" class="shop__floors" :model-value="place.floor" :options="layout.floors.map(({ id }) => ({ value: id, label: names.get(id) }))" :aria-label="t('workforce.arrange.rooms.floors')" @update:model-value="(id) => stage?.show(id)" />
      </div>
      <aside v-if="isWide" class="shop__side" :aria-label="word('tools')">
        <SegmentedTabs v-model="tab" :options="tabs" :aria-label="word('tools')" />
        <CataloguePart v-if="tab === 'add'" :tools="tools" :choices="choices" :sets="ownSets" />
        <ChosenPanel v-else-if="tab === 'chosen'" :taken="taken" :tools="tools" :layout="layout" :floor="place.floor" :names="names" :words="words" :most="choices.most" :sitting="sitters" @remove="remove()" @giveBack="giveBack" @keepAsSet="keepAsSet" />
        <FloorsPart v-else-if="tab === 'floors'" :layout="layout" :tools="tools" :floor="place.floor" :names="names" :seats="house.seats" :most="choices.most.floors" @show="(id) => stage?.show(id)" @remove="remove" />
        <BuildingPart v-else :layout="layout" :tools="tools" :character="choices.character" :most="choices.most" />
      </aside>
    </div>
    <KeysHelp v-if="isWide" />
    <p class="sr-only" role="status">{{ said }}</p>
    <LegalDialog :dialog="dialog" />
    <PublishDialog :open="isPublishing" :draft="kept.draft.value" :send="publish" :since="since" :since-says="since ? versionSays(since) : null" @close="isPublishing = false" @done="published" />
  </div>
</template>

<style scoped>
/* The office is the table one works at: it has the window, the tools lie over it, and the shelf stands beside it. */
.shop {
  --stage-height: max(460px, calc(100dvh - 274px));
  display: grid; gap: var(--space-2);
}
.shop--whole { --stage-height: 100%; position: fixed; inset: 0; z-index: 55; display: flex; flex-direction: column; padding: var(--space-3) var(--space-4); overflow: auto; background: var(--bg); }
.shop__work { display: grid; grid-template-columns: minmax(0, 1fr) 328px; gap: var(--space-2); align-items: start; }
.shop__stage { position: relative; min-width: 0; }
/* In the whole window the picture takes what the lines over it leave, so the floors at its foot stay in sight. */
.shop--whole .shop__work { flex: 1 0 460px; grid-template-rows: minmax(0, 1fr); height: 0; }
.shop--whole .shop__stage { height: 100%; }
.shop__picture { height: var(--stage-height); }
.shop__bar { position: absolute; inset-block-start: 12px; inset-inline: 12px; z-index: 3; }
.shop__floors { position: absolute; inset-block-end: 14px; inset-inline: 0; z-index: 3; margin-inline: auto; background: var(--hq-glass); box-shadow: inset 0 0 0 1px var(--hq-glass-rim), var(--hq-glass-shade); }
.shop__side { display: grid; grid-auto-rows: max-content; align-content: start; gap: var(--space-3); height: var(--stage-height); padding: var(--space-4); overflow: auto; border-radius: var(--corner-tile); background: var(--surface); scrollbar-width: thin; }
.shop__note a { color: inherit; font-weight: var(--weight-name); }
.shop__note { margin: 0; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--surface); font-size: var(--type-1); line-height: var(--leading-body); }
@media (max-width: 999px) {
    .shop { --stage-height: 56dvh; }
    .shop__work { grid-template-columns: minmax(0, 1fr); }
    .shop--whole { --stage-height: 56dvh; }
    .shop--whole .shop__work { flex: none; grid-template-rows: none; height: auto; }
    .shop--whole .shop__stage { height: auto; }
    /* In a small window the tools stand over the picture and the floors beneath it, and nothing lies on the house. */
    .shop__stage { display: grid; gap: var(--space-2); }
    .shop__bar { position: static; }
    .shop__floors { position: static; max-width: 100%; box-shadow: none; }
}
</style>
