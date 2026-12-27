<script setup>
/* Who is believed for each kind of fact and since when, what a change would do to a month, and what is expected of the data. */
import { named } from '../../../lib/enterprise/named.js';
import { computed, ref } from 'vue';
import BeforeAfter from '../../../components/enterprise/trust/BeforeAfter.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDate } from '../../../lib/format.js';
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
const rows = computed(() => facts.value.map((one) => ({
    key: one.fact, fact: one, name: say(one.title), about: one.is_told ? [one.now ? who(one.now.origins) : word('nobody'), one.now?.is_approved ? days(one.now) : null] : [word('notTold')],
    state: one.is_told && one.now ? say(one.now.standing) : null, tone: one.now?.is_approved ? 'positive' : 'neutral',
})));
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
      <PageSection :title="word('facts')" quiet>
        <RowList :rows="rows">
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
          <template #acts="{ row }"><UiButton v-if="row.fact.may_propose && row.fact.is_told" size="sm" variant="secondary" @click="change(row.fact)">{{ word('change') }}</UiButton></template>
        </RowList>
      </PageSection>
    </ResourceState>
    <PageSection :title="word('targets')" :subtitle="word('targetsSay')">
      <template v-if="mayPropose && expected.data.value?.meta?.datasets?.length" #actions><UiButton size="sm" variant="secondary" @click="expect">{{ word('expect') }}</UiButton></template>
      <ResourceState :resource="expected" :rows="2">
        <NothingYet v-if="targets.length === 0" :text="word('noTargets')" />
        <RowList v-else :rows="targets" />
      </ResourceState>
    </PageSection>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.looked { margin: var(--space-3) 0; padding: var(--space-3) var(--space-4); border: 1px solid var(--brand-500); border-radius: var(--radius-lg); }
.looked h3 { margin: 0; font-size: var(--type-2); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-top: var(--space-3); }
.quiet { margin: var(--space-1) 0 var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
</style>
