<script setup>
/*
 * The plans of a company for the day something is gone. Is work going on again before it hurts, and which plan is only a promise? Each plan is a
 * column up to the time it says, hatched as long as nobody tried it, under the line of how long the company can go without the thing. Beside it on
 * lime the plan that wants somebody next. Then all of them by name, and what has no plan yet, the one that matters most first.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import PlanSoFar from '../../../components/enterprise/keep/PlanSoFar.vue';
import BackInTime from '../../../components/enterprise/keep/BackInTime.vue';
import DueDay from '../../../components/legal/DueDay.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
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
import { away, toward } from '../../../lib/pointed.js';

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
/** What a plan is measured against comes with the things. Until it has, or has failed, the drawing would be drawn twice. */
const isHalf = computed(() => things.data.value === null && ['idle', 'loading'].includes(things.state.value));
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
/** And those that want somebody after it, the most pressing first. */
const after = computed(() => [...new Set(NEXT.flatMap((isSuch) => running.value.filter(isSuch)))].filter((one) => one !== next.value).slice(0, 3));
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
        /* The drawing holds the first few: how soon work goes on by the others, and by one that ended, is said here. */
        one.version && !columns.value.some(({ key }) => key === one.id) ? `${word('backWithinIs')}: ${span(one.back_within_minutes)}` : null,
        one.last_tried ? word('lastTried', { day: day(one.last_tried), how: say(one.last_outcome) }) : one.version && one.state !== 'never_tried' ? word('neverTried') : null,
        one.waits ? word('waits') : one.has_draft ? word('hasDraft') : null,
    ].filter(Boolean),
    loses: one.version ? span(one.loses_at_most_minutes) : null,
})));
const shared = computed(() => {
    const found = plans.value.find(({ state }) => state === usual.value);

    return [found ? t('enterprise.ground.usualRow', { label: word('stateIs'), value: say(found.state_title) }) : null, owner.value ? word('ownedByAll', { name: named(owner.value) }) : null].filter(Boolean).join(' ');
});

/* What has no plan, by how much it matters. */
const WEIGHTS = ['critical', 'important', 'helpful'];
const rankOf = ({ weight }) => (WEIGHTS.includes(weight) ? WEIGHTS.indexOf(weight) : WEIGHTS.length);
const without = computed(() => (things.data.value?.data.things ?? []).filter(({ state, plan }) => state === 'stands' && !plan).sort((one, other) => rankOf(one) - rankOf(other)));
/** Where every plan is as it should be, the first thing nobody planned for is what wants somebody. */
const bare = computed(() => (next.value === null && running.value.length > 0 ? without.value[0] ?? null : null));
const others = computed(() => without.value.filter((one) => one !== bare.value));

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
    <template v-if="mayKeep && choices.length > 0" #actions><UiButton :variant="next || bare ? 'secondary' : 'primary'" :loading="dialog.opening.value !== null" @click="write()">{{ word('writePlan') }}</UiButton></template>
    <ResourceState :resource="told" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[430]" @retry="again" /></template>
      <PageComing v-if="isHalf" state="loading" form="step" :wide="8" :rows="[430]" />
      <NothingYet v-else-if="rows.length === 0" :text="word(choices.length > 0 || things.data.value === null ? 'noPlans' : 'noPlansNoThings')">
        <UiButton v-if="choices.length > 0 && mayKeep" variant="primary" :loading="dialog.opening.value !== null" @click="write()">{{ word('writePlan') }}</UiButton>
        <UiButton v-else-if="things.data.value === null" variant="secondary" @click="things.load()">{{ t('app.retry') }}</UiButton>
        <OpenableLink v-else-if="choices.length === 0" :to="{ path: '/enterprise/excellence/hangs-on', query: { entity: scope?.id } }">{{ t('enterprise.keep.pages.hangsOn') }}</OpenableLink>
      </NothingYet>
      <template v-else>
        <Gripping v-if="running.length > 0" form="step" stacked :wide="next || bare ? 8 : 12" :rows="[250, 0]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('howSoon')" :wide="12" :grips="grips">
              <BackInTime v-if="hasTimes" v-model:near="near" class="columns" :plans="columns" />
              <p v-else class="none">{{ word('noBackYet') }}</p>
              <p v-if="hasTimes" class="key"><span><i class="is-line" aria-hidden="true" />{{ word('limitKey') }}</span><span v-if="columns.some(({ isTried }) => !isTried)">{{ word('hatchedKey') }}</span></p>
            </Tile>
          </template>
          <template v-if="next || bare" #beside="{ grips }">
            <Tile v-if="bare" v-bind="onSignal(mayKeep)" class="waits" :title="word('withoutPlan')" :wide="12" :grips="grips">
              <p class="waits__name"><bdi>{{ say(bare.name) }}</bdi></p>
              <p class="waits__why">{{ inOneLine([say(bare.weight_title), bare.bears_minutes ? word('bearsOnly', { span: span(bare.bears_minutes) }) : null], locale) }}</p>
              <div v-if="mayKeep" class="acts"><UiButton variant="primary" @click="write(bare.id)">{{ word('writePlan') }}</UiButton></div>
            </Tile>
            <Tile v-else v-bind="onSignal(isAsked ? way !== null : mayKeep)" class="waits" :title="say(next.state_title)" :wide="12" :grips="grips">
              <p class="waits__name"><OpenableLink :to="pageOf(next.id)"><bdi>{{ next.name }}</bdi></OpenableLink></p>
              <p class="waits__why">{{ wants(next) }}</p>
              <PlanSoFar :plan="next" named />
              <p>{{ word('forWhat', { what: named(say(next.for)) }) }}</p>
              <ul v-if="after.length > 0" class="waits__after"><li v-for="one in after" :key="one.id"><OpenableLink :to="pageOf(one.id)"><bdi>{{ one.name }}</bdi></OpenableLink><p class="sr-only">{{ wants(one) }}</p><PlanSoFar :plan="one" /></li></ul>
              <div class="acts"><ApprovalsLink v-if="isAsked" act /><UiButton v-else variant="primary" :to="pageOf(next.id)">{{ word('openPlan') }}</UiButton></div>
            </Tile>
          </template>
        </Gripping>
        <div class="under" :class="{ under__two: others.length > 0 }">
          <div><Tile :title="word('allPlans')" :wide="12">
            <p v-if="shared" class="shared">{{ shared }}</p>
            <p class="heads" aria-hidden="true"><span>{{ word('losesIs') }}</span><span>{{ word('reviewOn') }}</span></p>
            <ul class="plans" v-on="away(() => { near = null; })">
              <li v-for="row in rows" :key="row.key" :class="{ 'is-near': near === row.key }" v-on="toward(() => { near = row.key; })">
                <div><p class="plans__name"><OpenableName :to="row.to"><bdi>{{ row.name }}</bdi></OpenableName></p><p v-for="line in row.about" :key="line">{{ line }}</p><StatusChip v-if="row.state" class="plans__state" :tone="row.tone" :label="row.state" /></div>
                <p v-if="row.loses" class="plans__loses"><span class="plans__head">{{ word('losesIs') }}</span><b>{{ row.loses }}</b></p>
                <p v-if="row.one.review_on" class="plans__review"><span class="plans__head">{{ word('reviewOn') }}</span><DueDay :on="row.one.review_on" :soon="30" /></p>
              </li>
            </ul>
          </Tile></div>
          <div v-if="others.length > 0"><Tile :title="word('withoutPlan')" :wide="12">
            <ul class="bare">
              <li v-for="one in others" :key="one.id"><p class="bare__name"><bdi>{{ say(one.name) }}</bdi></p><p>{{ inOneLine([say(one.weight_title), one.bears_minutes ? word('bearsOnly', { span: span(one.bears_minutes) }) : null], locale) }}</p><UiButton v-if="mayKeep" size="sm" variant="secondary" :aria-label="calledBy(word('writePlan'), `${word('writePlan')}: ${say(one.name)}`)" @click="write(one.id)">{{ word('writePlan') }}</UiButton></li>
            </ul>
          </Tile></div>
        </div>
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
.waits__after { display: grid; gap: var(--space-3); margin: var(--space-5) 0 0; padding: var(--space-4) 0 0; border-block-start: 1px solid currentColor; list-style: none; font-size: var(--type-2); }
.waits .waits__name { margin-block: var(--space-3) var(--space-2); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.waits .waits__why { margin-block-end: var(--space-3); font-size: var(--type-2); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.under { margin-block-start: var(--space-4); }
.under__two > div { min-inline-size: 0; }
.under__two { display: grid; grid-template-columns: minmax(0, 8fr) minmax(0, 4fr); gap: var(--space-2); align-items: start; }
.shared { margin: 0 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.heads, .plans li { display: grid; grid-template-columns: minmax(0, 6fr) minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-2) var(--space-5); }
.heads { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.heads span:first-child { grid-column: 2; }
.plans, .bare { margin: 0; padding: 0; list-style: none; }
.plans li { padding-block: var(--space-4); border-radius: var(--corner-mark); transition: background var(--time-quick); }
.plans li.is-near { margin-inline: calc(-1 * var(--space-3)); padding-inline: var(--space-3); background: var(--up); }
.plans p, .bare p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.plans .plans__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.plans__state { margin-block-start: var(--space-2); }
.plans__loses b { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.plans__review { grid-column: 3; color: var(--text); }
/* In a wide window the names of the columns stand once over all of them. */
.plans__head { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
.bare li { display: grid; gap: var(--space-1); justify-items: start; padding-block: var(--space-4); }
.bare li:first-child { padding-block-start: var(--space-2); }
.bare .btn { margin-block-start: var(--space-2); }
@media (max-width: 1080px) { .under__two { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 640px) {
    .heads { display: none; }
    .plans li { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .plans li > div { grid-column: 1 / -1; }
    .plans__review { grid-column: auto; }
    .plans__head { position: static; display: block; inline-size: auto; block-size: auto; clip-path: none; }
}
.bare .bare__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
</style>
