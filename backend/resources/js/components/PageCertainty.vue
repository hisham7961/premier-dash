<script setup>
/*
 * How sure text recognition was of a file's words: at a glance, and page by page behind that.
 *
 * Which pages to compare with the file first is said in the sentences the server sends beside it.
 */
import { computed } from 'vue';
import FoldedPart from './legal/FoldedPart.vue';
import { formatNumber } from '../lib/format.js';
import { formatPercent } from '../lib/money.js';
import { isolateFigures } from './figureText.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** `{ pages: [{ page, words, confidence, finished }] }`, the confidence out of a hundred. */
    recognition: { type: Object, required: true },
});

const { t, locale } = useI18n();
const percent = (confidence) => formatPercent(confidence, { locale: locale.value, decimals: 0 });

const pages = computed(() => props.recognition.pages);
const said = computed(() => {
    const sure = pages.value.filter(({ words, confidence }) => words && confidence !== null).map(({ confidence }) => confidence);
    if (sure.length === 0) return null;

    const [low, high] = [Math.min(...sure), Math.max(...sure)].map(percent);

    return low === high ? t('recognition.certainty', { percent: low }) : t('recognition.range', { low, high });
});

function onPage({ page, words, confidence, finished }) {
    if (!finished) return 'recognition.notThrough';

    return words && confidence !== null ? percent(confidence) : 'recognition.noWords';
}
const lines = computed(() => pages.value.map((page) => {
    const told = onPage(page);

    return { key: page.page, said: t('recognition.page', { n: formatNumber(page.page, { locale: locale.value }), said: told.startsWith('recognition.') ? t(told) : told }) };
}));
</script>

<template>
  <div v-if="said" class="sure">
    <p v-if="lines.length === 1">{{ isolateFigures(said) }}</p>
    <FoldedPart v-else :label="said">
      <ul>
        <li v-for="line in lines" :key="line.key">{{ isolateFigures(line.said) }}</li>
      </ul>
    </FoldedPart>
  </div>
</template>

<style scoped>
.sure { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); font-variant-numeric: tabular-nums; }
.sure p { margin: 0; }
.sure ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(8rem, 1fr)); gap: 0 var(--space-4); margin: 0; padding: 0; list-style: none; }
</style>
