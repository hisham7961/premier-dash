<script setup>
/*
 * What the open version waits for. For somebody whose step it is the button stands on lime; everybody else is told what it waits for and
 * whose it is.
 */
import { computed } from 'vue';
import RefusalNote from '../RefusalNote.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { said } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    path: { type: Object, required: true },
    /** What does each step: `{ [step]: { label, to } }`, or `{ label }` for one the page carries out. */
    acts: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
    busy: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
});
defineEmits(['act']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const next = computed(() => props.path.next);
const act = computed(() => (auth.can(next.value.permission) ? props.acts[next.value.step] ?? null : null));
</script>

<template>
  <Tile v-bind="act ? { rank: 'signal' } : { hue: 'graphite' }" :title="t('legal.law.waitsFor')" :grips="grips" :wide="12">
    <div class="next">
      <p class="next__name">{{ isolateFigures(said(next, locale)) }}</p>
      <p v-if="!act">{{ t(`legal.law.whose.${next.permission.split('.')[1]}`) }}</p>
      <RefusalNote :reasons="refusals" />
    </div>
    <template v-if="act" #foot>
      <UiButton v-if="act.to" variant="primary" :to="act.to">{{ act.label }}</UiButton>
      <UiButton v-else variant="primary" :loading="busy" @click="$emit('act', next.step)">{{ act.label }}</UiButton>
    </template>
  </Tile>
</template>

<style scoped>
.next { container-type: inline-size; display: grid; align-content: start; gap: var(--space-3); max-inline-size: 40rem; font-size: var(--type-1); line-height: var(--leading-body); }
.next p { margin: 0; }
.next .next__name { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: pretty; }
@container (min-width: 440px) { .next .next__name { font-size: var(--type-5); } }
</style>
