<script setup>
/*
 * Who or what a row is of, in a cell or at the head of a card: a mark with its first letter, its name, and a word about it.
 *
 *     <Party :name="row.name" hue="orchid" :round="!row.is_company" :under="t('customers.individual')" />
 *
 * A business has a mark with corners and a person a round one, so that the two are told apart without a colour. A name in the other
 * script keeps its own direction. `icon` stands in the mark instead of the letter where the thing has no name of its own.
 */
import { computed } from 'vue';
import UiIcon from '../UiIcon.vue';

const props = defineProps({
    name: { type: String, required: true },
    under: { type: String, default: null },
    hue: { type: String, default: 'orchid' },
    round: { type: Boolean, default: false },
    icon: { type: String, default: null },
    /** No mark: where every row would bear the same one it tells none from the other. */
    plain: { type: Boolean, default: false },
});
const letter = computed(() => [...props.name.trim()][0] ?? '');
</script>

<template>
  <span class="party" :class="`hue-${hue}`">
    <i v-if="!plain" class="party__mark" :class="{ 'party__mark--round': round }" aria-hidden="true"><UiIcon v-if="icon" :name="icon" :size="18" /><template v-else>{{ letter }}</template></i>
    <span class="party__said"><span class="party__name" dir="auto">{{ name }}</span><small v-if="under || $slots.default" class="party__under"><slot>{{ under }}</slot></small></span>
  </span>
</template>

<style scoped>
.party { display: flex; align-items: center; gap: var(--space-3); min-inline-size: 0; }
.party__mark { display: grid; flex: none; place-items: center; inline-size: 38px; block-size: 38px; border-radius: var(--corner-small); background: color-mix(in srgb, var(--hue) 20%, var(--tile)); color: var(--hue-ink); font-style: normal; font-size: var(--type-2); font-weight: var(--weight-lead); }
.party__mark--round { border-radius: var(--corner-pill); }
.party__said { min-inline-size: 0; }
.party__name { display: block; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: break-word; }
.party__under { display: block; font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-3); }
</style>
