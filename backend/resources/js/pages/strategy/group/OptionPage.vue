<script setup>
/*
 * One use of capital: what it takes leads, over the course of its cash where there is a plan and between its least and its most where somebody only
 * said a sum. Beside it stands where it is and what may be decided. A step notes what was decided: it pays, reserves and moves nothing, and says so.
 */
import { computed } from 'vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import EntryCash from '../../../components/strategy/markets/EntryCash.vue';
import EvidenceList from '../../../components/strategy/EvidenceList.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OptionStanding from '../../../components/strategy/group/OptionStanding.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PageSection from '../../../components/PageSection.vue';
import ProjectFigures from '../../../components/strategy/ProjectFigures.vue';
import RecordFacts from '../../../components/records/RecordFacts.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import Stretch from '../../../components/marks/Stretch.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { formatDate, formatDateTime, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { emptyText, isAvailable } from '../../../lib/metric.js';
import { monthOf } from '../../../lib/strategy/group.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useCapitalForms } from '../../../composables/useCapitalForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useRecordId } from '../../../composables/useLegalScope.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const id = useRecordId('option');
const word = (key, values) => t(`strategy.group.option.${key}`, values);
const read = useStrategyResource((ask) => ask(`/capital-options/${id.value}`), { also: () => id.value });
const one = computed(() => read.data.value?.data ?? null);
const forms = useCapitalForms(() => read.load());
const writes = computed(() => auth.can('strategy.prepare'));

const ACTS = { asked: { main: true }, went_ahead: { main: true, reason: true, body: 'aheadBody' }, withdrawn: { reason: true }, turned_down: { reason: true, danger: true } };
const acts = computed(() => (writes.value ? one.value.next.map((key) => ({ key, label: word(`steps.${key}`), ...ACTS[key], body: ACTS[key].body ? word(ACTS[key].body) : undefined })) : []));
const act = (to, { reason }) => center.post(`/capital-options/${one.value.id}/state`, { to, version: one.value.version, ...(reason ? { because: reason } : {}) });

/** In a hand the one step on stays with how it stands; the quiet ones stand at the foot. */
const narrow = useNarrow('row');
const main = computed(() => acts.value.filter((it) => it.main));
const quiet = computed(() => acts.value.filter((it) => !it.main));

// What a plan or a person says it takes is an estimate, which the basis under the figure says once.
sayFiguresAreSupposed();
const about = computed(() => formatFacts([t(`strategy.group.acts.${one.value.act}`), t(`strategy.group.subjects.${one.value.subject}`), countryName(one.value.country, locale.value), inLocale(one.value.activity_named, 'name', locale.value)].filter(Boolean), locale.value));
const basisOf = (metric) => inLocale(metric, 'basis', locale.value);
const amount = (value) => `${formatDecimal(value, { decimals: decimalsOf(value), locale: locale.value })} ${one.value.stated.currency}`;
/** What somebody said it takes, on the scale of the most it may take, where they said that. It is drawn as the list draws it. */
const ends = computed(() => {
    const { low, high, amount: sum } = one.value.stated ?? {};

    return low || high ? {
        wide: high ? Math.min(100, (Number(sum) / Number(high)) * 100) : 100,
        said: [low ? { key: 'low', label: word('low'), value: amount(low) } : null, high ? { key: 'high', label: word('high'), value: amount(high) } : null].filter(Boolean),
    } : null;
});
const isWorse = computed(() => isAvailable(one.value.need_at_worst) && one.value.need_at_worst.value !== one.value.need.value);
const hasEvidence = computed(() => one.value.evidence.rows.length > 0 || one.value.evidence.withheld);
/** A plan that can no longer be worked out has its own reason: somebody did say what it takes. */
const none = computed(() => (one.value.stated || isAvailable(one.value.need) || one.value.need?.reason === 'nobody_recorded_it' ? null : emptyText(one.value.need, null, t, locale.value)));
const facts = computed(() => [
    { key: 'begins', label: word('begins'), value: monthOf(one.value.begins_in, locale.value) },
    ...(one.value.stated ? [
        { key: 'basis', label: word('basis'), value: t(`strategy.parts.project.bases.${one.value.stated.basis}`) }, { key: 'source', label: word('source'), value: one.value.stated.source },
    ] : []),
    { key: 'written', label: word('written'), value: word('by', { by: asWritten(one.value.written_by ?? ''), day: formatDate(one.value.written_at, locale.value) }) },
    { key: 'asked', label: word('asked'), value: one.value.asked_at ? formatDateTime(one.value.asked_at, locale.value) : null },
    ...(hasEvidence.value ? [] : [{ key: 'evidence', label: word('evidence'), value: t('strategy.parts.evidence.none') }]),
]);
</script>

<template>
  <RecordState page :resource="read" :title="word('missing')" :body="word('missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[320, 150]" @retry="again" /></template>
    <StrategyPage v-if="one" :title="one.title" :subtitle="about">
      <template v-if="writes && one.may_be_written" #actions><UiButton :loading="forms.dialog.opening.value !== null" @click="forms.write(one)">{{ word('change') }}</UiButton></template>
      <Gripping form="step" :wide="8" :rows="one.worked_out ? [320, 150] : [320, 0]" :stacked="Boolean(one.worked_out)">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('need')" :wide="12" :grips="grips">
            <EntryCash v-if="one.worked_out" :figures="one.worked_out" :takes="one.need"><template #takes><span v-if="isAvailable(one.need)">{{ basisOf(one.need) }}</span><span v-else>{{ isolateFigures(emptyText(one.need, t('strategy.parts.notKnown'), t, locale)) }}</span><span v-if="isWorse">{{ word('needAtWorst') }} <FigureText :metric="one.need_at_worst" tone="neutral" /></span></template></EntryCash>
            <div v-else class="takes">
              <template v-if="isAvailable(one.need)">
                <p class="takes__figure"><FigureText :metric="one.need" tone="neutral" /></p>
                <div v-if="ends" class="takes__ends">
                  <span class="takes__bar" aria-hidden="true"><Stretch look="open" :hue="one.state === 'asked' ? 'azure' : 'graphite'" :round="8" :style="{ inlineSize: `${ends.wide}%` }" /><Stretch v-if="ends.wide < 100" look="empty" :round="8" :style="{ inlineSize: `${100 - ends.wide}%` }" /></span>
                  <dl><div v-for="end in ends.said" :key="end.key"><dt>{{ end.label }}</dt><dd><bdi dir="ltr">{{ end.value }}</bdi></dd></div></dl>
                </div>
              </template>
              <p class="takes__says">{{ isolateFigures(none ?? word(one.stated ? 'onlyAmount' : 'notSaid')) }}</p>
              <p v-if="writes && one.may_be_written"><UiButton :loading="forms.dialog.opening.value !== null" @click="forms.write(one)">{{ word(one.stated ? 'addPlan' : 'sayIt') }}</UiButton></p>
            </div>
          </Tile>
        </template>
        <template #beside="{ grips }"><OptionStanding :option="one" :acts="narrow ? main : acts" :act="act" :is-yours="main.length > 0" :grips="grips" @done="read.load()" /></template>
        <Tile v-if="one.worked_out" :title="word('known')" :wide="12"><RecordFacts :facts="facts" /></Tile>
      </Gripping>
      <Tile v-if="!one.worked_out" :title="word('known')" :wide="12"><RecordFacts :facts="facts" /></Tile>
      <PageSection v-if="one.worked_out" :title="word('worked')"><ProjectFigures :figures="one.worked_out" :name="asWritten(one.title)" /></PageSection>
      <PageSection v-if="hasEvidence" :title="word('evidence')"><EvidenceList :evidence="one.evidence" /></PageSection>
      <DecisionBar v-if="narrow && quiet.length > 0" :acts="quiet" :act="act" @done="read.load()" />
      <LegalDialog :dialog="forms.dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.takes { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-5); block-size: 100%; }
.takes p { margin: 0; }
.takes .takes__figure { font-size: var(--type-7); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.takes .takes__says { max-width: 60ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.takes__ends { display: grid; gap: var(--space-2); }
.takes__bar { display: flex; gap: var(--space-1); block-size: 48px; }
.takes__bar :deep(svg) { flex: none; min-inline-size: 6px; block-size: 100%; }
.takes__bar :deep(svg:last-child) { flex: 0 1 auto; }
.takes dl { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-2) var(--space-5); margin: 0; }
.takes dt { font-size: var(--type-1); color: var(--text-3); }
.takes dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-figure); }
@media (max-width: 640px) { .takes .takes__figure { font-size: var(--type-6); } }
</style>
