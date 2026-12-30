<script setup>
/*
 * What can be done to a record, and its neighbours in the list as two round buttons (`useTurns`): beside its name, and in a hand
 * under what the record says, so that its figure is read before anything is pressed.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import UiIcon from '../UiIcon.vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    turns: { type: Object, default: null },
    /** The corner over it is taken out. */
    cut: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const openable = useOpenable();
const way = (to) => (typeof to === 'string' ? openable(to) : to);
const ways = computed(() => [
    { key: 'before', to: way(props.turns?.before), icon: 'up', label: t('records.before') },
    { key: 'after', to: way(props.turns?.after), icon: 'down', label: t('records.after') },
]);
const n = (value) => formatNumber(value, { locale: locale.value, decimals: 0 });
</script>

<template>
  <div class="acts" :class="{ 'acts--cut': cut }">
    <slot />
    <div v-if="turns" class="acts__turns">
      <span class="acts__at num">{{ n(turns.at) }}/{{ n(turns.of) }}</span>
      <template v-for="one in ways" :key="one.key">
        <RouterLink v-if="typeof one.to === 'string'" class="acts__turn" :to="one.to" :aria-label="one.label" :title="one.label"><UiIcon :name="one.icon" :size="18" /></RouterLink>
        <button v-else type="button" class="acts__turn" :disabled="!one.to" :aria-label="one.label" :title="one.label" @click="one.to?.()"><UiIcon :name="one.icon" :size="18" /></button>
      </template>
    </div>
  </div>
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-2); }
.acts--cut { margin-inline-end: var(--space-7); }
.acts__turns { display: flex; align-items: center; gap: var(--space-1); }
.acts__at { padding-inline: var(--space-1); font-size: var(--type-0); color: var(--text-2); }
.acts__turn { display: grid; place-items: center; inline-size: 40px; block-size: 40px; padding: 0; border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text); cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.acts__turn:hover:not(:disabled) { background: var(--bone); color: var(--on-bone); }
.acts__turn:disabled { opacity: 0.45; cursor: default; }
@media (max-width: 640px) {
    .acts { justify-content: flex-start; }
    .acts--cut { margin-inline-end: 0; }
    .acts__at { display: none; }
    .acts__turns { margin-inline-start: auto; }
}
</style>
