<script setup>
/*
 * The colleague somebody is writing, as they will be met in the office: the face over the cloth they wear, name and title, how far they
 * go by themselves, and what they have by now, each as marks that can be counted. It stands beside the form and changes with every
 * answer, before anything is saved.
 */
import { SWATCHES } from '../../../lib/workforce/swatches.js';
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Piece from '../../layout/Piece.vue';
import WhoFace from '../shared/WhoFace.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Nobody, where a template is written: then only what it has. */
    who: { type: Object, default: null },
    /** The terms as they stand in the boxes: what is not told is not shown. */
    terms: { type: Object, default: () => ({}) },
    /** `levels` of `GET studio/choices`, for their names. */
    levels: { type: Array, default: () => [] },
    label: { type: String, default: null },
    notes: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.studio.stand.${key}`);
const own = (row, what = 'name') => inLocale(row, what, locale.value);
const level = computed(() => props.levels.find(({ key }) => key === props.terms.level) ?? null);
const MOST = 12;
const counts = computed(() => [['skills', 'skills'], ['sees', 'permissions'], ['times', 'schedules']].filter(([, of]) => Array.isArray(props.terms[of])).map(([key, of]) => ({ key, n: props.terms[of].length })));
const money = computed(() => {
    if (!('budget' in props.terms)) return null;
    const { budget } = props.terms;
    const most = ['month', 'day', 'run'].find((key) => budget?.[key]);

    return most ? t(`workforce.studio.told.budget.${most}`, { value: `\u2066${budget[most]} ${budget.currency ?? ''}\u2069` }) : t('workforce.studio.told.budget.none');
});
const cloth = computed(() => (props.who?.look?.cloth ? { '--cloth': SWATCHES.cloth[props.who.look.cloth], '--accent': SWATCHES.accent[props.who.look.accent] } : { '--accent': 'transparent' }));
</script>

<template>
  <Piece as="section" class="stand ink" hue="ink" :aria-label="label ?? t('workforce.studio.new.preview')">
    <div v-if="who" class="stand__who">
      <div class="stand__face" :style="cloth"><WhoFace :who="who" :size="116" /></div>
      <div class="stand__name">
        <strong><bdi>{{ own(who) ?? t('workforce.studio.new.noName') }}</bdi></strong>
        <span>{{ own(who, 'title') ?? t('workforce.studio.new.noTitle') }}</span>
        <small v-for="note in notes" :key="note">{{ note }}</small>
      </div>
    </div>
    <p v-if="level" class="stand__level"><span aria-hidden="true"><i v-for="one in levels" :key="one.key" :class="{ on: one.key <= level.key }" /></span>{{ own(level) }}</p>
    <dl v-if="counts.length > 0" class="stand__has">
      <div v-for="one in counts" :key="one.key"><dt>{{ word(one.key) }}</dt><dd class="big"><FigureText :value="one.n" kind="count" /></dd><dd class="stand__marks" aria-hidden="true"><i v-for="n in Math.min(one.n, MOST)" :key="n" /></dd></div>
    </dl>
    <p v-if="money" class="stand__money">{{ money }}</p>
    <slot />
  </Piece>
</template>

<style scoped>
.stand { display: grid; align-content: start; gap: var(--space-5); padding: var(--space-5); }
.stand :is(p, dl, dd) { margin: 0; }
.stand__who { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-4) var(--space-5); }
/* What they wear shows under the face as it does in the office. */
.stand__face { position: relative; display: grid; justify-items: center; padding: var(--space-3) var(--space-3) 0; border-radius: var(--corner-tile) var(--corner-tile) var(--corner-inner) var(--corner-inner); background: linear-gradient(to top, var(--cloth, var(--up)) 0 34px, transparent 34px), var(--up); padding-block-end: var(--space-5); }
.stand__face::after { content: ''; position: absolute; inset-block-end: 0; inline-size: 14px; block-size: 14px; border-radius: var(--corner-mark) var(--corner-mark) 0 0; background: var(--accent, transparent); }
.stand__face :deep(.face__mark) { inset-block-end: -2px; inset-inline-end: -2px; transform: scale(0.7); }
.stand__name { flex: 1 1 130px; display: grid; gap: var(--space-1); min-width: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.stand__name strong { font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.stand__name span { font-size: var(--type-2); color: var(--text-2); }
.stand__name small { font-size: var(--type-0); color: var(--text-3); }
.stand__level { display: grid; gap: var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); }
.stand__level > span { display: grid; grid-auto-flow: column; grid-auto-columns: 1fr; gap: var(--space-1); }
.stand__level i { block-size: 12px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--hatch) 0 2px, transparent 2px 6px); }
.stand__level .on { background: var(--sky); }
.stand__has { display: grid; grid-template-columns: repeat(auto-fit, minmax(76px, 1fr)); gap: var(--space-3); }
.stand__has dt { font-size: var(--type-1); color: var(--text-3); line-height: var(--leading-body); }
.stand__has .big { font-size: var(--figure-middle); line-height: var(--leading-head); }
.stand__marks { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.stand__marks i { inline-size: 9px; block-size: 9px; border-radius: var(--corner-mark); background: var(--sky); }
.stand__money { font-size: var(--type-1); color: var(--text-2); }
</style>
