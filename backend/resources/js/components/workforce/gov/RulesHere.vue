<script setup>
/* The rules of an office, each with what it narrows and why. What all of them share, the whole office and whose word they are, stands once under them. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import PolicyRow from './PolicyRow.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { amidLine, asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ policies: { type: Array, required: true }, may: { type: Boolean, default: false }, opening: { type: Boolean, default: false }, grips: { type: Object, default: () => ({}) } });
/** The act that is pointed at, here or on its step. */
const near = defineModel('near', { type: String, default: null });
defineEmits(['add', 'end']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.${key}`, values);
/** More than these wait behind one line. */
const IN_SIGHT = 3;
const all = computed(() => (props.policies.length > IN_SIGHT + 1 ? [props.policies.slice(0, IN_SIGHT), props.policies.slice(IN_SIGHT)] : [props.policies, []]));
const setBy = ({ set_by: who, set_at: at }) => word('policy.setBy', { name: asWritten(who?.name ?? word('policy.nobody')), day: formatDate(at, locale.value) });
const once = computed(() => ({
    where: props.policies.length > 1 && props.policies.every(({ department }) => !department),
    who: props.policies.length > 1 && new Set(props.policies.map(setBy)).size === 1,
}));
const shared = computed(() => inOneLine([once.value.where && word('policy.everywhere'), once.value.who && (once.value.where ? amidLine : String)(setBy(props.policies[0]))], locale.value));
</script>

<template>
  <Tile :hue="policies.length > 0 ? 'amber' : null" :title="word('governance.policies')" :grips="grips">
    <template #acts><UiButton v-if="may" size="sm" :variant="policies.length > 0 ? 'primary' : 'secondary'" :loading="opening" @click="$emit('add')">{{ word('governance.setPolicy') }}</UiButton></template>
    <div class="rules" @mouseleave="near = null">
      <p v-if="policies.length === 0" class="rules__none">{{ word('governance.policiesNone') }}</p>
      <ul v-else><PolicyRow v-for="one in all[0]" :key="one.id" :policy="one" :once="once" :class="{ 'is-near': near === one.act.key }" @mouseenter="near = one.act.key" @end="$emit('end', one)" /></ul>
      <FoldedPart v-if="all[1].length > 0" :label="tn('workforce.gov.policy.more', all[1].length)"><ul><PolicyRow v-for="one in all[1]" :key="one.id" :policy="one" :once="once" @end="$emit('end', one)" /></ul></FoldedPart>
      <p v-if="shared">{{ isolateFigures(shared) }}</p>
      <p>{{ word('governance.policiesNote') }}</p>
    </div>
  </Tile>
</template>

<style scoped>
.rules { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.rules p, .rules ul { margin: 0; padding: 0; list-style: none; }
.rules ul { inline-size: 100%; }
.rules .rules__none { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.rules .is-near :deep(.rule__name) { text-decoration: underline; text-underline-offset: var(--space-1); }
</style>
