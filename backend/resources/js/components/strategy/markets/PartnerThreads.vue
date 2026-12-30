<script setup>
/*
 * Who could do what, and where: a thread for each country, from who makes a thing to who sells it, with a bead on it for each business that
 * could take that place. A place nobody takes stays an open ring, so that it is seen where somebody is missing. A name leads to its page.
 *
 *     <PartnerThreads :rows="partners" :roles="[{ value, label }]" :says-none="whether these rows are all there are" />
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { alongTheWay, rolesOf } from '../../../lib/strategy/partners.js';
import { formatList } from '../../../lib/format.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rows: { type: Array, required: true },
    /** Everything a business could be for the company, as the server lists it. */
    roles: { type: Array, default: () => [] },
    /** The rows are all there are: only then may it be said that nobody takes a role. */
    saysNone: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.partners.${key}`, values);

const taken = computed(() => new Set(props.rows.flatMap((one) => rolesOf(one).map(({ value }) => value))));
const stations = computed(() => alongTheWay([...new Map(props.rows.flatMap(rolesOf).map((role) => [role.value, { value: role.value, name: labelOf(role, locale.value) }])).values()]));
const open = computed(() => (props.saysNone ? alongTheWay(props.roles.filter(({ value }) => value !== 'competitor' && !taken.value.has(value))).map(({ label }) => label) : []));
const beads = (country, role) => props.rows.filter((one) => rolesOf(one).some(({ value }) => value === role) && (country === null ? one.markets.length === 0 : one.markets.some(({ code }) => code === country)))
    .map((one) => ({ id: one.id, to: `/strategy/partners/${one.id}`, name: inLocale(one, 'name', locale.value), isConfirmed: one.state.value === 'confirmed', rival: one.is_a_competitor_too, state: labelOf(one.state, locale.value) }));
/** Where most of them work first; those nobody knows a place of last. */
const threads = computed(() => {
    const places = [...new Map(props.rows.flatMap(({ markets }) => markets).map((place) => [place.code, place])).values()];
    const of = (place) => props.rows.filter(({ markets }) => markets.some(({ code }) => code === place.code)).length;

    return [
        ...places.sort((one, other) => of(other) - of(one)).map((place) => ({ key: place.code, name: inLocale(place, 'name', locale.value) })),
        ...(props.rows.some(({ markets }) => markets.length === 0) ? [{ key: 'none', name: word('nowhere') }] : []),
    ].map((thread) => ({ ...thread, stations: stations.value.map((role) => ({ ...role, beads: beads(thread.key === 'none' ? null : thread.key, role.value) })) }));
});
const has = (test) => props.rows.some(test);
</script>

<template>
  <div class="threads" :style="{ '--stations': stations.length }">
    <div class="threads__head" aria-hidden="true"><span /><span v-for="role in stations" :key="role.value">{{ role.name }}</span></div>
    <ul>
      <li v-for="thread in threads" :key="thread.key" class="thread">
        <p class="thread__place">{{ thread.name }}</p>
        <div v-for="station in thread.stations" :key="station.value" class="station" :class="{ 'station--open': station.beads.length === 0 }">
          <span class="station__beads" aria-hidden="true"><i v-for="bead in station.beads" :key="bead.id" :class="{ 'is-suggested': !bead.isConfirmed, 'is-rival': bead.rival }" /><i v-if="station.beads.length === 0" class="is-open" /></span>
          <p class="station__role" :class="{ 'sr-only': station.beads.length === 0 }">{{ station.name }}<span v-if="station.beads.length === 0" class="sr-only">: {{ word('nobody') }}</span></p>
          <p v-for="bead in station.beads" :key="bead.id" class="station__name" :class="{ 'is-suggested': !bead.isConfirmed, 'is-rival': bead.rival }"><OpenableName :to="bead.to"><bdi>{{ bead.name }}</bdi></OpenableName>{{ ' ' }}<span class="sr-only">{{ inOneLine([bead.state, bead.rival && word('competitorToo')], locale) }}</span></p>
        </div>
      </li>
    </ul>
    <p v-if="open.length > 0" class="threads__open">{{ word('open', { what: formatList(open, locale) }) }}</p>
    <p class="threads__key" aria-hidden="true">
      <span v-if="has(({ state }) => state.value === 'confirmed')"><i />{{ word('kept') }}</span>
      <span v-if="has(({ state }) => state.value !== 'confirmed')"><i class="is-suggested" />{{ word('suggestedOne') }}</span>
      <span v-if="has((one) => one.is_a_competitor_too)"><i class="is-rival" />{{ word('competitorToo') }}</span>
      <span><i class="is-open" />{{ word('nobody') }}</span>
    </p>
  </div>
</template>

<style scoped>
.threads { --bead: 20px; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.threads ul { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.threads p { margin: 0; }
.threads__head, .thread { display: grid; grid-template-columns: 6.5rem repeat(var(--stations), minmax(0, 1fr)); gap: 0 var(--space-3); }
.threads__head { font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-3); }
.thread { position: relative; align-items: start; }
.thread__place { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--bead); overflow-wrap: anywhere; }
.station { position: relative; display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
/* The thread runs from the first place to the last, and ends in the last. */
.station::before { content: ''; position: absolute; inset-block-start: calc(var(--bead) / 2 - 1px); inset-inline: 0 calc(-1 * var(--space-3)); block-size: 2px; background: linear-gradient(to right, var(--teal-deep), var(--violet-deep)); opacity: 0.8; }
.station:last-child::before { inline-size: 0; }
.station__beads { position: relative; display: flex; gap: var(--space-1); block-size: var(--bead); margin-block-end: var(--space-1); align-items: center; }
.threads i { flex: none; box-sizing: border-box; inline-size: var(--bead); block-size: var(--bead); border-radius: var(--corner-pill); background: linear-gradient(var(--teal-lit), var(--teal-hue)); }
.threads i.is-rival { background: linear-gradient(var(--amber-lit), var(--amber-hue)); }
.threads i.is-suggested { border: 4px solid var(--teal-hue); background: var(--tile); }
.threads i.is-suggested.is-rival { border-color: var(--amber-hue); }
.threads i.is-open { inline-size: 10px; block-size: 10px; border: 2px solid var(--text-3); background: var(--tile); }
.station__role { display: none; }
.station__name { max-width: 100%; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.threads__open { margin-block-start: var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.threads__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); font-size: var(--type-1); color: var(--text-3); }
.threads__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.threads__key i { inline-size: 12px; block-size: 12px; }
.threads__key i.is-suggested { border-width: 3px; }
@media (max-width: 719px) {
  /* A phone reads one country after the other: the thread runs down, and only who is there stands on it. */
  .threads__head, .station--open, .threads__key span:last-child { display: none; }
  .thread { grid-template-columns: minmax(0, 1fr); gap: 0; }
  .thread .thread__place { margin-block-end: var(--space-2); line-height: var(--leading-head); }
  .station { grid-template-columns: minmax(0, 1fr); gap: 0; padding: 0 0 var(--space-3); padding-inline-start: var(--space-6); }
  .station__beads { display: none; }
  .station::before { inset-block: 0; inset-inline: calc(var(--bead) / 2 - 1px) auto; inline-size: 2px; block-size: auto; background: var(--teal-deep); }
  .station:last-child::before { inline-size: 2px; }
  .station__role { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
  .station__name { position: relative; min-block-size: var(--space-6); font-size: var(--type-3); line-height: var(--leading-body); }
  .station__name::before { content: ''; position: absolute; inset-block-start: var(--space-1); inset-inline-start: calc(-1 * var(--space-6)); box-sizing: border-box; inline-size: var(--bead); block-size: var(--bead); border-radius: var(--corner-pill); background: linear-gradient(var(--teal-lit), var(--teal-hue)); }
  .station__name.is-rival::before { background: linear-gradient(var(--amber-lit), var(--amber-hue)); }
  .station__name.is-suggested::before { border: 4px solid var(--teal-hue); background: var(--tile); }
  .station__name.is-suggested.is-rival::before { border-color: var(--amber-hue); }
}
</style>
