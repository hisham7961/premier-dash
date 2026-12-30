<script setup>
/* One term beside the passage it rests on: what it says, what it came to, what happened beside it, and what was credited. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OnePeriod from '../../../components/enterprise/terms/OnePeriod.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import ThePassage from '../../../components/enterprise/terms/ThePassage.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import WhatItSaysInNumbers from '../../../components/enterprise/terms/WhatItSaysInNumbers.vue';
import { inOneLine } from '../../../lib/bilingual.js';
import { amount, figure, inLine } from '../../../lib/enterprise/agreed.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useTermForm } from '../../../components/enterprise/terms/useTermForm.js';

const { locale } = useI18n();
const { change, word, say } = useTermForm();
const { params } = useRoute();
const at = `/terms/${params.term}`;
const api = useEnterpriseApi();
const read = useEnterpriseResource((ask) => ask(at));
const one = computed(() => read.data.value?.data ?? null);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const number = (value) => figure(value, locale.value);
const names = (list) => formatList(list.map(({ title }) => say(title)), locale.value);
const isDraft = computed(() => one.value.state.value === 'draft');
const title = computed(() => (one.value.partner ? `${say(one.value.kind.title)}: ${one.value.partner}` : say(one.value.kind.title)));
const standing = computed(() => inLine([say(one.value.state.title), one.value.from ? (one.value.last_day ? word('days', { from: day(one.value.from), to: day(one.value.last_day) }) : word('since', { from: day(one.value.from) })) : null], locale.value));
const facts = computed(() => [
    ['partner', word('with'), one.value.partner], ['service', word('service'), one.value.service], ['owes', word('owes'), one.value.owes ? say(one.value.owes.title) : null], ['from', word('from'), day(one.value.from)], ['last', word('to'), day(one.value.last_day)],
    ['notice', word('noticeDays'), one.value.notice_days === null ? null : number(one.value.notice_days)], ['claim', word('claimDays'), one.value.claim_days === null ? null : number(one.value.claim_days)], ['prices', word('prices'), one.value.prices === null ? null : number(one.value.prices)],
    ['how', word('readHow'), say(one.value.read_how.title)], ['by', word('readBy'), one.value.read_by], ['verified', word('verifiedBy'), one.value.verified_by ? inLine([one.value.verified_by, day(one.value.verified_at)], locale.value) : null],
]);
const beside = computed(() => one.value.beside.map((its) => ({
    key: its.key, its, name: say(its.said), to: its.link ?? undefined, state: say(its.kind.title), tone: 'warning',
    about: [say(its.could_ask), its.follows_from ? word('followsFrom', { title: its.follows_from.title }) : null, its.ask_until ? word('askUntil', { day: day(its.ask_until) }) : word('noDayToAsk')],
})));
const credits = computed(() => one.value.credits.map((its) => ({ key: its.id, its, name: its.number, about: [word('creditedOn', { on: day(its.on), for: day(its.for) }), its.is_of_the_books ? word('ofTheBooks') : null] })));

const dialog = useDialog(() => read.load());
const post = (what, body = {}) => api.post(`${at}/${what}`, body);
const edit = () => dialog.ask(() => change(one.value, (body) => api.put(at, body)), 'change');
/** The numbers that are not in the passage, or null where the words are gone and nobody can hold them against it. */
const unsaid = computed(() => one.value.not_in_passage);
const ask = () => dialog.ask({ title: word('askTitle'), action: word('askDo'), body: word(unsaid.value?.length > 0 ? 'askMeansUnsaid' : 'askMeans', { numbers: inOneLine(unsaid.value ?? [], locale.value) }), said: word('asked'), fields: [], send: () => post('ask', { version: one.value.version }) });
const drop = () => dialog.ask({ title: word('dropTitle'), action: word('drop'), body: word('dropMeans'), said: word('done'), fields: [], send: () => post('drop', { version: one.value.version }) });
const takeUp = () => dialog.ask({ title: word('takeUp'), action: word('takeUp'), body: word('takeUpMeans'), said: word('done'), fields: [], send: () => post('take-up') });
const end = () => dialog.ask({ title: word('endTitle'), action: word('end'), body: word('endMeans'), said: word('done'), danger: true, held: { last_day: one.value.last_day }, fields: [{ key: 'last_day', type: 'date', label: word('to'), required: true }], send: (body) => post('end', body) });
const lastEnd = computed(() => one.value.reckoning?.periods.find(({ to }) => to <= one.value.days.to)?.to ?? one.value.days.to);
const credit = () => dialog.ask({
    title: word('creditTitle'), action: word('creditDo'), body: word('creditMeans'), said: word('done'), held: { for: lastEnd.value, currency: one.value.body.currency },
    fields: [{ key: 'for', type: 'date', label: word('creditFor'), required: true }, { key: 'number', type: 'text', label: word('creditNumber'), required: true }, { key: 'on', type: 'date', label: word('creditOn'), required: true }, { key: 'amount', type: 'money', currency: 'currency', label: word('amountIn', { tax: say(one.value.credit_tax.title) }), required: true }],
    send: (body) => post('credits', { ...body, tax: one.value.credit_tax.value }),
});
const note = () => dialog.ask({
    title: word('creditTitle'), action: word('creditDo'), body: word('creditMeans'), said: word('done'), held: { for: lastEnd.value },
    fields: [{ key: 'note', type: 'choice', label: word('creditNote'), required: true, options: one.value.credit_notes.map((its) => ({ value: `${its.origin}|${its.key}`, label: inLine([its.number, day(its.on), amount(its.amount, its.currency, locale.value)], locale.value) })) }, { key: 'for', type: 'date', label: word('creditFor'), required: true }],
    send: (body) => { const [origin, key] = body.note.split('|'); return post('credits', { for: body.for, origin, key }); },
});
const takeBack = (its) => dialog.ask({ title: word('takeBackTitle'), action: word('takeBack'), body: word('takeBackMeans'), said: word('done'), fields: [], send: () => post(`credits/${its.id}/take-back`) });
const mayCredit = computed(() => one.value.may_keep && ['rebate', 'bonus', 'credit'].includes(one.value.kind.value) && !['draft', 'asked', 'dropped'].includes(one.value.state.value));
</script>

<template>
  <ResourceState v-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="title" :whose="title" :subtitle="standing">
    <template v-if="one.may_keep" #actions>
      <template v-if="isDraft"><UiButton @click="edit">{{ word('change') }}</UiButton><UiButton v-if="one.lacks.length === 0 && unsaid !== null" variant="primary" @click="ask">{{ word('askDo') }}</UiButton></template>
      <UiButton v-else-if="one.state.value === 'dropped'" @click="takeUp">{{ word('takeUp') }}</UiButton>
    </template>
    <AlertBanner v-if="one.approval_id" tone="info">{{ word('waits') }} <ApprovalsLink /></AlertBanner>
    <AlertBanner v-else-if="isDraft" tone="info" :body="one.lacks.length > 0 ? word('lacks', { names: names(one.lacks) }) : word('draftMeans')" />
    <AlertBanner v-if="unsaid === null" tone="warning" :body="word('numbersNotHeld')" />
    <AlertBanner v-else-if="unsaid.length > 0" tone="warning" :body="word('notInPassage', { numbers: inOneLine(unsaid, locale) })" />

    <div class="side">
      <PageSection :title="word('passage')"><ThePassage :passage="one.passage" :paper="one.paper" /></PageSection>
      <PageSection :title="word('inNumbers')">
        <WhatItSaysInNumbers :term="one" :fields="one.fields" :say="say" />
        <p v-if="one.open.length > 0" class="quiet">{{ word('leftOpen', { names: names(one.open) }) }}</p>
      </PageSection>
    </div>
    <PageSection v-if="one.reckoning" :title="word('reckoning')" :subtitle="word('reckoningMeans')">
      <NothingYet v-if="one.reckoning.why" :text="say(one.reckoning.why.title)" />
      <OnePeriod v-for="period in one.reckoning.periods" :key="period.from" :period="period" :say="say" />
    </PageSection>
    <PageSection v-if="beside.length > 0 || one.gaps.length > 0" :title="word('beside')" :subtitle="word('besideMeans')">
      <RowList v-if="beside.length > 0" :rows="beside"><template #aside="{ row }"><ViewFigure v-if="row.its.worth" :metric="row.its.worth" /></template></RowList>
      <ul v-if="one.gaps.length > 0" class="gaps"><li v-for="gap in one.gaps" :key="gap.key">{{ say(gap) }}</li></ul>
    </PageSection>
    <PageSection v-if="mayCredit || credits.length > 0" :title="word('credits')" :subtitle="word('creditsMean')">
      <template v-if="mayCredit" #actions><UiButton v-if="one.credit_notes.length > 0" size="sm" @click="note">{{ word('fromBooks') }}</UiButton><UiButton size="sm" variant="secondary" @click="credit">{{ word('creditDo') }}</UiButton></template>
      <RowList v-if="credits.length > 0" :rows="credits">
        <template #aside="{ row }"><ViewFigure :metric="row.its.amount" /></template>
        <template #acts="{ row }"><UiButton v-if="mayCredit" size="sm" variant="ghost" @click="takeBack(row.its)">{{ word('takeBack') }}</UiButton></template>
      </RowList>
      <NothingYet v-else :text="word('noCredits')" />
    </PageSection>
    <PageSection :title="word('about')"><FactsOf :facts="facts" /></PageSection>
    <p v-if="one.replaces || one.replaced_by" class="ways"><OpenableLink v-if="one.replaces" :to="`/enterprise/agreements/${one.replaces}`">{{ word('older') }}</OpenableLink><OpenableLink v-if="one.replaced_by" :to="`/enterprise/agreements/${one.replaced_by}`">{{ word('newer') }}</OpenableLink></p>
    <div v-if="one.may_keep" class="acts"><UiButton v-if="isDraft" size="sm" variant="ghost" @click="drop">{{ word('drop') }}</UiButton><UiButton v-if="one.state.value === 'verified'" size="sm" variant="danger-quiet" @click="end">{{ word('end') }}</UiButton></div>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.side { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 0 var(--space-6); align-items: start; }
.quiet { margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.gaps { margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.acts, .ways { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-4); }
</style>
