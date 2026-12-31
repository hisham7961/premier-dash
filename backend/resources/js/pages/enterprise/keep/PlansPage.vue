<script setup>
/*
 * The plans of a company for the day something is gone. Is work going on again before it hurts, and which plan is only a promise? Each plan is a
 * column up to the time it says, hatched as long as nobody tried it, under the line of how long the company can go without the thing. Beside it on
 * lime the plan that wants somebody next. Then all of them by name, and what has no plan yet, the one that matters most first.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import BackInTime from '../../../components/enterprise/keep/BackInTime.vue';
import DueDay from '../../../components/legal/DueDay.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { named } from '../../../lib/enterprise/named.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { usePlanForm } from '../../../components/enterprise/keep/usePlanForm.js';
import { useSpans } from '../../../components/enterprise/keep/useSpans.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => formatDate(on, locale.value);
const { span } = useSpans();
const { scope } = useEnterpriseView();
const route = useRoute();
const router = useRouter();
const told = useEnterpriseResource((ask) => ask('/continuity/plans'));
const things = useEnterpriseResource((ask) => ask('/continuity/things'));
const plans = computed(() => told.data.value?.data ?? []);
const mayKeep = computed(() => told.data.value?.meta.may_keep === true);
const choices = computed(() => (things.data.value?.data.things ?? []).filter(({ state }) => state === 'stands').map((one) => ({ value: one.id, label: say(one.name) })));
const pageOf = (id) => ({ path: `/enterprise/excellence/plans/${id}`, query: { entity: scope.value?.id } });
const TONES = { tried: 'positive', never_tried: 'warning', due: 'danger', not_agreed: 'warning' };
const thingOf = (plan) => (things.data.value?.data.things ?? []).find((one) => one.plan === plan.id) ?? null;
const running = computed(() => plans.value.filter(({ is_over: isOver }) => !isOver));

/* The drawing: the plans with a time first, those that are late by it before the others. */
const near = ref(null);
const MOST = 7;
const columns = computed(() => running.value.map((one) => ({ key: one.id, name: one.name, to: pageOf(one.id), back: one.back_within_minutes, bears: thingOf(one)?.bears_minutes ?? null, isTried: one.is_tried === true }))
    .sort((one, other) => Number(one.back === null) - Number(other.back === null) || (other.back ?? 0) / (other.bears ?? Infinity) - (one.back ?? 0) / (one.bears ?? Infinity)).slice(0, MOST));
const hasTimes = computed(() => columns.value.some(({ back }) => back !== null));

/* The plan that wants somebody next: one that is due, one that waits, a draft, and then one that nobody tried. */
const NEXT = [(one) => one.is_due, (one) => one.waits, (one) => one.has_draft, (one) => !one.is_tried];
const next = computed(() => NEXT.map((wants) => running.value.find(wants)).find(Boolean) ?? null);
const isAsked = computed(() => next.value?.waits === true && !next.value.is_due);
const way = useApprovalsWay();
const wants = (one) => (one.is_due ? word('dueMeans') : one.waits ? word('waits') : one.has_draft ? word('hasDraft') : word('neverTriedMeans'));

/* All of them: what they share is said once. */
const owner = computed(() => theUsual(running.value.map((one) => one.owner)));
const usual = computed(() => theUsual(plans.value.map(({ state }) => state)));
const rows = computed(() => plans.value.map((one) => ({
    key: one.id, one, name: one.name, to: pageOf(one.id), state: one.state === usual.value ? null : say(one.state_title), tone: TONES[one.state] ?? 'neutral',
    about: [
        word('forWhat', { what: named(say(one.for)) }), one.owner && one.owner !== owner.value ? word('ownedBy', { name: one.owner }) : null,
        one.version ? word('losesLine', { span: span(one.loses_at_most_minutes) }) : null,
        one.last_tried ? word('lastTried', { day: day(one.last_tried), how: say(one.last_outcome) }) : null,
        one.waits ? word('waits') : one.has_draft ? word('hasDraft') : null,
    ],
})));
const shared = computed(() => {
    const found = plans.value.find(({ state }) => state === usual.value);

    return [found ? t('enterprise.ground.usualRow', { label: word('stateIs'), value: say(found.state_title) }) : null, owner.value ? word('ownedByAll', { name: named(owner.value) }) : null].filter(Boolean).join(' ');
});

/* What has no plan, by how much it matters. */
const WEIGHTS = ['critical', 'important', 'helpful'];
const rankOf = ({ weight }) => (WEIGHTS.includes(weight) ? WEIGHTS.indexOf(weight) : WEIGHTS.length);
const without = computed(() => (things.data.value?.data.things ?? []).filter(({ state, plan }) => state === 'stands' && !plan).sort((one, other) => rankOf(one) - rankOf(other)));

const dialog = useDialog(() => told.load());
const { begin } = usePlanForm(dialog);
const write = (thing = null) => begin(choices.value, thing, ({ data }) => router.push({ path: `/enterprise/excellence/plans/${data.id}`, query: { entity: scope.value?.id } }));

// Whoever came from a thing without a plan came to write one.
const stop = watch([choices, mayKeep], () => {
    const thing = Number(route.query.thing);
    if (!thing || !mayKeep.value || choices.value.length === 0) return;
    queueMicrotask(() => stop());
    if (choices.value.some(({ value }) => value === thing)) write(thing);
}, { immediate: true });
</script>

<template>
  <EnterprisePage :title="t('enterprise.keep.pages.plans')" :purpose="word('plansSay')">
    <template v-if="mayKeep && choices.length > 0" #actions><UiButton :variant="next ? 'secondary' : 'primary'" :loading="dialog.opening.value !== null" @click="write()">{{ word('writePlan') }}</UiButton></template>
    <ResourceState :resource="told" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[430]" @retry="again" /></template>
      <NothingYet v-if="rows.length === 0" :text="word(choices.length > 0 ? 'noPlans' : 'noPlansNoThings')">
        <UiButton v-if="choices.length > 0 && mayKeep" variant="primary" :loading="dialog.opening.value !== null" @click="write()">{{ word('writePlan') }}</UiButton>
        <OpenableLink v-else-if="choices.length === 0" :to="{ path: '/enterprise/excellence/hangs-on', query: { entity: scope?.id } }">{{ t('enterprise.keep.pages.hangsOn') }}</OpenableLink>
      </NothingYet>
      <template v-else>
        <Gripping v-if="running.length > 0" form="step" stacked :wide="next ? 8 : 12" :rows="[250, 0]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('howSoon')" :wide="12" :grips="grips">
              <BackInTime v-if="hasTimes" v-model:near="near" class="columns" :plans="columns" />
              <p v-else class="none">{{ word('noBackYet') }}</p>
              <p v-if="hasTimes" class="key"><span><i class="is-line" aria-hidden="true" />{{ word('limitKey') }}</span><span v-if="columns.some(({ isTried }) => !isTried)">{{ word('hatchedKey') }}</span></p>
            </Tile>
          </template>
          <template v-if="next" #beside="{ grips }">
            <Tile v-bind="onSignal(isAsked ? way !== null : mayKeep)" class="waits" :title="say(next.state_title)" :wide="12" :grips="grips">
              <p class="waits__name"><OpenableLink :to="pageOf(next.id)"><bdi>{{ next.name }}</bdi></OpenableLink></p>
              <p class="waits__why">{{ wants(next) }}</p>
              <p>{{ word('forWhat', { what: named(say(next.for)) }) }}</p>
              <div class="acts"><ApprovalsLink v-if="isAsked" act /><UiButton v-else variant="primary" :to="pageOf(next.id)">{{ word('openPlan') }}</UiButton></div>
            </Tile>
          </template>
        </Gripping>
        <Tile class="under" :title="word('allPlans')" :wide="12">
          <p v-if="shared" class="shared">{{ shared }}</p>
          <RowList :rows="rows" bare><template #aside="{ row }"><p v-if="row.one.review_on" class="review"><span>{{ word('reviewOn') }}</span><DueDay :on="row.one.review_on" :soon="30" /></p></template></RowList>
        </Tile>
        <Tile v-if="without.length > 0" class="under" :title="word('withoutPlan')" :wide="12">
          <ul class="bare">
            <li v-for="one in without" :key="one.id"><div><p class="bare__name"><bdi>{{ say(one.name) }}</bdi></p><p>{{ inOneLine([say(one.weight_title), one.bears_minutes ? word('bears', { span: span(one.bears_minutes) }) : null], locale) }}</p></div><UiButton v-if="mayKeep" size="sm" variant="secondary" :aria-label="calledBy(word('writePlan'), `${word('writePlan')}: ${say(one.name)}`)" @click="write(one.id)">{{ word('writePlan') }}</UiButton></li>
          </ul>
        </Tile>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.columns { margin-block-start: var(--space-5); }
.none { margin: var(--space-3) 0 0; font-size: var(--type-4); line-height: var(--leading-body); }
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-4) 0 0; font-size: var(--type-1); color: var(--text-2); }
.key i { display: inline-block; inline-size: 16px; block-size: 3px; margin-inline-end: var(--space-2); vertical-align: middle; background: var(--text); border-radius: var(--corner-mark); }
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.waits .waits__name { margin-block: var(--space-3) var(--space-2); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.waits .waits__why { margin-block-end: var(--space-3); font-size: var(--type-2); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.under { margin-block-start: var(--space-4); }
.shared { margin: 0 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.review { display: grid; justify-items: end; margin: 0; font-size: var(--type-1); }
.review > span:first-child { color: var(--text-2); }
.bare { margin: 0; padding: 0; list-style: none; }
.bare li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-4); padding-block: var(--space-3); border-block-start: 1px solid var(--border); }
.bare li:first-child { border: 0; }
.bare p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.bare .bare__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
</style>
