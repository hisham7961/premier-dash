<script setup>
/*
 * What waits for the reader: the first by itself on the signal, where it can be decided, and the others under it as lines.
 *
 *     <NeedsYou :title="…" :items="[{ key, kind, title, note, when, to, isLate }]">
 *         <template #acts="{ item }"><UiButton …>…</UiButton></template>
 *     </NeedsYou>
 *
 * Nothing waiting is said in one line and takes no signal. `more` is the way to all of them.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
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
      <p class="needs__kind"><span>{{ first.kind ?? title }}</span><strong v-if="first.when"><bdi>{{ first.when }}</bdi></strong></p>
      <h2 class="needs__title"><RouterLink v-if="openable(first.to)" :to="openable(first.to)">{{ first.title }}</RouterLink><template v-else>{{ first.title }}</template></h2>
      <p v-if="first.note" class="needs__note">{{ first.note }}</p>
      <slot name="first" :item="first" />
      <div v-if="$slots.acts" class="needs__acts"><slot name="acts" :item="first" /></div>
    </div></article>
    <p v-else class="needs__nothing"><UiIcon name="done" :size="18" />{{ nothing }}</p>
    <ul v-if="others.length > 0" class="needs__others">
      <li v-for="item in others" :key="item.key">
        <RouterLink v-if="openable(item.to)" :to="openable(item.to)" class="needs__row"><span>{{ item.title }}</span><span v-if="item.when" class="needs__when" :class="{ 'needs__when--late': item.isLate }"><bdi>{{ item.when }}</bdi></span></RouterLink>
        <span v-else class="needs__row"><span>{{ item.title }}</span><span v-if="item.when" class="needs__when" :class="{ 'needs__when--late': item.isLate }"><bdi>{{ item.when }}</bdi></span></span>
      </li>
    </ul>
    <p v-if="more && openable(more.to)" class="needs__more"><RouterLink :to="openable(more.to)">{{ more.label }}</RouterLink></p>
  </section>
</template>

<style scoped>
.needs { display: flex; flex-direction: column; min-width: 0; }
.needs__first { padding: var(--space-5); border-radius: var(--corner-tile); }
.needs__kind { display: flex; justify-content: space-between; gap: var(--space-3); margin: 0 0 var(--space-4); font-size: var(--type-1); }
.needs__kind strong { font-weight: 500; }
.needs__title { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: 500; overflow-wrap: anywhere; }
.needs__title a { color: inherit; text-decoration: none; }
.needs__title a:hover { text-decoration: underline; }
.needs__note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.needs__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-5); }
.needs__nothing { display: flex; align-items: center; gap: var(--space-2); margin: 0; padding: var(--space-5); background: var(--tile); border-radius: var(--corner-tile); color: var(--text-2); }
.needs__others { margin: var(--space-2) 0 0; padding: 0 var(--space-5); list-style: none; font-size: var(--type-1); }
/* What waits is a list of matters, not a ledger page: the room round a row holds it apart from the next (SYSTEM.md). */
.needs__row { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-4); min-height: 44px; padding-block: var(--space-3); color: var(--text); text-decoration: none; }
a.needs__row:hover span:first-child { text-decoration: underline; }
.needs__when { flex: none; color: var(--text-3); }
.needs__when--late { color: var(--critical); }
.needs__more { margin: var(--space-2) 0 0; padding-inline: var(--space-5); font-size: var(--type-1); }
.needs__more a { color: var(--text-2); }
@media (max-width: 640px) { .needs__first, .needs__nothing { padding: var(--space-4); } .needs__others, .needs__more { padding-inline: var(--space-4); } }
</style>
