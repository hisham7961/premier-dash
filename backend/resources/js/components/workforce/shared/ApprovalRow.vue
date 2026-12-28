<script setup>
/*
 * One request for approval in a line: what is asked, by whom and for whom, what it costs, until when it can
 * be decided and why it is not the reader's. It is read and decided in one place, which `open` leads to, or
 * on the page of another center at `to`; the row decides nothing.
 */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from './StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from './WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ id, title, title_ar, status, by, on_behalf_of, risk, amount, currency, asked_at, expires_at, may_decide }`; `risk` is `routine|moderate|sensitive`. Where they are known `kind` names what sort of request it is, `why_not` why it is not theirs, and `to` the page it is decided on instead. */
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
      <p v-if="approval.kind" class="ask__about"><bdi>{{ approval.kind }}</bdi></p>
      <p class="ask__about">
        <StateMark of="approval" :state="approval.status" />
        <span v-if="['routine', 'moderate', 'sensitive'].includes(approval.risk)">{{ t(`workforce.parts.risk.${approval.risk}`) }}</span>
        <MoneyText v-if="approval.amount != null" :value="approval.amount" :currency="approval.currency" />
      </p>
      <p class="ask__about"><span v-for="one in says" :key="one">{{ isolateFigures(one) }}</span></p>
      <p v-if="approval.why_not" class="ask__not">{{ isolateFigures(approval.why_not) }}</p>
    </div>
    <WhoLine :who="approval.by ?? null" :size="32" />
    <OpenableLink v-if="approval.to" class="ask__way" :to="approval.to">{{ t('workforce.parts.approval.ownPage') }}<span class="sr-only">: {{ title }}</span></OpenableLink>
    <UiButton v-else size="sm" :variant="isOpen && approval.may_decide ? 'primary' : 'secondary'" :aria-label="`${t(isOpen && approval.may_decide ? 'workforce.parts.approval.decide' : 'workforce.parts.approval.read')}: ${title}`" @click="$emit('open', approval.id)">
      {{ t(isOpen && approval.may_decide ? 'workforce.parts.approval.decide' : 'workforce.parts.approval.read') }}
    </UiButton>
  </li>
</template>

<style scoped>
.ask { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: var(--space-2) var(--space-4); padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.ask:last-child { border-block-end: 0; }
.ask p { margin: 0; }
.ask__title { font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.ask .ask__not { margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.ask__way { display: inline-flex; align-items: center; min-height: 36px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.ask__about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (min-width: 760px) { .ask { grid-template-columns: minmax(0, 1fr) minmax(180px, 260px) auto; align-items: center; } }
</style>
