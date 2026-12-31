<script setup>
/* What is lent to the employees of an office for a time, those that wait for an answer first. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import GrantRow from './GrantRow.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ grants: { type: Array, required: true }, may: { type: Boolean, default: false }, opening: { type: Boolean, default: false }, grips: { type: Object, default: () => ({}) } });
defineEmits(['ask', 'withdraw', 'take-back']);
const { t, tn } = useI18n();
const word = (key) => t(`workforce.gov.governance.${key}`);
/** More than these wait behind one line. */
const IN_SIGHT = 2;
const all = computed(() => (props.grants.length > IN_SIGHT + 1 ? [props.grants.slice(0, IN_SIGHT), props.grants.slice(IN_SIGHT)] : [props.grants, []]));
</script>

<template>
  <Tile :hue="grants.length > 0 ? 'orchid' : null" :title="word('grants')" :grips="grips">
    <template #acts><UiButton v-if="may" size="sm" :variant="grants.length > 0 ? 'primary' : 'secondary'" :loading="opening" @click="$emit('ask')">{{ word('askGrant') }}</UiButton></template>
    <div class="lends">
      <p v-if="grants.length === 0" class="lends__none">{{ word('grantsNone') }}</p>
      <ul v-else><GrantRow v-for="one in all[0]" :key="one.id" :grant="one" @withdraw="$emit('withdraw', one)" @take-back="$emit('take-back', one)" /></ul>
      <FoldedPart v-if="all[1].length > 0" :label="tn('workforce.gov.grant.more', all[1].length)"><ul><GrantRow v-for="one in all[1]" :key="one.id" :grant="one" @withdraw="$emit('withdraw', one)" @take-back="$emit('take-back', one)" /></ul></FoldedPart>
      <p>{{ word('grantsNote') }}</p>
    </div>
  </Tile>
</template>

<style scoped>
.lends { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.lends p, .lends ul { margin: 0; padding: 0; list-style: none; }
.lends ul { display: grid; gap: var(--space-4); inline-size: 100%; }
.lends .lends__none { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
</style>
