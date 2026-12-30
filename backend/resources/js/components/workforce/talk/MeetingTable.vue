<script setup>
/*
 * A table with whoever came sitting round it: a whole ring for whoever joined or gave their part, a broken one for whoever was asked in and
 * did not. What the table is about stands on it. In a list, where only their number is known, a seat has no face (`seats`).
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { toldAs } from '../../../lib/workforce/states.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `minutes.people` and `minutes.employees`, or nothing where only their number is known. */
    people: { type: Array, default: () => [] },
    /** `{ persons, employees }` */
    seats: { type: Object, default: null },
    /** It runs in this moment. */
    isOn: Boolean,
});

const { t, locale } = useI18n();
const CAME = ['joined', 'left', 'gave'];
const places = computed(() => (props.seats
    ? ['persons', 'employees'].flatMap((kind) => Array.from({ length: props.seats[kind] ?? 0 }, (_, i) => ({ key: `${kind}${i}`, isAi: kind === 'employees', came: props.isOn })))
    : props.people.map((one) => ({ key: one.who.id, who: one.who, isAi: one.who.being === 'ai', came: CAME.includes(one.did), did: t(`workforce.parts.states.attendance.${toldAs('attendance', one.did).key}`) }))));
/** Both long sides, the first of them behind the table. */
const sides = computed(() => { const half = Math.ceil(places.value.length / 2); return [places.value.slice(0, half), places.value.slice(half)]; });
</script>

<template>
  <div class="table" :class="{ 'table--on': isOn, 'table--bare': seats }" :role="seats ? null : 'group'" :aria-label="seats ? null : t('workforce.talk.meeting.parts.who')">
    <template v-for="(side, at) in sides" :key="at">
      <div v-if="at === 1" class="table__top"><slot /></div>
      <ul v-if="side.length > 0" class="table__side" :aria-hidden="seats ? 'true' : null">
        <li v-for="one in side" :key="one.key" class="seat" :class="{ 'seat--came': one.came, 'seat--ai': one.isAi }">
          <template v-if="one.who"><span class="seat__face"><WhoFace :who="one.who" :size="52" /></span><span class="seat__name"><OpenableName :to="one.who.to ?? null"><bdi>{{ inLocale(one.who, 'name', locale) }}</bdi></OpenableName></span><small>{{ one.did }}</small></template>
          <span v-else class="seat__face seat__face--bare" />
        </li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
.table { display: grid; gap: var(--space-3); inline-size: 100%; min-width: 0; }
.table__top { display: grid; gap: var(--space-2); align-content: center; justify-items: center; min-block-size: 132px; padding: var(--space-4) var(--space-6); border-radius: var(--corner-pill); text-align: center; color: var(--on); background: var(--sky); --on: var(--sky-on); }
.table__top :deep(p) { margin: 0; }
.table__side { display: flex; flex-wrap: wrap; justify-content: space-evenly; align-items: end; gap: var(--space-3); margin: 0; padding: 0 var(--space-6); list-style: none; }
.table__top ~ .table__side { align-items: start; }
.seat { display: grid; justify-items: center; align-content: start; gap: var(--space-1); inline-size: 104px; text-align: center; font-size: var(--type-1); line-height: var(--leading-body); }
.table--bare .seat { inline-size: auto; }
.seat__face { display: grid; padding: var(--space-1); margin-block-end: var(--space-1); border: 2px dashed var(--text-3); border-radius: var(--corner-pill); }
.seat--ai .seat__face { border-radius: var(--corner-small); }
.seat--came .seat__face { border: 2px solid var(--sky-hue, var(--sky)); }
.seat__face--bare { inline-size: 36px; block-size: 36px; padding: 0; margin: 0; }
.seat--came .seat__face--bare { background: var(--sky); }
.seat__name { font-weight: var(--weight-name); overflow-wrap: anywhere; }
.seat small { font-size: var(--type-0); color: var(--text-3); }
@media (max-width: 640px) { .table__side { padding: 0; gap: var(--space-2); } .seat { inline-size: 92px; } .table__top { padding-inline: var(--space-4); } }
</style>
