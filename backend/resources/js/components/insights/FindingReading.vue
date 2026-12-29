<script setup>
/*
 * One finding in full: what the engine saw, drawn where it set two figures against each other, what could be done about it, and the
 * three decisions a reader may file. The first piece is lime, because it is the matter in hand.
 *
 *     <FindingReading :finding="item" :deciding="…" @decide="(state, day) => …" />
 */
import { computed, ref, useId, watch } from 'vue';
import FoldedPart from '../legal/FoldedPart.vue';
import NoteLine from '../ui/NoteLine.vue';
import Piece from '../layout/Piece.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiIcon from '../UiIcon.vue';
import UiInput from '../UiInput.vue';
import { drawnOf, lengthOf } from '../../lib/findings.js';
import { formatDate, formatDateTime } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    finding: { type: Object, required: true },
    /** A sentence of the server with its figures fenced off. */
    prose: { type: Function, required: true },
    /** The state that is being filed at this moment. */
    deciding: { type: String, default: null },
    /** Whether the reader may open where the figures come from, and the report. */
    look: { type: Function, default: null },
    report: { type: Function, default: null },
});
const emit = defineEmits(['decide']);
const { t, locale } = useI18n();
const id = useId();

const drawn = computed(() => drawnOf(props.finding.figures));
const named = (key) => t(`insights.figure.${key}`, {}, key);
/** A day and an hour are written as every other one of the page is, a severity in its word, and whatever else came stands as it came. */
/** The words of a figure that came as a code: the kind of period a budget runs over is said as the budgets page says it. */
const written = (value, key) => (key === 'period_type' ? t(`budgets.periodType.${value}`, {}, String(value)) : typeof value === 'boolean' ? t(value ? 'app.yes' : 'app.no') : /^\d{4}-\d{2}-\d{2}$/.test(value) ? formatDate(value, locale.value) : /^\d{4}-\d{2}-\d{2}T/.test(value) ? formatDateTime(value, locale.value) : t(`quality.severity.${value}`, {}, t(`admin.sync.steps.${value}`, {}, value)));

/*
 * Figures carry the identifiers a drilldown needs, and one value the title already says in prose, as well as the numbers a reader
 * reads. The identifiers belong in the link, and `direction` is the enum behind the title and the arrow. So are the names of how a
 * figure was worked out, which the method says in a sentence.
 *
 * What a budget is of, which figure, whose and which member, comes as three codes as well: the title names the figure and whose it
 * is in words, and the codes are for the way to the budget.
 */
const PLUMBING = ['customer_id', 'metric', 'grain', 'sort', 'view', 'direction', 'basis', 'scenario', 'chain', 'spread_basis', 'measure', 'scope', 'member_key', 'cover_basis', 'ceiling_basis'];
const rows = computed(() => {
    const said = [drawn.value?.now?.key, drawn.value?.before?.key, drawn.value?.share?.key];

    return Object.entries(props.finding.figures ?? {}).filter(([key, value]) => value !== null && typeof value !== 'object' && !PLUMBING.includes(key) && !said.includes(key));
});
const icon = computed(() => ({ urgent: 'grave', notable: 'watch' })[props.finding.severity] ?? 'info');

const CHOICES = [{ key: 'saved', icon: 'decisions' }, { key: 'follow_up', icon: 'calendar' }, { key: 'dismissed', icon: 'close' }];
/** A follow-up may have a day: it is asked for in its place, and left out it is a follow-up without one. */
const asksDay = ref(false);
const day = ref('');
watch(() => props.finding.fingerprint, () => { asksDay.value = false; day.value = ''; });
function press(state) {
    if (state === 'follow_up' && props.finding.decision?.state !== 'follow_up') { asksDay.value = !asksDay.value; return; }
    asksDay.value = false;
    emit('decide', state, null);
}
</script>

<template>
  <div class="finding">
    <Piece as="section" hue="lime" class="finding__is on-signal" :aria-labelledby="`${id}-name`">
      <p class="finding__kind"><UiIcon :name="icon" :size="16" /><b>{{ t(`insights.severity.${finding.severity}`, {}, finding.severity) }}</b><span>{{ t(`insights.kind.${finding.kind}`, {}, finding.kind) }}</span></p>
      <h2 :id="`${id}-name`" class="finding__name">{{ prose(finding.title) }}</h2>
      <dl v-if="drawn?.now" class="finding__two">
        <div v-for="(one, n) in [drawn.now, drawn.before]" :key="one.key" :class="{ 'is-before': n === 1 }">
          <dt>{{ named(one.key) }}</dt>
          <dd><b class="num" dir="ltr">{{ written(one.said) }}</b><i aria-hidden="true"><s :style="{ inlineSize: `${lengthOf(one.value, n === 0 ? drawn.before.value : drawn.now.value)}%` }" /></i></dd>
        </div>
      </dl>
      <dl v-else-if="drawn?.share" class="finding__two finding__two--share">
        <div><dt>{{ named(drawn.share.key) }}</dt><dd><b class="num big" dir="ltr">{{ drawn.share.said }}</b><i aria-hidden="true"><s :style="{ inlineSize: `${drawn.share.value}%` }" /></i></dd></div>
      </dl>
      <p class="finding__body">{{ prose(finding.body) }}</p>
      <div v-if="look || report" class="finding__ways">
        <UiButton v-if="look" variant="primary" @click="look()">{{ t('insights.look') }}</UiButton>
        <UiButton v-if="report" @click="report()">{{ finding.report.label }}</UiButton>
      </div>
    </Piece>

    <Piece v-if="finding.action || rows.length || finding.limitations?.length || finding.method" as="section" class="finding__why">
      <template v-if="finding.action">
        <h3 class="finding__part">{{ t('insights.action') }}</h3>
        <p class="finding__action">{{ prose(finding.action) }}</p>
      </template>
      <dl v-if="rows.length" class="finding__figures">
        <div v-for="[key, value] in rows" :key="key"><dt>{{ named(key) }}</dt><dd dir="auto">{{ written(value, key) }}</dd></div>
      </dl>
      <NoteLine v-if="finding.limitations?.length" class="finding__limits" :notes="finding.limitations.map(prose)" marked />
      <FoldedPart v-if="finding.method" :key="finding.fingerprint" :label="t('insights.how')"><p class="finding__method">{{ prose(finding.method) }}</p></FoldedPart>
    </Piece>

    <Piece as="section" class="finding__decide" :aria-label="t('insights.decide')">
      <div class="finding__choices" role="group" :aria-label="t('insights.decide')">
        <button
          v-for="choice in CHOICES" :key="choice.key" type="button" class="finding__choice" :aria-pressed="finding.decision?.state === choice.key ? 'true' : 'false'"
          :aria-expanded="choice.key === 'follow_up' && finding.decision?.state !== 'follow_up' ? String(asksDay) : undefined" :aria-busy="deciding === choice.key ? 'true' : null" @click="press(choice.key)"
        ><UiIcon :name="finding.decision?.state === choice.key ? 'check' : choice.icon" :size="18" />{{ t(`insights.decision.${choice.key}`) }}</button>
      </div>
      <form v-if="asksDay" class="finding__day" @submit.prevent="emit('decide', 'follow_up', day || null)">
        <UiField :label="t('insights.decision.when')" :for-id="`${id}-day`" :hint="t('insights.decision.whenHint')"><UiInput :id="`${id}-day`" v-model="day" type="date" /></UiField>
        <UiButton type="submit" variant="primary" :loading="deciding === 'follow_up'">{{ t('insights.decision.follow_up') }}</UiButton>
      </form>
      <p v-if="finding.decision" class="finding__state facts-line">
        <span>{{ t(`insights.decision.is.${finding.decision.state}`) }}</span>
        <span v-if="finding.decision.follow_up_on">{{ formatDate(finding.decision.follow_up_on, locale) }}</span>
      </p>
    </Piece>
  </div>
</template>

<style scoped>
.finding { display: grid; gap: var(--frame-gap); }
.finding__is { display: grid; align-content: start; gap: var(--space-3); padding: var(--space-5); }
.finding__kind { display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-1); }
.finding__name { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); text-wrap: balance; }
.finding__two { display: grid; gap: var(--space-3); margin: var(--space-2) 0; }
.finding__two dt { font-size: var(--type-1); }
.finding__two dd { display: grid; gap: var(--space-1); margin: 0; }
.finding__two b { justify-self: start; font-size: var(--type-4); font-weight: var(--weight-figure); }
.finding__two i { display: block; block-size: 26px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--on) 10%, transparent); }
.finding__two s { display: block; block-size: 100%; min-inline-size: 8px; border-radius: inherit; background: var(--on); transition: inline-size var(--time-base) var(--spring); }
.finding__two .is-before b { font-size: var(--type-3); }
.finding__two .is-before s { background: color-mix(in srgb, var(--on) 46%, transparent); }
.finding__two--share b { font-size: var(--type-5); }
.finding__body { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.finding__ways { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-1); }
.finding__why { display: grid; gap: var(--space-3); padding: var(--space-5); }
.finding__part { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.finding__action { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.finding__figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: var(--space-3); margin: 0; }
.finding__figures dt { font-size: var(--type-0); color: var(--text-3); }
.finding__figures dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.finding__method { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.finding__decide { display: grid; gap: var(--space-3); padding: var(--space-2); }
.finding__choices { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-1); }
.finding__choice { display: grid; justify-items: center; align-content: center; gap: var(--space-1); min-block-size: 64px; padding: var(--space-2); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; font-size: var(--type-1); font-weight: var(--weight-word); cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.finding__choice:is(:hover, [aria-expanded='true']) { background: var(--up); }
.finding__choice[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }
.finding__choice[aria-busy='true'] { opacity: 0.6; }
.finding__day { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-3); padding: 0 var(--space-3) var(--space-3); }
.finding__day > :first-child { flex: 1 1 200px; }
.finding__state { margin: 0; padding: 0 var(--space-3) var(--space-2); font-size: var(--type-1); color: var(--text-2); }
@media (max-width: 640px) { .finding__is, .finding__why { padding: var(--space-4); } }
</style>
