<script setup>
/*
 * The points of a brief, one line each: the mark of how grave it is, what was found, its day, and that it no longer holds where that
 * was corrected or is out of date since. A line opens under itself: what it rests on, what its figure leaves out, and following it up.
 */
import { computed, ref, useId } from 'vue';
import EvidenceList from '../EvidenceList.vue';
import FirstFew from '../../FirstFew.vue';
import GravityMark from './GravityMark.vue';
import OpenableName from '../../OpenableName.vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { byGravity, evidenceOf } from '../../../lib/strategy/office.js';
import { directionOf } from '../../../lib/bilingual.js';
import { figureNotes } from '../../../lib/figureNotes.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    facts: { type: Array, required: true },
    /** `{ rows, withheld }` of the whole brief. */
    evidence: { type: Object, default: null },
    /** `useBriefWork`, where this reader makes something of a point. */
    work: { type: Object, default: null },
    /** How many are in view until somebody asks for the others. What presses most comes first. */
    most: { type: Number, default: 6 },
});

const { t, locale } = useI18n();
const id = useId();
const word = (key, values) => t(`strategy.office.${key}`, values);
const open = ref(null);

/** Its day, and that it is old in the same breath. */
function dayOf({ on, stale }) {
    const when = on ? formatDate(on, locale.value) : null;

    return stale ? t(stale === 'corrected' ? 'strategy.parts.evidence.corrected' : 'strategy.parts.fresh.old', { when: when ?? t('strategy.parts.fresh.unknown') }) : when;
}
const rows = computed(() => byGravity(props.facts).map((fact) => {
    const said = sentenceOf(fact.said, locale.value);
    // The sentence says the figure. What it leaves out is only on what the figure rests.
    const notes = fact.figure ? figureNotes([{ label: '', metric: fact.figure.metric }], { t, locale: locale.value, basis: true }).map(({ text }) => text).filter((text) => !said.includes(text)) : [];
    const evidence = evidenceOf(props.evidence, fact);

    return { key: fact.key, fact, said, day: dayOf(fact), isOld: Boolean(fact.stale), notes, evidence, opens: evidence !== null || notes.length > 0 || Boolean(props.work?.mayFollowUp.value) };
}));
</script>

<template>
  <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="most">
    <ul class="points">
      <li v-for="row in shown" :key="row.key" class="point">
        <GravityMark :severity="row.fact.severity" />
        <div class="point__says">
          <p class="point__name"><OpenableName v-if="row.fact.link" :to="row.fact.link"><bdi :dir="directionOf(row.said, locale)">{{ isolateFigures(row.said) }}</bdi></OpenableName><bdi v-else :dir="directionOf(row.said, locale)">{{ isolateFigures(row.said) }}</bdi></p>
          <p v-if="row.day" class="point__day" :class="{ 'is-old': row.isOld }">{{ isolateFigures(row.day) }}</p>
          <OpensUnder :id="`${id}-${row.key}`" :open="open === row.key">
            <div class="point__more">
              <p v-for="note in row.notes" :key="note">{{ isolateFigures(note) }}</p>
              <section v-if="row.evidence"><h4>{{ word('brief.evidence') }}</h4><EvidenceList :evidence="row.evidence" /></section>
              <UiButton v-if="work?.mayFollowUp.value" size="sm" :aria-label="word('acts.followUpOf', { what: row.said })" :loading="work.dialog.opening.value === row.key" @click="work.followUp(row.fact)">{{ word('acts.followUp') }}</UiButton>
            </div>
          </OpensUnder>
        </div>
        <button v-if="row.opens" type="button" class="point__open" :aria-expanded="open === row.key" :aria-controls="`${id}-${row.key}`" :aria-label="word('brief.moreAbout', { what: row.said })" @click="open = open === row.key ? null : row.key"><UiIcon name="chevron" :size="16" /></button>
      </li>
    </ul>
  </FirstFew>
</template>

<style scoped>
.points { display: grid; margin: 0; padding: 0; list-style: none; }
.point { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: start; gap: 0 var(--space-3); padding-block: var(--space-2); }
.point > :first-child { margin-block-start: var(--space-1); }
.point__says p { margin: 0; line-height: var(--leading-body); }
.point__name { font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); overflow-wrap: anywhere; }
.point__name a { color: inherit; text-decoration: none; }
.point__name a:hover { text-decoration: underline; }
.point__day { font-size: var(--type-1); color: var(--text-3); }
.point__day.is-old { color: var(--critical); font-weight: var(--weight-word); }
.point__more { display: grid; justify-items: start; gap: var(--space-3); padding-block: var(--space-2) var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.point__more section { inline-size: 100%; }
.point__more h4 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.point__open { display: grid; place-items: center; inline-size: 36px; block-size: 36px; margin-block-start: calc(-1 * var(--space-1)); border: 0; border-radius: var(--corner-pill); background: transparent; color: var(--text-3); cursor: pointer; }
.point__open:hover { background: var(--control); color: var(--text); }
.point__open > :deep(svg) { rotate: 90deg; transition: rotate var(--time-quick) var(--spring); }
.point__open[aria-expanded='true'] > :deep(svg) { rotate: -90deg; }
@media (pointer: coarse) { .point__open { inline-size: 44px; block-size: 44px; } }
</style>
