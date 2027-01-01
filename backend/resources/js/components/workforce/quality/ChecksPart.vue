<script setup>
/* The checks a result under review went through, a dot each, at the foot of that result while a verdict is awaited and first of what is told of the review once it is given, with the one act there is for those that do not hold. */
import { computed } from 'vue';
import CheckRows from '../shared/CheckRows.vue';
import DotCount from '../../layout/DotCount.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    review: { type: Object, required: true },
    /** Nothing else fills the result: the checks that hold are read by name. */
    named: Boolean,
});
defineEmits(['set-aside']);

const { t } = useI18n();
const aside = computed(() => props.review.set_aside?.checks.map(({ key }) => key) ?? []);
const checked = computed(() => props.review.checks.filter(({ state }) => state.code !== 'not_applicable'));
const held = computed(() => checked.value.filter(({ state }) => state.code !== 'failed').length);
</script>

<template>
  <section class="tested" :aria-label="t('workforce.quality.checks.title')">
    <h3>{{ t('workforce.quality.checks.title') }}</h3>
    <DotCount v-if="checked.length > 0" :count="held" :of="checked.length" hue="teal" />
    <CheckRows :checks="review.checks" :aside="aside" :named="named" />
    <div v-if="review.may.includes('set_aside')"><UiButton size="sm" @click="$emit('set-aside')">{{ t('workforce.quality.review.asideAct') }}</UiButton></div>
  </section>
</template>

<style scoped>
.tested { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.tested:not(:first-child) { margin-block-start: var(--space-5); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.tested h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); }
</style>
