<script setup>
/*
 * What would become of each operation if it were tried now: a line for each, that all run at one gate.
 *
 * Lines that end alike under the same policy run together, and their answer is said once at the end of them, so that the one that
 * ends otherwise is seen. How an answer was reached is each line's own and is asked for on it.
 *
 * What already waits stands in the queue before the gate, a bead for each, and a bead opens the operation it stands for. Words beside
 * the line say the same, so that nothing here is read from a colour alone.
 */
import { computed } from 'vue';
import GateLine from '../../marks/GateLine.vue';
import { useI18n } from '../../../i18n/index.js';
import { useGuardrailWords } from '../../../composables/useGuardrailWords.js';

const props = defineProps({
    /** `{ id, name, says: [], effect, policy?: { id, title } | null, explains?, waiting?: [{ id, name }] }` */
    lanes: { type: Array, required: true },
});
const emit = defineEmits(['why']);

const { t } = useI18n();
const { word } = useGuardrailWords();
/** So many beads fit before the gate; the number of the lead counts the rest. */
const FIT = 6;
const bundles = computed(() => [...Map.groupBy(props.lanes, ({ effect, policy }) => `${effect} ${policy === undefined ? '' : policy?.id ?? 'none'}`)].map(([key, lanes]) => ({ key, lanes, effect: lanes[0].effect, policy: lanes[0].policy })));
</script>

<template>
  <ul class="lanes">
    <li v-for="bundle in bundles" :key="bundle.key" class="bundle" :style="{ '--lines': bundle.lanes.length }">
      <ul>
        <li v-for="lane in bundle.lanes" :key="lane.id" class="lane" :class="{ 'lane--mute': !lane.explains }">
          <p class="lane__name"><b>{{ lane.name }}</b><span v-for="line in lane.says" :key="line"><bdi>{{ line }}</bdi></span></p>
          <GateLine :effect="lane.effect" class="lane__track">
            <template v-if="lane.waiting?.length > 0" #default>
              <router-link v-for="one in lane.waiting.slice(0, FIT)" :key="one.id" class="lane__bead" :to="{ name: 'legal.guardrail-decision', params: { decision: one.id } }" :title="one.name"><span class="sr-only">{{ one.name }}</span></router-link>
            </template>
          </GateLine>
          <span class="sr-only">{{ word('would', lane.effect) }}</span>
          <button v-if="lane.explains" type="button" class="lane__why" @click="emit('why', lane.id)">{{ t('legal.guardrail.whyButton') }}</button>
        </li>
      </ul>
      <div class="bundle__end" :class="`bundle__end--${bundle.effect}`">
        <p aria-hidden="true">{{ word('would', bundle.effect) }}</p>
        <router-link v-if="bundle.policy" :to="{ name: 'legal.guardrail-policy', params: { policy: bundle.policy.id } }"><bdi>{{ bundle.policy.title }}</bdi></router-link>
        <span v-else-if="bundle.policy === null">{{ t('legal.guardrail.noPolicy') }}</span>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.lanes, .bundle ul { margin: 0; padding: 0; list-style: none; }
/* They fill the piece they stand in, each bundle by the number of its lines. */
.lanes { container-type: inline-size; flex: 1 1 auto; display: flex; flex-direction: column; font-size: var(--type-1); line-height: var(--leading-body); }
.bundle { flex: var(--lines) 1 auto; display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 13rem); align-items: center; column-gap: var(--space-4); }
.bundle > ul { align-self: stretch; display: grid; grid-auto-rows: 1fr; }
.lane { display: grid; grid-template-columns: minmax(0, 14rem) minmax(5rem, 1fr) auto; align-items: center; column-gap: var(--space-4); min-block-size: 56px; }
.lane--mute { grid-template-columns: minmax(0, 14rem) minmax(5rem, 1fr); }
.lane__name { margin: 0; padding-block: var(--space-1); }
.lane__name b { display: block; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.lane__name span { display: block; color: var(--text-2); overflow-wrap: anywhere; }

.lane__bead { display: grid; place-items: center; inline-size: 26px; block-size: 44px; }
.lane__bead::before { content: ''; box-sizing: border-box; inline-size: 20px; block-size: 20px; border: 3px solid var(--surface); border-radius: 50%; background: var(--text); transition: transform var(--time-quick) var(--spring); }
.lane__bead:hover::before, .lane__bead:focus-visible::before { transform: scale(1.3); }

.lane__why { min-block-size: 44px; padding: 0; border: 0; background: none; font: inherit; font-weight: var(--weight-word); color: var(--text-2); text-decoration: underline; text-underline-offset: 4px; cursor: pointer; }
.lane__why:hover, .bundle__end a:hover { color: var(--text); }

/* The answer stands at the end of all the lines it is of, and its edge holds them together. */
.bundle__end { --hue: var(--teal); align-self: stretch; display: grid; align-content: center; gap: var(--space-1); margin-block: var(--space-2); padding-inline-start: var(--space-4); border-inline-start: 3px solid var(--hue); color: var(--text-2); overflow-wrap: anywhere; }
.bundle__end--warned { --hue: var(--amber); }
.bundle__end--held { --hue: var(--orchid); }
.bundle__end--blocked { --hue: var(--coral); }
.bundle__end p { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.bundle__end a { color: inherit; text-decoration: none; }
.bundle__end a:hover { text-decoration: underline; text-underline-offset: 4px; }
@container (max-width: 620px) {
    .bundle { grid-template-columns: minmax(0, 1fr); }
    .bundle + .bundle { margin-block-start: var(--space-4); }
    .lane { grid-template-columns: minmax(0, 1.5fr) minmax(4rem, 1fr) auto; column-gap: var(--space-3); }
    .lane--mute { grid-template-columns: minmax(0, 1.5fr) minmax(4rem, 1fr); }
    .bundle__end { padding-block: var(--space-1); }
    .bundle__end a { display: flex; align-items: center; min-block-size: 44px; }
}
</style>
