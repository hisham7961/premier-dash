<script setup>
/*
 * Permissions lent to an employee: which, what for, and the days they are lent for as one band with today on it. What waits for an answer is only its
 * outline. Why, for which acts and data, who asked and who gave them open under it.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import UiButton from '../../UiButton.vue';
import WhoFace from '../shared/WhoFace.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { daysUntil } from '../../../lib/compliance.js';
import { formatDateTime, formatList, toApiDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf, namesOf, whoOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ grant: { type: Object, required: true } });
defineEmits(['withdraw', 'take-back']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.grant.${key}`, values);
const when = (value) => formatDateTime(value, locale.value);
const says = (key, who, at) => (at ? word(key, { name: asWritten(who?.name ?? word('platform')), when: when(at) }) : null);
const who = computed(() => whoOf(props.grant.employee));
const runs = computed(() => props.grant.state.key === 'in_force');
const waits = computed(() => props.grant.state.key === 'asked');
const days = computed(() => daysUntil(toApiDate(new Date(props.grant.ends_at))));
/** How much of the days it was lent for is gone, of a hundred. */
const gone = computed(() => {
    const [from, to] = [Date.parse(props.grant.given_at), Date.parse(props.grant.ends_at)];

    return Number.isFinite(from) && to > from ? Math.min(100, Math.max(0, ((Date.now() - from) / (to - from)) * 100)) : 0;
});
const lines = computed(() => {
    const one = props.grant;

    return [
        one.acts.length > 0 ? word('acts', { acts: formatList(namesOf(one.acts, locale.value), locale.value) }) : word('anyAct'),
        one.fields.length > 0 ? word('fields', { fields: formatList(namesOf(one.fields, locale.value), locale.value) }) : null,
        one.asked_by_itself ? word('askedItself', { name: asWritten(one.asked_by?.name ?? word('platform')), when: when(one.asked_at) }) : says('askedBy', one.asked_by, one.asked_at),
        says('givenBy', one.given_by, one.given_at),
        one.state.key === 'ran_out' ? null : says('endedBy', one.ended_by, one.ended_at),
    ].filter(Boolean);
});
</script>

<template>
  <li class="lent">
    <OpenableName class="lent__face" :to="who.to" :aria-label="nameOf(who, locale)"><WhoFace :who="who" :size="44" /></OpenableName>
    <div class="lent__words">
      <p><span class="lent__name">{{ nameOf(who, locale) }}</span><StateMark v-if="!runs" of="grant" :state="grant.state.key" /></p>
      <ul class="lent__what"><li v-for="one in grant.permissions" :key="one.key">{{ nameOf(one, locale) }}</li></ul>
      <p><bdi>{{ grant.purpose }}</bdi></p>
      <div v-if="runs || waits" class="lent__days" :class="{ 'is-asked': waits }" dir="ltr" aria-hidden="true"><i :style="{ inlineSize: `${100 - gone}%` }" /></div>
      <p class="lent__until"><b v-if="runs">{{ isolateFigures(days > 0 ? tn('workforce.gov.grant.left', days) : word('lastDay')) }}</b><span>{{ isolateFigures(word(runs || waits ? 'until' : 'wasUntil', { when: when(grant.ends_at) })) }}</span></p>
      <div class="lent__ways">
        <OpenableLink v-if="grant.approval_id" :to="`/workforce/approvals/${grant.approval_id}`">{{ word('toApproval') }}</OpenableLink>
        <OpenableLink v-if="grant.order_id" :to="`/workforce/work/${grant.order_id}`">{{ word('toWork') }}</OpenableLink>
        <UiButton v-if="grant.may.includes('withdraw')" size="sm" :aria-label="`${word('withdraw')}: ${nameOf(grant.employee, locale)}`" @click="$emit('withdraw')">{{ word('withdraw') }}</UiButton>
        <UiButton v-if="grant.may.includes('take_back')" size="sm" :aria-label="`${word('takeBack')}: ${nameOf(grant.employee, locale)}`" @click="$emit('take-back')">{{ word('takeBack') }}</UiButton>
        <FoldedPart :label="word('details')">
          <p v-if="who.title">{{ isolateFigures([who.title, who.title_ar][locale === 'ar' && who.title_ar ? 1 : 0]) }}</p>
          <p><bdi>{{ grant.because }}</bdi></p>
          <p v-for="one in lines" :key="one">{{ isolateFigures(one) }}</p>
          <p v-if="grant.ended_because"><bdi>{{ grant.ended_because }}</bdi></p>
        </FoldedPart>
      </div>
    </div>
  </li>
</template>

<style scoped>
.lent { display: grid; grid-template-columns: 44px minmax(0, 1fr); gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.lent p { margin: 0; overflow-wrap: anywhere; }
.lent__words { min-inline-size: 0; }
.lent__words > :first-child { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0 var(--space-3); }
.lent__name { font-size: var(--type-2); }
.lent__what { margin: 0; padding: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); list-style: none; }
.lent__days { --line: currentcolor; display: flex; justify-content: flex-end; block-size: 10px; margin-block: var(--space-2) var(--space-1); border-radius: var(--corner-pill); background: color-mix(in srgb, currentcolor 20%, transparent); overflow: hidden; }
.lent__days i { min-inline-size: 10px; border-radius: var(--corner-pill); background: currentcolor; }
.lent__days.is-asked { border: 1px dashed currentcolor; background: none; }
.lent__days.is-asked i { display: none; }
.lent__until { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.lent__until b { font-weight: var(--weight-name); }
.lent__ways { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-4); }
.lent__ways > :deep(.fold[open]) { flex-basis: 100%; }
.lent__ways a { display: inline-flex; align-items: center; min-height: 36px; font-weight: var(--weight-name); color: inherit; text-decoration-line: underline; }
</style>
