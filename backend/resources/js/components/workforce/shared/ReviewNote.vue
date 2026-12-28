<script setup>
/* What a review said of a result: the verdict, by whom and when, and what was found. Not looked at is said, and is no verdict. */
import { computed } from 'vue';
import SaidLines from '../../strategy/SaidLines.vue';
import SinceWhen from './SinceWhen.vue';
import StateMark from './StateMark.vue';
import WhoLine from './WhoLine.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ verdict: 'passed'|'changes'|'rejected'|'escalated', by, kind: 'checks'|'person'|'qualified', at, said }`, or null where nobody has looked. */
    review: { type: Object, default: null },
});

const { t } = useI18n();
const kind = computed(() => (['checks', 'person', 'qualified'].includes(props.review?.kind) ? t(`workforce.parts.review.${props.review.kind}`) : null));
</script>

<template>
  <div class="review">
    <p class="review__head"><StateMark of="verdict" :state="review?.verdict ?? 'none'" /><span v-if="kind">{{ kind }}</span><SinceWhen v-if="review?.at" :on="review.at" /></p>
    <WhoLine v-if="review?.by" :who="review.by" :size="28" />
    <SaidLines v-if="review?.said?.length" :said="review.said" />
  </div>
</template>

<style scoped>
.review { display: grid; gap: var(--space-2); justify-items: start; }
.review__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
