<script setup>
/*
 * Which version is on the screen, how it stands and what can be done with it. What the plan is for leads; its days, who
 * looks after it and what it costs stand beside. One that waits is answered here:
 * the targets it makes easier and the goals it measures otherwise stand before the yes, and the yes goes to exactly
 * what was read.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FactList from '../../legal/FactList.vue';
import AlertBanner from '../../AlertBanner.vue';
import DecisionBar from '../DecisionBar.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatFacts, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { amountOf, goalIn, lastsFrom, planAt, sumsOf, VERSION_TONES } from '../../../lib/strategy/plans.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useRouter } from 'vue-router';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ plan: { type: Object, required: true } });
const emit = defineEmits(['done']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const router = useRouter();
const word = (key, values) => t(`strategy.plans.top.${key}`, values);
const version = computed(() => props.plan.version);
const isOver = computed(() => ['ended', 'replaced'].includes(props.plan.state.value));

/** Against what is in force, for whoever reads a version that would take its place. */
const isBeside = computed(() => ['draft', 'waiting'].includes(version.value.state.value) && props.plan.version_in_force !== null);
const difference = useStrategyResource((ask) => ask(`/plans/${props.plan.id}/difference`, { from: props.plan.version_in_force, to: version.value.version }), { ready: () => isBeside.value, also: () => [props.plan.id, version.value.version, version.value.revision] });
const easier = computed(() => (isBeside.value ? difference.data.value?.data.easier_targets ?? [] : []));

/** Goals under the same name that are not the same goal any more: another figure, another start, the other direction. */
const otherwise = computed(() => (isBeside.value ? difference.data.value?.data.measured_otherwise ?? [] : []));
const named = (all) => formatList(all.map(({ name }) => asWritten(name)), locale.value);
/** What a yes does, with what it does to the goals told first. */
const effectOf = () => [
    easier.value.length > 0 ? word('approveEasier', { names: named(easier.value) }) : word('approveBody'),
    otherwise.value.length > 0 ? word('approveOtherwise', { names: named(otherwise.value) }) : null,
].filter(Boolean).join(' ');

/** `12000 2027-06-30`, as the server compares two targets, in the words of the page. */
const goalOf = (key, told) => { const [amount, day] = told.split(' '); return word('goal', { amount: isolateFigures(amountOf(amount, goalIn(version.value, key), locale.value)), day: formatDate(day, locale.value) }); };

const about = computed(() => formatFacts([
    word('version', { n: version.value.version }), version.value.origin.value === 'person' ? null : sentenceOf(version.value.origin.label, locale.value),
    version.value.made_by ? word('madeBy', { name: asWritten(version.value.made_by), at: formatDateTime(version.value.made_at, locale.value) }) : formatDateTime(version.value.made_at, locale.value),
], locale.value));
const framed = (key) => t(`strategy.plans.frame.${key}`);
const facts = computed(() => [
    { key: 'days', label: framed('days'), value: lastsFrom(version.value.starts_on, version.value.ends_on, (key, values) => t(`strategy.plans.${key}`, values), locale.value) ?? framed('noDays'), sentence: true },
    { key: 'owner', label: framed('owner'), value: version.value.owner?.name ?? framed('nobody'), sentence: !version.value.owner },
    {
        key: 'budget', label: framed('budget'), sentence: true,
        value: version.value.budget === null ? framed('budgetWithheld') : version.value.budget.length > 0 ? formatList(sumsOf(version.value.budget, locale.value), locale.value) : framed('noBudget'),
        note: version.value.budget?.length > 1 ? framed('notAdded') : null,
    },
]);
const others = computed(() => [
    props.plan.version_in_force !== null && props.plan.version_in_force !== version.value.version ? { key: 'force', version: props.plan.version_in_force, label: word('toForce') } : null,
    props.plan.waiting_version && props.plan.waiting_version !== version.value.version ? { key: 'waiting', version: props.plan.waiting_version, label: word('toWaiting') } : null,
    ...props.plan.versions.filter((one) => one.state.value === 'draft' && one.version !== version.value.version).slice(0, 1).map((one) => ({ key: 'draft', version: one.version, label: word('toDraft') })),
].filter(Boolean));

const acts = computed(() => {
    const [now, may] = [version.value, version.value.may];
    const mayPrepare = auth.can('strategy.prepare');
    const hasDraft = props.plan.versions.some(({ state }) => state.value === 'draft');

    return [
        may.answer && now.digest && (!may.is_among_its_writers || auth.isOwner) ? { key: 'approve', label: word('approve'), main: true, title: word('approveTitle', { name: now.name }), body: effectOf(), said: word('approved') } : null,
        may.answer ? { key: 'refuse', label: word('refuse'), danger: true, reason: true, said: word('refused') } : null,
        may.withdraw ? { key: 'withdraw', label: word('withdraw'), body: word('withdrawBody'), said: word('withdrawn') } : null,
        may.write ? { key: 'submit', label: word('submit'), main: true, body: word('submitBody'), said: word('submitted') } : null,
        mayPrepare && !isOver.value && !hasDraft && !may.write ? { key: 'draft', label: word('draft'), body: word('draftBody'), said: word('drafted') } : null,
        may.write ? { key: 'leave', label: word('leave'), danger: true, body: word('leaveBody'), said: word('left') } : null,
        auth.can('strategy.approve') && !isOver.value ? { key: 'end', label: word('end'), danger: true, body: word('endBody'), reason: true, said: word('ended') } : null,
    ].filter(Boolean);
});

function act(key, { reason } = {}) {
    const [plan, now] = [`/plans/${props.plan.id}`, version.value];
    const at = `${plan}/versions/${now.version}`;

    return {
        approve: () => center.post(`${at}/approve`, { digest: now.digest }),
        refuse: () => center.post(`${at}/refuse`, { digest: now.digest, note: reason }),
        withdraw: () => center.post(`${at}/withdraw`),
        submit: () => center.post(`${at}/submit`, { revision: now.revision }),
        draft: () => center.post(`${plan}/versions`, { on_version: now.version }),
        leave: () => center.post(`${at}/leave`),
        end: () => center.post(`${plan}/end`, { because: reason }),
    }[key]();
}

/** What was just written or approved is what stands on the screen next. */
function done(answer) {
    const shown = answer?.data?.version?.version;
    if (shown && shown !== version.value.version) router.replace(planAt(props.plan.id, { version: shown }));
    else emit('done');
}
</script>

<template>
  <CenterRegion :title="t('strategy.plans.tabs.about')" quiet>
    <div class="top">
      <div class="top__is">
        <div class="top__stands">
          <StatusChip :tone="plan.state.value === 'in_force' ? 'neutral' : VERSION_TONES[plan.state.value] ?? 'neutral'" :label="word('planIs', { state: sentenceOf(plan.state.label, locale) })" />
          <StatusChip v-if="version.state.value !== plan.state.value" :tone="VERSION_TONES[version.state.value]" :label="word('versionIs', { state: sentenceOf(version.state.label, locale) })" />
        </div>
        <p v-if="version.summary" class="top__for"><bdi>{{ version.summary }}</bdi></p>
        <p v-if="version.decided_by" class="top__note">{{ isolateFigures(word('decided', { name: asWritten(version.decided_by), at: formatDateTime(version.decided_at, locale) })) }}<template v-if="version.decision_note">: <bdi>{{ version.decision_note }}</bdi></template></p>
        <p v-if="plan.ended" class="top__note">{{ isolateFigures(word('endedBy', { name: asWritten(plan.ended.by), at: formatDateTime(plan.ended.at, locale) })) }}: <bdi>{{ plan.ended.because }}</bdi></p>
        <AlertBanner v-if="version.withheld" tone="info" :body="word('withheld')" />
        <AlertBanner v-if="easier.length > 0" :title="word('easier')" :body="easier.map(({ key, name, was, now }) => word('easierOne', { name: asWritten(name), was: goalOf(key, was), now: goalOf(key, now) })).join(' ')" />
        <AlertBanner v-if="otherwise.length > 0" :title="word('otherwise')" :body="otherwise.map(({ name, fields }) => word('otherwiseOne', { name: asWritten(name), what: formatList(fields.map((field) => t(`strategy.plans.difference.fields.${field}`)), locale) })).join(' ')" />
        <p v-if="version.may.answer && version.may.is_among_its_writers && !auth.isOwner" class="top__note">{{ word('oneOfTheWriters') }}</p>
        <DecisionBar :acts="acts" :act="act" @done="done" />
      </div>
      <div class="top__facts">
        <FactList :facts="facts" />
        <p>{{ isolateFigures(about) }}</p>
        <OpenableLink v-for="one in others" :key="one.key" class="top__way" :to="planAt(plan.id, { version: one.version })">{{ one.label }}</OpenableLink>
      </div>
    </div>
  </CenterRegion>
</template>

<style scoped>
.top { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5) var(--space-7); }
.top__is { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-4); }
.top__facts { display: grid; align-content: start; justify-items: start; gap: var(--space-3); }
.top__facts > :deep(.facts) { justify-self: stretch; }
.top__stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.top p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.top .top__for { max-width: 60ch; font-size: var(--type-4); line-height: var(--leading-head); color: var(--text); overflow-wrap: anywhere; }
.top .top__note { color: var(--text-2); }
.top__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
@media (min-width: 1000px) { .top { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } }
@media (max-width: 640px) { .top .top__for { font-size: var(--type-3); } }
</style>
