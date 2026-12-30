<script setup>
/*
 * What an adviser was given to see: records one by one, and pages about the whole entity. The same
 * rows on both sides of the engagement. A name the reader may not have says so.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { asWritten, comma, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `data` of the assignments of an engagement, or `assigned` of the adviser's own page. */
    given: { type: Array, required: true },
    /** All that stand, where these are some of them: what is usual is usual among all. */
    among: { type: Array, default: null },
    /** On the adviser's own pages, where who gave it and why it is there says enough. */
    own: { type: Boolean, default: false },
    /** Where several of these lists stand beside each other, one says what is usual and the others do not. */
    saysUsual: { type: Boolean, default: true },
});

const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);
const LIVE = ['standing', 'not_begun'];
/** What most of those that stand agree on, said once under them: the last day, and that they are for reading. A row says what differs. */
const mostOf = (what) => {
    const live = (props.among ?? props.given).filter(({ state }) => LIVE.includes(state));
    const counts = new Map();
    for (const one of live) counts.set(one[what], (counts.get(one[what]) ?? 0) + 1);
    const [most, count] = [...counts].sort((a, b) => b[1] - a[1])[0] ?? [];

    return live.length > 2 && count > live.length / 2 ? most : undefined;
};
const usual = computed(() => ({ until: mostOf('until'), copies: mostOf('copies') }));
const copying = (copies) => t(copies ? 'legal.adviser.assign.mayTake' : 'legal.adviser.assign.toRead');
const till = (one) => t('legal.adviser.assign.until', { date: day(one.until) });
const unless = computed(() => {
    const { until, copies } = usual.value;
    const said = [copies !== undefined && copying(copies), until && till({ until })].filter(Boolean);

    return said.length > 0 ? isolateFigures(t('legal.adviser.assign.unless', { what: said.map((one, n) => (n === 0 ? one : one.charAt(0).toLowerCase() + one.slice(1))).join(comma(locale.value)) })) : null;
});

const rows = computed(() => props.given.map((one) => {
    const isLive = LIVE.includes(one.state);

    return {
        key: one.id,
        of: one,
        name: inLocale(one, 'title', locale.value) ?? t('legal.adviser.assign.nameWithheld'),
        to: one.to,
        kind: [inLocale(one.kind_label, 'name', locale.value), (!isLive || one.copies !== usual.value.copies) && copying(one.copies), one.state !== 'taken_back' && (!isLive || one.until !== usual.value.until) && till(one)].filter(Boolean).join('. '),
        purpose: one.purpose,
        by: [
            one.because && inLocale(one.because, 'text', locale.value),
            !props.own && one.given_by && t('legal.adviser.assign.by', { who: asWritten(one.given_by), date: day(one.given_at) }),
        ].filter(Boolean).join(' '),
        ended: one.state === 'taken_back' ? t('legal.adviser.endedBy', { who: asWritten(one.ended_by ?? t('legal.frame.byItself')), at: formatDateTime(one.ended_at, locale.value) }) : null,
        why: one.ended_because,
        // What stands is the rule here. A word is for what does not.
        state: props.own || one.state === 'standing' ? null : inLocale(one.state_label, 'name', locale.value),
    };
}));
</script>

<template>
  <div class="given">
    <ul v-if="rows.length > 0">
      <li v-for="row in rows" :key="row.key">
        <div class="given__what">
          <p class="given__name"><OpenableName :to="row.to"><bdi>{{ row.name }}</bdi></OpenableName><span v-if="row.state" class="given__state">{{ row.state }}</span></p>
          <p>{{ isolateFigures(row.kind) }}</p>
          <p v-if="row.purpose" class="given__for"><bdi>{{ row.purpose }}</bdi></p>
          <p v-if="row.by" class="given__by">{{ isolateFigures(row.by) }}</p>
          <p v-if="row.ended">{{ isolateFigures(row.ended) }}</p>
          <p v-if="row.why" class="given__for"><bdi>{{ row.why }}</bdi></p>
        </div>
        <div v-if="$slots.acts" class="given__acts"><slot name="acts" :given="row.of" /></div>
      </li>
    </ul>
    <p v-if="unless && saysUsual" class="given__unless">{{ unless }}</p>
  </div>
</template>

<style scoped>
.given { container-type: inline-size; }
.given ul + .given__unless { margin-block-start: var(--space-5); }
.given ul { display: grid; gap: var(--space-5) var(--space-6); margin: 0; padding: 0; list-style: none; }
.given li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-3); align-items: start; }
.given p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.given .given__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.given__name :deep(a) { color: inherit; text-decoration: none; }
.given__name :deep(a:hover) { text-decoration: underline; text-underline-offset: 3px; }
.given__state { margin-inline-start: var(--space-3); font-size: var(--type-1); }
.given .given__for { color: var(--text); }
.given .given__by { font-size: var(--type-0); }
.given__acts { margin-block-start: calc(var(--space-1) * -1); }
@container (min-width: 640px) { .given ul { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@container (min-width: 1080px) { .given ul { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
</style>
