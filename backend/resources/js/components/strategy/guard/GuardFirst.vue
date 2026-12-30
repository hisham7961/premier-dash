<script setup>
/*
 * Where to begin: the one incident the server names first, why, and the way to it; what may follow from it is counted and opens at a press. The
 * others to begin with come after it by name, each with how many hang on it.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { incidentAt } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useGuardAct } from '../../../composables/useGuardAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ beginWith: { type: Array, required: true }, grips: { type: Object, default: () => ({}) } });
const { t, tn, locale } = useI18n();
const { mayPrepare } = useGuardAct();
const word = (key, values) => t(`strategy.guard.guardians.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const first = computed(() => props.beginWith[0]);
const others = computed(() => props.beginWith.slice(1));
</script>

<template>
  <Tile v-bind="onSignal(mayPrepare)" class="begin" :title="word('begin')" :period="t(`strategy.parts.severity.${first.severity}`)" :wide="12" :grips="grips">
    <p class="begin__name">{{ isolateFigures(said(first.title)) }}</p>
    <p>{{ said(first.because_said) }}</p>
    <div class="begin__act"><UiButton size="sm" :variant="mayPrepare ? 'primary' : 'secondary'" :to="incidentAt(first.id)">{{ word('openFirst') }}</UiButton></div>
    <details v-if="first.with.length > 0" class="begin__with">
      <summary>{{ tn('strategy.guard.guardians.withIt', first.with.length) }}</summary>
      <ul><li v-for="one in first.with" :key="one.id"><OpenableName :to="incidentAt(one.id)">{{ isolateFigures(said(one.title)) }}</OpenableName></li></ul>
    </details>
    <div v-if="others.length > 0" class="begin__then">
      <p>{{ word('thenBegin') }}</p>
      <ul>
        <li v-for="one in others" :key="one.id">
          <span><OpenableName :to="incidentAt(one.id)">{{ isolateFigures(said(one.title)) }}</OpenableName><small><strong>{{ t(`strategy.parts.severity.${one.severity}`) }}</strong> {{ said(one.because_said) }}</small></span>
          <details v-if="one.with.length > 0"><summary>{{ tn('strategy.guard.guardians.withIt', one.with.length) }}</summary><ul><li v-for="other in one.with" :key="other.id"><OpenableName :to="incidentAt(other.id)">{{ isolateFigures(said(other.title)) }}</OpenableName></li></ul></details>
        </li>
      </ul>
    </div>
    <p class="begin__note">{{ word('beginNote') }}</p>
  </Tile>
</template>

<style scoped>
.begin p { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.begin .begin__name { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.begin ul { margin: 0; padding: 0; list-style: none; }
.begin summary { width: fit-content; min-height: 44px; padding-block: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-read); cursor: pointer; }
.begin details li { padding-block: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.begin__then { margin-block-start: var(--space-4); }
.begin .begin__then p { margin-block-end: var(--space-1); font-size: var(--type-1); }
.begin__then > ul > li { padding-block: var(--space-2); border-block-start: 1px solid color-mix(in srgb, currentcolor 28%, transparent); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); overflow-wrap: anywhere; }
.begin small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); }
.begin small strong { margin-inline-end: var(--space-1); font-weight: var(--weight-lead); }
.begin .begin__note { margin: auto 0 0; padding-block-start: var(--space-4); font-size: var(--type-1); }
</style>
