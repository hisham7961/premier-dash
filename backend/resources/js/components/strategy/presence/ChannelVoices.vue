<script setup>
/* What people wrote, in sum: by language, with how many were read and how sure that makes it. No comment and nobody's name is here. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import FactList from '../../legal/FactList.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { figureOf, labelOf, percentOf } from '../../../lib/strategy/presence.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ feedback: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.channels.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const byCount = (rows) => rows.filter((one) => one.count > 0).sort((one, other) => other.count - one.count);
const groups = computed(() => props.feedback.map((one) => ({
    key: one.language.value, confidence: one.confidence,
    title: word('voicesOf', { language: labelOf(one.language, locale.value), sample: tn('strategy.presence.channels.sample', one.sample) }),
    facts: [
        { key: 'rating', label: t('strategy.presence.mentions.rating'), value: one.rating === null ? null : word('rated', { value: figureOf({ value: one.rating }, locale.value), of: one.rating_of, n: count(one.with_rating) }), sentence: true },
        { key: 'tone', label: word('tone'), value: formatList(byCount(one.tone).map((tone) => word('toneIs', { label: labelOf(tone, locale.value), share: percentOf(tone.percent, locale.value) })), locale.value) || null, sentence: true },
        ...byCount(one.themes).map((theme, at) => ({ key: theme.value, label: at === 0 ? word('themes') : '', value: word('themeIs', { label: labelOf(theme, locale.value), share: percentOf(theme.percent, locale.value), bad: count(theme.bad) }), sentence: true })),
    ],
})));
</script>

<template>
  <CenterRegion :title="word('voices')" :subtitle="word('voicesSubtitle')" :is-empty="() => groups.length === 0" :empty="word('noVoices')">
    <div class="groups">
      <section v-for="one in groups" :key="one.key">
        <h3>{{ isolateFigures(one.title) }}</h3>
        <FactList :facts="one.facts" />
        <ConfidenceNote :confidence="one.confidence" />
      </section>
    </div>
  </CenterRegion>
</template>

<style scoped>
.groups { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: var(--space-4) var(--space-6); align-items: start; }
h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: 500; color: var(--text); }
</style>
