<script setup>
/*
 * What the employees of an office may do: from which level each act is theirs, what none of them ever does,
 * the rules of the office that narrow it further, and permissions lent for a time.
 */
import { computed, nextTick, ref } from 'vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import GrantRow from '../../../components/workforce/gov/GrantRow.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LentNow from '../../../components/workforce/gov/LentNow.vue';
import LevelsPart from '../../../components/workforce/gov/LevelsPart.vue';
import NeverDone from '../../../components/workforce/gov/NeverDone.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PolicyRow from '../../../components/workforce/gov/PolicyRow.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RulesHere from '../../../components/workforce/gov/RulesHere.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { glide } from '../../../lib/motion.js';
import { useGovernanceActs } from '../../../composables/useGovernanceActs.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t } = useI18n();
const word = (key) => t(`workforce.gov.governance.${key}`);
const read = useWorkforceResource((ask) => ask('/governance'));
const now = computed(() => read.data.value?.data ?? null);
const { dialog, setPolicy, endPolicy, askGrant, withdraw, takeBack } = useGovernanceActs(() => read.load());

const OPEN = ['asked', 'in_force'];
const lent = computed(() => now.value.grants.filter(({ state }) => OPEN.includes(state.key)));
const lentBefore = computed(() => now.value.grants.filter(({ state }) => !OPEN.includes(state.key)));
/** What there is of the two stands beside the flight, and what no employee ever does fills its place where there is only one, or neither. */
const has = computed(() => ({ rules: now.value.policies.length > 0, lent: lent.value.length > 0 }));
const [isBoth, isNone] = [computed(() => has.value.rules && has.value.lent), computed(() => !has.value.rules && !has.value.lent)];
const rules = computed(() => ({ policies: now.value.policies, may: now.value.may.includes('set_policy'), opening: dialog.opening.value === 'policy', onAdd: setPolicy, onEnd: endPolicy }));
const lends = computed(() => ({ grants: lent.value, may: now.value.may.includes('ask_grant'), opening: dialog.opening.value === 'grant', onAsk: askGrant, onWithdraw: withdraw, onTakeBack: takeBack }));
/** The act that is pointed at, on its step or in its rule. */
const near = ref(null);

/** From an act on the flight to the rule that narrows it, opened where it is folded away. */
async function toRule(id) {
    const row = document.getElementById(`rule-${id}`);
    const fold = row?.closest('details');
    if (fold) fold.open = true;
    await nextTick();
    row?.scrollIntoView({ behavior: glide(), block: 'nearest' });
    row?.focus({ preventScroll: true });
}
</script>

<template>
  <WorkforcePage :title="t('workforce.gov.pages.governance')" :subtitle="word('subtitle')">
    <ResourceState :resource="read">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :wide="8" :rows="[336, 260]" @retry="again" /></template>
      <div v-if="now" class="parts">
        <Gripping form="step" :wide="8" :rows="[200, 120]" stacked>
          <template #lead="{ grips }"><LevelsPart v-model:near="near" :levels="now.levels" :acts="now.acts" :policies="now.policies" :grips="grips" @rule="toRule" /></template>
          <template #beside="{ grips }">
            <RulesHere v-if="has.rules" v-model:near="near" v-bind="rules" :grips="grips" />
            <LentNow v-else-if="has.lent" v-bind="lends" :grips="grips" />
            <NeverDone v-else :never="now.never" :grips="grips" />
          </template>
          <template v-if="isNone"><RulesHere v-bind="rules" /><LentNow v-bind="lends" /></template>
          <LentNow v-else-if="isBoth" v-bind="lends" />
          <NeverDone v-else :never="now.never" />
        </Gripping>
        <NeverDone v-if="isBoth" :never="now.never" />
        <RulesHere v-else-if="has.lent" v-bind="rules" />
        <LentNow v-else-if="has.rules" v-bind="lends" />
        <div v-if="now.policies_before.length + lentBefore.length > 0" class="before">
          <FoldedPart v-if="now.policies_before.length > 0" :label="word('policiesBefore')"><ul class="rows"><PolicyRow v-for="one in now.policies_before" :key="one.id" :policy="one" /></ul></FoldedPart>
          <FoldedPart v-if="lentBefore.length > 0" :label="word('grantsBefore')"><ul class="rows"><GrantRow v-for="one in lentBefore" :key="one.id" :grant="one" /></ul></FoldedPart>
        </div>
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: flex; flex-direction: column; gap: var(--space-2); }
.parts > *, .before > * { min-width: 0; }
.before { display: grid; gap: var(--space-2) var(--space-6); padding-inline: var(--space-5); }
.rows { display: grid; gap: var(--space-4); margin: 0; padding: 0 0 var(--space-4); list-style: none; }
@media (min-width: 900px) { .before { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
