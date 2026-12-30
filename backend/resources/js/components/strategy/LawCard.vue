<script setup>
/*
 * What the compliance center has on record about something a company thinks of doing. It is told as it
 * stands there, read and decided there, and never concluded here.
 */
import { computed, ref } from 'vue';
import FigureValue from '../FigureValue.vue';
import FoldedPart from '../legal/FoldedPart.vue';
import FreshNote from './FreshNote.vue';
import OpenableName from '../OpenableName.vue';
import SaidLines from './SaidLines.vue';
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import { inLocale } from '../../lib/bilingual.js';
import { sentenceOf, sentencesOf } from '../../lib/strategy/words.js';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `LegalStanding`: `{ state, said, blockers, conditions, costs: [{ what, metric }], references: [{ type, id, title, title_ar, link }], as_of }`. */
    standing: { type: Object, required: true },
    title: { type: String, default: null },
    /** It stands beside what leads a page: the first few of each, and the rest at a press. */
    brief: { type: Boolean, default: false },
});

const TONES = { clear: 'positive', blocked: 'danger', partly_known: 'warning' };
const { t, locale } = useI18n();
const word = (key) => t(`strategy.parts.law.${key}`);
/** What stands in the way is shown whole. Of what is to be met there can be forty, and the first of them say what kind it is. */
const FIRST = 5;
const first = computed(() => (props.brief ? 3 : FIRST));
const conditions = computed(() => sentencesOf(props.standing.conditions ?? [], locale.value));
const showsAll = ref(false);
const namesAll = ref(false);
const costsAll = ref(false);
const howMany = (isOpen, n) => (isOpen ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: formatNumber(n, { locale: locale.value }) }));
const costs = computed(() => (props.standing.costs ?? []).map(({ what, metric }) => ({ label: sentenceOf(what, locale.value), metric })));
</script>

<template>
  <section class="law">
    <div class="law__head">
      <h3>{{ title ?? word('title') }}</h3>
      <StatusChip :tone="TONES[standing.state] ?? 'neutral'" :label="word(`states.${standing.state}`)" />
    </div>
    <SaidLines :said="standing.said" />
    <SaidLines :said="standing.blockers ?? []" :title="word('blockers')" tone="danger" />
    <div class="law__two"><div class="law__asks">
    <SaidLines :said="showsAll ? conditions : conditions.slice(0, first)" :title="word('conditions')" />
    <UiButton v-if="conditions.length > first" size="sm" variant="ghost" :aria-expanded="showsAll ? 'true' : 'false'" @click="showsAll = !showsAll">{{ howMany(showsAll, conditions.length) }}</UiButton>
    </div>
    <div v-if="costs.length > 0" class="law__costs">
      <p>{{ word('costs') }}</p>
      <dl><div v-for="one in brief && !costsAll ? costs.slice(0, first) : costs" :key="one.label"><dt>{{ one.label }}</dt><dd><FigureValue :metric="one.metric" /></dd></div></dl>
      <UiButton v-if="brief && costs.length > first" size="sm" variant="ghost" :aria-expanded="costsAll ? 'true' : 'false'" @click="costsAll = !costsAll">{{ howMany(costsAll, costs.length) }}</UiButton>
    </div></div>
    <!-- Where it is written is for whoever goes to look it up. -->
    <FoldedPart v-if="standing.references?.length > 0" :label="`${word('references')} (${formatNumber(standing.references.length, { locale })})`">
      <ul><li v-for="one in namesAll ? standing.references : standing.references.slice(0, FIRST)" :key="`${one.type}-${one.id}`"><OpenableName :to="one.link"><bdi>{{ inLocale(one, 'title', locale) }}</bdi></OpenableName></li></ul>
      <UiButton v-if="standing.references.length > FIRST" size="sm" variant="ghost" :aria-expanded="namesAll ? 'true' : 'false'" @click="namesAll = !namesAll">{{ howMany(namesAll, standing.references.length) }}</UiButton>
    </FoldedPart>
    <FreshNote v-if="standing.as_of" :as-of="standing.as_of" />
  </section>
</template>

<style scoped>
.law { container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-3); min-width: 0; padding: var(--box-inset, var(--space-5)); background: var(--box-ground, var(--tile)); border-radius: var(--corner-tile); }
.law__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-3); }
.law h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: 500; color: var(--text); }
.law p { margin: 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
/* What is to be met and what it costs stand beside each other where the card has the room for both. */
.law__two { display: grid; gap: var(--space-3); min-width: 0; }
.law__two:not(:has(*)), .law__asks:not(:has(*)) { display: none; }
.law__asks { display: grid; align-content: start; gap: var(--space-3); min-width: 0; }
@container (min-width: 760px) { .law__two:has(.law__costs):has(.law__asks > *) { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-6); } }
.law > :deep(button), .law__asks > :deep(button), .law__costs > :deep(button) { justify-self: start; margin-inline-start: calc(-1 * var(--space-3)); }
.law ul { display: grid; gap: var(--space-1); margin: var(--space-1) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.law dl { margin: var(--space-1) 0 0; max-width: 28rem; font-size: var(--type-1); line-height: var(--leading-body); }
.law dl > div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); padding-block: var(--space-1); }
.law dt { color: var(--text-2); }
.law dd { margin: 0; font-weight: 500; color: var(--text); }
</style>
