<script setup>
/* The least an article is sold for, and why a store has another price: what holds, what waits for a second person, and what held. */
import { computed } from 'vue';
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
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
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
const groups = computed(() => ['proposed', 'holds', 'over'].map((key) => ({ key, rows: lines.value.filter(({ one }) => (key === 'over' ? !['proposed', 'holds'].includes(one.state.value) : one.state.value === key)) })).filter(({ rows }) => rows.length > 0));
const titles = computed(() => Object.fromEntries((answer.data.value?.data ?? []).map((one) => [one.state.value, say(one.state.title)])));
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
  <EnterprisePage :title="t('enterprise.commerce.pages.priceRules')" :subtitle="word('subtitle')">
    <template v-if="meta.may_propose" #actions>
      <UiButton variant="secondary" @click="propose('differs')">{{ word('differs') }}</UiButton>
      <UiButton @click="propose('floor')">{{ word('floor') }}</UiButton>
    </template>
    <ResourceState :resource="answer" :rows="5">
      <NothingYet v-if="lines.length === 0" :text="word('none')">{{ word('noneMeans') }}</NothingYet>
      <PageSection v-for="group in groups" v-else :key="group.key" :title="group.key === 'over' ? word('endedOnes') : titles[group.key]">
        <RowList :rows="group.rows">
          <template #aside="{ row }"><span v-if="row.one.amount" class="least">{{ word('notBelow') }} <ViewFigure :metric="row.one.amount" /></span></template>
          <template #acts="{ row }">
            <UiButton v-if="meta.may_propose && row.one.state.value === 'holds'" size="sm" variant="secondary" @click="end(row.one)">{{ word('end') }}</UiButton>
          </template>
        </RowList>
        <ApprovalsLink v-if="group.key === 'proposed' && waits" />
      </PageSection>
      <OpenableLink :to="{ path: '/enterprise/commerce', query: { view: 'commerce.audit', ...entity } }">{{ word('openAudit') }}</OpenableLink>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.least { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
