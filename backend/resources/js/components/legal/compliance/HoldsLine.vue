<script setup>
/*
 * What stands as it should, in one line: the word, how many, and their names, each leading to its own. A press on the word opens the
 * same things as full rows (the slot), for whoever wants what is written of them.
 */
import { computed, ref } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The word for how all of them stand. */
    word: { type: String, required: true },
    /** `{ key, name, to? }` */
    items: { type: Array, required: true },
    /** The mark before the word, by `lib/icons.js`. */
    icon: { type: String, default: 'done' },
    hue: { type: String, default: 'teal' },
    /** The word carries a figure of its own. */
    counted: { type: Boolean, default: true },
});

const FEW = 6;
const { t, locale } = useI18n();
const isOpen = ref(false);
const count = (n) => formatNumber(n, { locale: locale.value });
const named = computed(() => props.items.slice(0, FEW));
</script>

<template>
  <div v-if="items.length > 0" class="holds" :class="hue ? `hue-${hue}` : null">
    <component :is="$slots.default ? 'button' : 'p'" class="holds__word" v-bind="$slots.default ? { type: 'button', 'aria-expanded': isOpen } : {}" @click="isOpen = !isOpen">
      <UiIcon :name="icon" :size="16" class="holds__mark" />{{ word }}<span v-if="counted && items.length > 1" class="num">{{ count(items.length) }}</span>
      <span v-if="$slots.default" class="holds__turn" aria-hidden="true"><UiIcon name="chevron" class="mirror" :size="14" /></span>
    </component>
    <ul v-if="!isOpen" class="holds__names">
      <li v-for="one in named" :key="one.key"><router-link v-if="one.to" :to="one.to"><bdi>{{ one.name }}</bdi></router-link><bdi v-else>{{ one.name }}</bdi></li>
      <li v-if="items.length > FEW"><button type="button" class="holds__all" @click="isOpen = true">{{ t('legal.compliance.showAll', { n: count(items.length) }) }}</button></li>
    </ul>
    <div v-else class="holds__rows"><slot /></div>
  </div>
</template>

<style scoped>
.holds { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-read); }
.holds__word { display: inline-flex; align-items: center; gap: var(--space-2); margin: 0; padding: var(--space-1) 0; border: 0; background: none; font: inherit; font-weight: var(--weight-name); color: var(--text-2); }
button.holds__word { cursor: pointer; }
button.holds__word:hover { color: var(--text); }
.holds__mark { color: var(--ink); }
.holds__turn { display: inline-flex; color: var(--text-3); transition: transform var(--time-quick) var(--spring); }
[aria-expanded='true'] .holds__turn { transform: rotate(90deg); }
[dir='rtl'] [aria-expanded='true'] .holds__turn { transform: rotate(-90deg); }
.holds__names { display: flex; flex-wrap: wrap; flex: 1 1 12rem; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; color: var(--text); }
.holds__names a { color: inherit; text-decoration: none; }
.holds__names a:hover { text-decoration: underline; }
.holds__all { padding: 0; border: 0; background: none; font: inherit; color: var(--text-2); text-decoration: underline; cursor: pointer; }
.holds__rows { flex: 1 0 100%; min-inline-size: 0; }
@media (max-width: 640px) { .holds__names a, .holds__word { min-block-size: 44px; align-items: center; display: inline-flex; } }
</style>
