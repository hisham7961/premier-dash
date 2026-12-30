<script setup>
/*
 * One advice about the AI staff, drawn: whom it is about, the line to whoever takes part of it, and under each sentence that speaks for it the things
 * it counts as dots, so many of so many. What was found against somebody is coral, what held is teal, work that lies open amber; days or pieces of
 * work that never were stay rings. Where work moves, what lies with each stands under each of the two.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import WhoFace from '../shared/WhoFace.vue';
import OpenableName from '../../OpenableName.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Who it is about, in the order it is read: `[{ who, at }]`, `at` being the office of each where there are several. */
    faces: { type: Array, required: true },
    /** What the server sends as `because`: `[{ key, count, of, en, ar }]`. */
    because: { type: Array, required: true },
    /** `with` or `to`: what joins the first to the second. Null where they are only named beside each other. */
    joins: { type: String, default: null },
    large: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const HUES = { critical_findings: 'coral', same_finding: 'coral', accepted_first_time: 'teal', good_at: 'teal', not_good_at: 'amber', open_work: 'amber', open_work_there: 'amber' };
/** So many days without a piece of work are rings and none of them is filled. */
const drawn = (one) => (one.key === 'no_work_in_days' ? { count: 0, of: one.count } : { count: one.count ?? 0, of: one.key === 'offices_with_little_work' ? null : one.of ?? null });
const lines = computed(() => props.because.map((one) => ({ key: `${one.key}.${one.issue ?? one.work ?? ''}`, said: saidIn(one, locale.value), hue: HUES[one.key] ?? 'chalk', ...drawn(one) })));
/** Two faces and as many sentences, one about each. */
const isPair = computed(() => props.faces.length === 2 && props.because.map(({ key }) => key).join() === 'open_work,open_work_there');
</script>

<template>
  <div class="drawn" :class="{ 'is-large': large, 'is-pair': isPair }">
    <ul class="drawn__faces">
      <li v-for="({ who, at }, n) in faces" :key="who.id">
        <span v-if="n > 0 && joins" class="drawn__joins"><i aria-hidden="true" />{{ t(`workforce.quality.advice.${joins}`) }}</span>
        <div class="drawn__who"><WhoFace :who="who" :size="large ? 64 : 40" /><span><OpenableName :to="who.to"><bdi>{{ inLocale(who, 'name', locale) }}</bdi></OpenableName><small><bdi>{{ at ?? inLocale(who, 'title', locale) }}</bdi></small></span></div>
      </li>
    </ul>
    <ul class="drawn__why">
      <li v-for="line in lines" :key="line.key"><DotCount v-if="line.count > 0 || line.of" :count="line.count" :of="line.of" :hue="line.hue" :lines="4" :large="large ? 4 : false" /><p>{{ isolateFigures(line.said) }}</p></li>
    </ul>
  </div>
</template>

<style scoped>
.drawn { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-4); min-inline-size: 0; }
.drawn ul, .drawn p { margin: 0; padding: 0; list-style: none; }
.drawn__faces { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); }
.drawn__faces li { display: flex; align-items: center; gap: var(--space-4); min-inline-size: 0; }
.drawn__who { display: flex; align-items: center; gap: var(--space-3); min-inline-size: 0; }
.drawn__who > span { display: grid; min-inline-size: 0; line-height: var(--leading-body); font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.drawn small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.drawn__joins { position: relative; display: grid; justify-items: center; align-content: center; min-inline-size: 56px; font-size: var(--type-1); line-height: var(--leading-tight); color: var(--text-2); }
.drawn__joins i { inline-size: 100%; block-size: 2px; margin-block-end: var(--space-1); border-radius: var(--corner-pill); background: currentColor; }
.drawn__why { display: grid; gap: var(--space-4); }
.drawn__why li { display: grid; gap: var(--space-2); align-content: start; }
.drawn__why p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.is-large { gap: var(--space-6); }
.is-large .drawn__who > span { font-size: var(--type-4); }
.is-large .drawn__why p { font-size: var(--type-3); color: var(--text); }
.is-pair .drawn__why { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-5); }
@media (max-width: 640px) { .is-large .drawn__who > span { font-size: var(--type-3); } .is-large .drawn__why p { font-size: var(--type-2); } .drawn__joins { min-inline-size: 32px; } }
</style>
