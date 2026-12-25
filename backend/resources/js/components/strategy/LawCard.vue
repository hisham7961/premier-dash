<script setup>
/*
 * What the compliance center has on record about something a company thinks of doing. It is told as it
 * stands there, read and decided there, and never concluded here.
 */
import { computed, ref } from 'vue';
import FigureValue from '../FigureValue.vue';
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
});

const TONES = { clear: 'positive', blocked: 'danger', partly_known: 'warning' };
const { t, locale } = useI18n();
const word = (key) => t(`strategy.parts.law.${key}`);
/** What stands in the way is shown whole. Of what is to be met there can be forty, and the first of them say what kind it is. */
const FIRST = 5;
const conditions = computed(() => sentencesOf(props.standing.conditions ?? [], locale.value));
const showsAll = ref(false);
const namesAll = ref(false);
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
    <SaidLines :said="showsAll ? conditions : conditions.slice(0, FIRST)" :title="word('conditions')" />
    <UiButton v-if="conditions.length > FIRST" size="sm" variant="ghost" :aria-expanded="showsAll ? 'true' : 'false'" @click="showsAll = !showsAll">{{ howMany(showsAll, conditions.length) }}</UiButton>
    <div v-if="costs.length > 0" class="law__costs">
      <p>{{ word('costs') }}</p>
      <dl><div v-for="one in costs" :key="one.label"><dt>{{ one.label }}</dt><dd><FigureValue :metric="one.metric" /></dd></div></dl>
    </div>
    <div v-if="standing.references?.length > 0" class="law__where">
      <p>{{ word('references') }}</p>
      <ul><li v-for="one in namesAll ? standing.references : standing.references.slice(0, FIRST)" :key="`${one.type}-${one.id}`"><OpenableName :to="one.link"><bdi>{{ inLocale(one, 'title', locale) }}</bdi></OpenableName></li></ul>
      <UiButton v-if="standing.references.length > FIRST" size="sm" variant="ghost" :aria-expanded="namesAll ? 'true' : 'false'" @click="namesAll = !namesAll">{{ howMany(namesAll, standing.references.length) }}</UiButton>
    </div>
    <FreshNote v-if="standing.as_of" :as-of="standing.as_of" />
  </section>
</template>

<style scoped>
.law { display: grid; gap: 10px; min-width: 0; padding: 18px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.law__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 12px; }
.law h3 { margin: 0; font-size: 15px; line-height: 1.6; font-weight: 600; color: var(--text); }
.law p { margin: 0; font-size: 14px; font-weight: 600; line-height: 1.7; color: var(--text); }
.law ul { margin: 0; padding-inline-start: 18px; list-style: disc; font-size: 14px; line-height: 1.9; color: var(--text); }
.law dl { margin: 0; font-size: 14px; }
.law dl > div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 16px; padding-block: 6px; border-block-end: 1px solid var(--border); }
.law dt { color: var(--text-muted); }
.law dd { margin: 0; font-weight: 600; color: var(--text); }
</style>
