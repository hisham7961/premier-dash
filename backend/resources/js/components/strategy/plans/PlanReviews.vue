<script setup>
/*
 * What a look at the plan found: what was assumed and what is so now, what that touches, and what could be done.
 * The last look stands open, led by what moved; the earlier ones are folded. It ends in a draft somebody hands in or in a reason for leaving things as they are. The plan stays until then.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { amountOf, planAt, REVIEW_TONES } from '../../../lib/strategy/plans.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ plan: { type: Object, required: true } });
const emit = defineEmits(['done']);

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.plans.reviews.${key}`, values);
const path = computed(() => `/plans/${props.plan.id}/reviews`);
const read = useStrategyResource((ask) => ask(path.value), { also: () => path.value });
const mayPrepare = computed(() => auth.can('strategy.prepare'));

/** A day or an amount as the server compared them: `2027-06-30`, `7600.000 KWD`, or a question mark for what is not known. */
function shown(value) {
    if (/^\d{4}-\d\d-\d\d$/.test(value ?? '')) return formatDate(value, locale.value);
    if (value === '?') return t('strategy.parts.notKnown');
    const [amount, currency = null] = String(value ?? '').split(' ');

    return /^-?\d+(?:\.\d+)?$/.test(amount) ? amountOf(amount, { currency }, locale.value) : value;
}
const rowsOf = (review) => review.found.map((one, index) => ({
    key: `${one.kind}/${one.item_key}/${index}`, name: sentenceOf(one.said, locale.value), was: one.was ? shown(one.was) : null, now: one.now ? shown(one.now) : null,
    effect: sentenceOf(one.effect, locale.value), ways: sentencesOf(one.ways, locale.value),
}));
/** What moved stands with its two figures. What only says that something was written again is one line for all that touch the plan alike. */
const all = computed(() => (read.data.value?.data ?? []).map((one, at) => {
    const rows = rowsOf(one);
    const plain = rows.filter((row) => row.was === null && row.now === null && row.ways.length === 0);
    const alike = Object.entries(Object.groupBy(plain, ({ effect }) => effect ?? '')).filter(([, some]) => some.length > 1);
    const together = new Set(alike.flatMap(([, some]) => some));

    return {
        ...one, isFirst: at === 0, name: word('of', { day: formatDate(one.on, locale.value), n: one.of_version }), 
        says: inOneLine([sentenceOf(one.state.label, locale.value), one.needs_approval && one.state.value === 'open' ? t('strategy.plans.difference.needsApproval') : null], locale.value),
        differs: rows.filter((row) => !together.has(row)).sort((a, b) => Number(b.was !== null || b.now !== null) - Number(a.was !== null || a.now !== null)),
        rest: alike.map(([effect, some]) => ({ effect, names: some.map(({ name }) => `${name.replace(/\.$/, '')}.`).join(' ') })),
    };
}));

const look = computed(() => (mayPrepare.value && props.plan.version_in_force !== null ? [{ key: 'look', label: word('look'), said: word('looks') }] : []));
const aside = computed(() => (mayPrepare.value ? [{ key: 'aside', label: word('setAside'), said: word('isSetAside'), body: word('setAsideBody'), reason: true }] : []));
async function put(review, { reason }) {
    const answer = await center.post(`${path.value}/${review.id}/set-aside`, { because: reason });
    emit('done');

    return answer;
}
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')" :resource="read" :is-empty="(answer) => answer.data.length === 0" :empty="word(plan.version_in_force === null ? 'notYet' : 'none')">
    <template #actions><DecisionBar v-if="look.length > 0" :acts="look" :act="() => center.post(path)" @done="read.load()" /></template>
    <div class="reviews">
      <component :is="one.isFirst ? 'section' : FoldedPart" v-for="one in all" :key="one.id" v-bind="one.isFirst ? {} : { label: one.name, says: one.says }">
        <header v-if="one.isFirst">
          <h3>{{ isolateFigures(one.name) }}</h3>
          <StatusChip :tone="REVIEW_TONES[one.state.value]" :label="sentenceOf(one.state.label, locale)" />
          <StatusChip v-if="one.needs_approval && one.state.value === 'open'" tone="warning" :label="t('strategy.plans.difference.needsApproval')" />
        </header>
        <p v-if="one.decided_by" class="reviews__note">{{ isolateFigures(word('decided', { name: asWritten(one.decided_by), at: formatDateTime(one.decided_at, locale) })) }}<template v-if="one.decided_because">: <bdi>{{ one.decided_because }}</bdi></template></p>
        <ul class="found">
          <li v-for="row in one.differs" :key="row.key">
            <p class="found__what">{{ isolateFigures(row.name) }}</p>
            <p v-if="row.was !== null || row.now !== null" class="found__moved"><span v-if="row.was !== null"><small>{{ word('was') }}</small>{{ isolateFigures(row.was) }}</span><span v-if="row.now !== null"><small>{{ word('now') }}</small><strong>{{ isolateFigures(row.now) }}</strong></span></p>
            <p v-if="row.effect" class="found__effect">{{ isolateFigures(row.effect) }}</p>
            <div v-if="row.ways.length > 0" class="found__do"><small>{{ word('ways') }}</small><ul class="found__ways"><li v-for="way in row.ways" :key="way">{{ isolateFigures(way) }}</li></ul></div>
          </li>
        </ul>
        <p v-for="group in one.rest" :key="group.effect" class="found__rest">{{ isolateFigures(group.names) }} <span>{{ isolateFigures(group.effect) }}</span></p>
        <p v-if="one.withheld > 0" class="reviews__note">{{ isolateFigures(tn('strategy.plans.reviews.withheld', one.withheld)) }}</p>
        <div v-if="one.state.value === 'open'" class="reviews__acts">
          <OpenableLink v-if="one.draft_version" class="reviews__way" :to="planAt(plan.id, { version: one.draft_version, tab: 'versions' })">{{ word('toDraft', { n: one.draft_version }) }}</OpenableLink>
          <DecisionBar :acts="aside" :act="(key, body) => put(one, body)" :about="one.name" @done="read.load()" />
        </div>
      </component>
    </div>
  </CenterRegion>
</template>

<style scoped>
.reviews { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.reviews section { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.reviews header, .reviews__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.reviews h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.reviews__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.found, .found__ways { margin: 0; padding: 0; list-style: none; }
.found > li { display: grid; gap: var(--space-1) var(--space-5); padding-block: var(--space-3); }
.found p, .found__rest { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.found .found__what { font-size: var(--type-2); font-weight: var(--weight-word); }
.found .found__effect, .found__rest span { color: var(--text-3); }
.found__rest { padding-block: var(--space-3); }
.found .found__moved { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); font-size: var(--type-2); }
:is(.found__moved, .found__do) small { display: block; font-size: var(--type-0); color: var(--text-3); }
.found__moved strong { font-weight: var(--weight-lead); }
.found__ways { padding-inline-start: var(--space-4); list-style: disc; font-size: var(--type-1); line-height: var(--leading-body); }
@media (min-width: 900px) { .found > li { grid-template-columns: minmax(0, 2fr) minmax(0, 2fr) minmax(0, 3fr); } .found__effect { grid-column: 3; grid-row: 1; } .found__do { grid-column: 1 / -1; } }
.reviews__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
