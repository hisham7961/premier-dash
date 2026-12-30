<script setup>
/* What was proposed and comes only once somebody turns it on: the sentence of the first, whose hand it needs, and the act where this reader has the right. The others under it by name. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { eachItsWay, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { rhythmOf } from '../../../lib/workforce/ops.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Lines of `GET schedules` that are proposed. */
    proposed: { type: Array, required: true },
    opening: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['act']);

const { t, locale } = useI18n();
const first = computed(() => props.proposed.find(({ may }) => may.includes('turn_on')) ?? props.proposed[0]);
const isTheirs = computed(() => first.value.may.includes('turn_on'));
const others = computed(() => props.proposed.filter((one) => one !== first.value));
const nameOf = (one) => eachItsWay(saidIn(one.names, locale.value));
</script>

<template>
  <Tile v-bind="onSignal(isTheirs)" :title="t('workforce.ops.schedules.toTurnOn')" :grips="grips">
    <div class="turn">
      <p class="turn__name"><OpenableName :to="`/workforce/schedules/${first.id}`"><bdi>{{ nameOf(first) }}</bdi></OpenableName></p>
      <p>{{ isolateFigures(rhythmOf(first, t, locale)) }}<template v-if="first.proposed_by_the_employee">{{ ' ' }}{{ t('workforce.ops.schedules.proposedBy') }}</template></p>
      <ul v-if="others.length > 0"><li v-for="one in others.slice(0, 3)" :key="one.id"><OpenableName :to="`/workforce/schedules/${one.id}`"><bdi>{{ nameOf(one) }}</bdi></OpenableName></li></ul>
      <UiButton v-if="isTheirs" class="turn__act" variant="primary" :loading="opening === `turn_on ${first.id}`" @click="emit('act', 'turn_on', first)">{{ t('workforce.ops.acts.turn_on') }}</UiButton>
    </div>
  </Tile>
</template>

<style scoped>
.turn { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; gap: var(--space-2); }
.turn p, .turn ul { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.turn .turn__name { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.turn__act { margin-block-start: auto; }
</style>
