<script setup>
/*
 * Amounts by what they were for, each with its length against the longest; a part stands in from the whole it belongs to. Lines without a
 * figure stand together under them by the reason they have none, with what would settle it, and not as rows of one repeated word.
 */
import { computed } from 'vue';
import AmountBar from './AmountBar.vue';
import FigureText from '../../ui/FigureText.vue';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { linesWithoutFigure, longestOf } from '../../../lib/dealings.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { wayOut } from '../../../lib/legalDuty.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ key, called, amount, is_part?, is_number?, at_least?, because?, to_do? }]` */
    lines: { type: Array, required: true },
    hue: { type: String, default: 'sky' },
});
const { t, locale } = useI18n();
const opens = useOpenable();

const known = computed(() => props.lines.filter(({ amount }) => isAvailable(amount) || isRange(amount)));
const unknown = computed(() => linesWithoutFigure(props.lines, { t, locale: locale.value }));
const most = computed(() => longestOf(known.value.filter((line) => !line.is_number).map(({ amount }) => amount)));
/** Why there may be more of it, and what would settle that. */
const doubt = (line) => [saidIn(line.because, locale.value), saidIn(line.to_do, locale.value)].filter(Boolean).join(' ');
/** The same doubt about lines that follow each other is said once, under the last of them. */
const isSaid = (at) => doubt(known.value[at]) && (known.value[at + 1] === undefined || doubt(known.value[at + 1]) !== doubt(known.value[at]));
const wayTo = (path) => (path && opens(path) ? path : null);
</script>

<template>
  <ul v-if="known.length > 0" class="lines">
    <li v-for="(line, at) in known" :key="line.key ?? line.id" :class="{ 'is-part': line.is_part }">
      <bdi class="lines__name">{{ saidIn(line.called, locale) }}</bdi>
      <span class="lines__figure"><FigureText :metric="line.amount" :kind="line.is_number ? 'count' : 'money'" /><small v-if="line.at_least && isAvailable(line.amount)">{{ t('legal.crossBorder.dealing.atLeast') }}</small></span>
      <AmountBar v-if="!line.is_number" class="lines__bar" :metric="line.amount" :most="most" :hue="hue" />
      <p v-if="isSaid(at)" class="lines__doubt">{{ isolateFigures(doubt(line)) }} <router-link v-if="wayTo(line.to_do?.path)" :to="line.to_do.path">{{ wayOut(line.to_do.path, t) }}</router-link></p>
    </li>
  </ul>
  <dl v-if="unknown.length > 0" class="missing">
    <div v-for="one in unknown" :key="one.text + one.toDo">
      <dt>{{ one.names }}</dt>
      <dd>{{ isolateFigures([one.text, one.toDo].filter(Boolean).join(' ')) }} <router-link v-if="wayTo(one.path)" :to="one.path">{{ wayOut(one.path, t) }}</router-link></dd>
    </div>
  </dl>
</template>

<style scoped>
.lines, .missing { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.lines li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-4); padding-block: var(--space-3); }
.lines li:not(.is-part) + li:not(.is-part), .is-part + li:not(.is-part) { border-block-start: 1px solid var(--line); }
.lines .is-part { padding-block: 0 var(--space-3); padding-inline-start: var(--space-5); }
.lines__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.is-part .lines__name { font-size: var(--type-1); font-weight: var(--weight-word); }
.lines__figure { font-size: var(--type-2); font-weight: var(--weight-name); text-align: end; }
.is-part .lines__figure { font-size: var(--type-1); font-weight: var(--weight-word); }
small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.lines__bar, .lines__doubt { grid-column: 1 / -1; }
.is-part .lines__bar { block-size: 8px; }
.lines__doubt { margin: 0; color: var(--text-2); }
.missing { display: grid; gap: var(--space-3); padding: var(--space-4) var(--space-5); border: 1.5px dashed var(--hatch); border-radius: var(--corner-inner); }
.lines + .missing { margin-block-start: var(--space-4); }
dt { font-weight: var(--weight-name); }
dd { margin: 0; color: var(--text-2); }
a { font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
</style>
