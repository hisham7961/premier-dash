<script setup>
/* One rule of an office: what it is about, whether it forbids or asks for a yes, for which part of the office, brand, activity and data, and whose word it is. */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ policy: { type: Object, required: true } });
defineEmits(['end']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.policy.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const by = (who) => asWritten(who?.name ?? word('nobody'));
const where = computed(() => [
    props.policy.department ? word('department', { name: asWritten(nameOf(props.policy.department, locale.value)) }) : word('everywhere'),
    props.policy.brand ? (nameOf(props.policy.brand, locale.value) ? word('brand', { name: asWritten(nameOf(props.policy.brand, locale.value)) }) : word('aBrand')) : null,
    props.policy.activity ? word('activity', { name: nameOf(props.policy.activity, locale.value) }) : null,
    props.policy.data ? word('data', { data: t(`workforce.gov.classes.${props.policy.data}`) }) : null,
].filter(Boolean));
</script>

<template>
  <li class="rule">
    <div class="rule__words">
      <p class="rule__name"><strong>{{ nameOf(policy.act, locale) }}</strong> <StatusChip v-if="!policy.ended_at" :tone="policy.rule.key === 'forbid' ? 'danger' : 'warning'" :label="nameOf(policy.rule, locale)" /><span v-else>{{ nameOf(policy.rule, locale) }}</span></p>
      <p class="rule__where"><span v-for="one in where" :key="one">{{ one }}</span></p>
      <p><bdi>{{ policy.because }}</bdi></p>
      <p class="rule__who">{{ isolateFigures(word('setBy', { name: by(policy.set_by), day: day(policy.set_at) })) }}</p>
      <p v-if="policy.ended_at" class="rule__who">{{ isolateFigures(word('endedBy', { name: by(policy.ended_by), day: day(policy.ended_at) })) }} <bdi v-if="policy.ended_because">{{ policy.ended_because }}</bdi></p>
    </div>
    <UiButton v-if="policy.may.includes('end')" size="sm" :aria-label="`${word('end')}: ${nameOf(policy.act, locale)}`" @click="$emit('end')">{{ word('end') }}</UiButton>
  </li>
</template>

<style scoped>
.rule { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-4); padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.rule:last-child { border-block-end: 0; }
.rule > button { flex: none; }
.rule__words { min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.rule p { margin: 0; overflow-wrap: anywhere; }
.rule__name { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.rule__where { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); }
.rule__where, .rule__who { font-size: var(--type-1); color: var(--text-muted); }
</style>
