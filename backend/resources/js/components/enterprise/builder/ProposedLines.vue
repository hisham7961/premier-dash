<script setup>
/*
 * Lines somebody or something proposed, in three kinds: those that wait for a person, those that went in by themselves and were
 * looked at by nobody, and those a person answered. The first two stand under the step they belong to, so that a server and a right
 * are read apart from fields. How sure each is, is three pips and its word; what it was read from stands under the value.
 */
import { computed, ref, watch } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LineRead from './LineRead.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { linesOfValue } from '../../../lib/enterprise/valueLines.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ lines: { type: Array, required: true }, /** For the names of the steps they belong to. */ steps: { type: Array, required: true }, busy: { type: Boolean, default: false }, mayWrite: { type: Boolean, default: false } });
defineEmits(['answer']);
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.builder.lines.${key}`, more);
const say = (one) => sentenceOf(one, locale.value);
const waiting = computed(() => props.lines.filter(({ state }) => state === 'waiting'));
const chosen = ref([]);
watch(() => props.lines, () => { chosen.value = []; });
const all = computed({ get: () => waiting.value.length > 0 && chosen.value.length === waiting.value.length, set: (on) => { chosen.value = on ? waiting.value.map(({ id }) => id) : []; } });
/** In the order of the steps; what belongs to none of them stands last. */
const byStep = (lines) => [...props.steps, null].map((step) => ({ key: step?.key ?? 'none', name: step ? say(step.name) : null, lines: lines.filter((one) => (step ? one.step === step.key : !props.steps.some(({ key }) => key === one.step))) })).filter((one) => one.lines.length > 0);
const written = (value) => linesOfValue(value, locale.value).map(({ key, text }) => (key ? `${key}: ${text}` : text));
const stood = computed(() => props.lines.filter(({ state }) => state === 'stood'));
const settled = computed(() => props.lines.filter(({ state }) => !['waiting', 'stood'].includes(state)).map((one) => ({ key: one.id, name: say(one.where), about: [...written(one.value), say(one.because)], state: say(one.state_label), tone: one.state === 'taken' ? 'positive' : 'neutral' })));
</script>

<template>
  <div class="lines">
    <template v-if="waiting.length > 0">
      <label v-if="mayWrite" class="all"><input v-model="all" type="checkbox" /> {{ word('all') }}</label>
      <section v-for="part in byStep(waiting)" :key="part.key" class="part">
        <h3 v-if="part.name">{{ part.name }}</h3>
        <ul class="waiting">
          <li v-for="one in part.lines" :key="one.id" :class="{ 'is-chosen': chosen.includes(one.id) }">
            <input v-if="mayWrite" :id="`line-${one.id}`" v-model="chosen" type="checkbox" :value="one.id" />
            <LineRead :line="one" :labels="mayWrite ? `line-${one.id}` : null" />
          </li>
        </ul>
      </section>
      <div v-if="mayWrite" :class="['acts', { 'acts--stay': chosen.length > 0 }]">
        <UiButton variant="primary" :loading="busy" :disabled="chosen.length === 0" @click="$emit('answer', { take: chosen, leave: [] })">{{ word('take') }}</UiButton>
        <UiButton :disabled="busy || chosen.length === 0" @click="$emit('answer', { take: [], leave: chosen })">{{ word('leave') }}</UiButton>
      </div>
    </template>
    <section v-if="stood.length > 0" class="stood">
      <h3>{{ isolateFigures(word('stood', { n: stood.length })) }}</h3>
      <p class="quiet">{{ word('stoodSays') }}</p>
      <section v-for="part in byStep(stood)" :key="part.key" class="part">
        <h4 v-if="part.name">{{ part.name }}</h4>
        <ul class="waiting"><li v-for="one in part.lines" :key="one.id"><LineRead :line="one" /></li></ul>
      </section>
      <div v-if="mayWrite" class="acts"><UiButton :disabled="busy" @click="$emit('answer', { take: stood.map(({ id }) => id), leave: [] })">{{ word('right') }}</UiButton></div>
    </section>
    <FoldedPart v-if="settled.length > 0" :label="word('settled', { n: settled.length })"><RowList :rows="settled" bare /></FoldedPart>
  </div>
</template>

<style scoped>
.lines { display: grid; gap: var(--space-5); min-inline-size: 0; }
.part { display: grid; gap: var(--space-2); min-inline-size: 0; }
h3, h4 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.stood h4 { font-size: var(--type-2); }
.waiting { list-style: none; margin: 0; padding: 0; }
.waiting li { display: flex; gap: var(--space-3); padding-block: var(--space-3); border-block-start: 1px solid var(--border); }
.waiting input, .all input { inline-size: 20px; block-size: 20px; margin: 0; flex: none; accent-color: var(--text); }
.all { display: flex; gap: var(--space-3); align-items: center; min-block-size: 32px; font-size: var(--type-2); font-weight: var(--weight-name); }
.quiet { margin: 0; color: var(--text-muted); font-size: var(--type-1); }
.stood { display: grid; gap: var(--space-4); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
/* The answer stays in reach however many lines are read. */
.acts--stay { position: sticky; inset-block-end: 0; padding-block: var(--space-3); background: var(--surface); border-block-start: 1px solid var(--border); }
</style>
