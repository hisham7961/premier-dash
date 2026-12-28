<script setup>
/*
 * Who is believed for each kind of fact and since when, what a change would do to a month, and what is expected of the data.
 *
 * How a choice stands — "Usual, not approved" — was a chip on all fourteen rows, which is a colour and a word that say
 * nothing by being everywhere. It is said once over the register, and a kind of fact carries a word only where it stands
 * otherwise. The page answers before it lists: how many kinds of fact a source tells at all, and how many rest on a
 * decision somebody approved. Nothing is dropped; the standing of every row is still read out.
 */
import { named } from '../../../lib/enterprise/named.js';
import { computed, ref } from 'vue';
import BeforeAfter from '../../../components/enterprise/trust/BeforeAfter.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.trust.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/trust/authorities'));
const expected = useEnterpriseResource((ask) => ask('/trust/targets'));
const facts = computed(() => answer.data.value?.data ?? []);
const mayPropose = computed(() => facts.value.some(({ may_propose: may }) => may));

const who = (origins) => origins.map(({ title }) => named(say(title))).join(locale.value === 'ar' ? '، ' : ', ') || word('nobody');
const days = ({ from, to }) => (to ? word('fromTo', { from: day(from), to: day(to) }) : from ? word('fromOn', { from: day(from) }) : null);
const TONES = { stands: 'positive', proposed: 'warning', refused: 'neutral' };
/*
 * How the choice of a source stands is the same reading on every kind of fact until somebody approves one, so it stands
 * once over the register and a row keeps its word only where it differs. A row that says no more than that line still
 * carries its standing where it is read out.
 */
const standings = computed(() => facts.value.map((one) => (one.is_told && one.now ? say(one.now.standing) : null)));
const usualStanding = computed(() => {
    const said = standings.value.filter(Boolean);
    const times = said.reduce((all, one) => all.set(one, (all.get(one) ?? 0) + 1), new Map());
    const [best] = [...times.entries()].sort((a, b) => b[1] - a[1]);

    return best && best[1] === said.length && said.length > 1 ? best[0] : null;
});
const forAll = computed(() => (usualStanding.value === null ? [] : [t('enterprise.ground.everyRow', { label: word('state'), value: usualStanding.value })]));
const rows = computed(() => facts.value.map((one) => {
    const standing = one.is_told && one.now ? say(one.now.standing) : null;

    return {
        key: one.fact, fact: one, name: say(one.title), about: one.is_told ? [one.now ? who(one.now.origins) : word('nobody'), one.now?.is_approved ? days(one.now) : null] : [word('notTold')],
        state: standing === usualStanding.value ? null : standing, said: standing, tone: one.now?.is_approved ? 'positive' : 'neutral',
    };
}));
const told = computed(() => facts.value.filter(({ is_told: it }) => it).length);
const approved = computed(() => facts.value.filter((one) => one.now?.is_approved).length);
const n = (value) => formatNumber(value, { locale: locale.value });
const finding = computed(() => (facts.value.length === 0 ? null : word('toldOf', { told: n(told.value), all: n(facts.value.length), approved: n(approved.value) })));
const earlier = (fact) => fact.history.map((one) => ({
    key: one.id, one, name: one.is_usual ? word('theUsual') : who(one.origins), about: [days(one), one.proposed_by ? word('proposedBy', { name: one.proposed_by }) : null, one.decided_by ? word('decidedBy', { name: one.decided_by }) : null],
    quote: one.because, state: say(one.state_title), tone: TONES[one.state] ?? 'neutral',
}));
const targets = computed(() => (expected.data.value?.data ?? []).map((one) => ({
    key: one.id, name: say(one.title), quote: one.because, state: say(one.state_title), tone: TONES[one.state] ?? 'neutral',
    about: [one.whole_from ? word('wholeLine', { day: day(one.whole_from), percent: Number(one.whole_percent ?? 100) }) : null, one.fresh_minutes ? tn('enterprise.trust.freshLine', one.fresh_minutes) : null, one.tolerance_percent !== null ? word('toleranceLine', { percent: Number(one.tolerance_percent) }) : null, one.decided_by ? word('decidedBy', { name: one.decided_by }) : null],
})));

/** What is about to be asked for, with what it would change. */
const looked = ref(null);
const dialog = useDialog(() => { looked.value = null; answer.load(); expected.load(); });
const change = (fact) => dialog.ask({
    title: word('changeTitle'), action: word('showChange'), body: word('changeMeans'), after: () => {},
    held: { origins: (fact.now?.origins ?? []).map(({ value }) => value) },
    fields: [
        { key: 'origins', type: 'several', label: word('sources'), wide: true, options: fact.choices.map(({ value, title }) => ({ value, label: say(title) })) },
        { key: 'from', type: 'date', label: word('from'), required: true }, { key: 'to', type: 'date', label: word('to'), hint: word('toHint') },
        { key: 'month', type: 'text', label: word('month'), hint: word('monthHint'), placeholder: '2026-05' },
    ],
    send: async (typed) => {
        const asked = { origins: [], ...typed, fact: fact.fact };
        const { data } = await api.post('/trust/authorities/preview', asked);
        looked.value = { asked, compared: data };
    },
});
const propose = () => dialog.ask({
    title: word('askTitle'), action: word('askApproval'), body: word('askMeans'), said: word('asked'),
    fields: [{ key: 'because', type: 'long', label: word('because'), required: true, wide: true }], send: (body) => api.post('/trust/authorities', { ...looked.value.asked, ...body }),
});
const expect = () => dialog.ask({
    title: word('expect'), action: word('askApproval'), body: word('askMeans'), said: word('asked'),
    fields: [
        { key: 'dataset', type: 'choice', label: word('dataset'), required: true, options: (expected.data.value?.meta?.datasets ?? []).map(({ value, title }) => ({ value, label: say(title) })) }, { key: 'whole_from', type: 'date', label: word('wholeFrom') },
        { key: 'whole_percent', type: 'number', label: word('wholePercent'), when: ({ whole_from: from }) => Boolean(from) }, { key: 'fresh_minutes', type: 'number', label: word('freshMinutes') }, { key: 'tolerance_percent', type: 'number', label: word('tolerance') },
        { key: 'because', type: 'long', label: word('because'), required: true, wide: true },
    ],
    send: (body) => api.post('/trust/targets', body),
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.trust.pages.authority')" :subtitle="word('authoritySays')">
    <ResourceState :resource="answer" :rows="7">
      <LeadArea v-if="facts.length > 0" :label="word('factsFact')" :metric="{ state: 'ok', value: facts.length }" kind="count"
                :facts="approved > 0 ? [{ key: 'approved', label: word('approvedFact'), metric: { state: 'ok', value: approved }, kind: 'count' }] : []">
        <template #change><p class="reads">{{ finding }}</p></template>
      </LeadArea>
      <Sheet :title="word('facts')" :notes="forAll">
        <SheetPart flush>
        <RowList :rows="rows" bare>
          <template #within="{ row }">
            <div v-if="looked?.asked.fact === row.key" class="looked" role="status">
              <h3>{{ word('wouldChange') }}</h3>
              <p class="quiet">{{ word('inMonth', { month: looked.compared.month }) }}</p>
              <BeforeAfter :compared="looked.compared" />
              <div class="acts"><UiButton size="sm" @click="propose">{{ word('askApproval') }}</UiButton><UiButton size="sm" variant="ghost" @click="looked = null">{{ word('drop') }}</UiButton></div>
            </div>
            <FoldedPart v-if="row.fact.history.length > 0" :label="word('history', { n: row.fact.history.length })">
              <RowList :rows="earlier(row.fact)" bare><template #within="{ row: past }"><BeforeAfter v-if="past.one.state === 'proposed' && past.one.compared.rows.length > 0" :compared="past.one.compared" /></template></RowList>
            </FoldedPart>
          </template>
          <!-- Said once over the register, so here it is for the ear alone. -->
          <template #acts="{ row }">
            <span class="asUsual">{{ row.said }}</span>
            <UiButton v-if="row.fact.may_propose && row.fact.is_told" size="sm" variant="ghost" @click="change(row.fact)">{{ word('change') }}</UiButton>
          </template>
        </RowList>
        </SheetPart>
        <SheetPart :title="word('targets')" :note="word('targetsSay')">
          <template v-if="mayPropose && expected.data.value?.meta?.datasets?.length" #acts><UiButton size="sm" variant="ghost" @click="expect">{{ word('expect') }}</UiButton></template>
          <ResourceState :resource="expected" :rows="2">
            <StateBlock v-if="targets.length === 0" state="empty" depth="line" :title="word('noTargets')" :body="word('noTargets')" />
            <RowList v-else :rows="targets" bare />
          </ResourceState>
        </SheetPart>
      </Sheet>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
/* The sentence that explains the figure stands under it as a reading, never as the heading (SYSTEM, 28 December). */
.reads { margin: 0; max-inline-size: 60ch; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.looked { margin: var(--space-3) 0; padding: var(--space-3) var(--space-4); border: 1px solid var(--brand-500); border-radius: var(--radius-lg); }
.looked h3 { margin: 0; font-size: var(--type-2); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-top: var(--space-3); }
.quiet { margin: var(--space-1) 0 var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
/* Said once over the register, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
</style>
