<script setup>
/* What the two sides are called, and where each stands. One name they share is written once, with both places under it. */
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** What `sidesOf` made of a question: `{ isOne, sides: [{ side, name, origin, isHidden }] }`. */
    sides: { type: Object, required: true },
    /** The first of them is the one the row before was about. */
    again: Boolean,
});
const { t } = useI18n();
</script>

<template>
  <span class="names">
    <span v-if="sides.isOne" class="names__side">
      <span class="names__name"><bdi>{{ sides.sides[0].name }}</bdi></span>
      <span v-for="{ side, origin } in sides.sides" :key="side" class="names__origin"><bdi>{{ origin }}</bdi></span>
    </span>
    <template v-else>
      <span v-for="({ side, name, origin, isHidden }, i) in sides.sides" :key="side" class="names__side" :class="{ 'is-again': again && i === 0 }">
        <span class="names__name" :class="{ 'is-hidden': isHidden }"><span v-if="i === 1" class="sr-only">{{ t('enterprise.links.orIs') }}{{ ' ' }}</span><bdi>{{ name }}</bdi></span>
        <span v-if="origin" class="names__origin"><bdi>{{ origin }}</bdi></span>
      </span>
    </template>
  </span>
</template>

<style scoped>
.names { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); min-inline-size: 0; }
.names__side { display: grid; align-content: start; min-inline-size: 0; }
.names__name { font-weight: var(--weight-name); overflow-wrap: anywhere; }
.names__name.is-hidden { font-weight: var(--weight-text); }
.names__origin { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.is-again { opacity: .72; }
.is-again .names__name { font-weight: var(--weight-text); }
</style>
