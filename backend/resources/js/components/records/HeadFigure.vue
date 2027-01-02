<script setup>
/*
 * A second figure at the end of a register's head: what it is, the figure, and how it moved against the period before.
 *
 *     <HeadFigure :label="t('records.soldThisYear')" :metric="totals.excluding_tax" :movement="comparison.confirmed_orders" />
 *
 * `kind` is that of `FigureText`. What the server did not send is not drawn, so a reader without the figure sees none.
 * What the page draws of the figure stands under it. What an estimate rests on is written out, for the
 * mark beside it says it only to a pointer: among the notes of the register where it stands in one, and under the figure elsewhere.
 */
import { computed, inject, onBeforeUnmount, watch } from 'vue';
import ChangeBadge from '../ChangeBadge.vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import { basesOf } from '../../lib/untold.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const props = defineProps({
    label: { type: String, required: true },
    metric: { type: Object, default: null },
    kind: { type: String, default: 'money' },
    movement: { type: Object, default: null },
});

const restsOn = computed(() => basesOf([{ name: props.label, metric: props.metric }], { t, locale: locale.value }).map(({ why }) => `${props.label}: ${why}`));
const ofRegister = inject('register.rests', null);
if (ofRegister) {
    // Told again only when the words are others: the register draws itself anew for them, and this figure with it.
    watch(() => restsOn.value.join('\n'), () => { ofRegister.value = restsOn.value; }, { immediate: true });
    onBeforeUnmount(() => { ofRegister.value = []; });
}
</script>

<template>
  <div v-if="metric" class="hf">
    <p class="hf__label">{{ label }}</p>
    <p class="hf__figure"><FigureText :metric="metric" :kind="kind" :compact="kind === 'money'" :decimals="kind === 'money' ? 1 : null" reason /></p>
    <ChangeBadge v-if="movement" :percent="movement.percent" :points="movement.points" :direction="movement.direction" :favourable="movement.favourable" show-label />
    <NoteLine v-if="!ofRegister && restsOn.length" :notes="restsOn" />
    <slot />
  </div>
</template>

<style scoped>
.hf__label { margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.hf__figure { margin: var(--space-1) 0 var(--space-2); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.hf__figure :deep(.fig__code) { font-size: var(--type-1); }
@media (max-width: 1239px) { .hf__figure { font-size: var(--type-5); } }
</style>
