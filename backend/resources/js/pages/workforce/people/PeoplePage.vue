<script setup>
/*
 * The people of the company who have a part in this office, side by side, and beside them how they stand in their own words. Nobody is
 * invited here and nobody is measured.
 */
import { computed, ref } from 'vue';
import ColleagueWall from '../../../components/workforce/people/ColleagueWall.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StandingMark from '../../../components/workforce/people/StandingMark.vue';
import StandingNow from '../../../components/workforce/people/StandingNow.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { whoIs } from '../../../lib/workforce/colleagues.js';
import { useI18n } from '../../../i18n/index.js';
import { usePeopleActs } from '../../../composables/usePeopleActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t } = useI18n();
const word = (key) => t(`workforce.people.people.${key}`);
const past = ref(false);
const read = useWorkforceResource((ask) => ask('/people', past.value ? { former: 1 } : {}), { also: () => [past.value] });
const people = computed(() => (read.data.value?.data.people ?? []).map((one) => ({ ...one, who: whoIs(one) })));
const mayTakeIn = computed(() => read.data.value?.data.may.includes('take_in') ?? false);
/** Where all of them stand alike it is said once under them, and the names are not written a second time. */
const isAlike = computed(() => new Set(people.value.map((one) => `${one.standing ?? ''} ${one.standing_until ?? ''}`)).size < 2);
const { dialog, takeIn } = usePeopleActs(() => read.load());
</script>

<template>
  <WorkforcePage :title="t('workforce.people.pages.people')" :subtitle="word('subtitle')">
    <template v-if="mayTakeIn && (people.length > 0 || past)" #actions><UiButton variant="primary" :loading="dialog.opening.value === 'take-in'" @click="takeIn()">{{ word('takeIn') }}</UiButton></template>
    <ResourceState :resource="read" :rows="5">
      <NothingYet v-if="people.length === 0 && !past" shape="cards" :text="word('none')" :means="word('subtitle')"><UiButton v-if="mayTakeIn" :loading="dialog.opening.value === 'take-in'" @click="takeIn()">{{ word('takeIn') }}</UiButton><UiButton :aria-pressed="past" @click="past = !past">{{ word('past') }}</UiButton></NothingYet>
      <LeadArea v-else :form="past || isAlike ? null : 'step'" :label="past ? word('former') : t('workforce.people.pages.people')" :metric="{ value: people.length, state: 'ok' }" kind="count">
        <template #acts><UiButton size="sm" :aria-pressed="past" @click="past = !past">{{ word('past') }}</UiButton></template>
        <p v-if="people.length === 0" class="none">{{ past ? t('workforce.people.organisation.formerNone') : word('none') }}</p>
        <ColleagueWall v-else :people="people" :past="past" />
        <p v-if="!past && isAlike && people.length > 0" class="alike">{{ word('stands') }} <StandingMark :one="people[0]" /></p>
        <template v-if="!past && !isAlike" #beside="{ grips }"><StandingNow :people="people" :grips="grips" /></template>
      </LeadArea>
    </ResourceState>
    <!-- Where one of the two lists does not answer, the way to the other stays. -->
    <UiButton v-if="!read.data.value && past" class="back" size="sm" aria-pressed="true" @click="past = false">{{ word('past') }}</UiButton>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.back { align-self: flex-start; }
.none { margin: 0; font-size: var(--type-2); color: var(--text-2); }
.alike { display: flex; align-items: baseline; gap: var(--space-2); margin: var(--space-6) 0 0; font-size: var(--type-2); line-height: var(--leading-head); color: var(--text-2); }
</style>
