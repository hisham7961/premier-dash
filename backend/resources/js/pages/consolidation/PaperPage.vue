<script setup>
/*
 * One version of a group's structure, policy or accounts, or one of its entries: whether it counts and what it takes to count, and then what
 * it says. It counts for nothing until somebody other than whoever wrote it has approved it, and what was read is what is approved. The act
 * that is this reader's stands on the signal beside how it stands; the others are quiet in the head.
 */
import { computed } from 'vue';
import ChartPaper from '../../components/consolidation/ChartPaper.vue';
import EntryPaper from '../../components/consolidation/EntryPaper.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import GroupRecord from '../../components/consolidation/GroupRecord.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import PaperLead from '../../components/consolidation/PaperLead.vue';
import PolicyFacts from '../../components/consolidation/PolicyFacts.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StructurePaper from '../../components/consolidation/StructurePaper.vue';
import UiButton from '../../components/UiButton.vue';
import { consolidation as api } from '../../api/endpoints.js';
import { memberSent, rulingSent } from '../../lib/consolidation.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { useDialog } from '../../composables/useDialog.js';
import { useGroup } from '../../composables/useGroup.js';
import { usePaperDrafting } from '../../composables/usePaperDrafting.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { useRouter } from 'vue-router';

const props = defineProps({
    /** structures | policies | charts | entries */
    kind: { type: String, required: true },
});

const { t, locale } = useI18n();
const router = useRouter();
const { id: group, may: mayInGroup, reload } = useGroup();
const id = useRecordId('paper');
const word = (key, params) => t(`consolidation.paper.${key}`, params);

const opened = useResource((signal) => api.paper(group.value, props.kind, id.value, signal), { immediate: true });
const paper = computed(() => opened.data.value.data);
const may = computed(() => opened.data.value?.data.may ?? {});
const isEntry = props.kind === 'entries';

/** Every act answers with the paper as it now stands, and the group's own page says how many wait. */
function changed(answer) {
    if (answer?.data) opened.data.value = answer;
    reload();
}
const dialog = useDialog(changed);
const { dialog: drafting, changePolicy, changeDay, changeEntry, reverseEntry } = usePaperDrafting(changed);

const number = (n) => formatNumber(n, { locale: locale.value });
const name = computed(() => (opened.data.value ? word(`names.${props.kind}`, { n: number(paper.value.number) }) : t(`consolidation.tabs.${props.kind}`)));
const step = (what) => (body) => api.step(group.value, props.kind, id.value, what, body);

const putUp = () => dialog.ask({
    title: word('putUpTitle', { what: name.value }), action: word('putUp'), body: word('putUpBody'),
    fields: [{ key: 'note', type: 'long', label: word('noteToDecider') }],
    send: step('put-up'), said: word('isPutUp'),
});
const takeBack = () => dialog.ask({
    title: word('takeBackTitle'), action: word('takeBack'), body: word('takeBackBody'),
    fields: [{ key: 'note', type: 'long', label: word('noteWhy') }],
    send: step('take-back'), said: word('isTakenBack'),
});
const seen = (what) => (body) => step(what)({ ...body, seen_digest: paper.value.approval.digest });
const approve = () => dialog.ask({
    title: word('approveTitle', { what: name.value }), action: word('approve'),
    body: word(isEntry ? 'approveEntryBody' : 'approveBody', { from: formatDate(paper.value.effective_from, locale.value) }),
    fields: [{ key: 'note', type: 'long', label: word('decisionNote') }],
    send: seen('approve'), said: word('isApproved'),
});
const refuse = () => dialog.ask({
    title: word('refuseTitle', { what: name.value }), action: word('refuse'), body: word('refuseBody'), danger: true,
    fields: [{ key: 'note', type: 'long', label: word('refusalNote'), required: true }],
    send: seen('refuse'), said: word('isRefused'),
});
const drop = () => dialog.ask({
    title: word('dropTitle', { what: name.value }), action: word('drop'), body: word('dropBody'), danger: true,
    send: () => api.drop(group.value, props.kind, id.value), said: word('isDropped'),
    after: () => {
        reload();
        router.push({ name: `consolidation.${props.kind}`, params: { group: group.value } });
    },
});

/** What is changed in one form of its own. The rest of a structure or of a list of accounts is written on the page. */
const change = () => ({
    policies: () => changePolicy(paper.value),
    entries: () => changeEntry(paper.value),
    structures: () => changeDay('structures', paper.value, { members: paper.value.members.map(memberSent), rulings: paper.value.rulings.map(rulingSent) }),
    charts: () => changeDay('charts', paper.value, {}),
}[props.kind])();

const isReversible = computed(() => isEntry && mayInGroup.value.prepare && paper.value.status.code === 'approved' && !paper.value.reverses && !paper.value.reversed_by);
</script>

<template>
  <GroupPage :title="name">
    <template #actions>
      <template v-if="opened.data.value">
        <UiButton v-if="may.change" size="sm" :loading="drafting.opening.value !== null" @click="change">{{ word(['policies', 'entries'].includes(kind) ? 'change' : 'changeDay') }}</UiButton>
        <UiButton v-if="isReversible" size="sm" @click="reverseEntry(paper)">{{ word('reverse') }}</UiButton>
        <UiButton v-if="may.drop" size="sm" variant="ghost" @click="drop">{{ word('drop') }}</UiButton>
      </template>
    </template>

    <GroupRecord :resource="opened" :rows="8">
      <PaperLead :paper="paper" :is-entry="isEntry" :group="group" @put-up="putUp" @approve="approve" @refuse="refuse" @take-back="takeBack" />

      <StructurePaper v-if="kind === 'structures'" :paper="paper" :editable="may.change" @changed="changed" />
      <Sheet v-else-if="kind === 'policies'" :title="word('says')"><SheetPart><PolicyFacts :policy="paper" /></SheetPart></Sheet>
      <ChartPaper v-else-if="kind === 'charts'" :paper="paper" :editable="may.change" @changed="changed" />
      <EntryPaper v-else :paper="paper" />
    </GroupRecord>
    <LegalDialog :dialog="dialog" />
    <LegalDialog :dialog="drafting" />
  </GroupPage>
</template>
