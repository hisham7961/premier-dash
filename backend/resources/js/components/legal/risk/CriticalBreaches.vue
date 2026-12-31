<script setup>
/*
 * The critical breaches somebody or an authority has confirmed and that are still open.
 *
 * The amount leads; to a reader who may not see it, or where none is known, how far off its legal day is leads in its place, with a dot for each
 * day between that day and this one, and what else such a reader may know of it: when it was found and where its handling stands.
 * On the signal, for whoever can act on it, and outside every filter, because a filter that hid one would look exactly like the breach being over.
 */
import DaysAway from '../DaysAway.vue';
import DotCount from '../../layout/DotCount.vue';
import DueDay from '../DueDay.vue';
import OpenableName from '../../OpenableName.vue';
import PenaltyAmount from './PenaltyAmount.vue';
import UiButton from '../../UiButton.vue';
import { daysUntil } from '../../../lib/compliance.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, nameIn, titleOf } from '../../../lib/legalRisk.js';
import { companyOf, underItsCompany } from '../../../lib/everyCompany.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { useMayAct } from '../../../composables/useMayAct.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    risks: { type: Array, default: () => [] },
    /** `[{ legal_entity_id, legal_entity, legal_entity_ar, count }]`: the reader's other entities. */
    elsewhere: { type: Array, default: () => [] },
    /** They are of several companies, so each says whose it is and opens under it. */
    several: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const { choose } = useLegalEntity();
/** On lime for whoever can do something about it, on coral for whoever may only read of it. */
const mayAct = useMayAct();

/** Whether the day speaks for a breach: its amount is withheld or not known, and its day is on record. */
const isDated = (risk) => Boolean(risk.statutory_deadline) && (risk.exposure_withheld || risk.penalty?.currency == null);
/** Between its legal day and today, as long as somebody could count them. */
const daysOf = (risk) => { const days = isDated(risk) ? Math.abs(daysUntil(risk.statutory_deadline)) : 0; return days > 1 && days <= 92 ? days : 0; };
const nameOf = (one) => nameIn(inLanguage(locale.value, one.legal_entity, one.legal_entity_ar));
</script>

<template>
  <section v-if="risks.length > 0 || elsewhere.length > 0" class="breaches" :class="mayAct ? 'on-signal' : 'block block--coral'" :aria-label="t('legal.risk.criticalTitle')"><div>
    <h2 class="breaches__title">{{ t('legal.risk.criticalTitle') }}</h2>
    <ul class="breaches__list">
      <li v-for="risk in risks" :key="risk.id" class="breach">
        <DaysAway v-if="isDated(risk)" :on="risk.statutory_deadline" class="breach__amount" />
        <PenaltyAmount v-else :risk="risk" class="breach__amount" />
        <OpenableName :to="{ name: 'legal.risk', params: { risk: risk.id }, query: underItsCompany(risk, several) }" class="breach__title">{{ nameIn(titleOf(risk, locale) ?? t('legal.risk.titleWithheld')) }}</OpenableName>
        <p v-if="several" class="breach__says"><bdi>{{ companyOf(risk, locale) }}</bdi></p>
        <p v-if="risk.statutory_deadline" class="breach__day"><span>{{ t('legal.risk.deadline') }}</span> <DueDay :on="risk.statutory_deadline" :over="isDated(risk)" /></p>
        <p v-else class="breach__says">{{ t(`legal.risk.determinationNote.${risk.determination}`) }}</p>
        <p v-if="isDated(risk)" class="breach__day"><span>{{ t('legal.risk.penalty') }}</span> <PenaltyAmount :risk="risk" /></p>
        <template v-if="isDated(risk)">
          <p v-if="risk.remediation_state" class="breach__day"><span>{{ t('legal.risk.handling') }}</span> <span>{{ t(`legal.risk.remediation.${risk.remediation_state}`) }}</span></p>
          <p v-if="risk.detected_on" class="breach__says">{{ t('legal.risk.foundOn', { date: formatDate(risk.detected_on, locale) }) }}</p>
          <DotCount v-if="daysOf(risk) > 0" class="breach__days" :count="daysOf(risk)" :large="risks.length + elsewhere.length === 1 ? 2 : false" :most="60" />
        </template>
      </li>
      <li v-for="one in elsewhere" :key="one.legal_entity_id" class="breach">
        <p class="breach__title figures">{{ tn('legal.risk.criticalElsewhere', one.count, { entity: nameOf(one) }) }}</p>
        <UiButton variant="secondary" @click="choose(one.legal_entity_id)">{{ t('legal.risk.openThere', { entity: nameOf(one) }) }}</UiButton>
      </li>
    </ul>
    <p class="breaches__note">{{ t('legal.risk.criticalNote') }}</p>
  </div></section>
</template>

<style scoped>
.breaches { flex: 1 1 auto; padding: var(--space-5); border-radius: var(--corner-tile); }
.breaches > div { display: flex; flex-direction: column; gap: var(--space-4); block-size: 100%; }
.breaches__title { margin: 0; font-size: var(--type-1); line-height: var(--leading-head); font-weight: 500; color: var(--text); }
.breaches__list { display: grid; flex: 1 1 auto; align-content: space-evenly; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.breaches__note { margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.breach { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.breach:first-child .breach__amount { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); }
.breach__amount { font-size: var(--type-3); overflow-wrap: anywhere; }
.breach__amount :deep(.fig__code) { font-size: var(--type-2); font-weight: 400; }
.breach__title { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.breach__says { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.breach__day { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.breach__days { inline-size: 100%; margin-block-start: var(--space-4); }
@media (max-width: 640px) { .breaches { flex: 1 1 auto; padding: var(--space-4); } }
</style>
