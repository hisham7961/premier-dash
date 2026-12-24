<script setup>
/*
 * The critical breaches somebody or an authority has confirmed and that are still open.
 *
 * Above every filter, because a filter that hid one would look exactly like the breach being over.
 */
import OpenableName from '../../OpenableName.vue';
import PenaltyAmount from './PenaltyAmount.vue';
import { inLanguage, nameIn, titleOf } from '../../../lib/legalRisk.js';
import { companyOf, underItsCompany } from '../../../lib/everyCompany.js';
import { formatDate } from '../../../lib/format.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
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

const nameOf = (one) => nameIn(inLanguage(locale.value, one.legal_entity, one.legal_entity_ar));
</script>

<template>
  <section v-if="risks.length > 0 || elsewhere.length > 0" class="breaches" :aria-label="t('legal.risk.criticalTitle')">
    <header class="breaches__head">
      <h2 class="breaches__title">{{ t('legal.risk.criticalTitle') }}</h2>
      <p class="breaches__note">{{ t('legal.risk.criticalNote') }}</p>
    </header>
    <ul class="breaches__list">
      <li v-for="risk in risks" :key="risk.id" class="breach">
        <div class="breach__what">
          <OpenableName :to="{ name: 'legal.risk', params: { risk: risk.id }, query: underItsCompany(risk, several) }" class="breach__title">
            {{ nameIn(titleOf(risk, locale) ?? t('legal.risk.titleWithheld')) }}
          </OpenableName>
          <p v-if="several" class="breach__when"><bdi>{{ companyOf(risk, locale) }}</bdi></p>
          <p class="breach__when">
            <template v-if="risk.statutory_deadline">
              {{ t('legal.risk.deadline') }}: <bdi>{{ formatDate(risk.statutory_deadline, locale) }}</bdi>
              <strong v-if="risk.is_overdue" class="breach__late">{{ t('legal.risk.passed') }}</strong>
            </template>
            <template v-else>{{ t(`legal.risk.determinationNote.${risk.determination}`) }}</template>
          </p>
        </div>
        <PenaltyAmount :risk="risk" class="breach__amount" />
      </li>
      <li v-for="one in elsewhere" :key="one.legal_entity_id" class="breach">
        <p class="breach__elsewhere figures">{{ tn('legal.risk.criticalElsewhere', one.count, { entity: nameOf(one) }) }}</p>
        <button type="button" class="breach__open" @click="choose(one.legal_entity_id)">{{ t('legal.risk.openThere', { entity: nameOf(one) }) }}</button>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.breaches {
    background: var(--surface);
    border: 1px solid var(--danger);
    border-radius: var(--radius-lg);
    overflow: hidden;
}
.breaches__head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 2px 12px;
    padding: 12px 16px;
    background: var(--danger-tint);
}
.breaches__title { margin: 0; font-size: 15px; line-height: 22px; font-weight: 650; color: var(--danger-text); }
.breaches__note { margin: 0; font-size: 13px; line-height: 1.6; color: var(--text-muted); }
.breaches__list { margin: 0; padding: 0; list-style: none; }
.breach {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 8px 24px;
    padding: 14px 16px;
    border-block-start: 1px solid var(--border);
}
.breach__what { flex: 1 1 20rem; min-width: 0; }
.breach__title { font-weight: 600; line-height: 1.6; color: var(--text); text-decoration-color: var(--border-control); text-underline-offset: 4px; }
.breach__title:hover { color: var(--brand-ink); }
.breach__when { margin: 2px 0 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.breach__late { margin-inline-start: 6px; color: var(--danger-text); }
.breach__amount { font-size: 17px; font-weight: 650; }
.breach__elsewhere { flex: 1 1 16rem; margin: 0; font-size: 14px; line-height: 1.7; }
.breach__open {
    padding: 0;
    font: inherit;
    font-weight: 600;
    color: var(--brand-ink);
    text-align: start;
    background: none;
    border: 0;
    cursor: pointer;
}
.breach__open:hover { text-decoration: underline; }
</style>
