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
    <ul v-if="others.length > 0" class="needs__others">
      <li v-for="item in others" :key="item.key">
        <!-- A matter under the first keeps its name and its figure: the line is a row of the same register, not a sentence. -->
        <component :is="openable(item.to) ? RouterLink : 'span'" v-bind="openable(item.to) ? { to: openable(item.to) } : {}" class="needs__row">
          <span>{{ item.kind ?? item.title }}</span>
          <span v-if="item.figure" class="needs__rowFigure"><FigureText :metric="item.figure.metric" :kind="item.figure.kind ?? 'money'" /></span>
          <span v-else-if="item.when" class="needs__when" :class="{ 'needs__when--late': item.isLate }"><bdi>{{ item.when }}</bdi></span>
        </component>
        <p v-if="item.kind && item.title" class="needs__rowSays">{{ item.title }}</p>
      </li>
    </ul>
    <p v-if="more && openable(more.to)" class="needs__more"><RouterLink :to="openable(more.to)">{{ more.label }}</RouterLink></p>
  </section>
</template>

<style scoped>
.needs { display: flex; flex-direction: column; min-width: 0; }
.needs__first { padding: var(--space-5); border-radius: var(--corner-tile); }
.needs__kind { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); margin: 0 0 var(--space-4); font-size: var(--type-1); }
/* What the signal holds, in two or three words. The heading carries no figure and no finding. */
.needs__name { margin: 0; font: inherit; font-weight: 500; }
.needs__figure { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: 300; overflow-wrap: anywhere; }
.needs__figure :deep(.fig__code) { font-size: var(--type-3); font-weight: 400; }
.needs__kind strong { font-weight: 500; }
.needs__title { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: 500; overflow-wrap: anywhere; }
/* Under a figure the sentence is a reading of it, not a second headline. */
.needs__title--under { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-3); }
.needs__title a { color: inherit; text-decoration: none; }
.needs__title a:hover { text-decoration: underline; }
.needs__rowFigure { font-variant-numeric: tabular-nums; }
.needs__rowSays { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.needs__note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.needs__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-5); }
.needs__nothing { display: flex; align-items: center; gap: var(--space-2); margin: 0; padding: var(--space-5); background: var(--tile); border-radius: var(--corner-tile); color: var(--text-2); }
.needs__others { margin: var(--space-2) 0 0; padding: 0 var(--space-5); list-style: none; font-size: var(--type-1); }
/* What waits is a list of matters, not a ledger page: the room round a row holds it apart from the next (SYSTEM.md).
   A sentence that needs the whole width has it, and its day stands under it. */
.needs__row { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 2px var(--space-4); min-height: 44px; padding-block: var(--space-3); color: var(--text); text-decoration: none; }
a.needs__row:hover span:first-child { text-decoration: underline; }
.needs__when { flex: none; color: var(--text-3); }
.needs__when--late { color: var(--critical); }
.needs__more { margin: var(--space-2) 0 0; padding-inline: var(--space-5); font-size: var(--type-1); }
.needs__more a { color: var(--text-2); }
@media (max-width: 640px) { .needs__first, .needs__nothing { padding: var(--space-4); } .needs__others, .needs__more { padding-inline: var(--space-4); } }
</style>
