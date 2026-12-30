<script setup>
/*
 * The options on one scale of a hundred points, with leaving things as they are as one line across it. The bar runs from what an option
 * would come to if all that is not known went against it to all of it going for it, and its points stand on it as a mark. An option
 * without points says why.
 */
import { computed } from 'vue';
import SaidLines from '../SaidLines.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { pointsOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ result: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.matrix.${key}`, values);
const points = (value) => pointsOf(value, locale.value);
const has = (value) => value !== null && value !== undefined;
const at = (value) => `${Math.min(100, Math.max(0, Number(value)))}%`;

/** What every option is held against. Without it the scale has no line, and nothing stands for it. */
const line = computed(() => props.result.options.find((one) => one.is_nothing && has(one.score)) ?? null);
const rows = computed(() => props.result.options.filter((one) => one !== line.value).map((one) => {
    const span = has(one.lowest) && has(one.highest) ? (one.lowest === one.highest ? word('fixed') : `${word('span')} ${word('between', { low: points(one.lowest), high: points(one.highest) })}`) : null;

    return {
        ...one, isFirst: one.key === props.result.recommended, hasScore: has(one.score), span,
        bar: has(one.score) && span ? { 'inset-inline-start': at(one.lowest), 'inline-size': `${Math.max(0, Number(one.highest) - Number(one.lowest))}%` } : null,
        known: `${word('known')} ${shareOf(one.coverage, locale.value)}`, none: word(one.blockers.length > 0 ? 'blocked' : 'tooLittle'),
    };
}));
</script>

<template>
  <figure class="scale">
    <ul>
      <li v-for="one in rows" :key="one.key" class="option" :class="{ 'is-first': one.isFirst }">
        <p class="option__name"><bdi>{{ asWritten(one.name) }}</bdi><small v-if="one.isFirst">{{ word('recommended') }}</small></p>
        <p class="option__score"><strong v-if="one.hasScore" class="num">{{ points(one.score) }}</strong><span v-else>{{ t('strategy.parts.notKnown') }}</span></p>
        <div class="track" aria-hidden="true">
          <i v-if="line" class="track__line" :style="{ 'inset-inline-start': at(line.score) }" />
          <i v-if="one.bar" class="track__bar" :style="one.bar" />
          <i v-if="one.hasScore" class="track__mark" :style="{ 'inset-inline-start': at(one.score) }" />
          <i v-else class="track__none" />
        </div>
        <p class="option__known">{{ isolateFigures([one.hasScore ? null : one.none, one.known, one.span].filter(Boolean).join('. ')) }}</p>
        <SaidLines v-if="one.blockers.length > 0" class="option__stops" tone="danger" :title="word('blockers')" :said="one.blockers" />
      </li>
    </ul>
    <figcaption>
      <p v-if="line" class="scale__line" :style="{ '--at': at(line.score) }"><span><bdi>{{ asWritten(line.name) }}</bdi> <b class="num">{{ points(line.score) }}</b></span></p>
      <p class="scale__note">{{ isolateFigures(word('scale')) }}</p>
    </figcaption>
  </figure>
</template>

<style scoped>
.scale { display: grid; gap: var(--space-2); margin: 0; }
.scale ul { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.scale p { margin: 0; }
.option { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: var(--space-1) var(--space-4); }
.option__name { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-word); color: var(--text); overflow-wrap: anywhere; }
.option__name small { margin-inline-start: var(--space-2); font-size: var(--type-1); color: var(--teal-hue); }
.option__score { font-size: var(--type-2); color: var(--text-3); }
.option__score strong { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.is-first .option__score strong { font-size: var(--type-6); }
.track { grid-column: 1 / -1; position: relative; block-size: 28px; border-radius: var(--corner-mark); background: var(--control); }
.track i { position: absolute; inset-block: 0; }
.track__bar { border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--teal-hue) 0 2px, transparent 2px 7px); opacity: 0.75; }
.track__mark { inline-size: 5px; margin-inline-start: -2.5px; border-radius: 3px; background: var(--text); }
.track .track__line { inset-block: calc(-1 * var(--space-2)); inline-size: 0; border-inline-start: 2px dotted var(--text-3); }
.track__none { inset-inline: 0; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 7px); }
.option__known { grid-column: 1 / -1; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.option__known, .option__name, .option__score { position: relative; z-index: 1; }
.option__stops { grid-column: 1 / -1; }
.scale__line { display: grid; grid-template-columns: var(--at) minmax(0, 1fr); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.scale__line span { grid-column: 2; margin-inline-start: calc(-1 * var(--space-6)); }
.scale__line b { color: var(--text); }
.scale__note { margin-block-start: var(--space-1) !important; font-size: var(--type-1); color: var(--text-3); }
</style>
