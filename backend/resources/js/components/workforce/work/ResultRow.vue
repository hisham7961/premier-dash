<script setup>
/* One result in a line: what it says first, whether it counts yet, who made it and when. Only one that passed looks finished. */
import { computed } from 'vue';
import OneLine from '../shared/OneLine.vue';
import OpenableName from '../../OpenableName.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import StateMark from '../shared/StateMark.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { clockInView } from '../../../lib/format.js';
import { daysIn } from '../../../lib/intl.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line of `GET results`. */
    result: { type: Object, required: true },
    /** On the page of its work, where the title and who made it stand already. */
    own: { type: Boolean, default: false },
    /** Under the name of its day: only the hour is told. */
    ofDay: { type: Boolean, default: false },
    /** The state its list says once of nearly all of them. */
    usual: { type: String, default: null },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.results.${key}`, values);
const title = computed(() => (props.result.is_closed_to_you ? word('closed') : props.own ? word('number', { n: props.result.number }) : props.result.title ?? word('number', { n: props.result.number })));
/** By the clock of the office, as the day it stands under. */
const hour = (at) => daysIn('en-GB', { timeZone: clockInView(), hour: '2-digit', minute: '2-digit' }).format(new Date(at));
</script>

<template>
  <OneLine :who="own ? undefined : result.who ?? null" :to="result.is_closed_to_you ? null : result.to">
    <template #name><OpenableName :to="result.is_closed_to_you ? null : result.to"><bdi>{{ isolateFigures(title) }}</bdi></OpenableName></template>
    <template #under>
      <p v-if="result.first_line" class="says">{{ isolateFigures(inLocale(result.first_line, 'text', locale)) }}</p>
      <OpenableName v-if="!own && result.who" :to="result.who.to ?? null"><bdi>{{ inLocale(result.who, 'name', locale) }}</bdi></OpenableName>
      <span v-if="!own && !result.who && !result.is_closed_to_you">{{ t('workforce.parts.nobody') }}</span>
      <bdi v-if="!own && result.who && inLocale(result.who, 'title', locale)">{{ inLocale(result.who, 'title', locale) }}</bdi>
      <span>{{ t(`workforce.work.form.${result.form}`, {}, '') }}</span>
      <span v-if="result.is_of_a_former_aim">{{ word('former') }}</span>
      <span v-if="ofDay" class="num">{{ hour(result.at) }}</span><SinceWhen v-else :on="result.at" />
    </template>
    <template #end><StateMark of="result" :state="result.state" :why="result.why" :class="{ 'sr-only': usual === result.state && !result.why }" /></template>
  </OneLine>
</template>

<style scoped>
.says { flex: 1 0 100%; max-width: 72ch; color: var(--text-2); }
</style>
