<script setup>
/*
 * What waits for somebody in the center, the gravest first, one entry for one thing. Each is answered where the
 * thing itself is read; from here it is opened, acknowledged, put off or made a question for the board.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FilterBar from '../../legal/FilterBar.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingHere from '../NothingHere.vue';
import OpenCounts from '../guard/OpenCounts.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import SeverityChip from '../SeverityChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { AT_ONCE, behindTheDoor, decisionAt, SEVERITIES } from '../../../lib/strategy/board.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRouter } from 'vue-router';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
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

const kindNames = computed(() => new Map((meta.value?.counts.by_kind ?? []).map(({ kind, name, count, has_more: hasMore }) => [kind, { name: sentenceOf(name, locale.value), count: hasMore ? word('moreThan', { n: count }) : count }])));
const every = { value: '', label: t('strategy.board.all') };
const whose = computed(() => [{ value: '', label: word('whoseAll') }, ...['mine', 'others'].map((value) => ({ value, label: word(value) }))]);
const shown = computed(() => [{ value: '', label: word('now') }, ...['put_off', 'all'].map((value) => ({ value, label: word(value) }))]);
const severities = computed(() => [every, ...SEVERITIES.map((value) => ({ value, label: `${t(`strategy.parts.severity.${value}`)} (${meta.value?.counts.by_severity[value] ?? 0})` }))]);
const kinds = computed(() => [every, ...[...kindNames.value].map(([value, { name, count }]) => ({ value, label: `${name} (${count})` }))]);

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

const groups = computed(() => SEVERITIES.map((severity) => ({
    severity,
    rows: entries.value.filter((one) => one.severity === severity).map((one) => ({
        key: `${one.kind}/${one.record_id}`, one, name: sentenceOf(one.title, locale.value), to: one.link,
        about: [
            { text: one.due_on ? word(one.is_overdue ? 'wasDue' : 'due', { day: day(one.due_on) }) : word('since', { day: day(one.since) }), tone: one.is_overdue ? 'danger' : null },
            one.is_yours ? null : word('notYours'),
            ...one.also.map((other) => word('also', { what: sentenceOf(other.title, locale.value) })),
            one.put_off_until ? word('putOffUntil', { day: day(one.put_off_until) }) : one.seen_at ? word('seenOn', { day: day(one.seen_at) }) : null,
        ],
        quote: one.note, state: kindNames.value.get(one.kind)?.name ?? null, tone: 'neutral',
    })),
})).filter(({ rows }) => rows.length > 0));
</script>

<template>
  <CenterRegion quiet :title="word('title')" :resource="resource" :rows="6">
    <p v-if="meta?.counts.overdue > 0" class="late">{{ tn('strategy.board.inbox.overdue', meta.counts.overdue) }}</p>
    <OpenCounts v-if="meta" class="counts" :open="meta.counts.by_severity" page="/strategy/decisions" />
    <SaidLines v-if="meta?.could_not_say" class="lacks" tone="danger" :said="meta.could_not_say" />
    <FilterBar class="narrow">
      <UiField :label="word('whose')" for-id="inbox-whose"><UiSelect id="inbox-whose" :options="whose" :model-value="filters.whose" @update:model-value="set({ whose: $event })" /></UiField>
      <UiField :label="t('strategy.board.severity')" for-id="inbox-severity"><UiSelect id="inbox-severity" :options="severities" :model-value="filters.severity" @update:model-value="set({ severity: $event })" /></UiField>
      <UiField :label="word('kind')" for-id="inbox-kind"><UiSelect id="inbox-kind" :options="kinds" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
      <UiField :label="word('shown')" for-id="inbox-shown"><UiSelect id="inbox-shown" :options="shown" :model-value="filters.shown" @update:model-value="set({ shown: $event })" /></UiField>
    </FilterBar>
    <RefusalNote :reasons="refusals" />
    <SaidLines v-if="meta?.more && groups.length === 0" class="lacks" :said="meta.more" />
    <NothingHere v-if="groups.length === 0" :list="list" :none="word(meta?.could_not_say ? 'noneKnown' : meta?.more ? 'noneSoFar' : 'none')" :opens-with="word('now')" />
    <section v-for="group in groups" :key="group.severity" class="group">
      <h3><SeverityChip :severity="group.severity" /></h3>
      <RowList :rows="group.rows">
        <template #acts="{ row }">
          <UiButton v-for="act in atOnce(row.one)" :key="act.act" size="sm" variant="primary" @click="doIt(row.one, act)">{{ word(`acts.${act.act}`) }}</UiButton>
          <UiButton v-if="row.one.put_off_until" size="sm" variant="secondary" :aria-label="word('of', { act: word('takeUp'), what: row.name })" :disabled="busy" @click="mark(row.one, 'isTakenUp')">{{ word('takeUp') }}</UiButton>
          <template v-else>
            <UiButton v-if="!row.one.seen_at" size="sm" variant="ghost" :aria-label="word('of', { act: word('seen'), what: row.name })" :disabled="busy" @click="mark(row.one, 'isSeen')">{{ word('seen') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="word('of', { act: word('putOff'), what: row.name })" @click="putOff(row.one)">{{ word('putOff') }}</UiButton>
          </template>
          <UiButton v-if="mayPrepare && !row.one.kind.startsWith('board.')" size="sm" variant="ghost" :aria-label="word('of', { act: word('bring'), what: row.name })" @click="bring(row.one)">{{ word('bring') }}</UiButton>
        </template>
      </RowList>
    </section>
    <SaidLines v-if="meta?.more && groups.length > 0" class="more" :said="meta.more" />
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[10, 25, 50]" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    <LegalDialog :dialog="dialog" />
  </CenterRegion>
</template>

<style scoped>
.narrow { margin-block-end: var(--space-3); }
.lacks { margin-block-end: var(--space-3); }
.more { margin-block-start: var(--space-3); }
.counts { margin-block-end: var(--space-3); }
.late { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--danger-text); }
.group + .group { margin-block-start: var(--space-4); }
.group h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); }
</style>
