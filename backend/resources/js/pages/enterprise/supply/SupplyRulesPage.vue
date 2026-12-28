<script setup>
/*
 * What a company says of its supply (T3 register), and where its own count differs from the books.
 *
 * **The question.** Of everything this company has said about its supply, which of it wants me?
 *
 * **What leads.** How many rules stand, and on the signal the ones waiting for a second person. Three headed lists
 * one under another led it before, so the rule that was waiting stood wherever its heading fell.
 *
 * **What moves.** The headings become lenses of one list; the state word that stood on every row inside a list
 * headed with that state is said once under the rows, and only a row that is not the usual one carries it. The
 * counts that differ from the books are a second question and keep a part of their own, under the register.
 *
 * The count is the page's own: the endpoint answers with every rule of the company at once, and where it reaches its
 * bound the register says what it is showing.
 */
import { computed, nextTick, ref } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalsLink from '../../../components/legal/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { theUsual } from '../../../lib/sameForAll.js';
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
/* The most the endpoint answers with. Beyond it the register says what it is showing. */
const MOST = 200;

const standing = (one) => (['proposed', 'holds'].includes(one.state.value) ? one.state.value : 'over');

const LENSES = ['all', 'proposed', 'holds', 'over'];
const on = ref('all');
const lenses = computed(() => LENSES.map((key) => ({ key, label: word(`lenses.${key}`), held: null })));
const shown = computed(() => (on.value === 'all' ? lines.value : lines.value.filter(({ one }) => standing(one) === on.value)));

/* The standing most of the rows shown share, said once under them so that only what differs carries a word. */
const usual = computed(() => theUsual(shown.value.map(({ one }) => one.state.value)));
const usualSaid = computed(() => {
    const found = shown.value.find(({ one }) => one.state.value === usual.value);

    return found ? t('enterprise.ground.usualRow', { label: word('state'), value: found.state }) : null;
});
const rows = computed(() => shown.value.map((row) => (row.one.state.value === usual.value ? { ...row, state: null } : row)));

const waiting = computed(() => lines.value.filter(({ one }) => one.state.value === 'proposed').length);
const notes = computed(() => [word('subtitle'), usualSaid.value, lines.value.length >= MOST ? word('atMost', { n: MOST }) : null]);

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
  <EnterprisePage :title="t('enterprise.supply.pages.rules')">
    <ResourceState :resource="answer" :rows="5">
      <!-- Nothing said yet is where a rule is first said: the four kinds stand here, as they stand over the register. -->
      <NothingYet v-if="lines.length === 0" :text="word('none')" :means="word('noneMeans')">
        <template v-if="meta.may_say">
          <UiButton variant="secondary" @click="score">{{ word('score.act') }}</UiButton>
          <UiButton variant="secondary" @click="shares">{{ word('shares.act') }}</UiButton>
          <UiButton variant="secondary" @click="bill">{{ word('bill.act') }}</UiButton>
          <UiButton v-if="meta.stores?.length" variant="secondary" @click="store">{{ word('store.act') }}</UiButton>
        </template>
      </NothingYet>
      <Register
        v-else
        :label="word('rules')"
        :noun="word('rules')"
        :held="shown.length"
        :notes="notes"
        :exception="{ key: 'proposed', label: word('waiting'), held: waiting, lens: 'proposed' }"
        :lenses="lenses"
        :on="on"
        @lens="on = $event"
      >
        <template v-if="meta.may_say" #acts>
          <UiButton variant="secondary" @click="score">{{ word('score.act') }}</UiButton>
          <UiButton variant="secondary" @click="shares">{{ word('shares.act') }}</UiButton>
          <UiButton variant="secondary" @click="bill">{{ word('bill.act') }}</UiButton>
          <UiButton v-if="meta.stores?.length" @click="store">{{ word('store.act') }}</UiButton>
        </template>

        <StateBlock v-if="rows.length === 0" state="empty" depth="line" :body="word('noneHere')" :retryable="false" />
        <RowList v-else :rows="rows" bare>
          <template #acts="{ row }">
            <UiButton v-if="meta.may_say && row.one.state.value === 'holds'" size="sm" variant="secondary" @click="end(row.one)">{{ word('end.act') }}</UiButton>
          </template>
        </RowList>

        <template #foot>
          <div class="ways">          <ApprovalsLink v-if="waits" />
          <OpenableLink :to="view('landed')">{{ word('openLanded') }}</OpenableLink>
          </div>
        </template>
      </Register>
    </ResourceState>

    <!-- A second question, and so a part of its own: where the company's own count and the books disagree. -->
    <Sheet v-if="seesStock">
      <SheetPart :title="word('differences')" :note="word('differencesSay')">
        <ResourceState :resource="stock" :rows="3">
          <NothingYet v-if="differ.length === 0" :text="compared > 0 ? word('agrees', { n: compared }) : word('noneCompared')" />
          <RowList v-else :rows="differ" bare>
            <template v-if="mayLook" #acts="{ row }">
              <UiButton v-if="!row.one.look" size="sm" variant="secondary" @click="look(row.one)">{{ word('look.act') }}</UiButton>
            </template>
          </RowList>
          <OpenableLink :to="view('stores')">{{ word('openStores') }}</OpenableLink>
        </ResourceState>
      </SheetPart>
    </Sheet>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
/* The ways on stand apart from one another: two links in a row read as one word without it. */
.ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-5); }
</style>
