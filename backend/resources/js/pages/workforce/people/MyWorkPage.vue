<script setup>
/*
 * What waits for the reader over all their offices, by what is asked of them: first the questions, last what stands still. The first of it
 * stands by itself with what can be done, on the signal where it asks something; the others under it, office by office.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import LineRows from '../../../components/workforce/shared/LineRows.vue';
import MineFirst from '../../../components/workforce/people/MineFirst.vue';
import MineGroups from '../../../components/workforce/people/MineGroups.vue';
import MineRow from '../../../components/workforce/people/MineRow.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';
import { itIsTheirs } from '../../../composables/useMayAct.js';
import { useWorkActs } from '../../../composables/useWorkActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
itIsTheirs();
const word = (key, values) => t(`workforce.people.mine.${key}`, values);
const [FEW, ALL] = [20, 50];
/** What asks something of the reader: only then the first row stands on the signal. */
const ASKED = ['asks_you', 'to_approve', 'to_review'];
const most = ref(FEW);
const read = useWorkforceResource((ask) => ask('/orders', { most: most.value }), { of: 'mine', also: () => [most.value] });
const groups = computed(() => read.data.value?.data.groups ?? []);
const { dialog, act, offered } = useWorkActs(() => read.load());

/** Until the reader chooses, the group the address names (`?of=to_review`), else the first that has something in it. */
const chosen = ref(useRoute().query.of ?? null);
const group = computed(() => groups.value.find(({ what }) => what === chosen.value) ?? groups.value.find(({ total }) => total > 0) ?? groups.value[0]);
/** The first of them stands by itself; the others under it, office by office. */
const first = computed(() => group.value?.orders[0] ?? null);
const others = computed(() => group.value?.orders.slice(1) ?? []);
const offices = computed(() => [...Map.groupBy(others.value, ({ office }) => office.id).values()].map((orders) => ({ office: orders[0].office, orders })));
/** What the others say, or nearly every one of them, is said once under them. */
const saidBy = ({ stage, why }) => JSON.stringify([stage, why ?? null]);
const usual = computed(() => {
    const key = theUsual(others.value.map(saidBy));
    const one = others.value.find((order) => saidBy(order) === key);

    return one ? { key, stage: one.stage, why: inLocale(one.why, 'text', locale.value), isAll: others.value.every((order) => saidBy(order) === key) } : null;
});
const given = (order) => ({ order, acts: offered(order), busy: dialog.opening.value, leads: group.value.what === 'to_review' ? 'to_review' : null });
</script>

<template>
  <WorkforcePage :title="t('workforce.people.pages.myWork')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="6">
      <NothingYet v-if="group && groups.every(({ total }) => total === 0)" shape="reading" :text="word('group.asks_you')" :means="word('subtitle')"><OpenableLink to="/workforce/work">{{ t('workforce.work.pages.work') }}</OpenableLink></NothingYet>
      <div v-else-if="group" class="mine">
        <Gripping form="step" :wide="7" :rows="[150, 220]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('asked')" :wide="12" :grips="grips"><MineGroups :model-value="group.what" :groups="groups" :label="word('asked')" @update:model-value="(what) => { chosen = what; }" /></Tile>
          </template>
          <template v-if="first" #beside="{ grips }"><MineFirst v-bind="given(first)" :own="group.what === 'yours'" :asks="ASKED.includes(group.what)" :grips="grips" @act="(what) => act(what, first)" /></template>
          <template v-else #beside="{ grips }"><Tile :title="inLocale(group, 'label', locale)" hue="teal" :grips="grips"><p class="mine__none">{{ word(`group.${group.what}`) }}</p></Tile></template>
        </Gripping>
        <Tile v-if="offices.length > 0" :title="word('then')">
          <section v-for="{ office, orders } in offices" :key="office.id" class="mine__office">
            <h3><bdi>{{ inLocale(office, 'name', locale) }}</bdi></h3>
            <LineRows :label="inLocale(office, 'name', locale)" two><MineRow v-for="order in orders" :key="order.id" v-bind="given(order)" in-one :usual="saidBy(order) === usual?.key ? usual : null" :own="group.what === 'yours'" @act="(what) => act(what, order)" /></LineRows>
          </section>
          <p v-if="usual" class="mine__usual">{{ t(`workforce.ops.list.${usual.isAll ? 'eachIs' : 'mostAre'}`) }} <StateMark of="order" :state="usual.stage" :why="usual.why" /></p>
          <div v-if="group.total > group.orders.length" class="mine__more">
            <p>{{ isolateFigures(word('of', { n: formatNumber(group.orders.length), of: formatNumber(group.total) })) }}</p>
            <UiButton v-if="most < ALL" size="sm" @click="most = ALL">{{ isolateFigures(word('more', { n: formatNumber(Math.min(group.total, ALL)) })) }}</UiButton>
          </div>
        </Tile>
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.mine { display: flex; flex-direction: column; gap: var(--space-2); }
.mine__none { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.mine__office + .mine__office { margin-block-start: var(--space-5); }
.mine__office h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text-2); }
.mine__usual { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.mine__more { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-4); }
.mine__more p { margin: 0; font-size: var(--type-1); color: var(--text-2); }
</style>
