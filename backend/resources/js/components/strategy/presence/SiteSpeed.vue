<script setup>
/* How long the pages of a site take: the middle one and the slowest on one scale. A measurement of ours is not what a visitor waits. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import { dayOf, waitOf, weightOf } from '../../../lib/strategy/presence.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

/** `speed` of a site. */
const props = defineProps({ speed: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.site.${key}`, values);
const waits = computed(() => {
    const { middle_ms: middle, slowest_ms: slowest } = props.speed;
    if (middle === null) return [];

    return [{ key: 'middle', name: word('middle'), ms: middle }, { key: 'slowest', name: word('slowest'), ms: slowest }].filter(({ ms }) => ms !== null)
        .map((one) => ({ ...one, says: waitOf(one.ms, t, locale.value), wide: `${Math.max(3, (one.ms / Math.max(middle, slowest ?? 0, 1)) * 100)}%` }));
});
const timed = computed(() => [
    { key: 'size', label: word('size'), value: weightOf(props.speed.middle_bytes, t, locale.value), sentence: true },
    { key: 'pages', label: word('pagesTimed'), value: formatNumber(props.speed.pages, { locale: locale.value }) },
    { key: 'on', label: word('measured'), value: dayOf(props.speed.on, locale.value), sentence: true },
    { key: 'from', label: word('measuredFrom'), value: props.speed.from ?? word('noPlace'), sentence: true },
]);
</script>

<template>
  <Tile :title="word('speed')" :wide="12">
    <ul v-if="waits.length > 0" class="waits"><li v-for="one in waits" :key="one.key" :class="`is-${one.key}`"><b>{{ isolateFigures(one.says) }}</b><span>{{ one.name }}</span><i :style="{ inlineSize: one.wide }" aria-hidden="true" /></li></ul>
    <SaidLines :said="speed.said" />
    <template v-if="waits.length > 0" #foot><FactList :facts="timed" /><p class="note">{{ word('speedSubtitle') }}</p></template>
  </Tile>
</template>

<style scoped>
.waits { display: grid; gap: var(--space-3); margin: 0 0 var(--space-3); padding: 0; list-style: none; }
.waits li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.waits b { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.waits .is-middle b { font-size: var(--type-4); font-weight: var(--weight-lead); }
.waits i { flex: none; block-size: 12px; margin-block-start: var(--space-1); border-radius: 6px; background: var(--rest-lit); }
.waits li::after { content: ''; order: 1; flex-basis: 100%; }
.waits i { order: 2; }
.waits .is-middle i { background: linear-gradient(90deg, var(--teal-deep), var(--teal-lit)); }
.note { margin: var(--space-2) 0 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
</style>
