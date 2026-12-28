<script setup>
/*
 * What waits for somebody in the center, the gravest first, one entry for one thing: the list, and beside it the matter in
 * full with what can be done from here. Each is answered where the thing itself is read; from here it is opened,
 * acknowledged, put off or made a question for the board.
 */
import { computed } from 'vue';
import CenterRegister from '../CenterRegister.vue';
import FactList from '../../legal/FactList.vue';
import FilterBar from '../../legal/FilterBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import ListAndReading from '../../layout/ListAndReading.vue';
import NothingHere from '../NothingHere.vue';
import OpenableName from '../../OpenableName.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowLine from '../../layout/RowLine.vue';
import SeverityChip from '../SeverityChip.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { AT_ONCE, behindTheDoor, decisionAt, SEVERITIES } from '../../../lib/strategy/board.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useInAddress } from '../../../composables/useInAddress.js';
import { useRouter } from 'vue-router';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** What a decision can be about, `[{ value, label }]`, for whoever may bring a question. */
    kinds: { type: Array, default: () => [] },
    mayPrepare: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const router = useRouter();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.board.inbox.${key}`, values);
const day = (value) => formatDate(value, locale.value);
// Everything that is open to the reader stands there at first: what nobody holds is in no list of "mine". Ten are read on one page.
const list = useStrategyList((ask, params) => ask('/inbox', { whose: 'all', per_page: 10, ...params }), ['whose', 'shown', 'severity', 'kind'], { opens: { shown: 'all' } });
const { resource, rows: entries, meta, filters, set } = list;
const open = useInAddress('open');

const kindNames = computed(() => new Map((meta.value?.counts.by_kind ?? []).map(({ kind, name, count, has_more: hasMore }) => [kind, { name: sentenceOf(name, locale.value), count: hasMore ? word('moreThan', { n: count }) : count }])));
const every = { value: '', label: t('strategy.board.all') };
const whose = computed(() => [{ value: '', label: word('whoseAll') }, ...['mine', 'others'].map((value) => ({ value, label: word(value) }))]);
const shown = computed(() => [{ value: '', label: word('now') }, ...['put_off', 'all'].map((value) => ({ value, label: word(value) }))]);
const kinds = computed(() => [every, ...[...kindNames.value].map(([value, { name, count }]) => ({ value, label: `${name} (${count})` }))]);
const lenses = computed(() => [{ key: 'all', label: t('strategy.board.all'), held: null }, ...SEVERITIES.map((key) => ({ key, label: t(`strategy.parts.severity.${key}`), held: meta.value?.counts.by_severity[key] ?? 0 }))]);

const dialog = useDialog((answer) => { if (answer?.data?.state) router.push(decisionAt(answer.data.id)); else resource.load(); });
const named = ({ kind, record_id: id }) => ({ kind, record_id: id });

function putOff(one) {
    dialog.ask({
        title: word('putOff'), body: word('putOffNote'), action: word('putOffDo'), said: word('isPutOff'), held: { note: one.note },
        fields: [{ key: 'put_off_until', type: 'date', label: word('until'), required: true }, { key: 'note', type: 'long', label: word('note') }],
        send: (body) => center.put('/inbox/marks', { ...named(one), ...body }),
    });
}
const bring = (one) => dialog.ask({
    title: word('bring'), body: word('bringNote'), action: word('bringDo'), said: word('brought'),
    fields: [{ key: 'as', type: 'choice', label: t('strategy.board.form.kind'), options: props.kinds, required: true }],
    send: (body) => center.post('/inbox/decisions', { ...named(one), ...body }),
});
const atOnce = (one) => one.answers.filter(({ act, method }) => method === 'POST' && AT_ONCE.includes(act));
const doIt = (one, { act, address }) => dialog.ask({ title: word(`acts.${act}`), body: one.title ? sentenceOf(one.title, locale.value) : null, action: word(`acts.${act}`), send: () => center.post(behindTheDoor(address), {}) });
const { busy, refusals, run } = useAct();
/** Two that take no word: that it was seen, and that it stands among the others again. */
async function mark(one, said) {
    if (await run(() => center.put('/inbox/marks', { ...named(one), put_off_until: null, note: one.note }))) {
        useUiStore().toast(word(said), 'success');
        resource.load();
    }
}

const rows = computed(() => entries.value.map((one) => ({
    id: `${one.kind}/${one.record_id}`, one, name: sentenceOf(one.title, locale.value), kind: kindNames.value.get(one.kind)?.name ?? null,
    when: one.due_on ? word(one.is_overdue ? 'wasDue' : 'due', { day: day(one.due_on) }) : word('since', { day: day(one.since) }),
    marked: one.put_off_until ? word('putOffUntil', { day: day(one.put_off_until) }) : one.seen_at ? word('seenOn', { day: day(one.seen_at) }) : null,
    also: one.also.map((other) => word('also', { what: sentenceOf(other.title, locale.value) })),
})));
const factsOf = (row) => [
    { key: 'kind', label: word('kind'), value: row.kind, sentence: true },
    { key: 'note', label: word('note'), value: row.one.note },
];
</script>

<template>
  <div class="inbox">
    <CenterRegister
      :label="word('title')" :list="list" :lenses="lenses" :on="filters.severity || 'all'" :per-page="[10, 25, 50]"
      :exception="{ label: word('late'), held: meta?.counts.overdue ?? null }" :lacks="[meta?.could_not_say, meta?.more].filter(Boolean)"
      @lens="set({ severity: $event === 'all' ? '' : $event })"
    >
      <template #bar>
        <FilterBar>
          <UiField :label="word('whose')" for-id="inbox-whose"><UiSelect id="inbox-whose" :options="whose" :model-value="filters.whose" @update:model-value="set({ whose: $event })" /></UiField>
          <UiField :label="word('kind')" for-id="inbox-kind"><UiSelect id="inbox-kind" :options="kinds" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
          <UiField :label="word('shown')" for-id="inbox-shown"><UiSelect id="inbox-shown" :options="shown" :model-value="filters.shown" @update:model-value="set({ shown: $event })" /></UiField>
        </FilterBar>
      </template>
      <NothingHere v-if="rows.length === 0" :list="list" :none="word(meta?.could_not_say ? 'noneKnown' : meta?.more ? 'noneSoFar' : 'none')" :opens-with="word('now')" />
      <ListAndReading v-else v-model:chosen="open" :items="rows" :label="word('title')" :name-of="(row) => row.name">
        <template #item="{ item }">
          <RowLine :name="isolateFigures(item.name)" :when="isolateFigures(item.when)" :class="{ 'is-late': item.one.is_overdue }">
            <SeverityChip :severity="item.one.severity" />
            <template v-if="item.marked" #under><span>{{ isolateFigures(item.marked) }}</span></template>
          </RowLine>
        </template>
        <template #reading="{ item }">
          <div class="matter">
            <SeverityChip :severity="item.one.severity" />
            <h2><bdi>{{ isolateFigures(item.name) }}</bdi></h2>
            <p class="matter__when" :class="{ 'is-late': item.one.is_overdue }">{{ isolateFigures(item.when) }}<template v-if="item.marked">{{ ' ' }}{{ isolateFigures(item.marked) }}</template></p>
            <p v-if="!item.one.is_yours">{{ word('notYours') }}</p>
            <p v-for="line in item.also" :key="line">{{ isolateFigures(line) }}</p>
            <FactList :facts="factsOf(item)" />
            <div class="matter__acts">
              <OpenableName class="matter__way" :to="item.one.link">{{ word('openIt') }}</OpenableName>
              <UiButton v-for="act in atOnce(item.one)" :key="act.act" @click="doIt(item.one, act)">{{ word(`acts.${act.act}`) }}</UiButton>
              <UiButton v-if="item.one.put_off_until" :aria-label="word('of', { act: word('takeUp'), what: item.name })" :disabled="busy" @click="mark(item.one, 'isTakenUp')">{{ word('takeUp') }}</UiButton>
              <template v-else>
                <UiButton v-if="!item.one.seen_at" :aria-label="word('of', { act: word('seen'), what: item.name })" :disabled="busy" @click="mark(item.one, 'isSeen')">{{ word('seen') }}</UiButton>
                <UiButton :aria-label="word('of', { act: word('putOff'), what: item.name })" @click="putOff(item.one)">{{ word('putOff') }}</UiButton>
              </template>
              <UiButton v-if="mayPrepare && !item.one.kind.startsWith('board.')" :aria-label="word('of', { act: word('bring'), what: item.name })" @click="bring(item.one)">{{ word('bring') }}</UiButton>
            </div>
            <RefusalNote :reasons="refusals" />
          </div>
        </template>
      </ListAndReading>
    </CenterRegister>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.inbox { min-width: 0; }
.is-late :deep(.line__when), .matter .is-late { color: var(--critical); }
.matter { display: grid; justify-items: start; gap: var(--space-2); }
.matter h2 { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: 500; overflow-wrap: anywhere; }
.matter p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.matter > :deep(.facts) { justify-self: stretch; margin-block-start: var(--space-4); }
.matter__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: var(--space-5); }
.matter__way { display: inline-flex; align-items: center; min-height: 40px; padding-inline: var(--space-4); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-1); font-weight: 500; text-decoration: none; }
</style>
