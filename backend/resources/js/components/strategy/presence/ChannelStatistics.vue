<script setup>
/* The statistics somebody exported from the account and brought here, with their origin and their days, and what stays unknown without them. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import UiButton from '../../UiButton.vue';
import { dayOf, figureOf, labelOf } from '../../../lib/strategy/presence.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ channel: { type: Object, required: true } });
const emit = defineEmits(['brought']);
const { t, tn, locale } = useI18n();
const center = useStrategyApi();
const path = computed(() => `/presence/channels/${props.channel.id}/exports`);
const history = useStrategyResource((ask) => ask(path.value), { also: () => path.value });
const dialog = useDialog(() => { history.load(); emit('brought'); });
const word = (key, values) => t(`strategy.presence.channels.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });

const own = computed(() => props.channel.own_statistics);
const totals = computed(() => (own.value?.totals ?? []).map((one, at) => ({
    id: at, name: labelOf(one, locale.value), value: figureOf(one, locale.value),
    over: one.is_the_last ? word('lastValue') : tn('strategy.presence.channels.days', one.days),
})));
const originOf = (one) => [
    word('from', { from: one.taken_from }), daysOf({ start: one.days_from, end: one.days_to }, locale.value),
    word('broughtBy', { name: one.brought_by ?? t('strategy.presence.notKnown'), day: dayOf(one.brought_at, locale.value) }),
];
const problemsOf = (one) => [
    ...one.problems.map(({ line, said }) => word('lineNote', { n: count(line), said: sentenceOf(said, locale.value) })),
    one.left_out.length > 0 ? word('leftOut', { names: formatList(one.left_out, locale.value) }) : null,
].filter(Boolean);
const tables = computed(() => (history.data.value?.data ?? []).map((one) => ({
    key: one.id, name: one.file_name, about: [word(one.kind === 'feedback' ? 'feedback' : 'figures'), ...originOf(one), word('rows', { taken: count(one.taken), rows: count(one.rows) }), ...problemsOf(one)],
})));
const unknown = computed(() => (props.channel.not_known.length === 0 ? null : word('notKnownWithout', { names: formatList(props.channel.not_known.map(({ said }) => sentenceOf(said, locale.value)), locale.value) })));

const bring = () => dialog.ask({
    title: word('bringTitle'), body: word('bringBody'), action: word('bring'), said: word('brought'), held: { kind: 'figures' },
    fields: [
        { key: 'kind', type: 'choice', label: word('bringKind'), required: true, options: ['figures', 'feedback'].map((value) => ({ value, label: word(value) })) },
        { key: 'taken_from', type: 'text', label: word('takenFrom'), hint: word('takenFromHint'), required: true },
        { key: 'file', type: 'file', label: word('file'), hint: word('fileHint'), required: true, accept: '.csv,.xlsx' },
    ],
    send: ({ kind, taken_from: from, file }) => { const form = new FormData(); form.append('kind', kind); form.append('taken_from', from); form.append('file', file); return center.post(path.value, form); },
});
</script>

<template>
  <CenterRegion :title="word('own')" :subtitle="word('ownSubtitle')">
    <template v-if="useAuthStore().can('strategy.prepare')" #actions><UiButton size="sm" @click="bring">{{ word('bring') }}</UiButton></template>
    <div class="part">
      <template v-if="own">
        <p class="note"><span v-for="line in originOf(own)" :key="line">{{ isolateFigures(line) }}</span></p>
        <dl v-if="totals.length > 0" class="totals"><div v-for="one in totals" :key="one.id"><dt>{{ one.name }}</dt><dd><b>{{ isolateFigures(one.value ?? t('strategy.presence.notKnown')) }}</b><small>{{ isolateFigures(one.over) }}</small></dd></div></dl>
        <SaidLines :said="problemsOf(own)" />
      </template>
      <p v-else class="note">{{ word('noOwn') }}</p>
      <p v-if="unknown" class="note">{{ unknown }}</p>
      <FoldedPart v-if="tables.length > 0 || history.error.value !== null" :label="word('history')">
        <ResourceState :resource="history" :rows="2"><RowList v-if="tables.length > 0" :rows="tables" /></ResourceState>
      </FoldedPart>
    </div>
    <LegalDialog :dialog="dialog" />
  </CenterRegion>
</template>

<style scoped>
.part { display: grid; gap: var(--space-2); min-width: 0; }
.note { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.totals { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 10rem), 1fr)); gap: var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.totals dt { color: var(--text-2); }
.totals dd { display: grid; margin: 0; }
.totals b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.totals small { font-size: var(--type-0); color: var(--text-3); }
</style>
