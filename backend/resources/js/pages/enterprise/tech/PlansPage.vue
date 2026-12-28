<script setup>
/* What each project is measured against: what waits for a second person, what holds with how far it is, and what no longer does. */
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
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { inHeaps, shownBy, useTechnologyWords } from '../../../lib/enterprise/technology.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';

const { t, word, say, entity, named, toneOf, signed } = useTechnologyWords();
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/project-plans'));
const meta = computed(() => answer.data.value?.meta ?? {});
const lines = computed(() => (answer.data.value?.data ?? []).map((one) => ({
    key: one.id, one, name: [one.project.name, one.name].filter(Boolean).join(' · '), to: { path: `/enterprise/technology/plans/${one.id}`, query: entity.value }, state: say(one.state.title), tone: toneOf(one), quote: one.why,
    about: [signed(one), one.version > 1 ? word('version', { n: one.version }) : null],
})));
const groups = computed(() => inHeaps(lines.value));

const dialog = useDialog(answer.load);
const write = () => dialog.ask({
    title: word('writeTitle'), action: word('propose'), body: word('writeMeans'), said: word('asked'),
    fields: [
        { key: 'project', type: 'choice', label: word('project'), options: named(meta.value.projects), required: true }, { key: 'name', label: word('planName'), required: true },
        { key: 'items', type: 'rows', label: word('items'), add: word('addItem'), required: true, wide: true, of: [
            { key: 'code', type: 'code', label: word('code'), hint: word('codeHint'), required: true }, { key: 'title', label: word('item'), required: true, wide: true }, { key: 'needs', type: 'choice', label: word('needs'), options: named(meta.value.needs), required: true },
            { key: 'weight', type: 'number', label: word('weight'), hint: word('weightHint') }, { key: 'shown_by', type: 'words', label: word('shownBy'), hint: word('shownHint') },
        ] },
        { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true },
    ],
    // What names no kind goes as it was typed, and the server says of which item it is.
    send: (typed) => api.post('/project-plans', { ...typed, items: typed.items.map((one) => ({ ...one, shown_by: (one.shown_by ?? []).map((shown) => shownBy(shown) ?? shown) })) }),
});
</script>

<template>
  <EnterprisePage :title="word('pages.plans')" :subtitle="word('plansSubtitle')">
    <template v-if="meta.may_propose && meta.projects?.length" #actions><UiButton @click="write">{{ word('write') }}</UiButton></template>
    <ResourceState :resource="answer" :rows="5">
      <NothingYet v-if="lines.length === 0" :text="word('none')">{{ word('noneMeans') }}</NothingYet>
      <PageSection v-for="group in groups" v-else :key="group.key" :title="group.key === 'over' ? word('endedOnes') : group.rows[0].state">
        <RowList :rows="group.rows">
          <template #aside="{ row }"><ViewFigure v-if="row.one.progress" :metric="row.one.progress" /></template>
        </RowList>
        <ApprovalsLink v-if="group.rows.some(({ one }) => one.approval_id)" />
      </PageSection>
      <OpenableLink :to="{ path: '/enterprise/technology', query: { view: 'technology.work', ...entity } }">{{ word('openWork') }}</OpenableLink>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>
