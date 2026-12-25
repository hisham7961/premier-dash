<script setup>
/* One record of several companies. It is there for whoever holds every one of them, and for nobody else. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CollaborationRecord from '../../../components/strategy/group/CollaborationRecord.vue';
import ComparisonRecord from '../../../components/strategy/group/ComparisonRecord.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RecordVersions from '../../../components/strategy/group/RecordVersions.vue';
import ScenarioRecord from '../../../components/strategy/group/ScenarioRecord.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { toneOf } from '../../../lib/strategy/group.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useGroupForms } from '../../../composables/useGroupForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useRecordId } from '../../../composables/useLegalScope.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyStore } from '../../../stores/strategy.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const router = useRouter();
const store = useStrategyStore();
const id = useRecordId('record');
const word = (key, values) => t(`strategy.group.record.${key}`, values);
const read = useStrategyResource((ask) => ask(`/records/${id.value}`), { also: () => id.value });
const one = computed(() => read.data.value?.data ?? null);
const scope = computed(() => read.data.value?.scope ?? null);
const forms = useGroupForms(() => scope.value, () => read.load());
const writes = computed(() => auth.can('strategy.prepare') && (one.value.kind === 'selection' || auth.can('strategy.view_finance')));

/** What two companies begin together passes by the law first. Where that is not settled, somebody may say why it goes on. */
const TOGETHER = ['agreed', 'running'];
const FORWARD = ['proposed', 'under_review', 'agreed', 'running'];
const acts = computed(() => (writes.value ? one.value.next.map((key) => ({
    key, label: word(`steps.${one.value.state === 'proposed' && key === 'draft' ? 'reopen' : key}`), main: FORWARD.includes(key) && one.value.next.indexOf(key) === one.value.next.findIndex((it) => FORWARD.includes(it)),
    danger: key === 'set_aside', body: word(TOGETHER.includes(key) ? 'togetherBody' : 'stepBody'),
    fields: [
        { key: 'because', type: 'text', wide: true, label: word('because') },
        ...(TOGETHER.includes(key) ? [{ key: 'despite', type: 'long', label: word('despite'), hint: word('despiteHint') }] : []),
    ],
})) : []));
const act = (to, said) => center.post(`/records/${one.value.id}/state`, { to, version: one.value.version, ...said });

const facts = computed(() => [
    { key: 'kind', label: word('kind'), value: t(`strategy.group.kinds.${one.value.kind}`), sentence: true },
    { key: 'companies', label: word('companies'), value: formatList(one.value.companies.map((of) => asWritten(inLocale(of, 'name', locale.value))), locale.value), sentence: true },
    { key: 'note', label: word('note'), value: one.value.content.note },
    { key: 'written', label: word('written'), value: word('by', { by: asWritten(one.value.written_by ?? ''), day: formatDate(one.value.written_at, locale.value) }), sentence: true },
]);
function show() {
    store.chooseSeveral(one.value.companies.map((of) => of.id));
    router.push('/strategy/portfolio');
}
const PARTS = { comparison: ComparisonRecord, scenario: ScenarioRecord, collaboration: CollaborationRecord };
</script>

<template>
  <RecordState page :resource="read" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="one.name">
      <template #actions>
        <UiButton @click="show">{{ word('show') }}</UiButton>
        <UiButton v-if="writes && one.may_be_written" :loading="forms.dialog.opening.value === 'change'" @click="forms.change(one)">{{ word('change') }}</UiButton>
      </template>
      <div><StatusChip :tone="toneOf(one.state)" :label="sentenceOf(one.state_said, locale)" /></div>
      <DecisionBar :acts="acts" :act="act" @done="read.load()" />
      <PageSection :title="word('about')"><FactList :facts="facts" /></PageSection>
      <component :is="PARTS[one.kind]" v-if="PARTS[one.kind]" :record="one" :scope="scope" v-bind="one.kind === 'comparison' ? { forms: writes ? forms : null } : {}" />
      <RecordVersions :record="one" />
      <LegalDialog :dialog="forms.dialog" />
    </StrategyPage>
  </RecordState>
</template>
