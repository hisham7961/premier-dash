<script setup>
/*
 * What waits for somebody in the center: how many of each gravity on black, where a row narrows the list, the first past its day beside it, then
 * one line for one thing, the gravest first, with how long it has waited; the matter in full opens under its line with what can be done from here. Each is answered where the thing itself is read; from here it is opened,
 * acknowledged, put off or made a question for the board.
 */
import { computed } from 'vue';
import CenterRegister from '../CenterRegister.vue';
import CountUnder from './CountUnder.vue';
import FactList from '../../legal/FactList.vue';
import FilterBar from '../../legal/FilterBar.vue';
import FirstToAnswer from './FirstToAnswer.vue';
import GravityField from '../office/GravityField.vue';
import GravityMark from '../office/GravityMark.vue';
import Gripping from '../../layout/Gripping.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingHere from '../NothingHere.vue';
import OpenableName from '../../OpenableName.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiIcon from '../../UiIcon.vue';
import UiSelect from '../../UiSelect.vue';
import { AT_ONCE, behindTheDoor, decisionAt } from '../../../lib/strategy/board.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useInAddress } from '../../../composables/useInAddress.js';
import { useRouter } from 'vue-router';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useComing } from '../../../composables/useComing.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import PageComing from '../../layout/PageComing.vue';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** What a decision can be about, `[{ value, label }]`, for whoever may bring a question. */
    kinds: { type: Array, default: () => [] },
    mayPrepare: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const router = useRouter();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.board.inbox.${key}`, values);
const day = (value) => formatDate(value, locale.value);
// Everything that is open to the reader stands there at first: what nobody holds is in no list of "mine". Ten are read on one page.
const list = useStrategyList((ask, params) => ask('/inbox', { whose: 'all', per_page: 10, ...params }), ['whose', 'shown', 'severity', 'kind'], { opens: { shown: 'all' } });
const { resource, rows: entries, meta, filters, set } = list;
const isComing = useComing(resource);
const open = useInAddress('open');

const kindNames = computed(() => new Map((meta.value?.counts.by_kind ?? []).map(({ kind, name, count, has_more: hasMore }) => [kind, { name: sentenceOf(name, locale.value), count: hasMore ? word('moreThan', { n: count }) : count }])));
const every = { value: '', label: t('strategy.board.all') };
const whose = computed(() => [{ value: '', label: word('whoseAll') }, ...['mine', 'others'].map((value) => ({ value, label: word(value) }))]);
const shown = computed(() => [{ value: '', label: word('now') }, ...['put_off', 'all'].map((value) => ({ value, label: word(value) }))]);
const kinds = computed(() => [every, ...[...kindNames.value].map(([value, { name, count }]) => ({ value, label: `${name} (${count})` }))]);

const dialog = useDialog((answer) => { if (answer?.data?.state) router.push(decisionAt(answer.data.id)); else resource.load(); });
const named = ({ kind, record_id: id }) => ({ kind, record_id: id });

function putOff(one) {
    dialog.ask({
        title: word('putOff'), about: sentenceOf(one.title, locale.value), body: word('putOffNote'), action: word('putOffDo'), said: word('isPutOff'), held: { note: one.note },
        fields: [{ key: 'put_off_until', type: 'date', label: word('until'), required: true }, { key: 'note', type: 'long', label: word('note') }],
        send: (body) => center.put('/inbox/marks', { ...named(one), ...body }),
    });
}
const bring = (one) => dialog.ask({
    title: word('bring'), about: sentenceOf(one.title, locale.value), body: word('bringNote'), action: word('bringDo'), said: word('brought'),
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

const waited = ({ since }) => Math.max(0, Date.now() - Date.parse(since));
const longest = computed(() => Math.max(1, ...entries.value.map(waited)));
const rows = computed(() => entries.value.map((one) => ({
    id: `${one.kind}/${one.record_id}`, one, name: sentenceOf(one.title, locale.value), kind: kindNames.value.get(one.kind)?.name ?? null,
    when: one.due_on ? word(one.is_overdue ? 'wasDue' : 'due', { day: day(one.due_on) }) : word('since', { day: day(one.since) }),
    marked: one.put_off_until ? word('putOffUntil', { day: day(one.put_off_until) }) : one.seen_at ? word('seenOn', { day: day(one.seen_at) }) : null,
    // How long it has waited, against what has waited longest among these.
    share: Math.max(2, (waited(one) / longest.value) * 100),
    also: one.also.map((other) => word('also', { what: sentenceOf(other.title, locale.value) })),
})));
/** What is past its day comes before what is only grave. The gravest of all stands on the first page, and a later one names none. */
const first = computed(() => rows.value.find(({ one }) => one.is_overdue) ?? (meta.value?.current_page > 1 ? null : rows.value[0]) ?? null);
const factsOf = (row) => [
    { key: 'kind', label: word('kind'), value: row.kind, sentence: true },
    { key: 'note', label: word('note'), value: row.one.note },
];
</script>

<template>
  <div class="inbox">
    <Gripping v-if="meta?.counts && Object.values(meta.counts.by_severity).some((count) => count > 0)" form="step" :rows="[176, 120]" beside-first>
      <template #lead="{ grips }">
        <Tile rank="lead" :title="word('byGravity')" :wide="8" :grips="first ? grips : {}"><GravityField :counts="meta.counts.by_severity" :model-value="filters.severity || null" @update:model-value="set({ severity: $event ?? '' })" /></Tile>
      </template>
      <template v-if="first" #beside="{ grips }">
        <FirstToAnswer :title="first.one.is_overdue ? word('late') : word('gravest')" :name="first.name" :says="first.when" :to="first.one.link" :way="word('openIt')" :is-yours="first.one.is_yours" :grips="grips" />
      </template>
      <CountUnder v-if="first && meta.counts.overdue > 0" :title="word('late')" hue="coral" :count="meta.counts.overdue" :says="tn('strategy.board.inbox.overdue', meta.counts.overdue)" />
    </Gripping>
    <PageComing v-else-if="isComing" state="loading" form="lead" :rows="[316]" />
    <CenterRegister opening="line" :label="word('title')" :list="list" :per-page="[10, 25, 50]" :lacks="[meta?.could_not_say, meta?.more].filter(Boolean)">
      <template #bar>
        <FilterBar>
          <UiField :label="word('whose')" for-id="inbox-whose"><UiSelect id="inbox-whose" :options="whose" :model-value="filters.whose" @update:model-value="set({ whose: $event })" /></UiField>
          <UiField :label="word('kind')" for-id="inbox-kind"><UiSelect id="inbox-kind" :options="kinds" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
          <UiField :label="word('shown')" for-id="inbox-shown"><UiSelect id="inbox-shown" :options="shown" :model-value="filters.shown" @update:model-value="set({ shown: $event })" /></UiField>
        </FilterBar>
      </template>
      <NothingHere v-if="rows.length === 0" :list="list" :none="word(meta?.could_not_say ? 'noneKnown' : meta?.more ? 'noneSoFar' : 'none')" :opens-with="word('now')" />
      <ul v-else class="matters">
        <li v-for="item in rows" :key="item.id">
          <button type="button" data-row :aria-expanded="open === item.id" :aria-controls="`matter-${item.id}`" @click="open = open === item.id ? null : item.id">
            <GravityMark :severity="item.one.severity" />
            <span class="matters__name"><bdi>{{ isolateFigures(item.name) }}</bdi><small v-if="item.marked">{{ isolateFigures(item.marked) }}</small></span>
            <span class="matters__wait"><span class="matters__track" aria-hidden="true"><i :class="{ 'is-late': item.one.is_overdue }" :style="{ 'inline-size': `${item.share}%` }" /></span><span :class="{ 'is-late': item.one.is_overdue }">{{ isolateFigures(item.when) }}</span></span>
            <UiIcon name="chevron" :size="16" />
          </button>
          <OpensUnder :id="`matter-${item.id}`" :open="open === item.id">
            <div class="matter">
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
          </OpensUnder>
        </li>
      </ul>
    </CenterRegister>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.inbox { display: grid; gap: var(--space-2); min-width: 0; }
.matters { container-type: inline-size; margin: 0; padding: 0; list-style: none; }
.matters button[data-row] { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-3); inline-size: 100%; min-block-size: 60px; padding: var(--space-3) var(--table-inset); border: 0; background: transparent; color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.matters button[data-row]:hover, .matters button[aria-expanded='true'] { background: var(--control); }
.matters__name { font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-word); overflow-wrap: anywhere; }
.matters__name small { display: block; margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.matters__wait { grid-column: 2; grid-row: 2; display: grid; gap: var(--space-1); font-size: var(--type-1); color: var(--text-3); }
.matters__track { block-size: 8px; border-radius: var(--corner-mark); background: var(--control); overflow: hidden; }
.matters__track i { display: block; block-size: 100%; border-radius: inherit; background: var(--text-3); }
.matters__track i.is-late { background: var(--coral-hue); }
.matters__wait .is-late { color: var(--critical); }
.matters button[data-row] > :last-child { grid-column: 3; grid-row: 1; rotate: 90deg; }
.matters button[aria-expanded='true'] > :last-child { rotate: -90deg; }
.matter { display: grid; justify-items: start; gap: var(--space-2); padding: var(--space-3) var(--table-inset) var(--space-5); }
.matter p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.matter > :deep(.facts) { justify-self: stretch; }
.matter__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: var(--space-3); }
.matter__way { display: inline-flex; align-items: center; min-height: 40px; padding-inline: var(--space-4); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-1); font-weight: var(--weight-word); text-decoration: none; }
@container (min-width: 44rem) {
    .matters button[data-row] { grid-template-columns: auto minmax(0, 3fr) minmax(0, 2fr) auto; }
    .matters__wait { grid-column: 3; grid-row: 1; }
    .matters button[data-row] > :last-child { grid-column: 4; }
}
</style>
