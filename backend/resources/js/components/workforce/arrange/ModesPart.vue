<script setup>
/* What somebody keeps by hand and what goes by itself: the office, its floors, their rooms. It holds at once. */
import { computed, ref } from 'vue';
import ByHand from './ByHand.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { canGoByItself, isOfTheOffice } from '../../../lib/workforce/arrange.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';

const props = defineProps({ house: { type: Object, required: true }, names: { type: Map, required: true } });
const emit = defineEmits(['changed']);

const { t } = useI18n();
const word = (key, values) => t(`workforce.arrange.hand.${key}`, values);
const office = useWorkforceApi();
const { busy, refusals, run } = useAct();
const under = ref(null);
const dialog = useDialog(({ data }) => emit('changed', data));
const floors = computed(() => [...props.house.layout.floors].reverse());

const send = (scope, id, byHand) => office.put('/layout/modes', { scope, ...(id === null ? {} : { id }), by_hand: byHand, seen: props.house.version.number });
async function keep(scope, id = null) {
    under.value = id ?? scope;
    await run(async () => emit('changed', (await send(scope, id, true)).data));
    under.value = null;
}
/** It is laid anew the same moment, so that is said before. */
const giveBack = (scope, id = null) => dialog.ask({
    title: word('giveBackTitle', { name: id === null ? word('theOffice') : asWritten(props.names.get(id)) }), body: word('giveBackBody'), action: word('giveBack'), said: word('given'), send: () => send(scope, id, false),
});
const isBusy = (id) => busy.value && under.value === id;
</script>

<template>
  <WorkforceRegion :title="word('title')" :subtitle="word('subtitle')">
    <div class="modes">
      <RefusalNote :reasons="refusals" />
      <ByHand what="office" :hand="Boolean(house.layout.hand)" :busy="isBusy('office')" :name="word('theOffice')" @keep="keep('office')" @giveBack="giveBack('office')" />
      <details v-for="floor in floors" :key="floor.id" class="modes__floor">
        <summary><bdi>{{ names.get(floor.id) }}</bdi><small>{{ word(floor.hand ? 'byHand' : floor.rooms.some(({ hand }) => hand) ? 'someByHand' : 'byItself') }}</small></summary>
        <ByHand what="floor" :hand="Boolean(floor.hand)" :may-go-by-itself="canGoByItself(floor)" :busy="isBusy(floor.id)" :name="names.get(floor.id)" @keep="keep('floor', floor.id)" @giveBack="giveBack('floor', floor.id)" />
        <ul>
          <li v-for="room in floor.rooms" :key="room.id"><bdi>{{ names.get(room.id) }}</bdi><ByHand short what="room" :hand="Boolean(room.hand)" :may-go-by-itself="isOfTheOffice(room)" :busy="isBusy(room.id)" :name="names.get(room.id)" @keep="keep('room', room.id)" @giveBack="giveBack('room', room.id)" /></li>
        </ul>
      </details>
    </div>
    <LegalDialog :dialog="dialog" />
  </WorkforceRegion>
</template>

<style scoped>
.modes { display: grid; gap: var(--space-2); }
.modes__floor { padding: 0 var(--space-4); border-radius: var(--corner-inner); background: var(--up); }
summary { padding: var(--space-3) 0; font-size: var(--type-2); font-weight: var(--weight-name); cursor: pointer; }
summary:focus-visible { outline: 2px solid var(--brand-ink); outline-offset: 2px; }
summary small { margin-inline-start: var(--space-2); font-size: var(--type-0); font-weight: 400; color: var(--text-muted); }
ul { margin: var(--space-2) 0 var(--space-2); padding: 0; list-style: none; }
li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-2) 0; font-size: var(--type-1); }
li + li { border-block-start: 1px solid var(--border); }
</style>
