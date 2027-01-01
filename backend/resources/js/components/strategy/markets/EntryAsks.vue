<script setup>
/*
 * What going in takes, point by point, by where each stands: what is open first, with the act that gives it out as work, then what is
 * settled and what is not needed. A note that most points of a group share is said once for all of them. Under it the work that was given out.
 */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    entry: { type: Object, required: true },
    mayPrepare: { type: Boolean, default: false },
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.markets.entry.${key}`, values);
const dialog = useDialog(() => emit('done'));

const ORDER = ['open', 'settled', 'not_needed'];
const groups = computed(() => ORDER.map((state) => {
    const asks = props.entry.newest.asks.filter((ask) => ask.state.value === state);
    const notes = asks.map(({ note }) => note).filter(Boolean);
    const shared = asks.length > 2 && notes.length === asks.length ? notes.find((note) => notes.filter((other) => other === note).length > asks.length / 2) ?? null : null;

    return { state, shared, label: asks.length > 0 ? labelOf(asks[0].state, locale.value) : null, asks: asks.map((ask) => ({ key: ask.key, ask, name: labelOf(ask, locale.value), note: ask.note === shared ? null : ask.note })) };
}).filter(({ asks }) => asks.length > 0));
const tasks = computed(() => props.entry.tasks.map((task) => ({
    key: task.id, name: task.title, to: `/legal/inbox?task=${task.id}`, about: [formatFacts([task.assigned_to ? word('taskOf', { name: asWritten(task.assigned_to) }) : word('taskOfNobody'), task.target_on ? word('taskBy', { day: formatDate(task.target_on, locale.value) }) : null], locale.value)],
})));
const give = (ask) => dialog.ask({
    title: word('giveTitle', { ask: labelOf(ask, locale.value) }), body: word('giveBody'), action: word('giveDo'), said: word('given'),
    fields: [{ key: 'detail', type: 'long', label: word('detail') }, { key: 'target_on', type: 'date', label: word('until') }],
    send: (body) => center.post(`/market-entries/${props.entry.id}/tasks`, { ...body, ask: ask.key }),
});
</script>

<template>
  <div class="asks">
    <p v-if="groups.length === 0" class="asks__none">{{ word('noAsks') }}</p>
    <section v-for="group in groups" :key="group.state" class="group">
      <h3>{{ group.label }} <span class="group__count num">{{ formatNumber(group.asks.length, { locale }) }}</span></h3>
      <p v-if="group.shared" class="group__shared"><bdi>{{ group.shared }}</bdi></p>
      <ul>
        <li v-for="row in group.asks" :key="row.key" :class="`is-${group.state}`">
          <span class="group__mark" aria-hidden="true"><UiIcon v-if="group.state === 'settled'" name="check" :size="13" /></span>
          <span class="group__words"><b>{{ row.name }}</b><small v-if="row.note"><bdi dir="auto">{{ row.note }}</bdi></small></span>
          <UiButton v-if="mayPrepare && group.state === 'open'" size="sm" variant="ghost" :aria-label="`${word('give')}: ${row.name}`" @click="give(row.ask)">{{ word('give') }}</UiButton>
        </li>
      </ul>
    </section>
    <section v-if="tasks.length > 0"><h3>{{ word('tasks') }}</h3><RowList :rows="tasks" /></section>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.asks { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.asks p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.asks h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.group__count { font-weight: 400; color: var(--text-3); }
.asks .group__shared { margin-block-end: var(--space-2); color: var(--text-2); }
.group ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); gap: var(--space-3) var(--space-5); margin: 0; padding: 0; list-style: none; }
.group li { display: grid; grid-template-columns: 22px minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-3); min-block-size: 40px; }
.group__mark { display: grid; place-items: center; inline-size: 22px; block-size: 22px; border: 2px dashed var(--amber-hue); border-radius: var(--corner-pill); }
.is-settled .group__mark { color: var(--teal-on); background: var(--teal-hue); border: 0; }
.is-not_needed .group__mark { border: 2px solid var(--ring-rest); }
.group__words { display: grid; min-width: 0; font-size: var(--type-2); line-height: var(--leading-head); overflow-wrap: anywhere; }
.group__words b { font-weight: 500; }
.group__words small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
