<script setup>
/*
 * One person of the company in this office: their part, what they answer for, what they may approve, and their work.
 * The address holds the number of the account, so every part of the center can lead here from a name.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import FactList from '../../../components/legal/FactList.vue';
import GiveWork from '../../../components/workforce/work/GiveWork.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MayApprove from '../../../components/workforce/people/MayApprove.vue';
import PageSection from '../../../components/PageSection.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import StandingMark from '../../../components/workforce/people/StandingMark.vue';
import UiButton from '../../../components/UiButton.vue';
import WhoFace from '../../../components/workforce/shared/WhoFace.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkPart from '../../../components/workforce/people/WorkPart.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { partOf } from '../../../lib/workforce/colleagues.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { usePeopleActs } from '../../../composables/usePeopleActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const { t, tn, locale } = useI18n();
const user = Number(useRoute().params.person);
const word = (key, values) => t(`workforce.people.person.${key}`, values);
const day = (value) => formatDate(value, locale.value);

const read = useWorkforceResource((ask) => ask(`/colleagues/${user}`));
const one = computed(() => read.data.value?.data ?? null);
const part = computed(() => one.value?.colleague ?? null);
const { dialog, takeIn, change, stand, leave, handOver } = usePeopleActs(() => read.load());

const acts = computed(() => {
    const may = part.value?.may ?? [];

    return [
        may.includes('stand') && ['stand', () => stand(part.value)], may.includes('change') && ['change', () => change(part.value)],
        one.value.may.includes('take_in') && ['takeIn', () => takeIn(user)], one.value.may.includes('hand_over') && ['handOver', () => handOver(`/people/${part.value.id}`, one.value.who, one.value)],
        may.includes('leave') && ['leave', () => leave(part.value)],
    ].filter(Boolean);
});
const auth = useAuthStore();
const isGiving = ref(false);
const named = (act) => (act === 'takeIn' ? t('workforce.people.people.takeIn') : word(act));

const facts = computed(() => [
    { key: 'part', label: word('part'), value: part.value && partOf(part.value, t), sentence: true },
    { key: 'department', label: word('department'), value: inLocale(part.value?.department, 'name', locale.value) },
    { key: 'manager', label: word('manager'), value: inLocale(part.value?.manager, 'name', locale.value) },
    { key: 'days', label: word('days'), value: part.value?.from_on && day(part.value.from_on) },
    { key: 'departments', label: word('departments'), value: formatList(one.value.departments.map((of) => inLocale(of, 'name', locale.value)), locale.value) },
].filter(({ value }) => value));
const lines = computed(() => [['answersFor', one.value.answers_for], ['assistants', one.value.assistants ?? []], ['manages', [...one.value.manages, ...one.value.manages_people]], ['reviews', one.value.reviews]].filter(([, list]) => list.length > 0));
</script>

<template>
  <WorkforcePage v-if="one" :title="inLocale(one.who, 'name', locale)">
    <template v-if="part?.here && auth.can('workforce.assign')" #actions><UiButton variant="primary" @click="isGiving = true">{{ t('workforce.people.employee.give') }}</UiButton></template>
    <section class="card">
      <WhoFace :who="one.who" :size="72" />
      <div class="card__words">
        <p class="card__title"><span>{{ t('workforce.parts.being.human') }}</span> <span v-if="one.is_an_owner">{{ word('isOwner') }}</span> <bdi v-if="inLocale(one.who, 'title', locale)">{{ inLocale(one.who, 'title', locale) }}</bdi></p>
        <StandingMark v-if="part && part.here" :one="part" />
        <p v-if="part && !part.here" class="card__note">{{ isolateFigures(part.begins_later ? word('beginsOn', { day: day(part.from_on) }) : word('leftOn', { day: day(part.until_on) })) }}</p>
        <p v-if="part && !part.here && part.may.includes('leave')" class="card__warn" role="note">{{ word('stillTheirs') }}</p>
        <p v-if="!part" class="card__note">{{ word('noColleague') }}</p>
        <p v-if="!one.reaches_the_office" class="card__warn" role="note">{{ word('lost') }}</p>
        <p v-if="one.answered_for > 0" class="card__note">{{ isolateFigures(tn('workforce.people.person.answered', one.answered_for, { n: formatNumber(one.answered_for) })) }}</p>
      </div>
      <div v-if="acts.length > 0" class="card__acts"><UiButton v-for="[act, run] in acts" :key="act" size="sm" :variant="act === 'leave' ? 'danger-quiet' : 'secondary'" :loading="dialog.opening.value === act" @click="run">{{ named(act) }}</UiButton></div>
    </section>
    <div class="two">
      <div class="two__column">
        <WorkPart :key="one.open_orders" :who="`u${user}`" words="person" />
        <PageSection v-for="[key, list] in lines" :key="key" :title="word(key)"><ul class="lines"><li v-for="who in list" :key="who.id"><WhoLine :who="whoOf(who)" :size="32" /></li></ul></PageSection>
      </div>
      <div class="two__column">
        <PageSection v-if="facts.length > 0" :title="word('about')"><FactList :facts="facts" /></PageSection>
        <MayApprove v-if="one.may_approve" :list="one.may_approve" :you="one.is_you" />
      </div>
    </div>
    <GiveWork v-if="isGiving" :to="`u${user}`" @close="isGiving = false" />
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
  <WorkforcePage v-else :title="t('workforce.people.pages.person')"><RecordState :resource="read" :title="word('gone')" :body="word('goneBody')" /></WorkforcePage>
</template>

<style scoped>
.card { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-4) var(--space-4); padding: var(--space-5); border-radius: var(--radius-lg); background: var(--surface); }
.card__words { display: grid; flex: 1 1 260px; justify-items: start; gap: var(--space-2); min-width: 0; }
.card p { margin: 0; }
.card__title { font-size: var(--type-3); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.card__title span { display: block; font-size: var(--type-0); font-weight: 500; color: var(--text-muted); }
.card__note { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.card__warn { padding: var(--space-2) var(--space-3); border-inline-start: 3px solid var(--warning); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.card__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.two { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(280px, 1fr); gap: var(--space-5) var(--space-6); align-items: start; }
.two__column { display: grid; gap: var(--space-5); min-width: 0; align-content: start; }
.lines { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr)); gap: var(--space-3) var(--space-4); margin: 0; padding: 0; list-style: none; }
@media (max-width: 1000px) { .two { grid-template-columns: minmax(0, 1fr); } }
</style>
