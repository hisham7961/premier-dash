<script setup>
/* One plan, item by item: which steps are shown, by what, and who saw it at work. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { useTechnologyWords } from '../../../lib/enterprise/technology.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';

const route = useRoute();
const { word, say, day, toneOf, signed, shownAs } = useTechnologyWords();
const api = useEnterpriseApi();
const at = computed(() => `/project-plans/${route.params.plan}`);
const answer = useEnterpriseResource((ask) => ask(at.value));
const plan = computed(() => answer.data.value?.data);
const mayAct = computed(() => answer.data.value?.meta?.may_propose && plan.value?.state.value === 'holds');
const doneAs = (one) => (one.is_done === null ? word('isUntold') : word(one.is_done ? 'isDone' : 'isOpen'));
const stepAs = ({ title, is_shown: isShown, is_inferred: isInferred }) => word(isShown === null ? 'stepUntold' : isShown ? (isInferred ? 'stepInferred' : 'stepShown') : 'stepNot', { step: say(title) });
const items = computed(() => (plan.value?.items ?? []).map((one) => ({
    key: one.id, one, name: `${one.code} ${one.title}`, state: doneAs(one), tone: one.is_done ? 'positive' : 'neutral',
    about: [
        word('needsOf', { step: say(one.needs.title), weight: one.weight }), one.shown_by.length ? word('shownWith', { what: one.shown_by.map(shownAs).join(' · ') }) : word('nothingShows'),
        one.steps.map(stepAs).join(' · '), one.seen ? word('seenBy', { name: one.seen.by, day: day(one.seen.at), how: one.seen.how }) : null,
    ],
})));

const dialog = useDialog(answer.load);
const end = () => dialog.ask({ title: word('endTitle'), action: word('end'), body: word('endPlanMeans'), said: word('ended'), fields: [], send: () => api.post(`${at.value}/end`, {}) });
const see = (one) => dialog.ask({ title: word('seenTitle'), action: word('seenAct'), body: word('seenMeans'), said: word('seenSaid'), fields: [{ key: 'how', type: 'long', label: word('how'), hint: word('howHint'), required: true, wide: true }], send: (typed) => api.post(`${at.value}/items/${one.id}/seen`, typed) });
</script>

<template>
  <EnterprisePage :title="plan?.name ?? word('pages.plan')" :subtitle="plan?.project.name">
    <template v-if="mayAct" #actions><UiButton variant="secondary" @click="end">{{ word('end') }}</UiButton></template>
    <ResourceState :resource="answer" :rows="6">
      <PageSection v-if="plan" :title="word('version', { n: plan.version })" :subtitle="plan.why">
        <p class="stands"><StatusChip :label="say(plan.state.title)" :tone="toneOf(plan)" /> <ViewFigure :metric="plan.progress" /></p>
        <p class="stands">{{ signed(plan) }}</p>
        <ApprovalsLink v-if="plan.approval_id" />
      </PageSection>
      <PageSection v-if="plan" :title="word('itemsOf', { n: items.length })">
        <RowList :rows="items">
          <template #acts="{ row }"><UiButton v-if="mayAct && !row.one.seen" size="sm" variant="secondary" @click="see(row.one)">{{ word('seenAct') }}</UiButton></template>
        </RowList>
      </PageSection>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; gap: var(--space-2); align-items: center; margin: 0 0 var(--space-2); color: var(--text-muted); }
</style>
