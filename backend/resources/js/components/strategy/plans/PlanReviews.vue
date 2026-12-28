<script setup>
/*
 * What a look at the plan found: what was assumed and what is so now, what that touches, and what could be done.
 * It ends in a draft somebody hands in or in a reason for leaving things as they are. The plan stays until then.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import FirstFew from '../../FirstFew.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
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
    key: `${one.kind}/${one.item_key}/${index}`, one, name: sentenceOf(one.said, locale.value),
    about: [
        one.was || one.now ? { text: word(one.was && one.now ? 'wasNow' : one.was ? 'wasOnly' : 'nowOnly', { was: shown(one.was), now: shown(one.now) }) } : null,
        { text: sentenceOf(one.effect, locale.value) },
    ].filter((line) => line?.text),
}));
const all = computed(() => (read.data.value?.data ?? []).map((one) => ({ ...one, rows: rowsOf(one) })));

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
    <FirstFew v-slot="{ rows }" :rows="all" :most="3">
      <div class="reviews">
        <section v-for="one in rows" :key="one.id">
          <header>
            <h3>{{ isolateFigures(word('of', { day: formatDate(one.on, locale), n: one.of_version })) }}</h3>
            <StatusChip :tone="REVIEW_TONES[one.state.value]" :label="sentenceOf(one.state.label, locale)" />
            <StatusChip v-if="one.needs_approval && one.state.value === 'open'" tone="warning" :label="t('strategy.plans.difference.needsApproval')" />
          </header>
          <p v-if="one.decided_by" class="reviews__note">{{ isolateFigures(word('decided', { name: asWritten(one.decided_by), at: formatDateTime(one.decided_at, locale) })) }}<template v-if="one.decided_because">: <bdi>{{ one.decided_because }}</bdi></template></p>
          <RowList :rows="one.rows">
            <template #within="{ row }">
              <div v-if="row.one.ways.length > 0" class="reviews__ways">
                <p>{{ word('ways') }}</p>
                <ul><li v-for="way in sentencesOf(row.one.ways, locale)" :key="way">{{ isolateFigures(way) }}</li></ul>
              </div>
            </template>
          </RowList>
          <p v-if="one.withheld > 0" class="reviews__note">{{ isolateFigures(tn('strategy.plans.reviews.withheld', one.withheld)) }}</p>
          <div v-if="one.state.value === 'open'" class="reviews__acts">
            <OpenableLink v-if="one.draft_version" class="reviews__way" :to="planAt(plan.id, { version: one.draft_version, tab: 'versions' })">{{ word('toDraft', { n: one.draft_version }) }}</OpenableLink>
            <DecisionBar :acts="aside" :act="(key, body) => put(one, body)" @done="read.load()" />
          </div>
        </section>
      </div>
    </FirstFew>
  </CenterRegion>
</template>

<style scoped>
.reviews { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.reviews section { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.reviews header, .reviews__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.reviews h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.reviews__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.reviews__ways { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.reviews__ways p { margin: 0; font-weight: 500; }
.reviews__ways ul { margin: 0; padding-inline-start: var(--space-4); list-style: disc; }
.reviews__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
