<script setup>
/*
 * Duties with their reasons: what each is and for when, whether it applies and what its rule was
 * told, and the rule with the text it rests on.
 *
 * What was missing is said once, with the way to where it is recorded, and not a second time among
 * the things the rule asked.
 */
import DutyRuleLine from './DutyRuleLine.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, pieceName, placeAndPeriod, said, wayOut } from '../../../lib/legalDuty.js';
import { ANSWER_TONES } from '../../../lib/whatApplies.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    duties: { type: Array, required: true },
});

const { t, locale } = useI18n();

const where = (duty) => placeAndPeriod(inLocale(duty.place, 'name', locale.value), duty.period_key, { t, locale: locale.value });
const due = (duty) => (duty.due_on ? t('legal.applies.dueOn', { date: formatDate(duty.due_on, locale.value) }) : t('legal.duty.noDate'));

/** Who put it there, for one that a rule did not find by itself. */
const cameBy = (duty) => (duty.how_it_came && duty.how_it_came.code !== 'found_by_a_rule'
    ? inOneLine([said(duty.how_it_came, locale.value), asWritten(duty.recorded_by)], locale.value)
    : null);

function told(duty) {
    const lines = new Map();
    for (const fact of duty.rules.flatMap((rule) => rule.facts)) {
        if (fact.answer !== 'unknown') lines.set(fact.text.en + fact.because?.en, fact);
    }

    return [...lines.values()];
}

const nameOf = (piece) => pieceName(piece, { t, locale: locale.value });
</script>

<template>
  <ul class="duties">
    <li v-for="duty in duties" :key="duty.id" class="duty">
      <div class="duty__what">
        <router-link :to="duty.to" class="duty__title"><bdi>{{ said(duty.title, locale) }}</bdi></router-link>
        <p class="quiet">{{ isolateFigures(where(duty)) }}</p>
        <p class="quiet">{{ isolateFigures(due(duty)) }}</p>
        <p v-if="cameBy(duty)" class="quiet">{{ cameBy(duty) }}</p>
      </div>
      <div class="duty__why">
        <StatusChip :tone="ANSWER_TONES[duty.answer]" :label="t(`legal.duty.applicability.${duty.answer}`)" />
        <p class="reason">{{ said(duty.because, locale) }}</p>
        <ul v-if="told(duty).length > 0 || duty.missing.length > 0" class="facts">
          <li v-for="fact in told(duty)" :key="fact.text.en">
            <bdi class="fact">{{ isolateFigures(said(fact.text, locale)) }}</bdi>
            <span v-if="fact.because" class="quiet">{{ isolateFigures(said(fact.because, locale)) }}</span>
          </li>
          <li v-for="piece in duty.missing" :key="`${piece.stops}-${piece.input}-${piece.why.code}`">
            <bdi class="fact">{{ nameOf(piece) }}</bdi>
            <span class="quiet">{{ said(piece.why, locale) }}
              <router-link v-if="piece.remediation.path" :to="piece.remediation.path" class="way">{{ piece.remediation.path.startsWith('/legal/entities') ? t('legal.applies.recordIt') : wayOut(piece.remediation.path, t) }}</router-link>
            </span>
          </li>
        </ul>
      </div>
      <div class="duty__rules">
        <DutyRuleLine
          v-for="rule in duty.rules"
          :key="rule.version.id"
          :rule="rule"
          :alone="duty.rules.length === 1"
          :named="duty.rules.length > 1 || rule.title.en !== duty.title.en"
        />
        <p v-if="duty.rules.length === 0" class="quiet">
          <router-link v-if="duty.came_from?.link" :to="duty.came_from.link" class="way">{{ isolateFigures(said(duty.came_from, locale)) }}</router-link>
          <template v-else>{{ t('legal.applies.noRuleNamesIt') }}</template>
        </p>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.duties {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.duty { display: grid; gap: 10px 24px; padding: 14px 16px; }
.duty + .duty { border-block-start: 1px solid var(--border); }
.duty > div { min-width: 0; }
.duty__title { font-size: 14.5px; line-height: 1.6; font-weight: 600; color: var(--text); text-decoration: none; }
.duty__title:hover { color: var(--brand-ink); text-decoration: underline; }
.quiet { margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); overflow-wrap: anywhere; }
.reason { margin: 4px 0 0; font-size: 13.5px; line-height: 1.7; color: var(--text); }
.facts { display: grid; gap: 4px; margin: 6px 0 0; padding: 0; list-style: none; }
.fact { display: block; font-size: 13.5px; line-height: 1.7; font-weight: 600; color: var(--text); }
.way { font-weight: 600; color: var(--brand-ink); }
@media (min-width: 900px) {
    .duty { grid-template-columns: minmax(0, 4fr) minmax(0, 5fr) minmax(0, 4fr); }
}
</style>
