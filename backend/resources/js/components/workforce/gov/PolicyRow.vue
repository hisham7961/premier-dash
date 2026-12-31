<script setup>
/* One rule of an office: what it is about, whether it forbids or asks for a yes, for which part of the office, brand, activity and data, and whose word it is. */
import { computed } from 'vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { markOfRule, nameOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    policy: { type: Object, required: true },
    /** What is said once under all of them: that they hold in the whole office, and whose word they are. */
    once: { type: Object, default: () => ({ where: false, who: false }) },
});
defineEmits(['end']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.policy.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const by = (who) => asWritten(who?.name ?? word('nobody'));
const where = computed(() => inOneLine([
    props.policy.department ? word('department', { name: asWritten(nameOf(props.policy.department, locale.value)) }) : props.once.where ? null : word('everywhere'),
    props.policy.brand ? (nameOf(props.policy.brand, locale.value) ? word('brand', { name: asWritten(nameOf(props.policy.brand, locale.value)) }) : word('aBrand')) : null,
    props.policy.activity ? word('activity', { name: nameOf(props.policy.activity, locale.value) }) : null,
    props.policy.data ? word('data', { data: t(`workforce.gov.classes.${props.policy.data}`) }) : null,
], locale.value));
</script>

<template>
  <li :id="`rule-${policy.id}`" class="rule" tabindex="-1">
    <UiIcon class="rule__mark" :name="markOfRule(policy.rule)" :size="20" />
    <div class="rule__words">
      <p class="rule__name">{{ nameOf(policy.act, locale) }}</p>
      <p><b>{{ nameOf(policy.rule, locale) }}</b><span v-if="where">{{ where }}</span></p>
      <p class="rule__why"><bdi>{{ policy.because }}</bdi></p>
      <p v-if="!once.who" class="rule__who">{{ isolateFigures(word('setBy', { name: by(policy.set_by), day: day(policy.set_at) })) }}</p>
      <p v-if="policy.ended_at" class="rule__who">{{ isolateFigures(word('endedBy', { name: by(policy.ended_by), day: day(policy.ended_at) })) }} <bdi v-if="policy.ended_because">{{ policy.ended_because }}</bdi></p>
    </div>
    <UiButton v-if="policy.may.includes('end')" size="sm" variant="ghost" :aria-label="`${word('end')}: ${nameOf(policy.act, locale)}`" @click="$emit('end')">{{ word('end') }}</UiButton>
  </li>
</template>

<style scoped>
.rule { display: grid; grid-template-columns: 20px minmax(0, 1fr) auto; align-items: start; gap: 0 var(--space-3); padding: var(--space-2) 0; outline-offset: var(--space-1); }
.rule__mark { margin-block-start: var(--space-1); }
.rule__words { min-inline-size: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.rule p { margin: 0; overflow-wrap: anywhere; }
.rule b { font-weight: var(--weight-name); }
.rule b + span { margin-inline-start: var(--space-3); }
.rule .rule__name { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
</style>
