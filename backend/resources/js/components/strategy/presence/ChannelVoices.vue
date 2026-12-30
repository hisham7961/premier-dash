<script setup>
/* What people wrote, in sum: by language, with how many were read and how sure that makes it. No comment and nobody's name is here. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import { figureOf, labelOf, percentOf } from '../../../lib/strategy/presence.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ feedback: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.channels.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const byCount = (rows) => rows.filter((one) => one.count > 0).sort((one, other) => other.count - one.count);
const TONE_HUES = { good: 'teal', neutral: 'graphite', bad: 'coral', unclear: 'petrol' };
const groups = computed(() => props.feedback.map((one) => ({
    key: one.language.value, confidence: one.confidence,
    title: word('voicesOf', { language: labelOf(one.language, locale.value), sample: tn('strategy.presence.channels.sample', one.sample) }),
    rating: one.rating === null ? null : word('rated', { value: figureOf({ value: one.rating }, locale.value), of: one.rating_of, n: count(one.with_rating) }),
    tones: byCount(one.tone).map((tone) => ({ key: tone.value, wide: tone.count, hue: TONE_HUES[tone.value] ?? 'graphite', says: word('toneIs', { label: labelOf(tone, locale.value), share: percentOf(tone.percent, locale.value) }) })),
    themes: byCount(one.themes).map((theme) => ({ key: theme.value, wide: `${theme.percent}%`, says: word('themeIs', { label: labelOf(theme, locale.value), share: percentOf(theme.percent, locale.value), bad: count(theme.bad) }) })),
})));
</script>

<template>
  <CenterRegion :title="word('voices')" :subtitle="word('voicesSubtitle')" :is-empty="() => groups.length === 0" :empty="word('noVoices')">
    <div class="groups">
      <section v-for="one in groups" :key="one.key">
        <h3>{{ isolateFigures(one.title) }}</h3>
        <p v-if="one.rating">{{ isolateFigures(one.rating) }}</p>
        <template v-if="one.tones.length > 0">
          <h4>{{ word('tone') }}</h4>
          <div class="tones" aria-hidden="true"><i v-for="tone in one.tones" :key="tone.key" :class="[`hue-${tone.hue}`, { 'is-unclear': tone.key === 'unclear' }]" :style="{ flexGrow: tone.wide }" /></div>
          <ul class="says"><li v-for="tone in one.tones" :key="tone.key" :class="`hue-${tone.hue}`"><i aria-hidden="true" />{{ isolateFigures(tone.says) }}</li></ul>
        </template>
        <template v-if="one.themes.length > 0">
          <h4>{{ word('themes') }}</h4>
          <ul class="themes"><li v-for="theme in one.themes" :key="theme.key">{{ isolateFigures(theme.says) }}<i :style="{ inlineSize: theme.wide }" aria-hidden="true" /></li></ul>
        </template>
        <ConfidenceNote :confidence="one.confidence" />
      </section>
    </div>
  </CenterRegion>
</template>

<style scoped>
.groups { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: var(--space-4) var(--space-6); align-items: start; }
h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: 500; color: var(--text); }
.groups p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.groups h4 { margin: var(--space-3) 0 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-3); }
.tones { display: flex; gap: var(--space-1); block-size: 34px; margin-block: var(--space-2); }
.tones i { flex: 1 1 0; border-radius: var(--corner-mark); background: var(--hue); }
.tones .is-unclear { background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 6px); }
.says, .themes { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.says li { display: inline-flex; align-items: center; gap: var(--space-2); }
.says i { inline-size: 11px; block-size: 11px; border-radius: var(--corner-mark); background: var(--hue); }
.themes { display: grid; gap: var(--space-2); margin-block-start: var(--space-2); }
.themes i { display: block; block-size: 8px; min-inline-size: 8px; border-radius: var(--corner-pill); background: var(--orchid-hue); }
</style>
