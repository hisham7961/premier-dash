<script setup>
/*
 * What an adviser asked for, each beside its answer. What was answered stands whole on teal; where nothing came yet the place of the answer
 * is there and empty, and the days run through it: whole for those gone, hatched for those left until it is needed, coral once that day is
 * behind. Under a room of 720 the answer stands under its question.
 */
import { computed } from 'vue';
import DaysAway from '../DaysAway.vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import { asWritten, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { recordLine, recordName } from '../../../lib/advice.js';
import { titleOf } from '../../../lib/legalWords.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    requests: { type: Array, required: true },
    entity: { type: Number, required: true },
});
const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);
const dayOf = (value) => Math.round(Date.parse(`${value.slice(0, 10)}T00:00:00Z`) / 86_400_000);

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
        look: one.answered_at ? 'answered' : isLate ? 'late' : one.state === 'open' ? 'open' : 'over',
        gone: one.needed_on ? gone(one) : null,
    };
}));
</script>

<template>
  <ol class="pairs">
    <li v-for="one in rows" :id="`request-${one.id}`" :key="one.id" class="pair" :class="`pair--${one.look}`">
      <div class="pair__ask">
        <h3><bdi>{{ one.title }}</bdi></h3>
        <p v-if="one.detail" class="pair__detail"><bdi>{{ one.detail }}</bdi></p>
        <p>{{ inLocale(one.kind_label, 'name', locale) }}. {{ one.asked }}</p>
        <p v-if="one.on">{{ isolateFigures(one.on) }}</p>
        <p v-if="one.is_for_a_closing">
          <OpenableName v-if="one.closing?.link" :to="one.closing.link">{{ isolateFigures(closing(one)) }}</OpenableName>
          <template v-else>{{ isolateFigures(closing(one)) }}</template>
        </p>
      </div>
      <div class="pair__reply" :class="one.look === 'answered' ? 'hue-teal' : null">
        <template v-if="one.look === 'answered'">
          <p v-if="one.answer" class="pair__said"><bdi>{{ one.answer }}</bdi></p>
          <p v-if="one.document" class="pair__paper"><OpenableName :to="{ name: 'legal.portal.papers', query: { entity } }"><bdi>{{ titleOf(one.document, locale) ?? t('legal.document.nameWithheld') }}</bdi></OpenableName></p>
          <p>{{ isolateFigures(t('legal.adviser.answeredBy', { who: asWritten(one.answered_by), date: day(one.answered_at) })) }}</p>
        </template>
        <template v-else-if="one.state === 'open'">
          <p class="pair__waits">{{ inLocale(one.state_label, 'name', locale) }}</p>
          <template v-if="one.needed_on">
            <span class="pair__days" aria-hidden="true">
              <Stretch look="full" :hue="one.look === 'late' ? 'coral' : 'amber'" :round="5" :style="{ inlineSize: `${one.gone}%` }" />
              <Stretch v-if="one.gone < 100" look="open" hue="amber" :round="5" :style="{ inlineSize: `${100 - one.gone}%` }" />
            </span>
            <p class="pair__need">{{ isolateFigures(t('legal.adviser.neededOn', { date: day(one.needed_on) })) }} <DaysAway :on="one.needed_on" :soon="3" /></p>
          </template>
        </template>
        <p v-else-if="one.taken_back_because">{{ inLocale(one.taken_back_because, 'text', locale) }}</p>
        <p v-else>{{ inLocale(one.state_label, 'name', locale) }}</p>
        <div v-if="$slots.acts" class="pair__acts"><slot name="acts" :request="one" /></div>
      </div>
    </li>
  </ol>
</template>

<style scoped>
.pairs { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; container-type: inline-size; }
.pair { display: grid; gap: var(--space-3); min-width: 0; scroll-margin-block-start: var(--space-7); }
.pair p, .pair h3 { margin: 0; overflow-wrap: anywhere; }
.pair p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.pair h3 { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.pair__ask { display: grid; gap: var(--space-1); align-content: start; }
.pair .pair__detail { max-width: 46rem; color: var(--text); }
.pair a { color: inherit; font-weight: var(--weight-name); text-underline-offset: 3px; }
.pair__reply { display: grid; gap: var(--space-2); align-content: start; padding: var(--space-4); border: 1.5px dashed var(--hatch); border-radius: var(--corner-inner); }
.pair--answered .pair__reply { background: color-mix(in srgb, var(--hue) 16%, transparent); border-color: transparent; }
.pair--over .pair__reply { border-style: solid; border-color: var(--edge); }
.pair .pair__said { font-size: var(--type-2); color: var(--text); white-space: pre-line; }
.pair .pair__waits { font-weight: var(--weight-name); color: var(--text); }
.pair__days { display: flex; gap: 2px; block-size: 10px; direction: ltr; }
.pair__days > * { block-size: 100%; }
.pair__acts { margin-block-end: calc(var(--space-2) * -1); margin-inline-start: calc(var(--space-3) * -1); }
.pair__acts:empty { display: none; }
@container (min-width: 720px) { .pair { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: var(--space-5); } }
</style>
