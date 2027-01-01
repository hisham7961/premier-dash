<script setup>
/* The budgets of several companies beside one another, each in a room of its own size: what is left full, what has gone hollow. Nothing is added up. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FigureText from '../../ui/FigureText.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import UseScales from '../look/UseScales.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rows: { type: Array, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.spend.beside.${key}`, values);
const state = (one) => (one.is_paused ? ['warning', 'paused'] : one.waiting > 0 ? ['warning', 'waiting'] : one.is_allowed ? ['positive', 'works'] : ['neutral', 'freeOnly']);
const count = (value) => formatNumber(value, { locale: locale.value });
const rooms = computed(() => props.rows.map((one) => {
    const [limit, left] = [Number(one.limit?.value ?? NaN), Number(one.left?.value ?? NaN)];

    return {
        id: one.company.id, name: inLocale(one.company, 'name', locale.value), standing: state(one), spent: one.spent, left: one.left, gone: limit > 0 ? `${Math.max(1, Math.min(100, ((limit - left) / limit) * 100))}%` : null,
        pages: [{ key: 'pages', name: word('pages'), used: one.pages.taken, most: one.pages.most, expected: null, says: one.pages.most === null ? null : t('strategy.spend.limits.of', { taken: count(one.pages.taken), most: count(one.pages.most) }) }],
    };
}));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')">
    <ul class="rooms">
      <li v-for="one in rooms" :key="one.id">
        <h3><OpenableName :to="{ path: '/strategy/budget', query: { entity: String(one.id) } }"><bdi>{{ one.name }}</bdi></OpenableName></h3>
        <StatusChip :tone="one.standing[0]" :label="word(one.standing[1])" />
        <span class="rooms__room" :class="{ 'is-shut': one.gone === null }" aria-hidden="true"><i v-if="one.gone" :style="{ inlineSize: one.gone }" /></span>
        <dl><div v-if="one.left"><dt>{{ word('left') }}</dt><dd class="big"><FigureText :metric="one.left" /></dd></div><div><dt>{{ word('spent') }}</dt><dd><FigureText :metric="one.spent" /></dd></div></dl>
        <UseScales class="hue-sky rooms__pages" :scales="one.pages" />
      </li>
    </ul>
  </CenterRegion>
</template>

<style scoped>
.rooms { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); gap: var(--space-6) var(--space-5); margin: 0; padding: 0; list-style: none; }
.rooms li { display: grid; align-content: start; justify-items: start; gap: var(--space-2); min-width: 0; }
.rooms h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.rooms__room { direction: ltr; display: block; inline-size: 100%; block-size: 64px; margin-block: var(--space-2); border-radius: var(--corner-inner); background: linear-gradient(90deg, var(--azure-deep), var(--azure-lit)); overflow: hidden; }
.rooms__room i { display: block; block-size: 100%; border-inline-end: 3px solid var(--tile); background: var(--rest-lit); }
.rooms__room.is-shut { background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 8px); }
.rooms dl { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3) var(--space-5); margin: 0; }
.rooms dt { font-size: var(--type-1); color: var(--text-3); }
.rooms dd { margin: 0; font-size: var(--type-2); }
.rooms dd.big { font-size: var(--type-5); }
.rooms__pages { inline-size: 100%; margin-block-start: var(--space-3); }
</style>
