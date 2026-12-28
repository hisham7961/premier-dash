<script setup>
/*
 * What waits for the reader: the first by itself on the signal, where it can be decided, and the others under it as lines.
 *
 *     <NeedsYou :title="…" :items="[{ key, kind, figure, title, note, when, to, isLate }]">
 *         <template #acts="{ item }"><UiButton …>…</UiButton></template>
 *     </NeedsYou>
 *
 * A matter is NAMED by its `kind`, which is the heading; where it has a figure of its own that figure leads, and
 * whatever is left to say reads under it. A matter's sentence is never the heading and never carries the figure:
 * the owner settled that on 28 December. Nothing waiting is said in one line and takes no signal. `more` is the way
 * to all of them.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import FigureText from '../ui/FigureText.vue';
import TileGround from './TileGround.vue';
import UiIcon from '../UiIcon.vue';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    title: { type: String, required: true },
    /** In the order they should be taken. */
    items: { type: Array, default: () => [] },
    /** Said where nothing waits. */
    nothing: { type: String, required: true },
    /** { label, to }: all of them. */
    more: { type: Object, default: null },
});

const openable = useOpenable();
const first = computed(() => props.items[0] ?? null);
const others = computed(() => props.items.slice(1));
</script>

<template>
  <section class="needs" :aria-label="title">
    <article v-if="first" class="needs__first on-signal"><div>
      <div class="needs__kind"><h2 class="needs__name">{{ first.kind ?? title }}</h2><strong v-if="first.when"><bdi>{{ first.when }}</bdi></strong></div>
      <p v-if="first.figure" class="needs__figure"><FigureText :metric="first.figure.metric" :kind="first.figure.kind ?? 'money'" /></p>
      <p v-if="first.title" class="needs__title" :class="{ 'needs__title--under': first.figure }"><RouterLink v-if="openable(first.to)" :to="openable(first.to)">{{ first.title }}</RouterLink><template v-else>{{ first.title }}</template></p>
      <p v-if="first.note" class="needs__note">{{ first.note }}</p>
      <slot name="first" :item="first" />
      <div v-if="$slots.acts" class="needs__acts"><slot name="acts" :item="first" /></div>
    </div></article>
    <p v-else class="needs__nothing"><UiIcon name="done" :size="18" />{{ nothing }}</p>
    <div v-if="others.length > 0 || (more && openable(more.to))" class="needs__rest"><TileGround />
    <ul v-if="others.length > 0" class="needs__others">
      <li v-for="item in others" :key="item.key">
        <!-- A matter under the first keeps its name and its figure: the line is a row of the same register, not a sentence. -->
        <component :is="openable(item.to) ? RouterLink : 'span'" v-bind="openable(item.to) ? { to: openable(item.to) } : {}" class="needs__row">
          <span :title="item.kind ?? item.title">{{ item.kind ?? item.title }}</span>
          <span v-if="item.figure" class="needs__rowFigure"><FigureText :metric="item.figure.metric" :kind="item.figure.kind ?? 'money'" /></span>
          <span v-else-if="item.when" class="needs__when" :class="{ 'needs__when--late': item.isLate }"><bdi>{{ item.when }}</bdi></span>
        </component>
        <p v-if="item.kind && item.title" class="needs__rowSays">{{ item.title }}</p>
      </li>
    </ul>
    <p v-if="more && openable(more.to)" class="needs__more"><RouterLink :to="openable(more.to)">{{ more.label }}<UiIcon name="chevron" class="mirror" :size="15" /></RouterLink></p>
    </div>
  </section>
</template>

<style scoped>
.needs { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
/* The one thing of the screen that burns. Water runs over it, so that it belongs to the rest. */
.needs__first { position: relative; flex: 1 1 auto; display: flex; padding: 18px 20px; border-radius: 26px; overflow: hidden; box-shadow: inset 0 1px 0 rgb(255 255 255 / 0.5), 0 18px 34px rgb(200 70 30 / 0.24); }
.needs__first > div { position: relative; display: flex; flex-direction: column; min-width: 0; inline-size: 100%; }
.needs__first::after { content: ''; position: absolute; inset-inline: 0; inset-block-end: 0; block-size: 62%; background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='300' height='180' preserveAspectRatio='none'%3E%3Cg fill='none' stroke='%23fff' stroke-opacity='.28'%3E%3Cpath d='M-5 60C60 20 110 110 170 70S260 30 305 60M-5 78C60 38 110 128 170 88S260 48 305 78M-5 96C60 56 110 146 170 106S260 66 305 96M-5 114C60 74 110 164 170 124S260 84 305 114M-5 132C60 92 110 182 170 142S260 102 305 132M-5 150C60 110 110 200 170 160S260 120 305 150'/%3E%3C/g%3E%3C/svg%3E") 0 0 / 100% 100%; pointer-events: none; }
.needs__first > div { z-index: 1; }
.needs__kind { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); margin: 0 0 6px; font-size: var(--type-1); }
/* What the signal holds, in two or three words. The heading carries no figure and no finding. */
.needs__name { margin: 0; padding: 2px 11px; border-radius: 99px; background: #260a02; color: #ffd9c9; font-size: var(--type-0); font-weight: 600; }
.needs__figure { margin: 0; font-size: 29px; line-height: var(--leading-tight); font-weight: 700; letter-spacing: -0.03em; overflow-wrap: anywhere; }
.needs__figure :deep(.fig__run) { white-space: nowrap; }
.needs__figure :deep(.fig__code) { font-size: 12px; letter-spacing: 0; font-weight: 400; }
.needs__kind strong { font-weight: 600; }
.needs__title { margin: 0; font-size: 23px; line-height: 1.25; font-weight: 700; letter-spacing: -0.015em; overflow-wrap: anywhere; }
/* Under a figure the sentence is a reading of it, not a second headline. */
.needs__title--under { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; letter-spacing: 0; }
.needs__title a { color: inherit; text-decoration: none; }
.needs__title a::after { content: ''; position: absolute; inset: -18px -20px; }
.needs__title a:hover { text-decoration: underline; }
.needs__note { display: -webkit-box; margin: 6px 0 0; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; font-size: var(--type-0); line-height: 1.55; }
.needs__acts { position: relative; z-index: 1; display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.needs__nothing { display: flex; align-items: center; gap: var(--space-2); margin: 0; padding: var(--space-5); background: var(--tile); border-radius: var(--corner-tile); color: var(--text-2); }
.needs__rest { position: relative; padding: 5px 18px 6px; }
.needs__rest > :not(.ground) { position: relative; z-index: 1; }
.needs__others { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.needs__others li { padding-block: 5px; }
.needs__others li + li { border-block-start: 1px solid var(--line); }
.needs__row { display: flex; align-items: baseline; justify-content: space-between; gap: 2px var(--space-4); color: var(--text-3); font-size: var(--type-0); text-decoration: none; }
.needs__row span:only-child { font-weight: 500; }
.needs__row > span:first-child { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
a.needs__row:hover span:first-child { text-decoration: underline; }
.needs__rowFigure { font-variant-numeric: tabular-nums; font-weight: 650; color: var(--text); }
.needs__rowSays { display: -webkit-box; margin: 0; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; font-size: var(--type-1); line-height: 1.4; font-weight: 500; color: var(--text); }
.needs__when { flex: none; color: var(--text-3); }
.needs__when--late { color: var(--critical); }
.needs__more { margin: 0; font-size: var(--type-0); }
.needs__more a { display: inline-flex; align-items: center; gap: 4px; min-height: 28px; color: var(--accent-ink); font-weight: 600; text-decoration: none; }
@media (min-width: 1100px) { .needs { grid-column: span 3; } }
</style>
