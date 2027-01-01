<script setup>
/*
 * Who sits where, and how somebody gets another desk: a free one, that of somebody else, who then takes theirs, or
 * whichever the office chooses again. It holds at once, without a draft. A move to another department is no matter of
 * desks: it goes the way of every move (`MoveDialog`).
 */
import { computed, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import MoveDialog from '../shared/MoveDialog.vue';
import SearchField from '../../legal/SearchField.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { PLACE } from '../../../lib/workforce/staff.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { desksOf, sittersOf } from '../../../lib/workforce/arrange.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** `GET layout`. */
    house: { type: Object, required: true },
    names: { type: Map, required: true },
});
/** The house as it stands after a change, or null where it has to be asked again. */
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.arrange.seats.${key}`, values);
const office = useWorkforceApi();
const auth = useAuthStore();
const dialog = useDialog((answer) => emit('changed', answer?.data ?? null));
const moving = ref(null);
const said = ref('');

const sitters = computed(() => sittersOf(props.house.seats));
const desks = computed(() => desksOf(props.house.layout));
const taken = computed(() => new Map(props.house.seats.filter(({ seat }) => seat).map((one) => [one.seat, one])));
const free = computed(() => desks.value.filter(({ seat }) => !taken.value.has(seat)).length);
const called = ({ room, floor, n }) => word('desk', { room: asWritten(props.names.get(room)), n: formatNumber(n), floor: asWritten(props.names.get(floor)) });
const deskOf = (seat) => desks.value.find((one) => one.seat === seat) ?? null;
const nameOf = (key) => asWritten(inLocale(sitters.value.get(key), 'name', locale.value));

const rows = computed(() => props.house.seats.filter(({ key }) => sitters.value.has(key)).map((one) => {
    const desk = deskOf(one.seat);

    return { id: one.key, who: sitters.value.get(one.key), seat: one.seat, where: desk ? called(desk) : word('none'), byHand: one.by_hand, lock: one.lock_version, isStaff: one.key.startsWith('d') };
}).filter(({ who, where }) => `${who.name} ${who.name_ar ?? ''} ${where}`.toLowerCase().includes(said.value.trim().toLowerCase())));
const columns = computed(() => [{ key: 'who', label: word('who'), primary: true }, { key: 'where', label: word('where') }, { key: 'acts', label: word('acts'), align: 'end' }]);

const BY_ITSELF = 'office';
function another(row) {
    const options = [
        { value: BY_ITSELF, label: word('byOffice') },
        ...desks.value.filter(({ seat }) => !taken.value.has(seat)).map((one) => ({ value: one.seat, label: isolateFigures(`${called(one)}: ${word('isFree')}`) })),
        ...desks.value.filter(({ seat }) => taken.value.has(seat) && seat !== row.seat).map((one) => ({ value: one.seat, label: isolateFigures(`${called(one)}: ${nameOf(taken.value.get(one.seat).key)}`) })),
    ];
    dialog.ask({
        title: word('title', { name: nameOf(row.id) }), body: word('body'), action: word('give'), said: word('given'),
        fields: [{ key: 'seat', type: 'choice', label: word('which'), hint: word('now', { where: row.where }), options, required: true, wide: true }],
        send: ({ seat }) => {
            const other = taken.value.get(seat);

            return other ? office.post('/layout/seats/exchange', { who: row.id, with: other.key }) : office.put('/layout/seats', { who: row.id, seat: seat === BY_ITSELF ? null : seat });
        },
    });
}
const count = computed(() => isolateFigures([tn('workforce.arrange.people', rows.value.length, { n: formatNumber(rows.value.length) }), free.value > 0 ? tn('workforce.arrange.seats.free', free.value, { n: formatNumber(free.value) }) : word('noFree')].join(locale.value === 'ar' ? '، ' : ', ')));
</script>

<template>
  <WorkforceRegion id="seats" :title="word('heading')" :subtitle="count" :is-empty="() => house.seats.length === 0" :empty="word('nobody')">
    <SearchField v-if="house.seats.length > 8" class="find" id="seats-q" :model-value="said" :label="word('find')" placeholder="" @update:model-value="(q) => { said = q; }" />
    <div class="seats"><DataTable :columns="columns" :rows="rows" :most="8" :empty-text="word('noneFound')" framed>
      <template #cell-who="{ row }"><WhoLine :who="row.who" :size="32" /></template>
      <template #cell-where="{ row }"><span class="where">{{ isolateFigures(row.where) }}<small v-if="row.byHand">{{ word('byHand') }}</small></span></template>
      <template #cell-acts="{ row }">
        <span class="acts"><UiButton size="sm" :aria-label="`${word('another')}: ${nameOf(row.id)}`" @click="another(row)">{{ word('another') }}</UiButton><UiButton v-if="row.isStaff && auth.can('workforce.staff')" size="sm" variant="ghost" :aria-label="`${word('move')}: ${nameOf(row.id)}`" @click="moving = Number(row.id.slice(1))">{{ word('move') }}</UiButton></span>
      </template>
    </DataTable></div>
    <LegalDialog :dialog="dialog" />
    <MoveDialog v-if="moving !== null" :deployment="moving" :to="PLACE" :who="sitters.get(`d${moving}`)" @close="moving = null" @done="emit('changed', null)" />
  </WorkforceRegion>
</template>

<style scoped>
.find { margin-block-end: var(--space-3); }
.where { display: grid; font-size: var(--type-1); line-height: var(--leading-body); }
.where small { font-size: var(--type-0); color: var(--text-muted); }
.acts { display: inline-flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-2); }
/* In a hand a row is the name with its one act at the end, and the desk under it: what a line is called is heard alone. Where somebody can be moved as well, that stands beside the desk or after it. */
@media (max-width: 640px) {
    .seats :deep(.table tbody tr) { flex-flow: row wrap; align-items: center; gap: var(--space-1) var(--space-3); padding: var(--space-3) 0; background: none; }
    .seats :deep(.table tbody td:is([data-label])) { display: contents; }
    .seats :deep(.table tbody td:is([data-label])::before) { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .seats :deep(.table-wrap), .seats :deep(.table) { background: none; }
    .seats :deep(.who-line) { order: -1; flex: 1 1 calc(100% - 140px); }
    .where { flex: 0 1 auto; order: 1; }
    .acts { display: contents; }
    .acts > :last-child:not(:first-child) { order: 2; margin-inline-start: auto; padding-inline: 0; }
}
</style>
