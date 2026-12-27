<script setup>
/* What a company says of its supply: what waits, what holds and what held, and the counts that differ from the books. */
import { computed, nextTick } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalsLink from '../../../components/legal/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.supply.${key}`, values);
const say = (title) => (typeof title === 'string' ? title : sentenceOf(title, locale.value));
const day = (value) => formatDate(value, locale.value);
// Every place that was said is shown, and no nought after it.
const count = (value) => formatNumber(value, { locale: locale.value, decimals: (String(value).match(/\.(\d*?)0*$/)?.[1] ?? '').length });
const api = useEnterpriseApi();
const seesStock = computed(() => useAuthStore().can('inventory.view'));

const answer = useEnterpriseResource((ask) => ask('/supply-rules'));
const stock = useEnterpriseResource((ask) => (seesStock.value ? ask('/stock-differences') : Promise.resolve({ data: [], meta: {} })));
const meta = computed(() => answer.data.value?.meta ?? {});
const TONES = { holds: 'success', proposed: 'warning' };
const DIVIDING = 'dividing';

const nameOf = (one) => {
    if (one.store) return one.store.title;
    if (one.bill) return say(one.bill.title);

    return say(one.kind.title);
};
const whoOf = (one) => [
    one.approval_id || one.kind.value !== 'store' ? word('proposedBy', { name: one.proposed_by, day: day(one.proposed_at) }) : word('saidBy', { name: one.proposed_by, day: day(one.proposed_at) }),
    one.decided_by && one.kind.value !== 'store' ? word('decidedBy', { name: one.decided_by, day: day(one.decided_at) }) : null, one.version > 1 ? word('version', { n: one.version }) : null,
].filter(Boolean).join(' · ');
const lines = computed(() => (answer.data.value?.data ?? []).map((one) => ({
    key: one.id, one, name: nameOf(one), quote: one.why, state: say(one.state.title), tone: TONES[one.state.value] ?? 'neutral',
    about: [
        one.kind.value === DIVIDING ? [one.consignment ? word('consignment', { name: one.consignment }) : word('everyConsignment'), word('sharedBy', { what: say(one.by.title) })].join(' · ') : null,
        one.shares.length > 0 ? one.shares.map(({ article, part }) => word('is', { what: article, n: `${part}%` })).join(' · ') : null,
        one.says.length > 0 ? one.says.map((its) => word('is', { what: say(its.title), n: count(its.is) })).join(' · ') : null, whoOf(one),
    ],
})));
const groups = computed(() => ['proposed', 'holds', 'over'].map((key) => ({ key, rows: lines.value.filter(({ one }) => (key === 'over' ? !['proposed', 'holds'].includes(one.state.value) : one.state.value === key)) })).filter(({ rows }) => rows.length > 0));
const titleOf = ({ key, rows }) => (key === 'over' ? word('endedOnes') : rows[0].state);
const waits = computed(() => lines.value.some(({ one }) => one.approval_id));
const differ = computed(() => (stock.data.value?.data ?? []).map((one) => ({
    key: one.article, one, name: one.name, state: word(one.look ? 'looked' : 'nobodyLooked'), tone: one.look ? 'neutral' : 'warning', quote: one.look?.note,
    about: [[word('counted', { n: count(one.counted), day: day(one.counted_on) }), word('booked', { n: count(one.in_books) }), word('apart', { n: count(one.more) })].join(' · '), one.look ? word('lookedBy', { what: say(one.look.found.title), name: one.look.by, day: day(one.look.at) }) : null],
})));
const compared = computed(() => stock.data.value?.meta?.compared ?? 0);
const mayLook = computed(() => stock.data.value?.meta?.may_look === true);
const entity = computed(() => (route.query.entity ? { entity: route.query.entity } : {}));
const view = (name) => ({ path: '/enterprise/supply', query: { view: `supply.${name}`, ...entity.value } });

const dialog = useDialog(() => Promise.all([answer.load(), stock.load()]));
const named = (list) => (list ?? []).map(({ value, title }) => ({ value, label: say(title) }));
const why = () => ({ key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true });
const part = ({ value, title }) => ({ key: value, type: 'number', label: say(title), required: true });
const send = (rule) => api.post('/supply-rules', rule);

const store = () => dialog.ask({
    title: word('store.title'), action: word('keep'), body: word('store.means'), said: word('kept'),
    fields: [{ key: 'store', type: 'choice', label: word('store.store'), options: named(meta.value.stores), required: true, wide: true }, ...(meta.value.of_a_store ?? []).map((one) => ({ ...part(one), required: false, hint: one.value === 'cost_a_month' ? meta.value.currency : null })), why()],
    send: (typed) => send({ kind: 'store', ...typed }),
});
const bill = () => dialog.ask({
    title: word('bill.title'), action: word('propose'), body: word('bill.means'), said: word('asked'),
    // Shares belong to one consignment and have a form of their own.
    fields: [{ key: 'bill', type: 'choice', label: word('bill.bill'), options: named(meta.value.bills), required: true }, { key: 'by', type: 'choice', label: word('bill.by'), options: named(meta.value.drivers).filter(({ value }) => value !== 'share'), required: true }, why()],
    send: (typed) => send({ kind: DIVIDING, ...typed }),
});
const score = () => dialog.ask({
    title: word('score.title'), action: word('propose'), body: word('score.means'), said: word('asked'), held: { ...meta.value.usual_weights },
    fields: [...(meta.value.parts ?? []).map(part), why()],
    send: ({ why: said, ...weights }) => send({ kind: 'score', weights, why: said }),
});
const found = new Map();
const search = async (words) => (await api.get('/supply-rules/consignments', { params: { search: words } })).data.map((one) => {
    found.set(one.value, one);

    return { value: one.value, label: one.title };
});
const shares = () => {
    let picked = null;
    dialog.ask({
        title: word('shares.title'), action: word('shares.next'), body: word('shares.means'), said: word('shares.then'),
        fields: [{ key: 'bill', type: 'choice', label: word('bill.bill'), options: named(meta.value.bills), required: true }, { key: 'consignment', type: 'pick', label: word('shares.consignment'), hint: word('shares.hint'), search, required: true }],
        send: (typed) => { picked = typed; },
        // The first form closes before the second one opens.
        after: () => nextTick(() => sharesOf(picked)),
    });
};
const sharesOf = ({ bill: kind, consignment }) => {
    const its = found.get(consignment);

    return dialog.ask({
        title: word('shares.shareTitle', { name: its.title }), action: word('propose'), body: word('shares.shareMeans'), said: word('asked'),
        fields: [...its.articles.map(({ value, title }) => ({ key: value, type: 'percent', label: title, required: true })), why()],
        send: ({ why: said, ...each }) => send({ kind: DIVIDING, bill: kind, consignment, by: 'share', shares: each, why: said }),
    });
};
const end = (one) => dialog.ask({ title: word('end.title'), action: word('end.act'), body: word('end.means'), said: word('end.done'), fields: [], send: () => api.post(`/supply-rules/${one.id}/end`, {}) });
const look = (one) => dialog.ask({
    title: word('look.title', { name: one.name }), action: word('keep'), body: word('look.means'), said: word('kept'),
    fields: [{ key: 'found', type: 'choice', label: word('look.found'), options: named(stock.data.value.meta.found), required: true }, { key: 'note', type: 'long', label: word('look.note'), required: true, wide: true }],
    send: (typed) => api.post('/stock-differences/looks', { article: one.article, counted: one.counted, in_books: one.in_books, ...typed }),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.supply.pages.rules')" :subtitle="word('subtitle')">
    <template v-if="meta.may_say" #actions>
      <UiButton variant="secondary" @click="score">{{ word('score.act') }}</UiButton>
      <UiButton variant="secondary" @click="shares">{{ word('shares.act') }}</UiButton>
      <UiButton variant="secondary" @click="bill">{{ word('bill.act') }}</UiButton>
      <UiButton v-if="meta.stores?.length" @click="store">{{ word('store.act') }}</UiButton>
    </template>
    <ResourceState :resource="answer" :rows="5">
      <NothingYet v-if="lines.length === 0" :text="word('none')">{{ word('noneMeans') }}</NothingYet>
      <PageSection v-for="group in groups" v-else :key="group.key" :title="titleOf(group)">
        <RowList :rows="group.rows">
          <template #acts="{ row }">
            <UiButton v-if="meta.may_say && row.one.state.value === 'holds'" size="sm" variant="secondary" @click="end(row.one)">{{ word('end.act') }}</UiButton>
          </template>
        </RowList>
        <ApprovalsLink v-if="group.key === 'proposed' && waits" />
      </PageSection>
      <OpenableLink :to="view('landed')">{{ word('openLanded') }}</OpenableLink>
    </ResourceState>
    <PageSection v-if="seesStock" :title="word('differences')" :subtitle="word('differencesSay')">
      <ResourceState :resource="stock" :rows="3">
        <NothingYet v-if="differ.length === 0" :text="compared > 0 ? word('agrees', { n: compared }) : word('noneCompared')" />
        <RowList v-else :rows="differ">
          <template v-if="mayLook" #acts="{ row }">
            <UiButton v-if="!row.one.look" size="sm" variant="secondary" @click="look(row.one)">{{ word('look.act') }}</UiButton>
          </template>
        </RowList>
        <OpenableLink :to="view('stores')">{{ word('openStores') }}</OpenableLink>
      </ResourceState>
    </PageSection>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>
