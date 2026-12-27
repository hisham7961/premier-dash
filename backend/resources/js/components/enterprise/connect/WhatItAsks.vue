<script setup>
/* What a provider asks before it can be read, in its own words: where the right is given, which boxes are ticked, and which never. */
import { computed } from 'vue';
import CopyButton from '../../CopyButton.vue';
import FactList from '../../legal/FactList.vue';
import { inLanguage } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    connector: { type: Object, required: true },
    /** What stands beside it in the same list, as FactList takes it. */
    besides: { type: Array, default: () => [] },
    /** Beside the form that asks for them what will be asked for is not said again. */
    withNeeds: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.center.provider.${key}`);
const connect = computed(() => props.connector.connect);
const facts = computed(() => [
    { key: 'how', label: word('how'), value: inLanguage(locale.value, connect.value.how, connect.value.how_ar), sentence: true },
    { key: 'tick', label: word('tick'), value: connect.value.reads.length > 0 ? connect.value.reads.join(', ') : null, mono: true },
    { key: 'never', label: word('never'), value: inLanguage(locale.value, connect.value.wide, connect.value.wide_ar) ?? word('neverAll'), sentence: true },
    ...(props.withNeeds ? [{ key: 'needs', label: word('needs'), value: [...connect.value.settings, ...connect.value.secrets].map((one) => inLanguage(locale.value, one.name, one.name_ar)).join(locale.value === 'ar' ? '، ' : ', ') || null, sentence: true }] : []),
    ...props.besides,
]);
</script>

<template>
  <div class="asks">
    <FactList :facts="facts" />
    <div v-if="connect.way_back" class="back">
      <p>{{ t('enterprise.center.steps.wayBack') }}</p>
      <p class="back__at"><code dir="ltr">{{ connect.way_back }}</code><CopyButton :text="connect.way_back" :label="t('enterprise.center.copy')" :copied="t('enterprise.center.copied')" /></p>
    </div>
  </div>
</template>

<style scoped>
.asks { display: grid; gap: 14px; }
.back { padding: 12px 14px; font-size: 14px; background: var(--surface-sunken); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.back p { margin: 0; }
.back__at { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin-block-start: 6px !important; }
code { font-size: 13px; overflow-wrap: anywhere; }
</style>
