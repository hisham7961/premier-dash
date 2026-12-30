<script setup>
/*
 * The points somebody settles one by one before a business is relied on: how many of them are, on one line, and under it each of them, those
 * that rest on a paper apart from those a word is enough for. One that was answered says what, by whom and on what; an open one is its name.
 * A yes whose paper has run out is no longer one, and is not shown as one.
 */
import { computed } from 'vue';
import { asWritten, runs } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf } from '../../../lib/strategy/markets.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The points as the server answers them. */
    checks: { type: Array, required: true },
    mayAnswer: { type: Boolean, default: false },
    isReady: { type: Boolean, default: true },
});
defineEmits(['answer']);

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.partner.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const day = (value) => formatDate(value, locale.value);
const nameOf = (person) => asWritten(person ?? word('somebody'));

const standingOf = (check) => (check.has_run_out ? 'out' : check.answer.value);
const points = computed(() => props.checks.map((check) => ({
    key: check.point, check, name: labelOf(check, locale.value), stands: standingOf(check), note: check.note, isOpen: standingOf(check) === 'unknown',
    state: check.has_run_out ? word('ranOut') : check.answer.value === 'unknown' ? null : labelOf(check.answer, locale.value),
    about: [
        check.paper ? word('restsOn', { what: asWritten(sentenceOf(check.paper.said, locale.value) ?? word('aPaper')) }) : null,
        check.valid_until ? word(check.has_run_out ? 'wasValid' : 'isValid', { day: day(check.valid_until) }) : null,
        check.answered_by ? word('answeredBy', { name: nameOf(check.answered_by), day: day(check.answered_at) }) : null,
        // What was answered of one who turned out to be the same.
        ...(check.also_said ?? []).map((other) => word('alsoSaid', { what: labelOf(other.answer, locale.value), name: nameOf(other.by), day: day(other.at), why: other.note ? asWritten(other.note) : '' }).trim()),
    ].filter(Boolean),
})));
const settled = computed(() => points.value.filter(({ isOpen, stands }) => !isOpen && stands !== 'out').length);
const parts = computed(() => [
    { key: 'paper', name: word('onPaper'), note: word('takesPaper'), points: points.value.filter(({ check }) => check.needs_a_paper) },
    { key: 'word', name: word('byWord'), note: null, points: points.value.filter(({ check }) => !check.needs_a_paper) },
].filter((part) => part.points.length > 0).map((part) => ({ ...part, points: [...part.points].sort((one, other) => one.isOpen - other.isOpen) })));
</script>

<template>
  <div class="points">
    <p class="points__count"><strong class="num">{{ count(settled) }}</strong><span aria-hidden="true">{{ word('ofThese', { of: count(checks.length) }) }}</span><span class="sr-only">{{ isolateFigures(word('checksNote', { n: count(settled), of: count(checks.length) })) }}</span></p>
    <div class="points__parts">
      <section v-for="part in parts" :key="part.key">
        <h3>{{ part.name }}</h3>
        <ul>
          <li v-for="point in part.points" :key="point.key" class="point" :class="`point--${point.stands}`">
            <component :is="mayAnswer ? 'button' : 'p'" class="point__name" :type="mayAnswer ? 'button' : null" :disabled="mayAnswer ? !isReady : null" :aria-label="mayAnswer ? `${word('settle')}: ${[point.name, point.state].filter(Boolean).join(', ')}` : null" @click="mayAnswer && $emit('answer', point.check)"><i aria-hidden="true" /><span>{{ point.name }}</span><b v-if="point.state">{{ point.state }}</b></component>
            <div v-if="point.note || point.about.length > 0" class="point__said">
              <p v-if="point.note" class="point__note"><bdi :dir="runs(point.note, locale)">{{ point.note }}</bdi></p>
              <p v-for="line in point.about" :key="line">{{ isolateFigures(line) }}</p>
            </div>
          </li>
        </ul>
        <p v-if="part.note" class="points__note">{{ part.note }}</p>
      </section>
    </div>
  </div>
</template>

<style scoped>
.points { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.points p { margin: 0; }
.points__count { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-3); font-size: var(--type-3); color: var(--text-2); }
.points__count strong { font-size: var(--type-7); font-weight: var(--weight-figure); line-height: var(--leading-tight); color: var(--text); }
.points__parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5) var(--space-6); }
.points h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.points .points__note { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.points ul { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.point__name { appearance: none; display: grid; grid-template-columns: 22px minmax(0, 1fr) auto; align-items: center; gap: var(--space-3); inline-size: 100%; min-block-size: 40px; padding: var(--space-1) var(--space-2); margin-inline: calc(-1 * var(--space-2)); border: 0; border-radius: var(--corner-inner); background: none; color: var(--text); font: inherit; font-size: var(--type-2); line-height: var(--leading-head); text-align: start; }
button.point__name { cursor: pointer; }
button.point__name:hover { background: color-mix(in srgb, var(--text) 8%, transparent); }
.point__name b { font-weight: var(--weight-name); }
.point i { box-sizing: border-box; inline-size: 22px; block-size: 22px; border: 2px dashed var(--text-3); border-radius: var(--corner-pill); }
.point--yes i { border: 0; background: linear-gradient(var(--teal-lit), var(--teal-hue)); }
.point--no i { border: 7px solid var(--coral-hue); }
.point--out i { border: 4px double var(--amber-hue); }
.point--yes b { color: var(--teal-ink); }
.point--no b { color: var(--coral-ink); }
.point--out b { color: var(--amber-ink); }
.point--yes span, .point--no span, .point--out span { font-weight: var(--weight-name); }
.point__said { display: grid; gap: var(--space-1); padding-inline-start: calc(22px + var(--space-3)); padding-block-end: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.point__said .point__note { color: var(--text-2); }
@media (min-width: 720px) { .points__parts { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 719px) { .point__name { min-block-size: 44px; } }
</style>
