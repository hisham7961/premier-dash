<script setup>
/* Whose a cost is, and by what costs of several projects are divided: what waits for a second person, what holds, and what held. */
import { computed } from 'vue';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import { inHeaps, useTechnologyWords } from '../../../lib/enterprise/technology.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';

const { word, say, day, entity, named, toneOf, signed } = useTechnologyWords();
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/cost-rules'));
const meta = computed(() => answer.data.value?.meta ?? {});
const lines = computed(() => (answer.data.value?.data ?? []).map((one) => ({
    key: one.id, one, name: [say(one.about), one.project?.name].filter(Boolean).join(' · '), state: say(one.state.title), tone: toneOf(one), quote: one.why,
    about: [
        one.divided_by ? [`${word('dividedBy')}: ${say(one.divided_by.title)}`, one.measure].filter(Boolean).join(' · ') : null, one.shares ? one.shares.map((share) => word('sharedAs', share)).join(' · ') : null, one.grows ? say(one.grows.title) : null,
        [word('sinceDay', { day: day(one.from_day) }), one.until_day ? word('untilDay', { day: day(one.until_day) }) : null].filter(Boolean).join(' · '), signed(one), one.version > 1 ? word('version', { n: one.version }) : null,
    ],
})));
const groups = computed(() => inHeaps(lines.value));

const dialog = useDialog(answer.load);
const ends = [{ key: 'from_day', type: 'date', label: word('from'), required: true }, { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true }];
const propose = (kind, fields) => dialog.ask({ title: word(`${kind}Title`), action: word('propose'), body: word(`${kind}Means`), said: word('asked'), fields: [...fields, ...ends], send: (typed) => api.post('/cost-rules', { kind, ...typed }) });
const label = () => propose('label', [
    { key: 'project', type: 'choice', label: word('project'), options: named(meta.value.projects), required: true },
    { key: 'label', type: 'choice', label: word('markedAs'), hint: word('markedHint'), options: named(meta.value.labels), when: (typed) => !typed.service }, { key: 'service', type: 'choice', label: word('service'), hint: word('serviceHint'), options: named(meta.value.services), when: (typed) => !typed.label },
    { key: 'grows', type: 'choice', label: word('grows'), hint: word('growsHint'), options: named(meta.value.grows) },
]);
const driver = () => propose('driver', [
    { key: 'category', type: 'choice', label: word('category'), hint: word('categoryHint'), options: named(meta.value.categories), when: (typed) => !typed.service }, { key: 'service', type: 'choice', label: word('service'), hint: word('serviceHint'), options: named(meta.value.services), when: (typed) => !typed.category },
    { key: 'divided_by', type: 'choice', label: word('dividedBy'), options: named(meta.value.divided_by), required: true }, { key: 'measure', type: 'choice', label: word('measure'), options: named(meta.value.measures), required: true, when: (typed) => typed.divided_by === 'use' },
    { key: 'shares', type: 'rows', label: word('shares'), add: word('addShare'), required: true, wide: true, when: (typed) => typed.divided_by === 'named', of: [
        { key: 'project', type: 'choice', label: word('project'), options: named(meta.value.projects), required: true }, { key: 'weight', type: 'number', label: word('shareWeight'), required: true },
    ] },
]);
const end = (one) => dialog.ask({ title: word('endTitle'), action: word('end'), body: word('endCostMeans'), said: word('ended'), fields: [], send: () => api.post(`/cost-rules/${one.id}/end`, {}) });
</script>

<template>
  <EnterprisePage :title="word('pages.costRules')" :subtitle="word('costsSubtitle')">
    <template v-if="meta.may_propose && meta.projects?.length" #actions>
      <UiButton variant="secondary" @click="driver">{{ word('driver') }}</UiButton>
      <UiButton @click="label">{{ word('label') }}</UiButton>
    </template>
    <ResourceState :resource="answer" :rows="5">
      <NothingYet v-if="lines.length === 0" :text="word('noCosts')">{{ word('noCostsMeans') }}</NothingYet>
      <PageSection v-for="group in groups" v-else :key="group.key" :title="group.key === 'over' ? word('endedOnes') : group.rows[0].state">
        <RowList :rows="group.rows">
          <template #acts="{ row }"><UiButton v-if="meta.may_propose && row.one.state.value === 'holds'" size="sm" variant="secondary" @click="end(row.one)">{{ word('end') }}</UiButton></template>
        </RowList>
        <ApprovalsLink v-if="group.rows.some(({ one }) => one.approval_id)" />
      </PageSection>
      <OpenableLink :to="{ path: '/enterprise/technology', query: { view: 'technology.clouds', ...entity } }">{{ word('openClouds') }}</OpenableLink>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>
