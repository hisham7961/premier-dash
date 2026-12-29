<script setup>
/*
 * What changed at competitors. Over the list of all of them stands the line of what moved, with what weighed most on the signal and who moved
 * most often; then the changes day by day, each with what it was and what it is, how much it weighs and why.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import FilterBar from '../../legal/FilterBar.vue';
import Gripping from '../../layout/Gripping.vue';
import MoveLine from './MoveLine.vue';
import NeedsYou from '../../layout/NeedsYou.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import PriceMove from './PriceMove.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiIcon from '../../UiIcon.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { changeAsMatter, DIMENSIONS, inTheWayOfThePage, labelOf } from '../../../lib/strategy/rivals.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    /** Of one competitor only. */
    rival: { type: Number, default: null },
});
const { t, locale } = useI18n();
const { choices } = useRivalForms();
const word = (key, values) => t(`strategy.rivals.changes.${key}`, values);
const list = useStrategyList((ask, params) => ask('/rival-changes', { ...params, ...(props.rival ? { rival: props.rival } : {}) }), ['weight', 'dimension', 'from', 'to'], { also: () => props.rival });
const { resource, meta, filters, set, clear, isNarrowed } = list;
const evidence = ref(null);
const day = (value) => formatDate(value, locale.value);

/** All that is on record lately, whatever the list under it is narrowed to. */
const lately = useStrategyResource((ask) => ask('/rival-changes', { per_page: 100 }), { ready: () => props.rival === null });
const all = computed(() => lately.data.value?.data ?? []);
const saysOf = (one) => inTheWayOfThePage(isolateFigures(sentenceOf(one.said, locale.value)), locale.value);
const addressOf = (one) => `/strategy/changes?change=${one.id}`;
const drawn = computed(() => all.value.map((one) => ({ key: one.id, day: one.seen_on, percent: one.percent ?? null, isOffer: one.is?.price_kind === 'offer', name: saysOf(one), to: addressOf(one) })));
const heaviest = computed(() => { const some = all.value.filter(({ weight }) => weight.value === 'material'); return some.slice(0, 1).map((one) => changeAsMatter(one, locale.value, t('strategy.rivals.directory.news'))); });
const movers = computed(() => {
    const count = new Map();
    for (const { party } of all.value) count.set(party.id, { party, n: (count.get(party.id)?.n ?? 0) + 1 });
    const some = [...count.values()].sort((one, other) => other.n - one.n).slice(0, 5);

    return some.map(({ party, n }) => ({ key: party.id, name: inLocale(party, 'name', locale.value), n: formatNumber(n, { locale: locale.value }), wide: `${(n / some[0].n) * 100}%`, to: `/strategy/competitors/${party.id}?tab=changes` }));
});

/** What is usual of a change is not said beside each of them: that it was seen and not supposed. */
const days = computed(() => {
    const groups = new Map();
    for (const one of list.rows.value) {
        const why = sentencesOf(one.because, locale.value).join(' ');
        const known = [labelOf(one.weight, locale.value), one.nature.value === 'observed_change' ? null : labelOf(one.nature, locale.value)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
        const quiet = [why ? `${known}: ${why}` : `${known}.`, one.was_seen_on ? word('before', { day: day(one.was_seen_on) }) : null].filter(Boolean).join(' ');
        groups.set(one.seen_on, [...(groups.get(one.seen_on) ?? []), { key: one.id, one, name: saysOf(one), to: addressOf(one), quiet, isHeavy: one.weight.value === 'material' }]);
    }

    return [...groups].map(([on, some]) => ({ on, name: day(on), some }));
});
</script>

<template>
  <Gripping v-if="rival === null && drawn.length > 0" form="step" :rows="[232, 176]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="word('line')" :wide="12" :grips="grips">
        <MoveLine class="moves" :items="drawn" :label="word('line')" />
        <template #foot><p class="key"><span class="key__up"><UiIcon name="up" :size="13" /> {{ word('up') }}</span><span class="key__down"><UiIcon name="down" :size="13" /> {{ word('down') }}</span><span class="key__offer"><i aria-hidden="true" />{{ word('offer') }}</span><span class="key__other"><i aria-hidden="true" />{{ word('other') }}</span></p></template>
      </Tile>
    </template>
    <template #beside="{ grips }">
      <NeedsYou :title="t('strategy.rivals.directory.news')" :items="heaviest" :nothing="t('strategy.rivals.directory.noNews')" :grips="grips" :more="heaviest.length > 0 ? { label: word('effect'), to: heaviest[0].to } : null">
        <template #first="{ item }"><PriceMove v-if="item.one.is?.amount" class="moved" :was="item.one.was" :is="item.one.is" :percent="item.one.percent" bars /></template>
      </NeedsYou>
    </template>
    <Tile :title="word('movers')" :wide="12"><ul class="movers"><li v-for="one in movers" :key="one.key"><OpenableLink :to="one.to"><bdi>{{ one.name }}</bdi></OpenableLink><i aria-hidden="true"><i :style="{ inlineSize: one.wide }" /></i><b class="num">{{ one.n }}</b></li></ul></Tile>
  </Gripping>

  <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="resource" :rows="6">
    <FilterBar class="narrow" :hidden="[filters.from, filters.to].filter(Boolean).length">
      <UiField :label="word('weight')" for-id="changes-weight"><UiSelect id="changes-weight" :options="choices('weights', ['material', 'notable', 'minor'])" :model-value="filters.weight" @update:model-value="set({ weight: $event })" /></UiField>
      <UiField :label="word('side')" for-id="changes-side"><UiSelect id="changes-side" :options="choices('dimensions', DIMENSIONS)" :model-value="filters.dimension" @update:model-value="set({ dimension: $event })" /></UiField>
      <template #more>
        <UiField :label="word('from')" for-id="changes-from"><UiInput id="changes-from" type="date" :model-value="filters.from" @update:model-value="set({ from: $event })" /></UiField>
        <UiField :label="word('to')" for-id="changes-to"><UiInput id="changes-to" type="date" :model-value="filters.to" @update:model-value="set({ to: $event })" /></UiField>
      </template>
    </FilterBar>
    <div v-if="days.length > 0" class="days">
      <section v-for="group in days" :key="group.on" class="days__one">
        <h3>{{ group.name }}</h3>
        <ol>
          <li v-for="row in group.some" :key="row.key">
            <div class="days__says"><i v-if="row.isHeavy" class="days__heavy" aria-hidden="true" /><OpenableLink class="days__name" :to="row.to">{{ row.name }}</OpenableLink><p>{{ isolateFigures(row.quiet) }}</p></div>
            <PriceMove v-if="row.one.is?.amount" :was="row.one.was" :is="row.one.is" :percent="row.one.percent" />
            <UiButton class="days__rests" size="sm" variant="ghost" :title="t('strategy.parts.evidence.open')" :aria-label="t('strategy.parts.evidence.openOf', { what: row.name })" @click="evidence = row"><UiIcon name="search" :size="18" /></UiButton>
          </li>
        </ol>
      </section>
    </div>
    <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.rivals.showAll') }}</UiButton></NothingYet>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    <EvidenceDialog :path="evidence ? `/rivals/${evidence.one.party.id}/evidence?of=change&id=${evidence.one.id}` : null" :what="evidence?.name ?? null" @close="evidence = null" />
  </CenterRegion>
</template>

<style scoped>
.narrow { margin-block-end: var(--space-3); }
.moves { margin-block-start: auto; }
.moved { margin-block-start: var(--space-3); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.key__up { color: var(--teal-ink); }
.key__down { color: var(--coral-ink); }
.key i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); background: var(--sky-hue); }
.key__offer i { background: repeating-linear-gradient(135deg, var(--coral-hue) 0 2px, transparent 2px 4px); }
.movers { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.movers li { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 1.5rem; align-items: center; gap: var(--space-3); }
.movers a { overflow: hidden; color: var(--text); font-weight: var(--weight-word); text-decoration: none; text-overflow: ellipsis; white-space: nowrap; }
.movers a:hover, .days__name:hover { text-decoration: underline; }
.movers li > i { display: block; }
.movers i i { display: block; block-size: 14px; border-radius: var(--corner-inner); background: var(--sky-hue); }
.movers b { font-weight: var(--weight-figure); text-align: end; }
.days { display: grid; gap: var(--space-5); }
.days__one { display: grid; gap: var(--space-2); }
.days h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.days ol { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.days li { display: grid; gap: var(--space-1) var(--space-4); align-items: center; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--up); }
.days__heavy { display: inline-block; inline-size: 10px; block-size: 10px; margin-inline-end: var(--space-2); border-radius: var(--corner-pill); background: var(--signal-ink); }
.days__says { min-inline-size: 0; }
.days__name { color: var(--text); font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-head); text-decoration: none; overflow-wrap: anywhere; }
.days__says > p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.days__rests { justify-self: start; }
@media (min-width: 900px) {
    .days__one { grid-template-columns: 8.5rem minmax(0, 1fr); }
    .days h3 { padding-block-start: var(--space-3); }
    .days li { grid-template-columns: minmax(0, 1fr) auto auto; }
}
</style>
