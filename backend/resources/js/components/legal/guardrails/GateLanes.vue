<script setup>
/*
 * What would become of each operation if it were tried now: a line for each, that all run at one gate.
 *
 * What already waits stands in the queue before the gate, a bead for each, and a bead opens the operation it stands for. Words beside
 * the line say the same, so that nothing here is read from a colour alone.
 */
import GateLine from '../../marks/GateLine.vue';
import { useI18n } from '../../../i18n/index.js';
import { useGuardrailWords } from '../../../composables/useGuardrailWords.js';

defineProps({
    /** `{ id, name, says: [], effect, policy?: { id, title } | null, explains?, waiting?: [{ id, name }] }` */
    lanes: { type: Array, required: true },
});
const emit = defineEmits(['why']);

const { t } = useI18n();
const { word } = useGuardrailWords();
/** So many beads fit before the gate; the number of the lead counts the rest. */
const FIT = 6;
</script>

<template>
  <ul class="lanes">
    <li v-for="lane in lanes" :key="lane.id" class="lane">
      <p class="lane__name"><b>{{ lane.name }}</b><span v-for="line in lane.says" :key="line"><bdi>{{ line }}</bdi></span></p>
      <GateLine :effect="lane.effect" class="lane__track">
        <template v-if="lane.waiting?.length > 0" #default>
          <router-link v-for="one in lane.waiting.slice(0, FIT)" :key="one.id" class="lane__bead" :to="{ name: 'legal.guardrail-decision', params: { decision: one.id } }" :title="one.name"><span class="sr-only">{{ one.name }}</span></router-link>
        </template>
      </GateLine>
      <div class="lane__end">
        <p class="lane__word"><span>{{ word('would', lane.effect) }}</span><button v-if="lane.explains" type="button" class="lane__why" @click="emit('why', lane.id)">{{ t('legal.guardrail.whyButton') }}</button></p>
        <router-link v-if="lane.policy" :to="{ name: 'legal.guardrail-policy', params: { policy: lane.policy.id } }" class="lane__policy"><bdi>{{ lane.policy.title }}</bdi></router-link>
        <span v-else-if="lane.policy === null" class="lane__policy">{{ t('legal.guardrail.noPolicy') }}</span>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.lanes { container-type: inline-size; display: grid; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.lane { display: grid; grid-template-columns: minmax(0, 11rem) minmax(5rem, 1fr) minmax(0, 16rem); align-items: center; column-gap: var(--space-4); min-block-size: 72px; }
.lane__name, .lane__word { margin: 0; }
.lane__name b { display: block; font-size: var(--type-2); font-weight: var(--weight-name); }
.lane__name span, .lane__policy { display: block; color: var(--text-2); overflow-wrap: anywhere; }

.lane__bead { display: grid; place-items: center; inline-size: 26px; block-size: 44px; }
.lane__bead::before { content: ''; box-sizing: border-box; inline-size: 20px; block-size: 20px; border: 3px solid var(--surface); border-radius: 50%; background: var(--text); transition: transform var(--time-quick) var(--spring); }
.lane__bead:hover::before, .lane__bead:focus-visible::before { transform: scale(1.3); }

.lane__word { display: flex; flex-wrap: wrap; align-items: center; column-gap: var(--space-3); font-weight: var(--weight-name); }
.lane__why { min-block-size: 32px; padding: 0; border: 0; background: none; font: inherit; font-weight: var(--weight-word); color: var(--text-2); text-decoration: underline; text-underline-offset: 4px; cursor: pointer; }
.lane__why:hover, a.lane__policy:hover { color: var(--text); }
a.lane__policy { text-decoration: none; }
a.lane__policy:hover { text-decoration: underline; text-underline-offset: 4px; }
@container (max-width: 560px) {
    .lane { grid-template-columns: minmax(0, 1fr); padding-block: var(--space-3); }
    .lane__track { --at: 82%; min-block-size: 36px; }
    .lane__why { min-block-size: 44px; }
    a.lane__policy { display: flex; align-items: center; min-block-size: 44px; }
}
</style>
