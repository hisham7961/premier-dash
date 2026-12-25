<script setup>
/*
 * One request for approval in a line: what is asked, by whom and for whom, what it costs and until when it
 * can be decided. It is read and decided in one place, which `open` leads to; the row decides nothing.
 */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import StateMark from './StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from './WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ id, title, title_ar, status, by, on_behalf_of, risk, amount, currency, asked_at, expires_at, may_decide }`; `risk` is `routine|moderate|sensitive`. */
    approval: { type: Object, required: true },
});
/** Read it, or decide it: with the number of the request, for `ApprovalDialog`. */
defineEmits(['open']);

const { t, locale } = useI18n();
const title = computed(() => inLocale(props.approval, 'title', locale.value));
const isOpen = computed(() => props.approval.status === 'pending');
const when = (value) => formatDateTime(value, locale.value);
const says = computed(() => [
    props.approval.on_behalf_of && t('workforce.parts.approval.behalf', { name: asWritten(props.approval.on_behalf_of) }),
    props.approval.asked_at && t('workforce.parts.approval.asked', { when: when(props.approval.asked_at) }),
    isOpen.value && props.approval.expires_at && t('workforce.parts.approval.until', { when: when(props.approval.expires_at) }),
].filter(Boolean));
</script>

<template>
  <li class="ask">
    <div class="ask__what">
      <p class="ask__title" dir="auto">{{ title }}</p>
      <p class="ask__about">
        <StateMark of="approval" :state="approval.status" />
        <span v-if="['routine', 'moderate', 'sensitive'].includes(approval.risk)">{{ t(`workforce.parts.risk.${approval.risk}`) }}</span>
        <MoneyText v-if="approval.amount != null" :value="approval.amount" :currency="approval.currency" />
      </p>
      <p class="ask__about"><span v-for="one in says" :key="one">{{ isolateFigures(one) }}</span></p>
    </div>
    <WhoLine :who="approval.by ?? null" :size="32" />
    <UiButton size="sm" :variant="isOpen && approval.may_decide ? 'primary' : 'secondary'" :aria-label="`${t(isOpen && approval.may_decide ? 'workforce.parts.approval.decide' : 'workforce.parts.approval.read')}: ${title}`" @click="$emit('open', approval.id)">
      {{ t(isOpen && approval.may_decide ? 'workforce.parts.approval.decide' : 'workforce.parts.approval.read') }}
    </UiButton>
  </li>
</template>

<style scoped>
.ask { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: 10px 20px; padding: 12px 0; border-block-end: 1px solid var(--border); }
.ask:last-child { border-block-end: 0; }
.ask p { margin: 0; }
.ask__title { font-size: 14.5px; line-height: 1.6; font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
.ask__about { display: flex; flex-wrap: wrap; align-items: center; gap: 2px 12px; font-size: 13px; line-height: 1.6; color: var(--text-muted); }
@media (min-width: 760px) { .ask { grid-template-columns: minmax(0, 1fr) minmax(180px, 260px) auto; align-items: center; } }
</style>
