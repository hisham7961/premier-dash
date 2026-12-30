<script setup>
/*
 * What the employees of an office may do: from which level each act is theirs, what none of them ever does,
 * the rules of the office that narrow it further, and permissions lent for a time.
 */
import { computed } from 'vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import GrantRow from '../../../components/workforce/gov/GrantRow.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LevelsPart from '../../../components/workforce/gov/LevelsPart.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PolicyRow from '../../../components/workforce/gov/PolicyRow.vue';
import ResourceState from '../../../components/ResourceState.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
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
const isPlain = computed(() => now.value.policies.length + now.value.policies_before.length + lent.value.length === 0);
</script>

<template>
  <WorkforcePage :title="t('workforce.gov.pages.governance')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="8">
      <div v-if="now" class="parts">
        <LevelsPart :levels="now.levels" :acts="now.acts" :never="now.never" />

        <!-- No rule of its own and nothing lent: one sentence for both, with what begins each. -->
        <NothingYet v-if="isPlain" stays :text="word('policiesNone')" :means="word('grantsNone')">
          <UiButton v-if="now.may.includes('set_policy')" size="sm" :loading="dialog.opening.value === 'policy'" @click="setPolicy">{{ word('setPolicy') }}</UiButton>
          <UiButton v-if="now.may.includes('ask_grant')" size="sm" :loading="dialog.opening.value === 'grant'" @click="askGrant">{{ word('askGrant') }}</UiButton>
        </NothingYet>
        <template v-else>
        <WorkforceRegion :title="word('policies')" :subtitle="word('policiesNote')" :is-empty="() => now.policies.length === 0" :empty="word('policiesNone')">
          <template v-if="now.may.includes('set_policy')" #actions><UiButton size="sm" :loading="dialog.opening.value === 'policy'" @click="setPolicy">{{ word('setPolicy') }}</UiButton></template>
          <ul class="rows"><PolicyRow v-for="one in now.policies" :key="one.id" :policy="one" @end="endPolicy(one)" /></ul>
        </WorkforceRegion>
        <FoldedPart v-if="now.policies_before.length > 0" :label="word('policiesBefore')"><ul class="rows"><PolicyRow v-for="one in now.policies_before" :key="one.id" :policy="one" /></ul></FoldedPart>

        <WorkforceRegion :title="word('grants')" :subtitle="word('grantsNote')" :is-empty="() => lent.length === 0" :empty="word('grantsNone')">
          <template v-if="now.may.includes('ask_grant')" #actions><UiButton size="sm" :loading="dialog.opening.value === 'grant'" @click="askGrant">{{ word('askGrant') }}</UiButton></template>
          <ul class="rows"><GrantRow v-for="one in lent" :key="one.id" :grant="one" @withdraw="withdraw(one)" @take-back="takeBack(one)" /></ul>
        </WorkforceRegion>
        </template>
        <FoldedPart v-if="lentBefore.length > 0" :label="word('grantsBefore')"><ul class="rows"><GrantRow v-for="one in lentBefore" :key="one.id" :grant="one" /></ul></FoldedPart>
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-5); }
.parts > * { min-width: 0; }
.rows { margin: 0; padding: 0; list-style: none; }
</style>
