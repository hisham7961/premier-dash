<script setup>
/*
 * Several figures that answer one question, on one sheet.
 *
 * A figure that is not available says so in its cell in two words, and why is said beneath, once,
 * naming every figure it holds for. A nought is set quieter than a figure, so that the one count
 * that is not nought is the one a reader sees.
 */
import { computed } from 'vue';
import NoteLine from './ui/NoteLine.vue';
import FigureValue from './FigureValue.vue';
import { isolateFigures } from './figureText.js';
import { figureColumns, figureNotes } from '../lib/figureNotes.js';
import { formatList } from '../lib/format.js';
import { isAvailable, isRange } from '../lib/metric.js';
import { decimalSign } from '../lib/money.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /**
     * `{ key, label, metric, kind?, signed?, to?, tone?, note? }`. `kind` is money, count or percent;
     * `to` makes the figure a link to what it counts; `tone` is `danger` or `warning` for a figure
     * that wants attention when it is not nought; `note` is one short line under the figure.
     */
    figures: { type: Array, required: true },
    /** Say what each estimate rests on beneath the figures, and not only in its tooltip. */
    basis: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const opens = useOpenable();

const notes = computed(() => figureNotes(props.figures, { t, locale: locale.value, basis: props.basis }));
const columns = computed(() => figureColumns(props.figures.length));

function weight({ metric, tone }) {
    if (isRange(metric)) return tone ? `strip__value--${tone}` : null;
    if (!isAvailable(metric)) return 'strip__value--none';
    if (decimalSign(metric.value) === 0) return 'strip__value--nought';

    return tone ? `strip__value--${tone}` : null;
}
</script>

<template>
  <div class="strip">
    <dl class="strip__figures" :style="{ '--columns': columns }">
      <div v-for="figure in figures" :key="figure.key" class="strip__figure" :class="{ 'strip__figure--link': figure.to }">
        <dt class="strip__label">{{ figure.label }}</dt>
        <dd class="strip__value" :class="weight(figure)">
          <router-link v-if="opens(figure.to)" :to="figure.to" class="strip__link">
            <span class="sr-only">{{ figure.label }}</span>
            <FigureValue :metric="figure.metric" :kind="figure.kind" :signed="figure.signed" />
          </router-link>
          <FigureValue v-else :metric="figure.metric" :kind="figure.kind" :signed="figure.signed" />
        </dd>
        <dd v-if="figure.note" class="strip__note">{{ figure.note }}</dd>
      </div>
    </dl>

    <NoteLine v-if="notes.length > 0" class="strip__why" :notes="notes" marked>
      <template #default="{ note }"><strong v-if="!note.all" class="strip__about">{{ formatList(note.labels, locale) }}</strong>{{ ' ' }}{{ isolateFigures(note.text) }}</template>
    </NoteLine>
  </div>
</template>

<style scoped>
.strip {
    container-type: inline-size;
    overflow: hidden;
    background: var(--tile);
    border-radius: var(--corner-tile);
}
/* On a piece that has a ground of its own it brings none, and its first figure stands under the name of the piece. */
:is(.tile, .on-paper) .strip { margin-inline: calc(-1 * var(--space-4)); background: none; border-radius: 0; }
.strip__figures {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    margin: 0;
}
/* Each figure stands over the same start as its label; room parts it from the next one, and no line does. */
.strip__figure {
    position: relative;
    min-width: 0;
    padding: var(--space-4) var(--space-4);
}
.strip__figure:last-child:nth-child(odd) { grid-column: 1 / -1; }
/* In a narrow place each figure has a line of its own, and all of them end at one edge. */
@container (max-width: 27.99rem) {
    .strip__figures { grid-template-columns: minmax(0, 1fr); }
    .strip__figure { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; column-gap: var(--space-4); padding-block: var(--space-3); }
    .strip__figure .strip__value { margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); }
    .strip__note { grid-column: 1 / -1; }
}
.strip__label {
    font-size: var(--type-1);
    line-height: var(--leading-head);
    color: var(--text-2);
}
.strip__value {
    margin: var(--space-1) 0 0;
    font-size: var(--type-4);
    line-height: var(--leading-head);
    font-weight: var(--weight-figure);
    color: var(--text);
}
.strip__value--nought { color: var(--text-3); }
.strip__value--none { font-size: var(--type-1); line-height: var(--leading-body); }
.strip__value--danger { color: var(--critical); }
.strip__value--warning { color: var(--watch); }
.strip__link { color: inherit; text-decoration: none; }
.strip__link { position: static; }
.strip__link::after { content: ''; position: absolute; inset: 0; }
.strip__link:focus-visible { outline: none; }
.strip__link:focus-visible::after { outline: 2px solid var(--signal-ink); outline-offset: -3px; border-radius: var(--corner-mark); }
.strip__figure--link:hover { background: var(--up); }
.strip__note {
    margin: var(--space-1) 0 0;
    font-size: var(--type-0);
    line-height: var(--leading-head);
    color: var(--text-3);
}
.strip__why { padding: var(--space-3) var(--space-5); border-block-start: 1px solid var(--line); }
/* On a piece the line and the words under it keep to the edges of the figures. */
:is(.tile, .on-paper) .strip__why { margin-inline: var(--space-4); padding-inline: 0; }
.strip__about { font-weight: var(--weight-word); color: var(--text); }
.strip__about::after { content: ':'; }

@container (min-width: 38rem) {
    .strip__figures { grid-template-columns: repeat(var(--columns), minmax(0, 1fr)); }
    .strip__figure:last-child:nth-child(odd) { grid-column: auto; }
}
</style>
