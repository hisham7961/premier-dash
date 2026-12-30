<script setup>
/*
 * Duties with their reasons: the day of each before its name, whether it applies and what its rule was told, and the rule with the
 * text it rests on. They stand by their answer, and a reason most of one answer share is said once beside it.
 *
 * What was missing is said once, with the way to where it is recorded, and not a second time among
 * the things the rule asked.
 */
import { computed } from 'vue';
import DueDay from '../DueDay.vue';
import DutyRuleLine from './DutyRuleLine.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { inOneLine, pieceName, placeAndPeriod, said, wayOut } from '../../../lib/legalDuty.js';
import { ANSWER_TONES } from '../../../lib/whatApplies.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    duties: { type: Array, required: true },
});

const { t, locale } = useI18n();

const where = (duty) => placeAndPeriod(inLocale(duty.place, 'name', locale.value), duty.period_key, { t, locale: locale.value });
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

const because = (duty) => said(duty.because, locale.value);
/** In the order the server sent them: the answers as they first come, and the duties of each as they stood. */
const groups = computed(() => [...Map.groupBy(props.duties, ({ answer }) => answer)].map(([answer, duties]) => ({
    answer, duties, reason: duties.length > 1 ? theUsual(duties.map(because)) : null,
})));

const nameOf = (piece) => pieceName(piece, { t, locale: locale.value });
</script>

<template>
  <section v-for="{ answer, duties: some, reason } in groups" :key="answer" class="group">
    <header>
      <StatusChip :tone="ANSWER_TONES[answer]" :label="t(`legal.duty.applicability.${answer}`)" />
      <p v-if="reason">{{ reason }}</p>
    </header>
    <ul class="duties">
      <li v-for="duty in some" :key="duty.id" class="duty">
        <DueDay class="duty__day" :on="duty.due_on">{{ t('legal.duty.noDate') }}</DueDay>
        <div class="duty__what">
          <router-link :to="duty.to" class="duty__title"><bdi>{{ said(duty.title, locale) }}</bdi></router-link>
          <p class="quiet">{{ isolateFigures(where(duty)) }}</p>
          <p v-if="cameBy(duty)" class="quiet">{{ cameBy(duty) }}</p>
        </div>
        <div class="duty__why">
          <p class="reason" :class="{ 'sr-only': because(duty) === reason }">{{ said(duty.because, locale) }}</p>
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
            :alone="duty.rules.every((one) => said(one.because, locale) === because(duty))"
            :named="duty.rules.length > 1 || rule.title.en !== duty.title.en"
          />
          <p v-if="duty.rules.length === 0" class="quiet">
            <router-link v-if="duty.came_from?.link" :to="duty.came_from.link" class="way">{{ isolateFigures(said(duty.came_from, locale)) }}</router-link>
            <template v-else>{{ t('legal.applies.noRuleNamesIt') }}</template>
          </p>
        </div>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.group + .group { margin-block-start: var(--space-5); }
header { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); padding-block-end: var(--space-2); border-block-end: 1px solid var(--line); }
header p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.duties { container-type: inline-size; margin: 0; padding: 0; list-style: none; }
.duty { display: grid; gap: var(--space-2) var(--space-5); padding-block: var(--space-4); }
.duty + .duty { border-block-start: 1px solid var(--line); }
.duty > div { min-width: 0; }
.duty__day { justify-items: start; text-align: start; }
.duty__title { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.duty__title:hover { text-decoration: underline; text-underline-offset: 4px; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.reason { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.facts { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.fact { display: block; font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-word); color: var(--text); }
.way { font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
@container (min-width: 860px) { .duty { grid-template-columns: 7rem minmax(0, 4fr) minmax(0, 5fr) minmax(0, 4fr); } }
@container (min-width: 520px) and (max-width: 859px) {
    .duty { grid-template-columns: 7rem minmax(0, 1fr); }
    .duty > :not(.duty__day) { grid-column: 2; }
}
</style>
