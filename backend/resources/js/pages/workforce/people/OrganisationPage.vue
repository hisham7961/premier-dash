<script setup>
/*
 * The organisation of the office: people and AI employees in one tree, by whoever manages them or by department, the
 * places nobody has, the departments as records, and who was here before. Moving somebody says first what it changes.
 */
import { computed, ref } from 'vue';
import ByDepartment from '../../../components/workforce/people/ByDepartment.vue';
import DepartmentsPart from '../../../components/workforce/people/DepartmentsPart.vue';
import FormerPart from '../../../components/workforce/people/FormerPart.vue';
import MoveDialog from '../../../components/workforce/shared/MoveDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OrgNode from '../../../components/workforce/people/OrgNode.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { isEmployee, numberOf, treeOf } from '../../../lib/workforce/staff.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.organisation.${key}`, values);
const read = useWorkforceResource((ask) => ask('/organisation'));
const office = computed(() => read.data.value?.data ?? null);
const top = computed(() => treeOf(office.value?.nodes ?? []));
const everybody = computed(() => Object.fromEntries((office.value?.nodes ?? []).map((one) => [one.id, one])));
const staffs = computed(() => office.value?.may.includes('staff') ?? false);

const way = ref('lines');
const ways = computed(() => ['lines', 'departments'].map((value) => ({ value, label: word(value) })));

const moving = ref(null);
const departments = ref(null);
const move = (id) => { moving.value = { deployment: numberOf(id) }; };
const says = (one) => word(`gap.${one.what}`, { who: asWritten(inLocale(one.who, 'name', locale.value) ?? ''), department: asWritten(inLocale(one.department, 'name', locale.value) ?? '') });
/** What fills the place, where there is an act for it: a department gets its lead, an employee its lines. */
const fills = (one) => {
    if (!staffs.value) return null;
    if (one.who && isEmployee(one.who.id)) return () => move(one.who.id);

    return one.what === 'nobody_leads' && one.department ? () => departments.value?.change(one.department.id) : null;
};
function moved() {
    moving.value = null;
    read.load();
}
</script>

<template>
  <WorkforcePage :title="t('workforce.people.pages.organisation')" :subtitle="word('subtitle')">
    <WorkforceRegion :title="word('tree')" :resource="read" :is-empty="(answer) => answer.data.nodes.length === 0" :empty="word('empty')" :rows="6">
      <template #actions><SegmentedTabs v-model="way" :options="ways" :aria-label="word('view')" /></template>
      <ul v-if="way === 'lines'" class="tree"><OrgNode v-for="one in top" :key="one.id" :node="one" :everybody="everybody" :movable="staffs" @move="move($event.id)" /></ul>
      <ByDepartment v-else :nodes="office.nodes" :departments="office.departments" />
    </WorkforceRegion>
    <template v-if="office">
      <WorkforceRegion :title="word('gaps')">
        <ul v-if="office.empty.length > 0" class="gaps">
          <li v-for="(one, index) in office.empty" :key="index"><bdi>{{ says(one) }}</bdi><UiButton v-if="fills(one)" size="sm" :aria-label="`${word('fill')}: ${says(one)}`" @click="fills(one)()">{{ word('fill') }}</UiButton></li>
        </ul>
        <NothingYet v-else :text="word('gapsNone')" />
      </WorkforceRegion>
      <DepartmentsPart ref="departments" :tree="office" @changed="read.load()" />
      <FormerPart :former="office.former" />
    </template>
    <MoveDialog v-if="moving" :deployment="moving.deployment" to="place" @close="moving = null" @done="moved" />
  </WorkforcePage>
</template>

<style scoped>
.tree { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.gaps { margin: 0; padding: 0; border: 1px solid var(--border); border-radius: var(--radius-md); list-style: none; }
.gaps li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); min-height: 48px; padding: var(--space-2) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.gaps li + li { border-block-start: 1px solid var(--border); }
</style>
