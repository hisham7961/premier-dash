<script setup>
/*
 * The organisation of the office: whoever stands at the top with the teams under them leads, by whoever manages them or by department.
 * The places nobody has grip into it, each with the act that fills it. Under them the departments as records, and who was here before.
 * Moving somebody says first what it changes.
 */
import { computed, ref } from 'vue';
import ByDepartment from '../../../components/workforce/people/ByDepartment.vue';
import DepartmentsPart from '../../../components/workforce/people/DepartmentsPart.vue';
import FormerPart from '../../../components/workforce/people/FormerPart.vue';
import GapsPart from '../../../components/workforce/people/GapsPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import MoveDialog from '../../../components/workforce/shared/MoveDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OrgNode from '../../../components/workforce/people/OrgNode.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import Tile from '../../../components/layout/Tile.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isEmployee, numberOf, treeOf } from '../../../lib/workforce/staff.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.organisation.${key}`, values);
const read = useWorkforceResource((ask) => ask('/organisation'));
const office = computed(() => read.data.value?.data ?? null);
const top = computed(() => treeOf(office.value?.nodes ?? []));
const everybody = computed(() => Object.fromEntries((office.value?.nodes ?? []).map((one) => [one.id, one])));
/** Whoever reviews the most employees, where they are more than a few. */
const usual = computed(() => {
    const reviewed = (office.value?.nodes ?? []).filter(({ being, reviewer }) => being === 'ai' && everybody.value[reviewer]);
    const [most] = [...Map.groupBy(reviewed, ({ reviewer }) => reviewer)].sort(([, one], [, other]) => other.length - one.length);

    return most && most[1].length > 3 ? most[0] : null;
});
/** At most the one who opened the office is in it: the first employee comes before any line between two. */
const isAlone = computed(() => office.value.nodes.length <= 1 && office.value.empty.length === 0 && staffs.value);
const hasBeside = computed(() => (office.value.nodes.length > 0 || office.value.empty.length > 0) && !isAlone.value);
const staffs = computed(() => office.value?.may.includes('staff') ?? false);

const way = ref('lines');
const ways = computed(() => ['lines', 'departments'].map((value) => ({ value, label: word(value) })));

const moving = ref(null);
const departments = ref(null);
const move = (id) => { moving.value = { deployment: numberOf(id), who: everybody.value[id] ?? null }; };
/** What fills the place, where there is an act for it: a department gets its lead, an employee its lines. */
const fills = (one) => {
    if (!staffs.value) return null;
    if (one.who && isEmployee(one.who.id)) return () => move(one.who.id);

    return one.what === 'nobody_leads' && one.department ? () => departments.value?.fill(one.department.id) : null;
};
function moved() {
    moving.value = null;
    read.load();
}
</script>

<template>
  <WorkforcePage :title="t('workforce.people.pages.organisation')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="8">
      <div v-if="office" class="house">
        <NothingYet v-if="isAlone" leads :text="t('workforce.office.nobodyYet')"><OpenableLink to="/workforce/studio">{{ t('workforce.office.toStudio') }}</OpenableLink></NothingYet>
        <Gripping :form="hasBeside ? 'step' : 'plain'" :wide="7" :rows="[150, 300]" beside-first>
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('tree')" :wide="12" :grips="grips">
              <template v-if="office.nodes.length > 0" #acts><SegmentedTabs v-model="way" :options="ways" :aria-label="word('view')" /></template>
              <NothingYet v-if="office.nodes.length === 0" :text="word('empty')" />
              <template v-else-if="way === 'lines'">
                <ul class="tree"><OrgNode v-for="one in top" :key="one.id" :node="one" :everybody="everybody" :usual="usual" :movable="staffs" @move="move($event.id)" /></ul>
                <p v-if="usual" class="usual">{{ word('mostReviewed') }} <bdi>{{ inLocale(everybody[usual], 'name', locale) }}</bdi></p>
              </template>
              <ByDepartment v-else :nodes="office.nodes" :departments="office.departments" />
            </Tile>
          </template>
          <template v-if="hasBeside" #beside="{ grips }">
            <Tile :title="word('gaps')" :hue="office.empty.length === 0 ? 'teal' : staffs ? 'lime' : 'amber'" :grips="grips">
              <GapsPart v-if="office.empty.length > 0" :gaps="office.empty" :fills="fills" />
              <p v-else class="full">{{ word('gapsNone') }}</p>
            </Tile>
          </template>
          <DepartmentsPart ref="departments" :tree="office" @changed="read.load()" />
        </Gripping>
        <FormerPart :former="office.former" />
      </div>
    </ResourceState>
    <MoveDialog v-if="moving" :deployment="moving.deployment" to="place" :who="moving.who" @close="moving = null" @done="moved" />
  </WorkforcePage>
</template>

<style scoped>
.house { display: flex; flex-direction: column; gap: var(--space-2); }
.house > * { min-width: 0; }
.tree { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.usual { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.full { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
</style>
