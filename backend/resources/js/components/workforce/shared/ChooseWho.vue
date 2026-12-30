<script setup>
/*
 * Choose an employee or a colleague: found by name, title or department, chosen with the arrows or a press.
 * Whoever cannot be chosen now stays in the list with the reason, so that nobody looks for them in vain.
 * That somebody works as usual is only heard; another standing is seen.
 */
import { computed, ref, useId } from 'vue';
import SearchField from '../../legal/SearchField.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import StateMark from './StateMark.vue';
import WhoLine from './WhoLine.vue';
import { saidIn } from '../../../lib/bilingual.js';
import { foundBy } from '../../../lib/workforce/people.js';
import { STATES } from '../../../lib/workforce/states.js';
import { useI18n } from '../../../i18n/index.js';
import { useAskedFor } from '../../../composables/useAskedFor.js';

const props = defineProps({
    /** What is being chosen, read aloud with every name: "Who does it". */
    legend: { type: String, required: true },
    /** As `lib/workforce/people.js` describes them, each with its `state`, and `held` (`{ text, text_ar }`) where it cannot be chosen. */
    people: { type: Array, required: true },
    /** The id of whoever is chosen, `d12` or `u7`; with `several` a list of them. */
    modelValue: { type: [String, Array], default: null },
    several: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue']);

const { t, locale } = useI18n();
const id = useId();
const words = ref('');
const being = ref('all');

const isNobody = computed(() => (props.several ? (props.modelValue ?? []).length === 0 : (props.modelValue ?? null) === null));
const box = ref(null);
/** The dialog around it cannot go on without somebody (`ActDialog missing`). */
const { isAsked } = useAskedFor(box, () => true, () => isNobody.value);

const isChosen = (who) => (props.several ? props.modelValue ?? [] : [props.modelValue]).includes(who.id);
function choose(who, on) {
    emit('update:modelValue', !props.several ? who.id : on ? [...(props.modelValue ?? []), who.id] : (props.modelValue ?? []).filter((one) => one !== who.id));
}
const kinds = computed(() => ['all', 'ai', 'human'].map((value) => ({ value, label: t(`workforce.parts.choose.${value}`) })));
const hasBoth = computed(() => ['ai', 'human'].every((one) => props.people.some((who) => who.being === one)));
const found = computed(() => {
    const said = words.value.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);

    return props.people.filter((who) => (being.value === 'all' || who.being === being.value) && said.every((word) => foundBy(who).includes(word)));
});
</script>

<template>
  <fieldset ref="box" class="choose">
    <legend>{{ legend }}</legend>
    <p v-if="isAsked && isNobody" class="choose__asked" role="alert">{{ t('workforce.parts.choose.needed') }}</p>
    <div class="choose__by">
      <SearchField :id="`${id}-find`" v-model="words" :label="t('workforce.parts.choose.find')" placeholder="" />
      <SegmentedTabs v-if="hasBoth" v-model="being" :options="kinds" :aria-label="t('workforce.parts.choose.kind')" />
    </div>
    <p v-if="found.length === 0" class="choose__none" role="status">{{ t(people.length === 0 ? 'workforce.parts.choose.nobody' : 'workforce.parts.choose.noneFound') }}</p>
    <div v-else class="choose__list">
      <label v-for="who in found" :key="who.id" class="choose__one" :class="{ 'choose__one--held': who.held }">
        <input :type="several ? 'checkbox' : 'radio'" :name="id" :value="who.id" :checked="isChosen(who)" :disabled="Boolean(who.held)" @change="choose(who, $event.target.checked)" />
        <WhoLine :who="who" :size="32" plain />
        <span v-if="who.held" class="choose__why">{{ saidIn({ en: who.held.text, ar: who.held.text_ar }, locale) }}</span>
        <StateMark v-else-if="who.state" :class="{ 'sr-only': who.state === 'active' }" :state="who.state" :of="Object.hasOwn(STATES.figure, who.state) ? 'figure' : 'deployment'" />
      </label>
    </div>
  </fieldset>
</template>

<style scoped>
.choose { min-width: 0; margin: 0; padding: 0; border: 0; }
.choose legend { padding: 0; margin-block-end: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.choose__asked { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--danger-text); }
.choose__by { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-end: var(--space-2); }
.choose__by > :first-child { flex: 1 1 200px; }
.choose__list { max-height: 320px; overflow-y: auto; }
.choose__one { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); min-height: 52px; padding: var(--space-2) var(--space-3); border-radius: var(--corner-inner); cursor: pointer; }
.choose__one:hover { background: var(--surface-sunken); }
.choose__one:has(:checked) { background: var(--up); }
.choose__one:has(:focus-visible) { outline: 2px solid var(--signal-ink); outline-offset: -2px; }
.choose__one--held { cursor: default; }
.choose__one input { flex: none; width: 18px; height: 18px; margin: 0; accent-color: var(--brand-ink); }
.choose__one > :nth-child(2) { flex: 1 1 180px; }
.choose__why { flex-basis: 100%; padding-inline-start: var(--space-6); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.choose__none { margin: 0; padding-block: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
</style>
