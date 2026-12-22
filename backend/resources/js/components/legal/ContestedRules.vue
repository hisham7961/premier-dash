<script setup>
/*
 * Two approved versions of one rule claiming the same dates: named, because nothing is worked out
 * from the rule until one of them is withdrawn or replaced.
 */
import AlertBanner from '../AlertBanner.vue';
import { useI18n } from '../../i18n/index.js';
import { formatList } from '../../lib/format.js';

defineProps({
    /** `rules_ambiguous` as the server sends it. */
    rules: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
</script>

<template>
  <AlertBanner
    v-if="rules.length > 0"
    :title="t('legal.tax.contested', { rules: formatList(rules.map((rule) => rule.rule_key), locale) })"
    :body="t('legal.tax.contestedBody')"
  />
</template>
