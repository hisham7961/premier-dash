<script setup>
/*
 * What is meant about prices (T3 register).
 *
 * **The question.** Of everything this company has said about its prices, which of it wants me?
 *
 * **What leads.** How many rules stand, and on the signal the ones waiting for a second person — which is the only
 * thing on this page anybody has to do something about. Three headed lists one under another led it before, and the
 * one rule that was waiting stood under whichever heading came first.
 *
 * **What moves.** The three headings become lenses, each a narrowing of the same list. The state chip that stood on
 * every row — inside a list whose heading already said that state — is said once under the rows, and a row carries a
 * word only where it is not the usual one. What a rule is about, who proposed it and who answered stay exactly as
 * they were, and so does every act.
 *
 * The count is this page's own and not the server's `meta.total`, because the endpoint has none: it answers with
 * every rule of the company at once, newest first, up to two hundred. Where it reaches that bound the register says
 * so rather than letting a reader take a capped list for the whole of it.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalsLink from '../../../components/legal/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.commerce.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/price-rules'));
const meta = computed(() => answer.data.value?.meta ?? {});
const TONES = { holds: 'success', proposed: 'warning' };
const lines = computed(() => (answer.data.value?.data ?? []).map((one) => ({
    key: one.id, one, name: one.article?.name ?? word('everyArticle'), quote: one.why, state: say(one.state.title), tone: TONES[one.state.value] ?? 'neutral',
    about: [
        [say(one.kind.title), one.store?.name ?? word('everyStore'), say(one.reason.title)].join(' · '), one.percent ? word('upTo', { percent: one.percent }) : null, one.until ? word('untilDay', { day: day(one.until) }) : null,
        [word('proposedBy', { name: one.proposed_by, day: day(one.proposed_at) }), one.decided_by ? word('decidedBy', { name: one.decided_by, day: day(one.decided_at) }) : null].filter(Boolean).join(' · '), one.version > 1 ? word('version', { n: one.version }) : null,
    ],
})));
/* The most the endpoint answers with. Beyond it the register says what it is showing. */
const MOST = 200;

const standing = (one) => (['proposed', 'holds'].includes(one.state.value) ? one.state.value : 'over');

/* The narrowings worth a press. They are of the whole answer, which is why a count of them would be honest — and
   they still carry none, so that the one count on the screen is the one in the largest type. */
const LENSES = ['all', 'proposed', 'holds', 'over'];
const on = ref('all');
const lenses = computed(() => LENSES.map((key) => ({ key, label: word(`lenses.${key}`), held: null })));
const shown = computed(() => (on.value === 'all' ? lines.value : lines.value.filter(({ one }) => standing(one) === on.value)));

/*
 * The standing most of the rows shown share is said once under them, and those rows carry no word. A word repeated on
 * row after row hides the one row that differs, which on this page is the rule somebody still has to answer.
 */
const usual = computed(() => theUsual(shown.value.map(({ one }) => one.state.value)));
const usualSaid = computed(() => {
    const found = shown.value.find(({ one }) => one.state.value === usual.value);

    return found ? t('enterprise.ground.usualRow', { label: word('state'), value: found.state }) : null;
});
const rows = computed(() => shown.value.map((row) => (row.one.state.value === usual.value ? { ...row, state: null } : row)));

const waiting = computed(() => lines.value.filter(({ one }) => one.state.value === 'proposed').length);
const notes = computed(() => [
    word('subtitle'),
    usualSaid.value,
    lines.value.length >= MOST ? word('atMost', { n: MOST }) : null,
]);

const entity = computed(() => (route.query.entity ? { entity: route.query.entity } : {}));
const waits = computed(() => lines.value.some(({ one }) => one.approval_id));

const dialog = useDialog(answer.load);
const named = (list) => (list ?? []).map(({ value, title }) => ({ value, label: typeof title === 'string' ? title : say(title) }));
const search = async (words) => named((await api.get('/price-rules/articles', { params: { search: words } })).data);
const propose = (kind) => dialog.ask({
    title: word(`${kind}Title`), action: word('propose'), body: word(`${kind}Means`), said: word('asked'), held: { currency: meta.value.currency ?? 'KWD' },
    fields: [
        { key: 'article', type: 'pick', label: word('article'), hint: word('articleHint'), search, required: kind === 'floor' },
        { key: 'store', type: 'choice', label: word('store'), options: named(meta.value.stores), placeholder: word('everyStore') },
        kind === 'floor' ? { key: 'amount', type: 'money', currency: 'currency', label: word('amount'), required: true } : { key: 'percent', type: 'percent', label: word('percent'), required: true },
        { key: 'reason', type: 'choice', label: word('reason'), options: named(meta.value.reasons), required: true },
        { key: 'until', type: 'date', label: word('until'), hint: word('untilHint') },
        { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true },
    ],
    send: (typed) => api.post('/price-rules', { kind, ...typed }),
});
const end = (one) => dialog.ask({ title: word('endTitle'), action: word('end'), body: word('endMeans'), said: word('ended'), fields: [], send: () => api.post(`/price-rules/${one.id}/end`, {}) });
</script>

<template>
  <EnterprisePage :title="t('enterprise.commerce.pages.priceRules')">
    <ResourceState :resource="answer" :rows="5">
      <!-- With no price said, the page's one purpose is to say the first: the acts stand here, not only over a register. -->
      <NothingYet v-if="lines.length === 0" :text="word('none')" :means="word('noneMeans')">
        <template v-if="meta.may_propose">
          <UiButton variant="secondary" @click="propose('differs')">{{ word('differs') }}</UiButton>
          <UiButton @click="propose('floor')">{{ word('floor') }}</UiButton>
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
        <template v-if="meta.may_propose" #acts>
          <UiButton variant="secondary" @click="propose('differs')">{{ word('differs') }}</UiButton>
          <UiButton @click="propose('floor')">{{ word('floor') }}</UiButton>
        </template>

        <!-- A lens that holds nothing says so where the rows would be: the lenses stay pressable above it. -->
        <StateBlock v-if="rows.length === 0" state="empty" depth="line" :body="word('noneHere')" :retryable="false" />
        <RowList v-else :rows="rows" bare>
          <template #aside="{ row }"><span v-if="row.one.amount" class="least">{{ word('notBelow') }} <ViewFigure :metric="row.one.amount" /></span></template>
          <template #acts="{ row }">
            <UiButton v-if="meta.may_propose && row.one.state.value === 'holds'" size="sm" variant="secondary" @click="end(row.one)">{{ word('end') }}</UiButton>
          </template>
        </RowList>

        <template #foot>
          <div class="ways">          <ApprovalsLink v-if="waits" />
          <OpenableLink :to="{ path: '/enterprise/commerce', query: { view: 'commerce.audit', ...entity } }">{{ word('openAudit') }}</OpenableLink>
          </div>
        </template>
      </Register>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
/* The ways on stand apart from one another: two links in a row read as one word without it. */
.ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-5); }
.least { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
