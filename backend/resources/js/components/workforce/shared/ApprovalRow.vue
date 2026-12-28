<script setup>
/*
 * One request for approval in a line: what is asked, by whom and for whom, what it costs, until when it can
 * be decided and why it is not the reader's. It is read and decided in one place, which `open` leads to, or
 * on the page of another center at `to`; the row decides nothing.
 */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OneLine from './OneLine.vue';
import StateMark from './StateMark.vue';
import UiButton from '../../UiButton.vue';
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
  <OneLine :who="approval.by ?? null" :name="title">
    <template #under>
      <span v-if="approval.kind"><bdi>{{ approval.kind }}</bdi></span>
      <span><bdi>{{ approval.by ? inLocale(approval.by, 'name', locale) : t('workforce.parts.nobody') }}</bdi></span>
      <span v-for="one in says" :key="one">{{ isolateFigures(one) }}</span>
      <p v-if="approval.why_not" class="not">{{ isolateFigures(approval.why_not) }}</p>
    </template>
    <template #end>
      <span v-if="['routine', 'moderate', 'sensitive'].includes(approval.risk)" :class="{ risk: approval.risk === 'sensitive' }">{{ t(`workforce.parts.risk.${approval.risk}`) }}</span>
      <MoneyText v-if="approval.amount != null" class="amount" :value="approval.amount" :currency="approval.currency" />
      <StateMark v-if="!isOpen" of="approval" :state="approval.status" />
    </template>
    <template #acts>
      <OpenableLink v-if="approval.to" class="way" :to="approval.to">{{ t('workforce.parts.approval.ownPage') }}<span class="sr-only">: {{ title }}</span></OpenableLink>
      <UiButton v-else size="sm" :aria-label="`${t(isOpen && approval.may_decide ? 'workforce.parts.approval.decide' : 'workforce.parts.approval.read')}: ${title}`" @click="$emit('open', approval.id)">
        {{ t(isOpen && approval.may_decide ? 'workforce.parts.approval.decide' : 'workforce.parts.approval.read') }}
      </UiButton>
    </template>
  </OneLine>
</template>

<style scoped>
.not { flex: 0 0 100%; padding-inline-end: max(0px, 100% - 72ch); color: var(--text-2); }
.risk { color: var(--text); font-weight: 500; }
.amount { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.way { display: inline-flex; align-items: center; min-height: 36px; font-weight: 500; color: var(--text); }
</style>
