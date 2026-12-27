<script setup>
/* Permissions lent to an employee: which, what for, until when, who asked, who gave them, and how it ended. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhoLine from '../shared/WhoLine.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf, namesOf, whoOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ grant: { type: Object, required: true } });
defineEmits(['withdraw', 'take-back']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.grant.${key}`, values);
const when = (value) => formatDateTime(value, locale.value);
const says = (key, who, at) => (at ? word(key, { name: asWritten(who?.name ?? word('platform')), when: when(at) }) : null);
const lines = computed(() => {
    const one = props.grant;

    return [
        one.acts.length > 0 ? word('acts', { acts: formatList(namesOf(one.acts, locale.value), locale.value) }) : word('anyAct'),
        one.fields.length > 0 ? word('fields', { fields: formatList(namesOf(one.fields, locale.value), locale.value) }) : null,
        word(one.state.key === 'in_force' || one.state.key === 'asked' ? 'until' : 'wasUntil', { when: when(one.ends_at) }),
        one.asked_by_itself ? word('askedItself', { name: asWritten(one.asked_by?.name ?? word('platform')), when: when(one.asked_at) }) : says('askedBy', one.asked_by, one.asked_at),
        says('givenBy', one.given_by, one.given_at),
        one.state.key === 'ran_out' ? null : says('endedBy', one.ended_by, one.ended_at),
    ].filter(Boolean);
});
</script>

<template>
  <li class="lent">
    <div class="lent__head"><WhoLine :who="whoOf(grant.employee)" :size="32" /><StateMark of="grant" :state="grant.state.key" /></div>
    <ul class="lent__what"><li v-for="one in grant.permissions" :key="one.key">{{ nameOf(one, locale) }}</li></ul>
    <p><bdi>{{ grant.purpose }}</bdi></p>
    <p class="lent__quiet"><bdi>{{ grant.because }}</bdi></p>
    <p v-for="one in lines" :key="one" class="lent__quiet">{{ isolateFigures(one) }}</p>
    <p v-if="grant.ended_because" class="lent__quiet"><bdi>{{ grant.ended_because }}</bdi></p>
    <div class="lent__ways">
      <OpenableLink v-if="grant.order_id" :to="`/workforce/work/${grant.order_id}`">{{ word('toWork') }}</OpenableLink>
      <OpenableLink v-if="grant.approval_id" :to="`/workforce/approvals/${grant.approval_id}`">{{ word('toApproval') }}</OpenableLink>
      <UiButton v-if="grant.may.includes('withdraw')" size="sm" :aria-label="`${word('withdraw')}: ${nameOf(grant.employee, locale)}`" @click="$emit('withdraw')">{{ word('withdraw') }}</UiButton>
      <UiButton v-if="grant.may.includes('take_back')" size="sm" variant="danger-quiet" :aria-label="`${word('takeBack')}: ${nameOf(grant.employee, locale)}`" @click="$emit('take-back')">{{ word('takeBack') }}</UiButton>
    </div>
  </li>
</template>

<style scoped>
.lent { padding: var(--space-4) 0; font-size: var(--type-1); line-height: var(--leading-body); border-block-end: 1px solid var(--border); }
.lent:last-child { border-block-end: 0; }
.lent p { margin: 0; overflow-wrap: anywhere; }
.lent__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-end: var(--space-2); }
.lent__what { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; padding: 0; font-weight: 500; list-style: none; }
.lent .lent__quiet { font-size: var(--type-1); color: var(--text-muted); }
.lent__ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-2); }
.lent__ways a { display: inline-flex; align-items: center; min-height: 36px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
