<script setup>
/* Every version of the house, what lies between two of them, and the way back to an earlier one. Going back makes a new version. */
import { computed, nextTick, ref, watch } from 'vue';
import HousePlan from '../../../components/workforce/arrange/HousePlan.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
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
const lines = computed(() => {
    if (told.value === null) return [];
    const [before, after] = ['from', 'to'].map((side) => namesIn(told.value[side].layout, locale.value));
    const nameOf = (id) => asWritten(after.get(id) ?? before.get(id) ?? '');
    const { floors, rooms, building } = told.value;

    return [
        ...floors.added.map((id) => word('floorAdded', { name: nameOf(id) })), ...floors.removed.map((id) => word('floorRemoved', { name: nameOf(id) })),
        ...building.map((what) => word(`building.${what}`)).filter(Boolean),
        ...rooms.map((one) => `${nameOf(one.room)}: ${formatList(one.changes.map((change) => word(`change.${change}`)), locale.value)}${one.desks.from !== one.desks.to ? `, ${word('desks', { from: formatNumber(one.desks.from ?? 0), to: formatNumber(one.desks.to ?? 0) })}` : ''}`),
    ];
});
</script>

<template>
  <WorkforcePage :title="t('workforce.arrange.pages.versions')" :subtitle="word('subtitle')">
    <WorkforceRegion :title="word('compare')" :subtitle="word('compareHow')">
      <div class="pick">
        <UiField :label="word('from')" for-id="v-from"><UiSelect id="v-from" :model-value="list.filters.value.older" :options="numbers" :placeholder="word('choose')" @update:model-value="(older) => list.set({ older })" /></UiField>
        <UiField :label="word('to')" for-id="v-to"><UiSelect id="v-to" :model-value="list.filters.value.newer" :options="numbers" :placeholder="word('choose')" @update:model-value="(newer) => list.set({ newer })" /></UiField>
      </div>
    </WorkforceRegion>
    <WorkforceRegion v-if="both" ref="shown" class="shown" :title="word('between')" :resource="compared">
      <div v-if="told" class="between">
        <p v-if="lines.length === 0">{{ word('same') }}</p>
        <ul v-else class="between__lines"><li v-for="(line, n) in lines" :key="n">{{ isolateFigures(line) }}</li></ul>
        <div class="between__two">
          <section v-for="side in ['from', 'to']" :key="side"><h3>{{ isolateFigures(word('one', { n: formatNumber(told[side].version.number) })) }}</h3><HousePlan :layout="told[side].layout" :label="word('one', { n: formatNumber(told[side].version.number) })" /></section>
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
      <TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.pick { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 260px)); gap: var(--space-3) var(--space-4); }
.shown { scroll-margin-block-start: 140px; }
.between { display: grid; gap: var(--space-4); }
.between p { margin: 0; }
.between__lines { margin: 0; padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-read); }
.between__two { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: var(--space-2); }
.between__two > section { padding: var(--space-4) var(--space-5) var(--space-6); border-radius: var(--corner-tile); background: radial-gradient(75% 70% at 50% 45%, var(--hq-plan-ground-lit), var(--hq-plan-ground)); color: var(--hq-ink); }
h3 { margin: 0 0 var(--space-2); font-size: var(--type-3); font-weight: var(--weight-lead); }
.versions { margin: 0; padding: 0; list-style: none; }
.versions li { display: grid; grid-template-columns: 76px minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-4); padding: var(--space-3) 0; }
/* The number leads, and the version in force is a block of its own. */
.versions__number { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.versions .versions__now { padding: var(--space-5); color: var(--hq-on-day); background: linear-gradient(165deg, var(--hq-day-a), var(--hq-day-b)); border: 0; border-radius: var(--corner-inner); }
.versions__now .versions__number { font-size: var(--type-6); }
.versions .versions__now + li { border-block-start: 0; }
.versions .versions__now small { color: inherit; }
.versions li + li { border-block-start: 1px solid var(--border); }
.versions p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.versions strong { margin-inline-start: var(--space-2); padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--hq-on-day); color: var(--hq-day-a); font-size: var(--type-0); }
.versions small { font-size: var(--type-0); color: var(--text-muted); }
.versions__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
@media (max-width: 699px) { .versions li { grid-template-columns: 52px minmax(0, 1fr); } .versions__acts { grid-column: 2; } .versions__now .versions__number { font-size: var(--type-5); } }
</style>
