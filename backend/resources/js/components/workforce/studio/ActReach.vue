<script setup>
/*
 * How far each act of an employee reaches: when it is asked of them, at a set time, and from themselves. The bar runs as far as they
 * may, is hatched where somebody has to say yes each time, and ends where they may not. Acts that reach equally far stand together, a
 * strip for each beside its name, and those that reach furthest stand first.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import FigureText from '../../ui/FigureText.vue';
import UiIcon from '../../UiIcon.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ /** `does` of a preview, those it may do in some way. */ acts: { type: Array, required: true }, when: { type: Array, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.studio.preview.${key}`);
const answerOf = (act, when) => (act[when].needs_approval ? 'approval' : act[when].allowed ? 'yes' : 'no');
const weight = (act) => props.when.reduce((sum, when) => sum + ({ yes: 10, approval: 9, no: 0 })[answerOf(act, when)], 0);
/** Neighbours with one answer are one bar, and acts with the same answers one row. */
const rows = computed(() => {
    const groups = new Map();
    for (const act of [...props.acts].sort((a, b) => weight(b) - weight(a))) {
        const answers = props.when.map((when) => answerOf(act, when));
        const key = answers.join(' ');
        if (!groups.has(key)) groups.set(key, { key, answers, acts: [] });
        groups.get(key).acts.push({ key: act.key, name: inLocale(act, 'name', locale.value) });
    }

    return [...groups.values()].map(({ key, answers, acts }) => ({
        key, acts,
        runs: answers.reduce((all, answer, at) => { const last = all.at(-1); if (last?.answer === answer) last.over += 1; else all.push({ answer, at, over: 1 }); return all; }, []),
        said: props.when.map((when, at) => `${word(`when.${when}`)}: ${word(`answers.${answers[at]}`)}`),
    }));
});
const counts = computed(() => props.when.map((when) => ({ when, n: props.acts.filter((act) => answerOf(act, when) !== 'no').length })));
</script>

<template>
  <div class="reach">
    <div class="reach__head"><span class="sr-only">{{ word('act') }}</span><p v-for="one in counts" :key="one.when"><span class="big"><FigureText :value="one.n" kind="count" /></span>{{ word(`when.${one.when}`) }}</p></div>
    <ul class="reach__rows">
      <li v-for="row in rows" :key="row.key">
        <ul class="reach__acts"><li v-for="act in row.acts" :key="act.key">{{ act.name }}</li></ul>
        <span class="reach__bar" aria-hidden="true">
          <span v-for="run in row.runs" :key="run.at" class="reach__run" :class="`reach__run--${run.answer}`" :style="{ gridColumn: `${run.at + 1} / span ${run.over}`, '--acts': row.acts.length }">
            <Stretch v-if="run.answer !== 'no'" :look="run.answer === 'yes' ? 'full' : 'open'" :hue="run.answer === 'yes' ? 'sky' : 'amber'" :round="9" :style="{ position: 'absolute', insetBlockStart: 0, insetInlineStart: 0, inlineSize: '100%', blockSize: '100%' }" /><span v-if="run.answer === 'approval'" class="reach__word"><UiIcon name="pending" :size="14" />{{ word('answers.approval') }}</span>
          </span>
        </span>
        <span class="sr-only"><span v-for="line in row.said" :key="line">{{ line }}. </span></span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.reach { container-type: inline-size; line-height: var(--leading-body); }
.reach__head, .reach__rows > li { display: grid; grid-template-columns: 180px minmax(0, 1fr); gap: var(--space-2) var(--space-4); }
.reach__head { grid-template-columns: 180px repeat(3, minmax(0, 1fr)); column-gap: 0; align-items: end; margin-block-end: var(--space-3); }
.reach__head p { margin: 0; padding-inline-start: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.reach__head p:nth-of-type(1) { grid-column: 2; padding-inline-start: var(--space-4); }
.reach__head .big { display: block; font-size: var(--figure-large); line-height: var(--leading-head); color: var(--text); }
.reach ul { margin: 0; padding: 0; list-style: none; }
.reach__rows { display: grid; gap: var(--space-4); }
.reach__acts { display: grid; align-content: center; gap: var(--space-1); min-block-size: 44px; font-size: var(--type-2); }
/* The bar is as high as the names beside it, so that what is done freely weighs as much as it is. */
.reach__bar { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-1); min-block-size: 44px; }
.reach__run { position: relative; display: grid; align-items: center; min-width: 0; }
/* A cut between two acts, so that each has a strip of its own and the strips can be counted. */
.reach__run--yes::after { content: ''; position: absolute; inset: -1px 0; background: repeating-linear-gradient(to bottom, var(--tile) 0 2px, transparent 2px calc(100% / var(--acts))); }
/* The words lie on the plain ground of the piece, so that the hatch does not run through them. */
.reach__word { position: relative; justify-self: start; display: inline-flex; align-items: center; gap: var(--space-1); margin-inline-start: var(--space-3); padding: 0 var(--space-2); border-radius: var(--corner-inner); background: var(--tile); font-size: var(--type-1); white-space: nowrap; }
@container (max-width: 620px) {
    .reach__rows > li { grid-template-columns: minmax(0, 1fr); } .reach__rows { gap: var(--space-5); }
    .reach__acts { display: flex; flex-wrap: wrap; gap: var(--space-1); min-block-size: 0; } .reach__acts li { padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--up); font-size: var(--type-1); }
    .reach__head { grid-template-columns: repeat(3, minmax(0, 1fr)); align-items: start; } .reach__head p:nth-of-type(n) { grid-column: auto; padding-inline: 0 var(--space-1); }
}
</style>
