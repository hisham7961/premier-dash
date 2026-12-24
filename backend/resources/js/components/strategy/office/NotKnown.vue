<script setup>
/* What a brief could not say anything of, with why: silent, failed, or its lines not drawn. It is no sign that nothing happened. */
import { computed } from 'vue';
import SaidLines from '../SaidLines.vue';
import { formatList } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ silent, silent_without_a_name, failed, failed_without_a_name, lines_failed }`, and in a meeting `{ lines_with_gaps, sources }` */
    notKnown: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.office.brief.${key}`, values);
const named = (names) => formatList(names.map((one) => sentenceOf(one, locale.value)), locale.value);
const lines = computed(() => {
    const { silent, silent_without_a_name: silentMore, failed, failed_without_a_name: failedMore, lines_failed: noLines, lines_with_gaps: gaps = [], sources = [] } = props.notKnown;
    const said = [
        silent.length > 0 ? word('silent', { names: named(silent) }) : null, silentMore > 0 ? tn('strategy.office.brief.silentMore', silentMore) : null,
        failed.length > 0 ? word('failed', { names: named(failed) }) : null, failedMore > 0 ? tn('strategy.office.brief.failedMore', failedMore) : null,
        noLines ? word('linesFailed') : null,
    ].filter(Boolean);
    const missing = [
        gaps.length > 0 ? word('gapsIn', { names: named(gaps) }) : null,
        ...sources.map((one) => word('sourceNotRead', { name: sentenceOf(one.name, locale.value), state: sentenceOf(one.state_said, locale.value) })),
    ].filter(Boolean);

    return said.length > 0 ? [...missing, ...said, word('notMeans')] : missing;
});
</script>

<template>
  <SaidLines :said="lines" :title="word('notKnown')" />
</template>
