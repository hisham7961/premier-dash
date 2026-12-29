<script setup>
/*
 * An entry of the group: its lines on the two sides of it, each side the same height because the two come to the same, and under them what it
 * is for and what shows that it is right. A line is as thick as its share of its side.
 */
import { computed } from 'vue';
import AmountCell from './AmountCell.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { said } from '../../lib/consolidation.js';
import { formatFacts } from '../../lib/format.js';
import { isAvailable } from '../../lib/metric.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    paper: { type: Object, required: true },
    /** What stands around it has said the reason already. */
    bare: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, params) => t(`consolidation.entry.${key}`, params);

const sides = computed(() => [['debit', 'azure'], ['credit', 'violet']].map(([key, hue]) => ({
    key, hue, name: word(key),
    lines: props.paper.lines.map((line, at) => ({ ...line, at })).filter((line) => line[key]).map((line) => ({
        key: line.at, metric: line[key],
        size: isAvailable(line[key]) ? Math.max(1, Math.abs(Number(line[key].value))) : 1,
        name: inLocale(line, 'account_name', locale.value), code: line.account_code,
        about: formatFacts([line.company ? asWritten(line.company.name) : word('wholeGroup'), line.description ? asWritten(line.description) : null], locale.value),
    })),
})));
const facts = computed(() => ['reason', 'evidence'].map((key) => ({ key, label: word(key), value: props.paper[key] })).filter(({ value }) => value));
/** Room for every line of the longer side, up to the height at which the weights of the lines can be told apart. */
const tall = computed(() => Math.min(200, 12 + 76 * Math.max(1, ...sides.value.map(({ lines }) => lines.length))));
</script>

<template>
  <Sheet :title="word('lines')" :period="said(paper.kind, locale)">
    <SheetPart>
      <div class="entry" :style="{ '--tall': `${tall}px` }">
        <section v-for="side in sides" :key="side.key" class="entry__side" :style="{ '--ground': `var(--${side.hue}-fill)`, '--over': `var(--${side.hue}-on)` }" :aria-label="side.name">
          <h3>{{ side.name }} <b><AmountCell :metric="paper.total" /></b></h3>
          <ul>
            <li v-for="line in side.lines" :key="line.key" :style="{ flexGrow: line.size }">
              <span class="entry__name"><b><bdi>{{ line.name }}</bdi></b><small><bdi class="num">{{ line.code }}</bdi> {{ line.about }}</small></span>
              <span v-if="side.lines.length > 1" class="entry__figure"><AmountCell :metric="line.metric" :show-currency="false" /></span>
            </li>
          </ul>
        </section>
      </div>
    </SheetPart>
    <SheetPart v-if="!bare && facts.length > 0">
      <dl class="why">
        <div v-for="fact in facts" :key="fact.key"><dt>{{ fact.label }}</dt><dd><bdi>{{ fact.value }}</bdi></dd></div>
      </dl>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
.entry { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: var(--space-3); }
.entry__side { display: flex; flex-direction: column; gap: var(--space-2); min-inline-size: 0; }
.entry h3 { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.entry h3 b { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
/* As tall as the side with the most lines needs, and no taller: one line against one is a band, not a wall. */
.entry ul { display: flex; flex: 1; flex-direction: column; gap: var(--space-1); min-block-size: var(--tall); margin: 0; padding: 0; list-style: none; }
.entry li { --text: var(--over); --text-2: var(--over); --text-3: color-mix(in srgb, var(--over) 80%, transparent); display: flex; flex-shrink: 0; align-items: flex-end; justify-content: space-between; gap: var(--space-3); min-block-size: 72px; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--ground); color: var(--over); }
.entry__name { display: grid; min-inline-size: 0; overflow-wrap: anywhere; line-height: var(--leading-head); }
.entry__name b { font-size: var(--type-2); font-weight: var(--weight-name); }
.entry__name small { font-size: var(--type-1); }
.entry__figure { flex: none; font-size: var(--type-2); font-weight: var(--weight-figure); }
.why { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr)); gap: var(--space-4); margin: 0; }
.why dt { font-size: var(--type-1); color: var(--text-3); }
.why dd { margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
</style>
