<script setup>
/*
 * One person of the company in this office: what goes through their hands leads, a disc a piece of work, and whoever they answer for grips into
 * it. Then their work, their part here and what they may approve.
 * The address holds the number of the account, so every part of the center can lead here from a name.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import FactList from '../../../components/legal/FactList.vue';
import GiveWork from '../../../components/workforce/work/GiveWork.vue';
import CarriesNow from '../../../components/workforce/people/CarriesNow.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MayApprove from '../../../components/workforce/people/MayApprove.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import WhoFace from '../../../components/workforce/shared/WhoFace.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkPart from '../../../components/workforce/people/WorkPart.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { partOf, standingOf } from '../../../lib/workforce/colleagues.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { usePeopleActs } from '../../../composables/usePeopleActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const { t, locale } = useI18n();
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
/** How they stand in their own words, or why they have no part here today. */
const stands = computed(() => {
    const is = part.value;
    if (!is) return { label: word('noColleague'), until: null };
    if (!is.here) return { label: isolateFigures(is.begins_later ? word('beginsOn', { day: day(is.from_on) }) : word('leftOn', { day: day(is.until_on) })), until: null };

    return standingOf(is, t, locale.value) ?? { label: word('notSaidYet'), until: null };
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
/** Whoever works with many has them in a piece of their own, as wide as the page; their part here grips into the lead instead. */
const isCrowd = computed(() => facts.value.length > 0 && lines.value.reduce((sum, [, list]) => sum + list.length, 0) > 8);
/** The lead says that nothing is in their hands, so there is no empty list for it. */
const hasWork = computed(() => one.value.in_hand > 0 || one.value.open_orders > 0);
const tellsAbout = computed(() => facts.value.length > 0 && lines.value.length > 0 && !isCrowd.value);
</script>

<template>
  <WorkforcePage v-if="one" :title="inLocale(one.who, 'name', locale)">
    <template v-if="part?.here && auth.can('workforce.assign')" #actions><UiButton variant="primary" @click="isGiving = true">{{ t('workforce.people.employee.give') }}</UiButton></template>
    <LeadArea form="step" :rows="[150, 170]" :label="inOneLine([t('workforce.parts.being.human'), inLocale(one.who, 'title', locale)], locale)" :statement="stands.label" :finding="stands.until">
      <div class="who">
        <WhoFace :who="one.who" :size="160" />
        <div class="who__says">
          <p v-if="one.is_an_owner">{{ word('isOwner') }}</p>
          <p v-if="part && !part.here && part.may.includes('leave')" class="warns" role="note"><UiIcon name="alert" :size="16" />{{ word('stillTheirs') }}</p>
          <p v-if="!one.reaches_the_office" class="warns" role="note"><UiIcon name="alert" :size="16" />{{ word('lost') }}</p>
          <CarriesNow :one="one" />
        </div>
      </div>
      <template v-if="lines.length > 0 || facts.length > 0" #beside="{ grips }">
        <Tile v-if="lines.length > 0 && !isCrowd" :title="word('withThem')" hue="orchid" :grips="grips">
          <section v-for="[key, list] in lines" :key="key" class="line"><h3>{{ word(key) }}</h3><ul><li v-for="who in list" :key="who.id"><WhoLine :who="{ ...whoOf(who), department: null, department_ar: null }" :size="40" /></li></ul></section>
        </Tile>
        <Tile v-else :title="word('about')" hue="orchid" :grips="grips"><FactList :facts="facts" /></Tile>
      </template>
      <template v-if="acts.length > 0" #others><Tile :title="t('workforce.people.employee.more')"><div class="acts"><UiButton v-for="[act, run] in acts" :key="act" size="sm" :variant="act === 'leave' ? 'danger-quiet' : 'secondary'" :loading="dialog.opening.value === act" @click="run">{{ named(act) }}</UiButton></div></Tile></template>
    </LeadArea>
    <Tile v-if="isCrowd" class="crowd" :title="word('withThem')">
      <section v-for="[key, list] in lines" :key="key" class="line"><h3>{{ word(key) }}</h3><ul><li v-for="who in list" :key="who.id"><WhoLine :who="{ ...whoOf(who), department: null, department_ar: null }" :size="40" /></li></ul></section>
    </Tile>
    <div v-if="hasWork || tellsAbout || one.may_approve" class="two" :class="{ 'two--even': !one.may_approve || !(hasWork || tellsAbout) }">
      <div v-if="hasWork || tellsAbout" class="two__column">
        <WorkPart v-if="hasWork" :key="one.open_orders" :who="`u${user}`" words="person" />
        <WorkforceRegion v-if="tellsAbout" :title="word('about')"><FactList :facts="facts" /></WorkforceRegion>
      </div>
      <MayApprove v-if="one.may_approve" :list="one.may_approve" :you="one.is_you" />
    </div>
    <GiveWork v-if="isGiving" :to="`u${user}`" @close="isGiving = false" />
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
  <WorkforcePage v-else :title="t('workforce.people.pages.person')"><RecordState :resource="read" :title="word('gone')" :body="word('goneBody')" /></WorkforcePage>
</template>

<style scoped>
.who { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-6); }
.who__says { display: grid; flex: 1 1 260px; gap: var(--space-3); min-width: 0; }
.who__says > p { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); }
.warns { display: flex; align-items: center; gap: var(--space-2); color: var(--watch); }
.line + .line { margin-block-start: var(--space-4); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.line h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.line ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 180px), 1fr)); gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.crowd { margin-block-start: var(--space-2); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.two { display: grid; gap: var(--space-2); align-items: start; margin-block-start: var(--space-2); }
.two__column { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; }
@media (min-width: 1000px) { .two { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
/* Without the list beside them the parts themselves stand side by side. */
.two--even { grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); align-items: stretch; }
.two--even .two__column { display: contents; }
@media (max-width: 640px) { .crowd .line ul { grid-template-columns: repeat(2, minmax(0, 1fr)); } .who { gap: var(--space-4); } .who > :deep(.face) { inline-size: 112px !important; block-size: 112px !important; } }
</style>
