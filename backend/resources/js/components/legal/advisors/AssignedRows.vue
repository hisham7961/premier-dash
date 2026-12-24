<script setup>
/*
 * What an adviser was given to see: records one by one, and pages about the whole entity. The same
 * rows on both sides of the engagement. A name the reader may not have says so.
 */
import { computed } from 'vue';
import RowList from '../RowList.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `data` of the assignments of an engagement, or `assigned` of the adviser's own page. */
    given: { type: Array, required: true },
    /** On the adviser's own pages, where who gave it and why it is there says enough. */
    own: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);
const TONES = { not_begun: 'info', ended: 'neutral', taken_back: 'neutral' };

const over = (one) => (one.state === 'taken_back'
    ? t('legal.adviser.endedBy', { who: asWritten(one.ended_by ?? t('legal.frame.byItself')), at: formatDateTime(one.ended_at, locale.value) })
    : t('legal.adviser.assign.until', { date: day(one.until) }));

const rows = computed(() => props.given.map((one) => ({
    key: one.id,
    of: one,
    name: inLocale(one, 'title', locale.value) ?? t('legal.adviser.assign.nameWithheld'),
    to: one.to,
    about: [
        [inLocale(one.kind_label, 'name', locale.value), t(one.copies ? 'legal.adviser.assign.mayTake' : 'legal.adviser.assign.toRead'), over(one)].join('. '),
        one.purpose && asWritten(one.purpose),
        [
            one.because && inLocale(one.because, 'text', locale.value),
            !props.own && one.given_by && t('legal.adviser.assign.by', { who: asWritten(one.given_by), date: day(one.given_at) }),
        ].filter(Boolean).join(' '),
    ],
    quote: one.ended_because ?? null,
    // What stands is the rule here. A word is for what does not.
    state: props.own || one.state === 'standing' ? null : inLocale(one.state_label, 'name', locale.value),
    tone: TONES[one.state],
})));
</script>

<template>
  <RowList :rows="rows">
    <template v-if="$slots.acts" #acts="{ row }"><slot name="acts" :given="row.of" /></template>
  </RowList>
</template>
