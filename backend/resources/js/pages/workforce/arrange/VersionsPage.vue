<script setup>
/* Every version of the house, what lies between two of them, and the way back to an earlier one. Going back makes a new version. */
import { computed, nextTick, ref, watch } from 'vue';
import HousePlan from '../../../components/workforce/arrange/HousePlan.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList, formatNumber } from '../../../lib/format.js';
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
/** The version in force: among those shown, or read by itself on a page that does not have it. */
const isElsewhere = () => list.resource.data.value !== null && !list.rows.value.some(({ holds }) => holds);
const house = useWorkforceResource((ask) => ask('/layout'), { also: isElsewhere, ready: isElsewhere });
const inForce = computed(() => list.rows.value.find(({ holds }) => holds) ?? house.data.value?.data.version ?? null);
const newest = computed(() => inForce.value?.number ?? null);
const numbers = computed(() => [...new Set([...list.rows.value.map(({ number }) => number), ...[list.filters.value.older, list.filters.value.newer].map(Number)])].filter(Boolean).sort((a, b) => b - a).map((n) => ({ value: String(n), label: isolateFigures(word('one', { n: formatNumber(n) })) })));

/** The first is the only one: nothing stands beside it yet. */
const isOnlyOne = computed(() => list.meta.value !== null && numbers.value.length === 1 && (list.meta.value.total ?? 1) <= 1);
const dialog = useDialog(() => { list.set({ page: 1 }); list.resource.load(); });
/** Somebody published meanwhile: the list tells theirs, and the next question names it. */
function outrun(error) {
    if (error?.payload?.problems?.includes('another_was_published')) { list.resource.load(); if (isElsewhere()) house.load(); }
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
const floorOf = (room) => ['to', 'from'].map((side) => told.value[side].layout.floors.find((one) => one.rooms.some(({ id }) => id === room))?.id).find(Boolean) ?? null;
const lines = computed(() => {
    if (told.value === null) return [];
    const [before, after] = ['from', 'to'].map((side) => namesIn(told.value[side].layout, locale.value));
    const nameOf = (id) => asWritten(after.get(id) ?? before.get(id) ?? '');
    const { floors, rooms, building } = told.value;

    return [
        ...floors.added.map((id) => ({ key: id, floor: id, said: word('floorAdded', { name: nameOf(id) }) })), ...floors.removed.map((id) => ({ key: id, floor: id, said: word('floorRemoved', { name: nameOf(id) }) })),
        ...building.map((what) => ({ key: what, said: word(`building.${what}`) })).filter(({ said }) => Boolean(said)),
        ...rooms.map((one) => ({ key: one.room, room: one.room, floor: floorOf(one.room), said: `${nameOf(one.room)}: ${formatList(one.changes.map((change) => word(`change.${change}`)), locale.value)}${one.desks.from !== one.desks.to ? `, ${word('desks', { from: formatNumber(one.desks.from ?? 0), to: formatNumber(one.desks.to ?? 0) })}` : ''}` })),
    ];
});
/** The rooms that differ, marked in both plans, and the one whose line was pressed. */
const marked = computed(() => new Set((told.value?.rooms ?? []).map(({ room }) => room)));
const asked = ref(null);
/** One choice of the floor for both plans. It begins where something changed. */
const floor = ref(null);
const floors = computed(() => { const all = new Map(); for (const side of ['to', 'from']) for (const one of told.value?.[side].layout.floors ?? []) if (!all.has(one.id)) all.set(one.id, inLocale(one, 'label', locale.value) || one.id); return [...all].map(([value, label]) => ({ value, label })); });
const has = (side) => told.value[side].layout.floors.some(({ id }) => id === floor.value);
watch(told, (now) => { asked.value = null; floor.value = now === null ? null : lines.value.find((line) => line.floor)?.floor ?? floors.value[0]?.value ?? null; }, { immediate: true });
function go(line) { floor.value = line.floor; asked.value = line.room ?? null; }
</script>

<template>
  <WorkforcePage :title="t('workforce.arrange.pages.versions')" :subtitle="word('subtitle')">
    <NothingYet v-if="isOnlyOne" leads :text="word('onlyOne')" :means="word('onlyOneMeans')"><OpenableLink to="/workforce/rooms/arrange">{{ t('workforce.arrange.pages.arrange') }}</OpenableLink></NothingYet>
    <WorkforceRegion v-else ref="shown" class="shown" :title="word('compare')" :subtitle="word('compareHow')">
      <div class="compare" :class="{ 'compare--both': both }">
        <div class="compare__side">
          <div class="pick">
            <UiField :label="word('from')" for-id="v-from"><UiSelect id="v-from" :model-value="list.filters.value.older" :options="numbers" :placeholder="word('choose')" @update:model-value="(older) => list.set({ older })" /></UiField>
            <UiField :label="word('to')" for-id="v-to"><UiSelect id="v-to" :model-value="list.filters.value.newer" :options="numbers" :placeholder="word('choose')" @update:model-value="(newer) => list.set({ newer })" /></UiField>
          </div>
          <template v-if="both">
            <h3>{{ word('between') }}</h3>
            <ResourceState :resource="compared" :rows="3">
              <p v-if="lines.length === 0">{{ word('same') }}</p>
              <ul v-else class="lines">
                <li v-for="line in lines" :key="line.key"><button v-if="line.floor" type="button" class="lines__one" :aria-pressed="line.room ? asked === line.room : undefined" @click="go(line)">{{ isolateFigures(line.said) }}</button><p v-else class="lines__one">{{ isolateFigures(line.said) }}</p></li>
              </ul>
            </ResourceState>
          </template>
        </div>
        <div v-if="both && told" class="compare__plans">
          <SegmentedTabs v-if="floors.length > 1" v-model="floor" :options="floors" :aria-label="t('workforce.arrange.rooms.floors')" />
          <div class="compare__two">
            <section v-for="side in ['from', 'to']" :key="side">
              <h3>{{ isolateFigures(word('one', { n: formatNumber(told[side].version.number) })) }}</h3>
              <HousePlan v-if="has(side)" bare :floor="floor" :layout="told[side].layout" :marked="marked" :chosen="asked" :label="word('one', { n: formatNumber(told[side].version.number) })" />
              <p v-else>{{ word(side === 'from' ? 'floorAdded' : 'floorRemoved', { name: floors.find(({ value }) => value === floor)?.label ?? '' }) }}</p>
            </section>
          </div>
        </div>
      </div>
    </WorkforceRegion>
    <WorkforceRegion :title="word('all')" :resource="list.resource" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
      <ol class="versions">
        <li v-for="one in list.rows.value" :key="one.number" :class="{ 'versions__now': one.holds }">
          <span class="versions__number num" aria-hidden="true">{{ formatNumber(one.number) }}</span>
          <div class="versions__said">
            <p class="versions__one">{{ isolateFigures(versionSays(one)) }} <strong v-if="one.holds">{{ word('holds') }}</strong></p>
            <p v-if="one.note"><bdi>{{ one.note }}</bdi></p>
            <small>{{ isolateFigures(sizeOf(one)) }}</small>
          </div>
          <span v-if="!one.holds" class="versions__acts">
            <UiButton v-if="newest" size="sm" :aria-label="`${word('beside')}: ${one.number}`" @click="beside(one)">{{ word('beside') }}</UiButton>
            <UiButton v-if="newest" size="sm" :aria-label="`${word('back')}: ${one.number}`" @click="goBack(one)">{{ word('back') }}</UiButton>
          </span>
        </li>
      </ol>
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.shown { scroll-margin-block-start: 140px; }
/* The choice and what it says on one side, both plans beside it, all of it in one window. */
.compare { display: grid; gap: var(--space-5); }
.compare__side { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
.compare__side p, .compare__two p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.pick { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 280px)); gap: var(--space-3) var(--space-4); }
.lines { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.lines__one { width: 100%; padding: var(--space-2) var(--space-4); font: inherit; font-size: var(--type-1); line-height: var(--leading-body); text-align: start; color: var(--text); background: var(--control); border: 0; border-radius: var(--corner-small); overflow-wrap: anywhere; }
button.lines__one { cursor: pointer; }
button.lines__one:hover { background: var(--control-lit); }
.lines__one[aria-pressed='true'], button.lines__one[aria-pressed='true']:hover { color: var(--on-bone); background: var(--bone); }
.lines__one:focus-visible { outline: 2px solid var(--accent-ink); outline-offset: 2px; }
.compare__plans { display: grid; align-content: start; justify-items: start; gap: var(--space-3); min-width: 0; }
.compare__two { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: var(--space-2); width: 100%; }
.compare__two > section { min-width: 0; padding: var(--space-4) var(--space-4) var(--space-6); border-radius: var(--corner-tile); background: var(--hq-plan-sky); color: var(--hq-ink); }
@media (min-width: 1000px) { .compare--both { grid-template-columns: 280px minmax(0, 1fr); } }
h3 { margin: 0 0 var(--space-2); font-size: var(--type-3); font-weight: var(--weight-lead); }
.versions { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 460px), 1fr)); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.versions li { display: grid; grid-template-columns: 76px minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-4); padding-block: var(--space-3); padding-inline: var(--space-5) var(--space-4); background: var(--control); border-radius: var(--corner-inner); }
/* The number leads, and the version in force is a block of its own. */
.versions__number { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.versions .versions__now { grid-column: 1 / -1; padding: var(--space-5); color: var(--hq-on-day); background: var(--hq-day); border: 0; border-radius: var(--corner-inner); }
.versions__now .versions__number { font-size: var(--type-6); }
.versions .versions__now small { color: inherit; }
.versions p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.versions strong { display: inline-block; white-space: nowrap; margin-inline-start: var(--space-2); padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--hq-on-day); color: var(--hq-day-a); font-size: var(--type-0); }
.versions small { font-size: var(--type-0); color: var(--text-muted); }
.versions__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
@media (max-width: 699px) { .versions li { grid-template-columns: 52px minmax(0, 1fr); } .versions__acts { grid-column: 1 / -1; } .versions__acts > * { flex: 1 1 auto; white-space: nowrap; } .versions__now .versions__number { font-size: var(--type-5); } }
</style>
