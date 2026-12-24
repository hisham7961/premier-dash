<script setup>
/* A list that opens narrowed found nothing, and its own opening hides something: how many, and the way there. */
import { computed } from 'vue';
import NothingYet from './NothingYet.vue';
import UiButton from '../UiButton.vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** What `useLegalList` or `useStrategyList` gave, told what it `opens` with. */
    list: { type: Object, required: true },
    /** That opening, as the list's own filter calls it. */
    opensWith: { type: String, required: true },
});

const { locale, t, tn } = useI18n();
const text = computed(() => tn('legal.view.hidden', props.list.hidden.value, { n: formatNumber(props.list.hidden.value, { locale: locale.value }), opens: props.opensWith }));
</script>

<template>
  <NothingYet :text="text"><UiButton size="sm" @click="list.showHidden()">{{ t('legal.view.showHidden') }}</UiButton></NothingYet>
</template>
