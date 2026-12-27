<script setup>
/*
 * Several figures that answer one question, in one bordered region divided by hairlines.
 *
 * A figure that is not available says so in its cell in two words, and why is said beneath, once,
 * naming every figure it holds for. A nought is set quieter than a figure, so that the one count
 * that is not nought is the one a reader sees.
 */
import { computed } from 'vue';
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

    <ul v-if="notes.length > 0" class="strip__why">
      <li v-for="note in notes" :key="note.text">
        <strong v-if="!note.all" class="strip__about">{{ formatList(note.labels, locale) }}</strong>
        {{ isolateFigures(note.text) }}
      </li>
    </ul>
  </div>
</template>

<style scoped>
.strip {
    container-type: inline-size;
    overflow: hidden;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.strip__figures {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    margin: 0;
}
/* Each cell draws the line before it and the line above it; the outer pair falls under the edge. */
.strip__figure {
    position: relative;
    min-width: 0;
    margin-block-start: -1px;
    margin-inline-start: -1px;
    padding: var(--space-4) var(--space-4);
    border-block-start: 1px solid var(--border);
    border-inline-start: 1px solid var(--border);
}
.strip__figure:last-child:nth-child(odd) { grid-column: 1 / -1; }
.strip__label {
    font-size: var(--type-0);
    line-height: var(--leading-head);
    font-weight: 500;
    color: var(--text-muted);
}
.strip__value {
    margin: var(--space-1) 0 0;
    font-size: var(--type-3);
    line-height: var(--leading-body);
    font-weight: 500;
    color: var(--text);
    font-variant-numeric: tabular-nums;
}
.strip__value--nought { font-weight: 500; color: var(--text-muted); }
.strip__value--none { font-size: var(--type-1); font-weight: 500; }
.strip__value--danger { color: var(--danger-text); }
.strip__value--warning { color: var(--warning-text); }
.strip__link { color: inherit; text-decoration: none; }
.strip__link::after { content: ''; position: absolute; inset: 0; }
.strip__link:focus-visible { outline: none; }
.strip__link:focus-visible::after { outline: 2px solid var(--signal-ink); outline-offset: -3px; border-radius: var(--radius-sm); }
.strip__figure--link:hover { background: var(--surface-sunken); }
.strip__note {
    margin: var(--space-1) 0 0;
    font-size: var(--type-0);
    line-height: var(--leading-head);
    color: var(--text-muted);
}
.strip__why {
    display: grid;
    gap: var(--space-2);
    margin: 0;
    padding: var(--space-3) var(--space-4);
    list-style: none;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
    background: var(--surface-sunken);
    border-block-start: 1px solid var(--border);
}
.strip__about { font-weight: 500; color: var(--text); }
.strip__about::after { content: ':'; }

@container (min-width: 38rem) {
    .strip__figures { grid-template-columns: repeat(var(--columns), minmax(0, 1fr)); }
    .strip__figure:last-child:nth-child(odd) { grid-column: auto; }
    .strip__value { font-size: var(--type-4); }
    .strip__value--none { font-size: var(--type-1); line-height: var(--leading-read); }
}
</style>
