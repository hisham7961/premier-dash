<script setup>
/*
 * What an adviser asked for, each beside its answer. What was answered stands whole on teal; where nothing came yet the place of the answer
 * is there and empty, and the days run through it: whole for those gone, hatched for those left until it is needed, coral once that day is
 * behind. Under a room of 720 the answer stands under its question.
 */
import { computed } from 'vue';
import DaysAway from '../DaysAway.vue';
import Facing from './Facing.vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import { asWritten, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { dayOn, formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { recordLine, recordName } from '../../../lib/advice.js';
import { titleOf } from '../../../lib/legalWords.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    requests: { type: Array, required: true },
    entity: { type: Number, required: true },
    /** They are what the page is about. */
    leads: Boolean,
    /** The piece they stand in is called after their state. */
    named: Boolean,
});
const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);
const dayOf = (value) => Math.round(Date.parse(`${dayOn(value)}T00:00:00Z`) / 86_400_000);

const closing = ({ closing: one }) => (one
    ? t('legal.adviser.forClosing', { what: inOneLine([saidIn(one.name, locale.value), asWritten(saidIn(one.books, locale.value))], locale.value) })
    : t('legal.adviser.forAClosing'));
/** How far the days between the asking and the need are gone. */
const gone = ({ asked_at: from, needed_on: on }) => {
    const [first, now, last] = [dayOf(from), dayOf(today()), dayOf(on)];

    return last <= first || now >= last ? 100 : Math.max(4, ((now - first) / (last - first)) * 100);
};
const rows = computed(() => props.requests.map((one) => {
    const isLate = one.state === 'open' && Boolean(one.needed_on) && one.needed_on < today();

    return {
        ...one,
        asked: isolateFigures(t(one.asked_of ? 'legal.portal.requests.askedOf' : 'legal.portal.requests.askedOn', { of: asWritten(one.asked_of), date: day(one.asked_at) })),
        on: one.about && t('legal.adviser.about', { what: asWritten(recordName(one.about, { t, locale: locale.value })), line: recordLine(one.about, { t, locale: locale.value }) }),
        key: one.id,
        anchor: `request-${one.id}`,
        look: one.answered_at ? 'answered' : one.state === 'open' ? 'open' : 'over',
        isLate,
        gone: one.needed_on ? gone(one) : null,
    };
}));
</script>

<template>
  <Facing :rows="rows" :leads="leads">
    <template #ask="{ row: one }">
      <h3><bdi>{{ one.title }}</bdi></h3>
      <p v-if="one.detail" class="detail"><bdi>{{ one.detail }}</bdi></p>
      <p>{{ inLocale(one.kind_label, 'name', locale) }}. {{ one.asked }}</p>
      <p v-if="one.on">{{ isolateFigures(one.on) }}</p>
      <p v-if="one.is_for_a_closing">
        <OpenableName v-if="one.closing?.link" :to="one.closing.link">{{ isolateFigures(closing(one)) }}</OpenableName>
        <template v-else>{{ isolateFigures(closing(one)) }}</template>
      </p>
    </template>
    <template #reply="{ row: one }">
      <template v-if="one.look === 'answered'">
        <p v-if="one.answer" class="said"><bdi>{{ one.answer }}</bdi></p>
        <p v-if="one.document"><OpenableName :to="{ name: 'legal.portal.papers', query: { entity } }"><bdi>{{ titleOf(one.document, locale) ?? t('legal.document.nameWithheld') }}</bdi></OpenableName></p>
        <p>{{ isolateFigures(t('legal.adviser.answeredBy', { who: asWritten(one.answered_by), date: day(one.answered_at) })) }}</p>
      </template>
      <template v-else-if="one.state === 'open'">
        <p v-if="named && one.needed_on" class="waits waits--days"><DaysAway :on="one.needed_on" :soon="3" /></p>
        <p v-else class="waits">{{ inLocale(one.state_label, 'name', locale) }}</p>
        <template v-if="one.needed_on">
          <span class="days" aria-hidden="true">
            <Stretch look="full" :hue="one.isLate ? 'coral' : 'amber'" :round="5" :style="{ inlineSize: `${one.gone}%` }" />
            <Stretch v-if="one.gone < 100" look="open" hue="amber" :round="5" :style="{ inlineSize: `${100 - one.gone}%` }" />
          </span>
          <p>{{ isolateFigures(t('legal.adviser.neededOn', { date: day(one.needed_on) })) }} <DaysAway v-if="!named" :on="one.needed_on" :soon="3" /></p>
        </template>
      </template>
      <p v-else-if="one.taken_back_because">{{ inLocale(one.taken_back_because, 'text', locale) }}</p>
      <p v-else>{{ inLocale(one.state_label, 'name', locale) }}</p>
      <div v-if="$slots.acts" class="acts"><slot name="acts" :request="one" /></div>
    </template>
  </Facing>
</template>

<style scoped>
p.detail { max-width: 46rem; color: var(--text); }
p.said { font-size: var(--type-2); color: var(--text); white-space: pre-line; }
:global(.pairs--lead p.said) { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
p.waits { font-weight: var(--weight-name); color: var(--text); }
p.waits--days { font-size: var(--type-4); line-height: var(--leading-head); }
p.waits--days :deep(.away) { font-size: inherit; font-weight: inherit; }
p.waits--days :deep(.away:not(.away--past, .away--soon)) { color: inherit; }
.days { display: flex; block-size: 10px; direction: ltr; }
.days > * { block-size: 100%; }
.acts { margin-block-end: calc(var(--space-2) * -1); margin-inline-start: calc(var(--space-3) * -1); }
.acts:empty { display: none; }
</style>
