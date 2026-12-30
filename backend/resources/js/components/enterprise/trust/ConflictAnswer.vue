<script setup>
/*
 * The question of a contradiction beside its two records: three answers, each with what follows from it, and the reason under the one that is
 * chosen. What two answers have in common is said once under both. Answered, the same place says what was answered, by whom, when and why.
 */
import { computed, ref, watch } from 'vue';
import FactList from '../../legal/FactList.vue';
import PlainForm from '../../legal/PlainForm.vue';
import Tile from '../../layout/Tile.vue';
import { formatDateTime } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useUnsaved } from '../../../composables/useUnsaved.js';

const props = defineProps({
    conflict: { type: Object, required: true },
    mayDecide: Boolean,
    /** `({ believed, why }) => Promise` */
    send: { type: Function, required: true },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.trust.${key}`);
const say = (one) => sentenceOf(one, locale.value);
const isOpen = computed(() => props.conflict.ways.length > 0);
/** The answers by what follows from them: what is the same for two of them stands once. */
const groups = computed(() => props.conflict.ways.reduce((found, way) => {
    const says = say(way.says);
    const last = found.at(-1);
    if (last?.says === says) last.ways.push(way);
    else found.push({ says, ways: [way] });

    return found;
}, []));
const chosen = ref(null);
watch(() => props.conflict.lock, () => { chosen.value = null; });
const settled = computed(() => [
    { key: 'why', label: word('why'), value: props.conflict.why, sentence: true }, { key: 'by', label: word('by'), value: props.conflict.decided_by }, { key: 'on', label: word('on'), value: props.conflict.ended_at ? formatDateTime(props.conflict.ended_at, locale.value) : null },
].filter(({ value }) => value));
const form = ref(null);
useUnsaved(() => chosen.value !== null || Boolean(form.value?.changed()));
const why = computed(() => [{ key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true, wide: true }]);
function done() {
    chosen.value = null;
    emit('done');
}
</script>

<template>
  <Tile v-bind="isOpen ? onSignal(mayDecide) : { hue: conflict.believed ? 'teal' : 'graphite' }" class="answer" :title="isOpen ? word('pages.conflict') : say(conflict.state_title)" :wide="12" :grips="grips">
    <template v-if="isOpen">
      <fieldset v-if="mayDecide" class="answer__ways">
        <legend class="sr-only">{{ word('pages.conflict') }}</legend>
        <div v-for="group in groups" :key="group.says" class="answer__group">
          <label v-for="way in group.ways" :key="way.key"><input type="radio" name="believed" :value="way.key" :checked="chosen === way.key" @change="chosen = way.key" /><span>{{ say(way.title) }}</span></label>
          <p>{{ group.says }}</p>
        </div>
      </fieldset>
      <p v-else class="answer__said">{{ word('mayNot') }}</p>
      <PlainForm v-if="chosen" ref="form" class="answer__why" :action="word('keepAnswer')" :fields="why" :said="word('kept')" :send="(typed) => send({ ...typed, believed: chosen })" @done="done">
        <template v-if="chosen === 'counts'" #before-sending><p class="answer__means">{{ word('answerMeans') }}</p></template>
      </PlainForm>
    </template>
    <template v-else>
      <p v-if="conflict.believed_title" class="answer__said">{{ say(conflict.believed_title) }}</p>
      <FactList v-if="settled.length > 0" :facts="settled" />
    </template>
  </Tile>
</template>

<style scoped>
.answer__ways { display: grid; gap: var(--space-4); min-inline-size: 0; margin: var(--space-3) 0 0; padding: 0; border: 0; }
.answer__group label { display: flex; align-items: center; gap: var(--space-3); min-block-size: 40px; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); cursor: pointer; }
.answer__group input { flex: none; inline-size: 20px; block-size: 20px; margin: 0; accent-color: var(--on); }
.answer__group p { margin: var(--space-1) 0 0; padding-inline-start: calc(20px + var(--space-3)); font-size: var(--type-1); line-height: var(--leading-body); }
.answer__why { margin-block-start: var(--space-4); }
.answer__quiet { margin: var(--space-5) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.answer__means { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.answer__said { margin: var(--space-3) 0 var(--space-5); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
</style>
