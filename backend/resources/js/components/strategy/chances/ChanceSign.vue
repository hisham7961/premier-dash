<script setup>
/*
 * What an opportunity nobody has judged yet begins with: the newest sign the center found, in its own words, over which days and how it was
 * read. How far it has come on its way stands over it. The other signs are read under "What it rests on".
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StageBar from '../StageBar.vue';
import Tile from '../../layout/Tile.vue';
import { daysOf, sentencesOf } from '../../../lib/strategy/words.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The newest one, as the server answers it. */
    sign: { type: Object, required: true },
    journey: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.basis.${key}`, values);
const title = computed(() => inLocale(props.sign, 'title', locale.value));
const body = computed(() => { const said = inLocale(props.sign, 'body', locale.value); return said === title.value ? null : said; });
const about = computed(() => [
    props.sign.days ? word('days', { days: daysOf({ start: props.sign.days[0], end: props.sign.days[1] }, locale.value) }) : null,
    props.sign.data_as_of ? word('asOf', { when: formatDateTime(props.sign.data_as_of, locale.value) }) : word('seen', { day: formatDate(props.sign.seen_on, locale.value) }),
    inLocale(props.sign, 'method', locale.value), ...sentencesOf(props.sign.limitations, locale.value),
].filter(Boolean));
</script>

<template>
  <Tile rank="lead" :title="t('strategy.chances.one.sign')" :period="labelOf(sign.strength, locale)" :wide="12" :grips="grips">
    <div class="sign">
      <StageBar :steps="journey.steps" :at="journey.at" :stopped="journey.stopped" />
      <p class="sign__title">{{ isolateFigures(title) }}</p>
      <p v-if="body" class="sign__body">{{ isolateFigures(body) }}</p>
      <OpenableLink v-if="sign.link" class="sign__way" :to="sign.link">{{ t('strategy.chances.one.toSign') }}</OpenableLink>
    </div>
    <template #foot><p v-for="line in about" :key="line" class="sign__about">{{ isolateFigures(line) }}</p></template>
  </Tile>
</template>

<style scoped>
.sign { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: var(--space-3); }
.sign > .stage { inline-size: 100%; margin-block-end: var(--space-3); }
.sign p, .sign__about { margin: 0; max-inline-size: 44rem; overflow-wrap: anywhere; }
.sign .sign__title { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.sign .sign__body { font-size: var(--type-3); line-height: var(--leading-body); color: var(--text-2); }
.sign__way { display: inline-flex; align-items: center; min-block-size: 40px; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: underline; text-underline-offset: 0.3em; }
.sign__about { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (max-width: 640px) { .sign .sign__title { font-size: var(--type-5); } }
</style>
