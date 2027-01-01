<script setup>
/*
 * The arrangement of the office that is in force, drawn, with what it changed. Two versions are laid beside each other
 * where one asks for it, and then what is in force is one line over them. Every version stands under it by what brought
 * it about, a dot for each desk, those it added lit. Going back makes a new version.
 */
import { computed, nextTick, ref, watch } from 'vue';
import DotLine from '../../../components/marks/DotLine.vue';
import HousePlan from '../../../components/workforce/arrange/HousePlan.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TablePager from '../../../components/TablePager.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber, formatTime } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { namesIn } from '../../../lib/workforce/arrange.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useHouseWords } from '../../../composables/useHouseWords.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.arrange.versions.${key}`, values);
const office = useWorkforceApi();
const { versionSays, sizeOf } = useHouseWords();
const list = useWorkforceList((ask, { page, per_page: size }) => ask('/layout/versions', { page, per_page: size }), ['older', 'newer']);
/** Not `from` and `to`, which are the days of the whole center. */
const both = computed(() => { const { older, newer } = list.filters.value; return older && newer && older !== newer ? { from: older, to: newer } : null; });
const compared = useWorkforceResource((ask) => ask('/layout/compare', both.value), { also: () => both.value, ready: () => both.value !== null });
watch(both, (now) => { if (now === null) compared.clear(); });
/** The house as it stands, whichever page of its versions is open. */
const house = useWorkforceResource((ask) => ask('/layout'), { immediate: true });
const stands = computed(() => house.data.value?.data ?? null);
const inForce = computed(() => list.rows.value.find(({ holds }) => holds) ?? stands.value?.version ?? null);
const newest = computed(() => inForce.value?.number ?? null);
const numbers = computed(() => [...new Set([...list.rows.value.map(({ number }) => number), ...[list.filters.value.older, list.filters.value.newer].map(Number)])].filter(Boolean).sort((a, b) => b - a).map((n) => ({ value: String(n), label: isolateFigures(word('one', { n: formatNumber(n) })) })));

/** The first is the only one: nothing stands beside it yet. */
const isOnlyOne = computed(() => list.meta.value !== null && numbers.value.length === 1 && (list.meta.value.total ?? 1) <= 1);
const dialog = useDialog(() => { list.set({ page: 1 }); list.resource.load(); house.load(); });
/** Somebody published meanwhile: the list tells theirs, and the next question names it. */
function outrun(error) {
    if (error?.payload?.problems?.includes('another_was_published')) { list.resource.load(); house.load(); }
    throw error;
}
const goBack = (one, seen = newest.value) => dialog.ask({
    title: isolateFigures(word('backTitle', { n: formatNumber(one.number) })), body: `${isolateFigures(versionSays(inForce.value))} ${word('backBody')}`, action: word('back'), said: word('went'),
    fields: [{ key: 'note', type: 'text', label: t('workforce.arrange.publish.note'), hint: t('workforce.arrange.publish.noteHint') }],
    // Only the version that was named in this question counts as seen.
    send: ({ note }) => office.post(`/layout/versions/${one.number}/restore`, { seen, note: note || null }).catch(outrun),
});

const shown = ref(null);
/** What differs stands above the list, and is gone to: one far down the list would not see that it came. */
function beside(one) {
    list.set({ older: String(one.number), newer: String(newest.value) });
    nextTick(() => shown.value?.$el?.scrollIntoView?.({ block: 'start' }));
}
const told = computed(() => compared.data.value?.data ?? null);
function linesOf(two) {
    if (two === null) return [];
    const floorOf = (room) => ['to', 'from'].map((side) => two[side].layout.floors.find((one) => one.rooms.some(({ id }) => id === room))?.id).find(Boolean) ?? null;
    const [before, after] = ['from', 'to'].map((side) => namesIn(two[side].layout, locale.value));
    const nameOf = (id) => asWritten(after.get(id) ?? before.get(id) ?? '');
    const { floors, rooms, building } = two;

    return [
        ...floors.added.map((id) => ({ key: id, floor: id, said: word('floorAdded', { name: nameOf(id) }) })), ...floors.removed.map((id) => ({ key: id, floor: id, said: word('floorRemoved', { name: nameOf(id) }) })),
        ...building.map((what) => ({ key: what, said: word(`building.${what}`) })).filter(({ said }) => Boolean(said)),
        ...rooms.map((one) => ({ key: one.room, room: one.room, floor: floorOf(one.room), name: nameOf(one.room), said: `${formatList(one.changes.map((change) => word(`change.${change}`)), locale.value)}${one.desks.from !== one.desks.to ? `, ${word('desks', { from: formatNumber(one.desks.from ?? 0), to: formatNumber(one.desks.to ?? 0) })}` : ''}` })).map((one) => ({ ...one, said: `${one.name}: ${one.said}`, what: one.said })),
    ];
}
const lines = computed(() => linesOf(told.value));
const roomsOf = (two) => new Set((two?.rooms ?? []).map(({ room }) => room));
/** The rooms that differ, marked in both plans, and the one whose line was pressed. */
const marked = computed(() => roomsOf(told.value));
const asked = ref(null);
/** One choice of the floor for both plans. It begins where something changed. */
const floor = ref(null);
const floors = computed(() => { const all = new Map(); for (const side of ['to', 'from']) for (const one of told.value?.[side].layout.floors ?? []) if (!all.has(one.id)) all.set(one.id, inLocale(one, 'label', locale.value) || one.id); return [...all].map(([value, label]) => ({ value, label })); });
const has = (side) => told.value[side].layout.floors.some(({ id }) => id === floor.value);
watch(told, (now) => { asked.value = null; floor.value = now === null ? null : lines.value.find((line) => line.floor)?.floor ?? floors.value[0]?.value ?? null; }, { immediate: true });
function go(line) { floor.value = line.floor; asked.value = line.room ?? null; }
/** The earlier of the two, where the other is what holds: having seen both, one goes back from here. */
const wayBack = computed(() => { const { from, to } = told.value ?? {}; return to?.version.number === newest.value && from.version.number !== newest.value ? from.version : null; });

/** What the version in force changed in the one it was made of. While two others are compared nobody asks for it. */
const last = computed(() => (inForce.value?.from && !both.value ? { from: inForce.value.from, to: inForce.value.number } : null));
const since = useWorkforceResource((ask) => ask('/layout/compare', last.value), { also: () => last.value, ready: () => last.value !== null });
const its = computed(() => (last.value && since.data.value?.data.to.version.number === newest.value ? since.data.value.data : null));
/** The house stands on the floor that changed from the first moment, so what changed is waited for. */
const isKnown = computed(() => both.value !== null || ((stands.value !== null || house.error.value) && (last.value === null || its.value !== null || Boolean(since.error.value))));
/** An office without a house has nothing in force, and nothing is waited for. */
const isComing = computed(() => !house.error.value && (inForce.value !== null || stands.value === null));
const itsLines = computed(() => linesOf(its.value));
const itsRooms = computed(() => roomsOf(its.value));
const near = ref(null);
const onFloor = ref(null);
/** Only a floor that still stands is shown: what was removed is said and not drawn. */
const isThere = (id) => stands.value?.layout?.floors.some((one) => one.id === id) === true;
watch([its, () => stands.value?.layout], () => { near.value = null; onFloor.value = itsLines.value.find((line) => isThere(line.floor))?.floor ?? null; }, { immediate: true });
function look(line) { onFloor.value = line.floor; near.value = line.room ?? null; }

/** Versions that came one after the other on a day, for the same reason and by the same hand, are told once. */
const runs = computed(() => {
    const all = [];
    for (const one of list.rows.value) {
        const [day, why, who] = [formatDate(one.at, locale.value), inLocale(one, 'text', locale.value), one.made_by ? inLocale(one.made_by, 'name', locale.value) : null];
        const key = [day, why, who].join('|');
        if (all.at(-1)?.key !== key) all.push({ key, id: one.number, why, says: `${day}${locale.value === 'ar' ? '،' : ','} ${who === null ? word('itself') : word('who', { who: asWritten(who) })}`, rows: [] });
        all.at(-1).rows.push(one);
    }
    return all;
});
const most = computed(() => Math.max(1, ...list.rows.value.map(({ desks }) => desks)));
/** How many desks it has more than the one it was made of, where that one is told as well. */
const added = (one) => { const before = list.rows.value.find(({ number }) => number === one.from); return before ? Math.max(0, one.desks - before.desks) : 0; };
</script>

<template>
  <WorkforcePage :title="t('workforce.arrange.pages.versions')" :subtitle="word('subtitle')">
    <section v-if="inForce && isKnown" class="now" :class="{ 'now--band': both || !stands?.layout }" :aria-label="word('holds')">
      <div v-if="!both && stands?.layout" class="now__house">
        <HousePlan v-model:floor="onFloor" :layout="stands.layout" :marked="itsRooms" :chosen="near" :label="word('one', { n: formatNumber(inForce.number) })" />
      </div>
      <div class="now__side">
        <h2>{{ word('holds') }}</h2>
        <span class="now__number num" aria-hidden="true">{{ formatNumber(inForce.number) }}</span>
        <div class="now__said">
          <p>{{ isolateFigures(versionSays(inForce)) }}</p>
          <p v-if="inForce.note" class="now__note"><bdi>{{ inForce.note }}</bdi></p>
          <small>{{ isolateFigures(sizeOf(inForce)) }}</small>
        </div>
        <div v-if="isOnlyOne" class="now__what">
          <h3>{{ word('onlyOne') }}</h3>
          <p>{{ word('onlyOneMeans') }}</p>
          <OpenableLink class="now__way" to="/workforce/rooms/arrange">{{ t('workforce.arrange.pages.arrange') }}</OpenableLink>
        </div>
        <div v-else-if="last" class="now__what">
          <h3>{{ isolateFigures(word('since', { n: formatNumber(last.from) })) }}</h3>
          <ResourceState :resource="since" :rows="2" depth="line">
            <p v-if="itsLines.length === 0">{{ word('same') }}</p>
            <ul v-else class="lines lines--on">
              <li v-for="line in itsLines" :key="line.key"><button v-if="isThere(line.floor)" type="button" class="lines__one" :aria-pressed="line.room ? near === line.room : undefined" @click="look(line)">{{ isolateFigures(line.said) }}</button><p v-else class="lines__one">{{ isolateFigures(line.said) }}</p></li>
            </ul>
          </ResourceState>
        </div>
      </div>
    </section>
    <PageComing v-else-if="isComing" state="loading" form="lead" :rows="[620]" />
    <StateBlock v-if="stands === null && ['error', 'offline'].includes(house.state.value)" :state="house.state.value" :over="t('workforce.arrange.rooms.stands')" @retry="house.load()" />
    <WorkforceRegion v-if="!isOnlyOne && (inForce || house.error.value)" ref="shown" class="shown" :title="word('compare')" :subtitle="both ? null : word('compareHow')">
      <template #actions>
        <div class="pick">
          <UiField :label="word('from')" for-id="v-from"><UiSelect id="v-from" :model-value="list.filters.value.older" :options="numbers" :placeholder="word('choose')" @update:model-value="(older) => list.set({ older })" /></UiField>
          <UiField :label="word('to')" for-id="v-to"><UiSelect id="v-to" :model-value="list.filters.value.newer" :options="numbers" :placeholder="word('choose')" @update:model-value="(newer) => list.set({ newer })" /></UiField>
          <UiButton v-if="both" variant="ghost" @click="list.set({ older: '', newer: '' })">{{ word('close') }}</UiButton>
        </div>
      </template>
      <div v-if="both" class="compare">
        <div v-if="told" class="compare__plans">
          <SegmentedTabs v-if="floors.length > 1" v-model="floor" :options="floors" :aria-label="t('workforce.arrange.rooms.floors')" />
          <div class="compare__two">
            <section v-for="side in ['from', 'to']" :key="side">
              <header><h3>{{ isolateFigures(word('one', { n: formatNumber(told[side].version.number) })) }}</h3><UiButton v-if="side === 'from' && wayBack" size="sm" variant="primary" :aria-label="`${word('back')}: ${wayBack.number}`" @click="goBack(wayBack)">{{ word('back') }}</UiButton></header>
              <HousePlan v-if="has(side)" bare :floor="floor" :layout="told[side].layout" :marked="marked" :chosen="asked" :label="word('one', { n: formatNumber(told[side].version.number) })" />
              <p v-else>{{ word(side === 'from' ? 'floorAdded' : 'floorRemoved', { name: floors.find(({ value }) => value === floor)?.label ?? '' }) }}</p>
            </section>
          </div>
        </div>
        <div class="compare__side">
          <h3>{{ word('between') }}</h3>
          <ResourceState :resource="compared" :rows="3">
              <p v-if="lines.length === 0">{{ word('same') }}</p>
              <ul v-else class="lines">
                <li v-for="line in lines" :key="line.key"><component :is="line.floor ? 'button' : 'p'" :type="line.floor ? 'button' : undefined" class="lines__one" :aria-pressed="line.floor && line.room ? asked === line.room : undefined" @click="line.floor && go(line)"><template v-if="line.name"><b>{{ line.name }}<span class="sr-only">: </span></b>{{ isolateFigures(line.what) }}</template><template v-else>{{ isolateFigures(line.said) }}</template></component></li>
              </ul>
          </ResourceState>
        </div>
      </div>
    </WorkforceRegion>
    <WorkforceRegion v-if="!isOnlyOne" :title="word('all')" :subtitle="word('dots')" :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
      <section v-for="run in runs" :key="run.id" class="run">
        <header><h3>{{ isolateFigures(run.why) }}</h3><p>{{ isolateFigures(run.says) }}</p></header>
        <ol class="versions">
          <li v-for="one in run.rows" :key="one.number" :class="{ 'versions__now': one.holds }">
            <span class="versions__number num" role="img" :aria-label="word('one', { n: formatNumber(one.number) })">{{ formatNumber(one.number) }}</span>
            <div class="versions__desks"><DotLine :count="one.desks" :added="added(one)" :most="most" :lit="one.holds" /></div>
            <small>{{ isolateFigures(sizeOf(one)) }}</small>
            <time class="num" :datetime="one.at">{{ formatTime(one.at, locale) }}</time>
            <strong v-if="one.holds">{{ word('holds') }}</strong>
            <span v-else-if="newest" class="versions__acts">
              <UiButton size="sm" variant="ghost" :aria-label="`${word('beside')}: ${one.number}`" @click="beside(one)">{{ word('beside') }}</UiButton>
              <UiButton size="sm" variant="ghost" :aria-label="`${word('back')}: ${one.number}`" @click="goBack(one)">{{ word('back') }}</UiButton>
            </span>
            <p v-if="one.note && !one.holds"><bdi>{{ one.note }}</bdi></p>
          </li>
        </ol>
      </section>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
/* The house in force is the page; which version it is and what it changed stand beside it on its own blue. */
.now { display: grid; grid-template-columns: minmax(0, 1fr) 316px; gap: var(--space-2); }
.now__house { min-width: 0; padding: var(--space-5); border-radius: var(--corner-tile); background: var(--hq-plan-sky); color: var(--hq-ink); }
.now__side { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; padding: var(--space-5); border-radius: var(--corner-tile); background: var(--hq-day); color: var(--hq-on-day); }
.now p { margin: 0; font-size: var(--type-2); line-height: var(--leading-read); overflow-wrap: anywhere; }
.now h2, .now h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-lead); }
.now__number { font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.now__said { display: grid; gap: var(--space-2); }
.now__said small { font-size: var(--type-1); }
.now__what { display: grid; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); border-block-start: 1px solid currentColor; }
.now__way { display: inline-flex; align-items: center; justify-self: start; min-height: 44px; padding: 0 var(--space-5); border-radius: var(--corner-pill); font-size: var(--type-1); text-decoration: none; color: var(--hq-day-a); background: var(--hq-on-day); }
/* While two are compared, what is in force is one line over them. */
.now--band { grid-template-columns: minmax(0, 1fr); }
.now--band .now__side { flex-direction: row; align-items: center; gap: var(--space-5); padding-block: var(--space-4); }
.now--band .now__number { font-size: var(--type-6); }
.now--band .now__said { gap: 0; }
.shown { scroll-margin-block-start: 140px; }
.pick { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3); }
.pick > :not(button) { inline-size: 180px; }
/* Both plans, and under them what differs, each room a way to its place in them. */
.compare { display: grid; gap: var(--space-5); }
.compare__side { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.compare__side p, .compare__two p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.compare__two header { min-block-size: 40px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); }
.lines { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.lines__one { width: 100%; padding: var(--space-2) var(--space-4); font: inherit; font-size: var(--type-1); line-height: var(--leading-body); text-align: start; color: var(--text); background: var(--control); border: 0; border-radius: var(--corner-small); overflow-wrap: anywhere; }
button.lines__one { cursor: pointer; }
button.lines__one:hover { background: var(--control-lit); }
.lines__one[aria-pressed='true'], button.lines__one[aria-pressed='true']:hover { color: var(--on-bone); background: var(--bone); }
.lines__one:focus-visible { outline: 2px solid var(--accent-ink); outline-offset: 2px; }
/* Under both plans each room is a row: its name, and beside it in what it differs. */
.compare__side .lines { grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); gap: 0 var(--space-7); }
.compare__side .lines li { border-block-start: 1px solid var(--line); }
.compare__side .lines__one { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 5fr); gap: var(--space-3); block-size: 100%; min-block-size: 40px; padding: var(--space-2); background: none; }
.compare__side .lines__one > b { font-weight: var(--weight-name); }
.compare__side .lines__one:not(:has(b)) { grid-template-columns: minmax(0, 1fr); font-weight: var(--weight-name); }
.compare__side button.lines__one:hover { background: var(--control); }
.compare__side button.lines__one[aria-pressed='true'], .compare__side button.lines__one[aria-pressed='true']:hover { background: var(--bone); }
.lines--on .lines__one, .lines--on button.lines__one:hover { color: var(--hq-ink); background: var(--hq-plate); }
.lines--on p.lines__one { padding: 0; color: inherit; background: none; }
.lines--on .lines__one[aria-pressed='true'], .lines--on button.lines__one[aria-pressed='true']:hover { color: var(--hq-day-a); background: var(--hq-on-day); }
.lines--on .lines__one:focus-visible { outline-color: var(--hq-on-day); }
.compare__plans { display: grid; align-content: start; justify-items: start; gap: var(--space-3); min-width: 0; }
.compare__two { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: var(--space-2); width: 100%; }
.compare__two > section { display: grid; align-content: start; gap: var(--space-2); min-width: 0; padding: var(--space-4) var(--space-4) var(--space-6); border-radius: var(--corner-tile); background: var(--hq-plan-sky); color: var(--hq-ink); }
.compare h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-lead); }
/* Why it came about, once; under it each version by its number and its desks. */
.run { display: grid; gap: var(--space-2) var(--space-5); padding-block: var(--space-4); }
.run + .run { border-block-start: 1px solid var(--line); }
.run h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.run header p, .versions p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.versions { margin: 0; padding: 0; list-style: none; min-width: 0; }
.versions li { display: grid; grid-template-columns: 44px minmax(0, 1fr) minmax(200px, auto) 72px 250px; align-items: center; gap: var(--space-1) var(--space-4); min-height: 40px; }
.versions li > p { grid-column: 2 / -1; padding-block-end: var(--space-2); }
.versions__number { font-size: var(--type-4); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.versions small, .versions time { font-size: var(--type-1); color: var(--text-2); }
.versions strong { justify-self: end; padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--hq-day-a); color: var(--hq-on-day); font-size: var(--type-0); }
.versions__acts { display: flex; justify-content: end; gap: var(--space-1); white-space: nowrap; }
@media (min-width: 1100px) { .run { grid-template-columns: 220px minmax(0, 1fr); } }
@media (max-width: 1099px) { .now { grid-template-columns: minmax(0, 1fr); } .now__house { padding: var(--space-4); } }
@media (max-width: 699px) {
  .now--band .now__side { flex-wrap: wrap; gap: var(--space-2) var(--space-4); }
  .now--band .now__said { flex: 1 1 100%; }
  .pick { inline-size: 100%; }
  .pick > :not(button) { flex: 1 1 130px; inline-size: auto; min-inline-size: 0; }
  .versions li { grid-template-columns: 44px minmax(0, 1fr) auto; padding-block: var(--space-2); }
  .versions small { grid-row: 1; grid-column: 2; }
  .versions li > p { grid-column: 1 / -1; }
  .versions time { grid-row: 1; grid-column: 3; }
  .versions__desks { grid-column: 1 / -1; }
  .versions__acts, .versions strong { grid-column: 1 / -1; justify-content: start; justify-self: start; }
}
</style>
