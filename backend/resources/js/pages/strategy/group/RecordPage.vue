<script setup>
/*
 * One record of several companies. What it is about leads, each kind in its own way, and how far it came stands beside it with the one step on from
 * here. It is there for whoever holds every one of its companies, and for nobody else.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CollaborationRecord from '../../../components/strategy/group/CollaborationRecord.vue';
import ComparisonRecord from '../../../components/strategy/group/ComparisonRecord.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordStanding from '../../../components/strategy/group/RecordStanding.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RecordVersions from '../../../components/strategy/group/RecordVersions.vue';
import ScenarioRecord from '../../../components/strategy/group/ScenarioRecord.vue';
import SelectionRecord from '../../../components/strategy/group/SelectionRecord.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { onSignal } from '../../../lib/signal.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useGroupForms } from '../../../composables/useGroupForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useRecordId } from '../../../composables/useLegalScope.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyStore } from '../../../stores/strategy.js';

const { t } = useI18n();
const narrow = useNarrow('row');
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

/** In a hand only the one step on stays with how far it came; the quiet ones stand under what the record says. */
const main = computed(() => acts.value.filter((it) => it.main));
const quiet = computed(() => acts.value.filter((it) => !it.main));
/** What is kept of a choice is there to be used: showing its companies is its one act. */
const isChoice = computed(() => one.value.kind === 'selection');
const isLit = computed(() => main.value.length > 0 || isChoice.value);

function show() {
    store.chooseSeveral(one.value.companies.map((of) => of.id));
    router.push('/strategy/portfolio');
}
const PARTS = { selection: SelectionRecord, comparison: ComparisonRecord, scenario: ScenarioRecord, collaboration: CollaborationRecord };
</script>

<template>
  <RecordState page :resource="read" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[300, 150]" @retry="again" /></template>
    <StrategyPage v-if="one" :title="one.name">
      <template #actions>
        <UiButton v-if="!isChoice" @click="show">{{ word('show') }}</UiButton>
        <UiButton v-if="writes && one.may_be_written" :loading="forms.dialog.opening.value === 'change'" @click="forms.change(one)">{{ word('change') }}</UiButton>
      </template>
      <component :is="PARTS[one.kind]" :record="one" v-bind="{ ...(isChoice ? {} : { scope }), ...(one.kind === 'comparison' ? { forms: writes ? forms : null } : {}) }">
        <template #beside="{ grips }">
          <Tile v-bind="onSignal(isLit)" :title="word('stands')" :wide="12" :grips="grips">
            <RecordStanding :record="one" :acts="narrow ? main : acts" :act="act" :named="isChoice" @done="read.load()"><UiButton v-if="isChoice" size="sm" variant="primary" @click="show">{{ word('show') }}</UiButton></RecordStanding>
          </Tile>
        </template>
      </component>
      <DecisionBar v-if="narrow && quiet.length > 0" :acts="quiet" :act="act" @done="read.load()" />
      <RecordVersions :record="one" />
      <LegalDialog :dialog="forms.dialog" />
    </StrategyPage>
  </RecordState>
</template>
