<script setup>
/*
 * What waits for the reader: the first by itself on the one block of lime, where it can be decided, and the others under it as
 * lines. Where it grips into what leads (`grips`), the others are the lines at its foot, and a round button leads to all.
 *
 *     <NeedsYou :title="…" :items="[{ key, kind, figure, title, note, when, to, isLate }]">
 *         <template #acts="{ item }"><UiButton variant="primary" …>…</UiButton></template>
 *     </NeedsYou>
 *
 * A matter is NAMED by its `kind`, which is the heading; where it has a figure of its own that figure leads, and
 * whatever is left to say reads under it. A matter's sentence is never the heading and never carries the figure:
 * the owner settled that on 28 December. Nothing waiting is said in one line and takes no lime; over the shoulder of what leads
 * its name stands in the tongue, or the corner given away for it would stand empty. `more` is the way to all of them.
 */
import { computed, inject } from 'vue';
import { RouterLink } from 'vue-router';
import FigureText from '../ui/FigureText.vue';
import Piece from './Piece.vue';
import RoundWay from './RoundWay.vue';
import UiIcon from '../UiIcon.vue';
import { useMayAct } from '../../composables/useMayAct.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    title: { type: String, required: true },
    /** In the order they should be taken. */
    items: { type: Array, default: () => [] },
    /** Said where nothing waits. */
    nothing: { type: String, required: true },
    /** Nothing is named, and that is not to say that nothing waits: such a sentence has no tick before it. */
    unsure: { type: Boolean, default: false },
    /** { label, to }: all of them. */
    more: { type: Object, default: null },
    /** From `Gripping`: it reaches over the shoulder of what leads, and its head stands in the tongue. */
    grips: { type: Object, default: null },
    /** The hue of its matter, where the first of them waits for somebody else: lime is for a step this reader can take now. */
    hue: { type: String, default: 'lime' },
});

const openable = useOpenable();
const gripping = inject('gripping', null);
/** What leads has given its corner away, and somebody has to stand in it. */
const isTongue = computed(() => Boolean(gripping?.value && props.grips?.bs));
const mayAct = useMayAct();
/** A reader who may only look at this center has nothing to take here: the same words stand on graphite. */
const ground = computed(() => (props.hue === 'lime' && !mayAct.value ? 'graphite' : props.hue));
const first = computed(() => props.items[0] ?? null);
const others = computed(() => props.items.slice(1));
/** An address breaks after a stroke or a point, and never in the middle of a word. */
const named = computed(() => { const title = first.value?.title ?? ''; return /^\S+[./]\S+$/.test(title) ? title.match(/[^./]+[./]?|[./]/g) : [title]; });
</script>

<template>
  <section class="needs" role="group" :class="{ 'needs--grips': grips }" :aria-label="title">
    <Piece v-if="first" as="article" class="needs__first" :class="{ 'on-signal': ground === 'lime' }" :hue="ground" :grips="grips ?? {}">
      <div class="needs__top">
        <div class="needs__kind"><h2 class="needs__name"><UiIcon v-if="first.icon" :name="first.icon" :size="16" />{{ first.kind ?? title }}</h2><strong v-if="first.when"><bdi>{{ first.when }}</bdi></strong></div>
        <p v-if="first.title && !first.figure" class="needs__title" :class="{ 'needs__title--long': first.title.length > 40 }"><RouterLink v-if="openable(first.to)" :to="openable(first.to)"><template v-for="(part, at) in named" :key="at"><wbr v-if="at > 0">{{ part }}</template></RouterLink><template v-for="(part, at) in named" v-else :key="at"><wbr v-if="at > 0">{{ part }}</template></p>
        <p v-else-if="first.figure" class="needs__figure big"><FigureText :metric="first.figure.metric" :kind="first.figure.kind ?? 'money'" :decimals="first.figure.decimals ?? null" /></p>
      </div>
      <div class="needs__under">
        <div class="needs__says">
          <p v-if="first.title && first.figure" class="needs__title needs__title--under"><RouterLink v-if="openable(first.to)" :to="openable(first.to)">{{ first.title }}</RouterLink><template v-else>{{ first.title }}</template></p>
          <p v-if="first.note" class="needs__note">{{ first.note }}</p>
          <slot name="first" :item="first" />
          <div v-if="$slots.acts" class="needs__acts"><slot name="acts" :item="first" /></div>
        </div>
        <RoundWay v-if="grips && more && openable(more.to)" class="needs__way" :to="openable(more.to)" :label="more.label" on />
      </div>
    </Piece>
    <Piece v-else-if="isTongue" class="needs__first" :grips="grips">
      <div class="needs__top"><h2 class="needs__name"><UiIcon :name="unsure ? 'info' : 'done'" :size="20" />{{ title }}</h2></div>
      <div class="needs__under"><p class="needs__rests">{{ nothing }}</p></div>
    </Piece>
    <p v-else class="needs__nothing"><UiIcon :name="unsure ? 'info' : 'done'" :size="20" />{{ nothing }}</p>
    <Piece v-if="!grips && (others.length > 0 || (more && openable(more.to)))" class="needs__rest">
      <ul v-if="others.length > 0" class="needs__others">
        <li v-for="item in others" :key="item.key">
          <!-- A matter under the first keeps its name and its figure: the line is a row of the same register, not a sentence. -->
          <component :is="openable(item.to) ? RouterLink : 'span'" v-bind="openable(item.to) ? { to: openable(item.to) } : {}" class="needs__row">
            <span class="needs__rowName">{{ item.kind ?? item.title }}</span>
            <span v-if="item.figure" class="needs__rowFigure"><FigureText :metric="item.figure.metric" :kind="item.figure.kind ?? 'money'" :decimals="item.figure.decimals ?? null" /></span>
            <span v-else-if="item.when" class="needs__when" :class="{ 'needs__when--late': item.isLate }"><bdi>{{ item.when }}</bdi></span>
          </component>
          <p v-if="item.kind && item.title" class="needs__rowSays">{{ item.title }}</p>
        </li>
      </ul>
      <p v-if="more && openable(more.to)" class="needs__more"><RouterLink :to="openable(more.to)">{{ more.label }}<UiIcon name="chevron" class="mirror" :size="15" /></RouterLink></p>
    </Piece>
  </section>
</template>

<style scoped>
.needs { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; }
.needs__first { flex: 1 1 auto; display: flex; flex-direction: column; }
.needs__top { display: grid; align-content: center; gap: var(--space-1); min-block-size: 82px; padding: var(--space-3) var(--space-5); }
.needs__kind { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0 var(--space-3); font-size: var(--type-1); }
.needs__name { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-word); }
.needs__figure { margin: 0; font-size: var(--type-5); overflow-wrap: anywhere; }
.needs__title { margin: 0; font-size: var(--figure-middle); line-height: var(--leading-head); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.needs__title--long { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
/* Under a figure the sentence is a reading of it, not a second headline. */
.needs__title--under { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-word); }
.needs__title a { color: inherit; text-decoration: none; }
.needs__title a:hover { text-decoration: underline; }
.needs__under { display: flex; flex: 1; align-items: flex-end; gap: var(--space-4); padding: 0 var(--space-5) var(--space-4); }
.needs__says { flex: 1; min-width: 0; align-self: stretch; display: flex; flex-direction: column; justify-content: flex-end; }
/* The reading of a figure stands under its figure; what else the matter carries keeps the foot of the block. */
.needs__says:has(> .needs__title--under) { justify-content: flex-start; }
.needs__title--under ~ :not(.needs__title, .needs__note) { margin-block-start: auto; }
.needs__note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.needs__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-block-start: var(--space-3); }
.needs__way { flex: none; inline-size: 52px; block-size: 52px; }
.needs__nothing { display: flex; align-items: center; justify-content: center; gap: var(--space-2); flex: 1; margin: 0; padding: var(--space-5); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); border-radius: var(--corner-tile); color: var(--text-2); }
.needs__rest { padding: var(--space-2) var(--space-5) var(--space-3); }
.needs__others { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.needs__others li { padding-block: var(--space-2); }
.needs__row { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-4); color: var(--text-2); font-size: var(--type-1); text-decoration: none; }
a.needs__row:hover .needs__rowName { text-decoration: underline; }
.needs__rowFigure { flex: none; font-weight: var(--weight-figure); color: var(--text); }
.needs__rowSays { margin: 0; font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-word); color: var(--text); }
.needs__when { flex: none; color: var(--text-3); }
.needs__when--late { color: var(--critical); }
.needs__more { margin: 0; font-size: var(--type-1); }
.needs__more a { display: inline-flex; align-items: center; gap: var(--space-1); min-height: 32px; color: var(--text); font-weight: var(--weight-name); text-decoration: none; }
.needs__more a:hover { text-decoration: underline; }
.needs__rests { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
@media (min-width: 1100px) {
    .needs { grid-column: span 3; }
    /* Beside what leads it is as tall as that: what it says stands at its foot, at the size of a name. */
    .needs__nothing { flex-direction: column; align-items: flex-start; justify-content: flex-end; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
    .needs__nothing :deep(svg) { inline-size: 28px; block-size: 28px; }
}
/* Between: under what leads it has the whole row, and what comes after the first stands beside it. */
@media (min-width: 720px) and (max-width: 1099px) {
    .needs { grid-column: 1 / -1; }
    .needs:not(.needs--grips):has(> .needs__first + .needs__rest) { flex-direction: row; }
    .needs__first:has(+ .needs__rest), .needs__first + .needs__rest { flex: 1 1 0; min-inline-size: 0; }
}

/* In the tongue: the head stands over the shoulder of what leads, and the rest keeps to its own side. */
.gripping--step.is-gripping .needs--grips .needs__top { min-block-size: 82px; max-block-size: 82px; padding-block: 0; }
.gripping--step.is-gripping .needs--grips .needs__under { margin-inline-start: var(--reach); }
</style>
