<script setup>
/* Who heard of the events in the list, of how many of them, and how many are written down only. Its way leads to what each kind sets off. */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Stretch from '../../marks/Stretch.vue';
import Tile from '../../layout/Tile.vue';
import { say } from '../../../lib/enterprise/hub.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    events: { type: Array, required: true },
    /** Everybody who can hear of one: `[{ code, en, ar }]`. */
    hearers: { type: Array, required: true },
    to: { type: Object, default: null },
});
const { t, locale } = useI18n();
const rows = computed(() => [
    ...props.hearers.map((one) => ({ key: one.code, name: say(one, locale.value), n: props.events.filter(({ turns }) => turns.some(({ hearer }) => hearer.code === one.code)).length, look: 'full' })),
    { key: 'nobody', name: t('enterprise.hub.nobody'), n: props.events.filter(({ turns }) => turns.length === 0).length, look: 'empty' },
].filter(({ n }) => n > 0));
</script>

<template>
  <Tile :title="t('enterprise.hub.heard')" :wide="12" :to="to" class="who">
    <ul class="who__rows">
      <li v-for="one in rows" :key="one.key">
        <span>{{ one.name }}</span><b><FigureText :value="one.n" kind="count" /></b>
        <Stretch class="who__bar" hue="aqua" :look="one.look" :round="5" :style="{ inlineSize: `${Math.max(2, (one.n / events.length) * 100)}%` }" />
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.who__rows { display: grid; gap: var(--space-3); margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.who__rows li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); }
.who__rows b { font-weight: var(--weight-figure); }
.who__bar { grid-column: 1 / -1; block-size: 10px; }
</style>
