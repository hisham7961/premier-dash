<script setup>
/*
 * How the supply of a company is reckoned. By what is a bill of the way divided, what is a supplier measured by, what does a store hold, and
 * does any of it want me? The ways as they stand today lead, what was never said among them: each kind of bill on its thread to its measure,
 * the four weights as columns beside it. On lime stands what waits for a second person, or else the count that is furthest from the books.
 *
 * Then the counts that differ, the stores with what they hold beside each other, and last every rule as it was said, by whom and why.
 *
 * The endpoint answers with every rule at once; where it reaches its bound the register says what it is showing.
 */
import { computed, nextTick, ref } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import BillsShared from '../../../components/enterprise/supply/BillsShared.vue';
import CountsApart from '../../../components/enterprise/supply/CountsApart.vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Facing from '../../../components/marks/Facing.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import ScoreWeights from '../../../components/enterprise/supply/ScoreWeights.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { toldApart } from '../../../lib/enterprise/ofOneName.js';
import { DIVIDING, SHARE, asSaid, billsOf, isStoreNow, storesOf, weightsOf } from '../../../lib/enterprise/supplyRules.js';
import { amidLine, asWritten, calledBy, comma, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.supply.${key}`, values);
const say = (title) => (typeof title === 'string' ? title : sentenceOf(title, locale.value));
const day = (value) => formatDate(value, locale.value);
const count = (value) => asSaid(value, locale.value);
const api = useEnterpriseApi();
const seesStock = computed(() => useAuthStore().can('inventory.view'));

const answer = useEnterpriseResource((ask) => ask('/supply-rules'));
const stock = useEnterpriseResource((ask) => (seesStock.value ? ask('/stock-differences') : Promise.resolve({ data: [], meta: {} })));
/* Two stores of one name say which of them each is, in the table, in the form and in what was said of them. */
const oneOf = computed(() => toldApart(answer.data.value?.meta?.stores, t, locale.value));
const itsOwn = (store) => ({ ...store, title: oneOf.value(store.value, store.title) });
const all = computed(() => (answer.data.value?.data ?? []).map((one) => (one.store ? { ...one, store: itsOwn(one.store) } : one)));
const meta = computed(() => { const told = answer.data.value?.meta ?? {}; return told.stores ? { ...told, stores: told.stores.map(itsOwn) } : told; });
const isComing = computed(() => stock.data.value === null && !stock.error.value);

const nameOf = (one) => {
    if (one.store) return one.store.title;
    if (one.bill) return say(one.bill.title);

    return say(one.kind.title);
};
/** What a rule says, in parts: for which consignments, by what, and its figures. */
const saysOf = (one) => [
    one.kind.value === DIVIDING ? inOneLine([one.consignment ? word('consignment', { name: one.consignment }) : word('everyConsignment'), amidLine(word('sharedBy', { what: say(one.by.title) }))], locale.value) : null,
    one.shares.length > 0 ? inOneLine(one.shares.map(({ article, part: its }) => asWritten(word('is', { what: article, n: `${its}%` }))), locale.value) : null,
    one.says.length > 0 ? inOneLine(one.says.map((its) => word('is', { what: say(its.title), n: count(its.is) })), locale.value) : null,
].filter(Boolean);
const whoOf = (one) => [
    word(one.approval_id || one.kind.value !== 'store' ? 'proposedBy' : 'saidBy', { name: asWritten(one.proposed_by), day: day(one.proposed_at) }),
    one.decided_by && one.kind.value !== 'store' ? word('decidedBy', { name: asWritten(one.decided_by), day: day(one.decided_at) }) : null, one.version > 1 ? word('version', { n: one.version }) : null,
].filter(Boolean).join('. ');

/* As it stands today. */
const bills = computed(() => billsOf(all.value, meta.value.bills ?? []));
const pressed = ref(null);
const read = computed(() => bills.value.find(({ value }) => value === pressed.value) ?? null);
const score = computed(() => weightsOf(all.value, meta.value.parts ?? [], meta.value.usual_weights));

/* What wants somebody: a rule that waits for a second person, or else the count that is furthest from the books. */
const way = useApprovalsWay();
const asked = computed(() => all.value.filter(({ state }) => state.value === 'proposed'));
const apart = computed(() => stock.data.value?.data ?? []);
const compared = computed(() => stock.data.value?.meta?.compared ?? 0);
const mayLook = computed(() => stock.data.value?.meta?.may_look === true);
const unread = computed(() => apart.value.filter(({ look: its }) => its === null || its === undefined));
const wants = computed(() => (asked.value.length > 0 ? 'answer' : unread.value.length > 0 ? 'look' : null));
const isMine = computed(() => (wants.value === 'answer' ? way.value !== null : mayLook.value));

/* The stores beside each other, by whatever was said of any of them. */
const stores = computed(() => storesOf(all.value, meta.value.stores ?? []));
const told = computed(() => stores.value.filter(({ rule }) => rule !== null).map((one) => ({ ...one, id: one.value, name: say(one.title), ...Object.fromEntries(one.rule.says.map((its) => [its.value, its.is])) })));
const untold = computed(() => stores.value.filter(({ rule }) => rule === null).map(({ title }) => say(title)));
const columns = computed(() => [
    { key: 'name', label: word('store.store'), primary: true },
    ...(meta.value.of_a_store ?? []).filter(({ value }) => told.value.some((one) => one[value] !== undefined)).map(({ value, title }) => ({ key: value, label: value === 'cost_a_month' ? inOneLine([say(title), meta.value.currency], locale.value) : say(title), numeric: true })),
    { key: 'said', label: word('why'), under: true },
    ...(meta.value.may_say ? [{ key: 'act', label: '' }] : []),
]);

/* Every rule as it was said. What a store holds now stands in the table of the stores with its reason, and not here again. */
const MOST = 200;
const TONES = { holds: 'success', proposed: 'warning' };
const standing = (one) => (['proposed', 'holds'].includes(one.state.value) ? one.state.value : 'over');
const LENSES = ['all', 'proposed', 'holds', 'over'];
const on = ref('all');
const lenses = computed(() => LENSES.map((key) => ({ key, label: word(`lenses.${key}`), held: null })));
const kept = computed(() => all.value.filter((one) => !isStoreNow(one)));
const shown = computed(() => kept.value.filter((one) => on.value === 'all' || standing(one) === on.value));
const usual = computed(() => theUsual(shown.value.map(({ state }) => state.value)));
const usualSaid = computed(() => {
    const found = shown.value.find(({ state }) => state.value === usual.value);

    return found ? t('enterprise.ground.usualRow', { label: word('state'), value: say(found.state.title) }) : null;
});
const rows = computed(() => shown.value.map((one) => ({ key: one.id, one, name: nameOf(one), quote: one.why, state: one.state.value === usual.value ? null : say(one.state.title), tone: TONES[one.state.value] ?? 'neutral', about: [...saysOf(one), whoOf(one)] })));
const notes = computed(() => [usualSaid.value, all.value.length >= MOST ? word('atMost', { n: MOST }) : null]);
const entity = computed(() => (route.query.entity ? { entity: route.query.entity } : {}));
const view = (name) => ({ path: '/enterprise/supply', query: { view: `supply.${name}`, ...entity.value } });

/** What the parts come to while they are typed: they have to make a hundred. */
const tallyOf = (partsOf) => (values) => word('comesTo', { n: count(String(partsOf(values).reduce((sum, one) => sum + (Number(one) || 0), 0))) });

const dialog = useDialog(() => Promise.all([answer.load(), stock.load()]));
const named = (list) => (list ?? []).map(({ value, title }) => ({ value, label: say(title) }));
const why = () => ({ key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true });
const part = ({ value, title }) => ({ key: value, type: 'number', label: say(title), required: true });
const send = (rule) => api.post('/supply-rules', rule);

const store = (one = null) => dialog.ask({
    title: word('store.title'), action: word('keep'), body: word('store.means'), said: word('kept'),
    held: one ? { store: one.value, ...Object.fromEntries((one.rule?.says ?? []).map((its) => [its.value, String(its.is)])) } : {},
    fields: [{ key: 'store', type: 'choice', label: word('store.store'), options: named(meta.value.stores), required: true, wide: true }, ...(meta.value.of_a_store ?? []).map((one) => ({ ...part(one), required: false, hint: one.value === 'cost_a_month' ? meta.value.currency : null })), why()],
    send: (typed) => send({ kind: 'store', ...typed }),
});
const bill = (one = null) => dialog.ask({
    title: word('bill.title'), action: word('propose'), body: word('bill.means'), said: word('asked'), held: one ? { bill: one.value } : {},
    // Shares belong to one consignment and have a form of their own.
    fields: [{ key: 'bill', type: 'choice', label: word('bill.bill'), options: named(meta.value.bills), required: true }, { key: 'by', type: 'choice', label: word('bill.by'), options: named(meta.value.drivers).filter(({ value }) => value !== SHARE), required: true }, why()],
    send: (typed) => send({ kind: DIVIDING, ...typed }),
});
const weigh = () => dialog.ask({
    title: word('score.title'), action: word('propose'), body: word('score.means'), said: word('asked'), tally: tallyOf(({ why: _, ...weights }) => Object.values(weights)),
    held: Object.fromEntries(score.value.parts.map(({ value, weight }) => [value, weight])),
    fields: [...(meta.value.parts ?? []).map(part), why()],
    send: ({ why: said, ...weights }) => send({ kind: 'score', weights, why: said }),
});
const found = new Map();
const search = async (words) => (await api.get('/supply-rules/consignments', { search: words })).data.map((one) => {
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
        title: word('shares.shareTitle', { name: its.title }), action: word('propose'), body: word('shares.shareMeans'), said: word('asked'), tally: tallyOf(({ why: _, ...each }) => Object.values(each)),
        fields: [...its.articles.map(({ value, title }) => ({ key: value, type: 'percent', label: title, required: true })), why()],
        send: ({ why: said, ...each }) => send({ kind: DIVIDING, bill: kind, consignment, by: SHARE, shares: each, why: said }),
    });
};
const end = (one) => dialog.ask({ title: word('end.title'), about: nameOf(one), note: saysOf(one).join('. '), action: word('end.act'), body: word('end.means'), said: word('end.done'), fields: [], send: () => api.post(`/supply-rules/${one.id}/end`, {}) });
const look = (one) => dialog.ask({
    title: word('look.title', { name: one.name }), about: inOneLine([word('counted', { n: count(one.counted), day: day(one.counted_on) }), word('booked', { n: count(one.in_books) })], locale.value), action: word('keep'), body: word('look.means'), said: word('kept'),
    fields: [{ key: 'found', type: 'choice', label: word('look.found'), options: named(stock.data.value.meta.found), required: true }, { key: 'note', type: 'long', label: word('look.note'), required: true, wide: true }],
    send: (typed) => api.post('/stock-differences/looks', { article: one.article, counted: one.counted, in_books: one.in_books, ...typed }),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.supply.pages.rules')" :purpose="word('subtitle')">
    <ResourceState :resource="answer" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[240, 240]" @retry="again" /></template>
      <PageComing v-if="isComing" state="loading" form="step" :wide="8" :rows="[240, 240]" />
      <Gripping v-else form="step" :stacked="wants !== null" :wide="8" :rows="wants ? [220, 260] : [480]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('bills')" :wide="12" :grips="grips">
            <BillsShared v-model="pressed" class="threads" :bills="bills" :drivers="meta.drivers ?? []" />
            <div class="read">
              <div v-if="read" class="read__words" aria-live="polite">
                <p class="read__says"><bdi>{{ say(read.title) }}</bdi>: {{ read.rule ? word('sharedBy', { what: say(read.rule.by.title) }) : word('itself') }}</p>
                <p v-if="read.asked">{{ word('askedBy', { what: say(read.asked.by.title) }) }}</p>
                <template v-if="read.rule"><p dir="auto">{{ read.rule.why }}</p><p class="read__who">{{ whoOf(read.rule) }}</p></template>
              </div>
              <p v-else class="read__words">{{ word(all.length === 0 ? 'none' : 'unsaid') }} {{ word('itselfMeans') }}</p>
              <div v-if="meta.may_say" class="acts">
                <UiButton variant="secondary" @click="bill(read)">{{ word('bill.act') }}</UiButton>
                <UiButton variant="ghost" @click="shares">{{ word('shares.act') }}</UiButton>
                <UiButton v-if="read?.rule" variant="ghost" :aria-label="calledBy(word('end.act'), `${word('end.act')}: ${say(read.title)}`)" @click="end(read.rule)">{{ word('end.act') }}</UiButton>
              </div>
            </div>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-if="wants === 'answer'" v-bind="onSignal(isMine)" class="wants" :title="word('waiting')" :wide="12" :grips="grips">
            <p class="wants__name"><bdi>{{ nameOf(asked[0]) }}</bdi></p>
            <p v-for="line in saysOf(asked[0])" :key="line">{{ line }}</p>
            <p>{{ word('proposedBy', { name: asWritten(asked[0].proposed_by), day: day(asked[0].proposed_at) }) }}</p>
            <div class="acts"><ApprovalsLink act /><UiButton v-if="asked.length > 1" variant="ghost" @click="on = 'proposed'">{{ word('moreWait', { n: formatNumber(asked.length - 1, { locale }) }) }}</UiButton></div>
          </Tile>
          <Tile v-else-if="wants === 'look'" v-bind="onSignal(isMine)" class="wants" :title="word('nobodyLooked')" :wide="12" :grips="grips">
            <p class="wants__name"><bdi>{{ unread[0].name }}</bdi></p>
            <Facing class="wants__facing" :one="unread[0].counted" :other="unread[0].in_books" hue="graphite" gap="graphite" />
            <p>{{ inOneLine([word('counted', { n: count(unread[0].counted), day: day(unread[0].counted_on) }), word('booked', { n: count(unread[0].in_books) })], locale) }}</p>
            <div v-if="mayLook" class="acts"><UiButton variant="primary" @click="look(unread[0])">{{ word('look.act') }}</UiButton></div>
          </Tile>
          <Tile v-else hue="teal" :title="word('measured')" :period="score.rule ? null : word('usualOnes')" :wide="12" :grips="grips">
            <ScoreWeights :parts="score.parts" :is-approved="score.rule !== null" />
            <div v-if="meta.may_say" class="acts"><UiButton variant="secondary" @click="weigh">{{ word('score.act') }}</UiButton></div>
          </Tile>
        </template>
        <Tile v-if="wants" hue="teal" :title="word('measured')" :period="score.rule ? null : word('usualOnes')" :wide="12">
          <ScoreWeights :parts="score.parts" :is-approved="score.rule !== null" />
          <div v-if="meta.may_say" class="acts"><UiButton variant="secondary" @click="weigh">{{ word('score.act') }}</UiButton></div>
        </Tile>
      </Gripping>

      <Register v-if="seesStock" class="part" opening="line" :label="word('differences')" :noun="word('differences')" :held="apart.length > 0 ? apart.length : null" :notes="[word('differencesSay')]">
        <ResourceState :resource="stock" :rows="1">
          <StateBlock v-if="apart.length === 0" state="empty" depth="line" :body="compared > 0 ? word('agrees', { n: compared }) : word('noneCompared')" :retryable="false" />
          <CountsApart v-else :rows="apart" :may="mayLook" @look="look" />
        </ResourceState>
        <template #foot><OpenableLink :to="view('stores')">{{ word('openStores') }}</OpenableLink></template>
      </Register>

      <Register v-if="stores.length > 0" class="part" opening="line" :label="word('storesHold')" :noun="word('storesHold')" :held="null">
        <template v-if="meta.may_say && meta.stores?.length" #acts><UiButton variant="secondary" @click="store()">{{ word('store.act') }}</UiButton></template>
        <DataTable v-if="told.length > 0" :columns="columns" :rows="told">
          <template #cell-name="{ row }"><bdi>{{ row.name }}</bdi></template>
          <template v-for="column in columns.filter(({ numeric }) => numeric)" :key="column.key" #[`cell-${column.key}`]="{ row }">{{ row[column.key] === undefined ? word('unknown') : count(row[column.key]) }}</template>
          <template #cell-said="{ row }"><bdi>{{ row.rule.why }}</bdi> <span class="who">{{ whoOf(row.rule) }}</span></template>
          <template #cell-act="{ row }">
            <span class="acts acts--row">
              <UiButton size="sm" variant="secondary" :aria-label="calledBy(word('change'), `${word('change')}: ${row.name}`)" @click="store(row)">{{ word('change') }}</UiButton>
              <UiButton size="sm" variant="ghost" :aria-label="calledBy(word('end.act'), `${word('end.act')}: ${row.name}`)" @click="end(row.rule)">{{ word('end.act') }}</UiButton>
            </span>
          </template>
        </DataTable>
        <p v-if="untold.length > 0" class="untold">{{ word('noLimit') }} <template v-for="(name, i) in untold" :key="name">{{ i > 0 ? comma(locale) : '' }}<bdi>{{ name }}</bdi></template></p>
      </Register>

      <Register v-if="kept.length > 0" class="part" opening="line" :label="word('rules')" :noun="word('rules')" :held="shown.length" :notes="notes" :lenses="lenses" :on="on" @lens="on = $event">
        <StateBlock v-if="rows.length === 0" state="empty" depth="line" :body="word('noneHere')" :retryable="false" />
        <RowList v-else :rows="rows">
          <template #acts="{ row }"><UiButton v-if="meta.may_say && row.one.state.value === 'holds'" size="sm" variant="secondary" :aria-label="calledBy(word('end.act'), `${word('end.act')}: ${row.name}`)" @click="end(row.one)">{{ word('end.act') }}</UiButton></template>
        </RowList>
        <template #foot><OpenableLink :to="view('landed')">{{ word('openLanded') }}</OpenableLink></template>
      </Register>
      <p v-else class="part"><OpenableLink :to="view('landed')">{{ word('openLanded') }}</OpenableLink></p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.part { margin-block-start: var(--space-5); }
.threads { margin-block-start: var(--space-4); }
.read { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-3) var(--space-5); margin-block-start: var(--space-4); padding-block-start: var(--space-4); border-block-start: 1px solid var(--edge); }
.read__words { flex: 1 1 18rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.read__words p { margin: 0; }
.read__words .read__says { font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.acts--row { flex-wrap: nowrap; justify-content: end; }
.wants p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.wants .wants__name { margin-block-start: var(--space-3); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.wants__facing { --facing: 20px; margin-block: var(--space-3); }
.wants .acts { margin-block-start: auto; padding-block-start: var(--space-4); }
.who { color: var(--text-3); }
.untold { margin: 0; padding: var(--space-4) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
