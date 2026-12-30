<script setup>
/*
 * Tasks that stopped because nobody allowed the money for them, or because a limit has no room left: how many, the first of them by name with
 * who does it and until when, and the budget that lets them go on. Why nearly all wait is said once over them. Lime is for whoever may ask.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import DueDay from '../shared/DueDay.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { pageOfEmployee, pageOfOrder } from '../../../lib/workforce/cost.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    orders: { type: Array, required: true },
    /** How many there are, where the list shows the first of them. */
    all: { type: Number, required: true },
    /** Some may need a right its reader lacks. They are neither listed nor counted. */
    mayBeMore: { type: Boolean, default: false },
    /** Whether this reader may ask for the money. */
    mayAsk: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const opens = useOpenable();
const way = computed(() => opens('/workforce/costs/budgets'));
const say = (key, words) => t(`workforce.cost.waits.${key}`, words);
const count = (value) => formatNumber(value, { locale: locale.value });
const FIRST = 3;
const why = (order) => inLocale(order.said, 'text', locale.value);
const usual = computed(() => (props.orders.length > 1 ? theUsual(props.orders.map(why)) ?? null : null));
const parts = computed(() => [{ key: 'first', rows: props.orders.slice(0, FIRST) }, { key: 'rest', rows: props.orders.slice(FIRST) }].filter(({ rows }) => rows.length > 0));
</script>

<template>
  <Tile v-bind="onSignal(mayAsk)" :title="say('title')" :grips="grips">
    <div class="waits">
      <p class="waits__n big">{{ count(all) }}</p>
      <DotCount :count="all" :lines="2" />
      <p v-if="usual" class="waits__why">{{ usual }}</p>
      <component :is="part.key === 'rest' ? 'details' : 'div'" v-for="part in parts" :key="part.key">
        <summary v-if="part.key === 'rest'">{{ t('workforce.cost.waits.rest', { n: count(part.rows.length) }) }}</summary>
        <ul class="waits__rows"><li v-for="order in part.rows" :key="order.order">
          <OpenableName :to="pageOfOrder(order.order)"><bdi>{{ order.title ?? t('workforce.cost.numbered.order', { n: order.order }) }}</bdi></OpenableName>
          <p><OpenableName v-if="order.deployment" :to="pageOfEmployee(order.deployment)"><bdi>{{ inLocale(order, 'employee', locale) }}</bdi></OpenableName><bdi v-else-if="order.person">{{ order.person }}</bdi><span v-else>{{ say('nobody') }}</span>
            <span v-if="order.due_on" class="waits__due"><DueDay :on="order.due_on" :late="order.is_overdue" /></span> <span v-if="order.since">{{ isolateFigures(`${say('since')} ${formatDateTime(order.since, locale)}`) }}</span></p>
          <p v-if="why(order) !== usual">{{ why(order) }}</p>
        </li></ul>
      </component>
      <p v-if="all > orders.length" class="waits__note">{{ say('some', { shown: count(orders.length), all: count(all) }) }}</p>
      <p v-if="mayBeMore" class="waits__note">{{ t('workforce.cost.load.more') }}</p>
      <UiButton v-if="mayAsk && way" variant="primary" class="waits__act" :to="way">{{ t('workforce.cost.off.set') }}</UiButton>
    </div>
  </Tile>
</template>

<style scoped>
.waits { display: flex; flex: 1 1 auto; flex-direction: column; align-items: stretch; gap: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.waits p { margin: 0; }
.waits .waits__n { font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.waits .waits__why { font-size: var(--type-2); font-weight: var(--weight-name); }
.waits__rows { display: grid; margin: 0; padding: 0; list-style: none; }
.waits__rows li { padding-block: var(--space-2); border-block-start: 1px solid currentColor; font-size: var(--type-2); }
.waits__rows li > p { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); }
.waits__due :deep(.due--late) { color: inherit; }
.waits__act { align-self: start; margin-block-start: auto; }
.waits summary { display: inline-flex; align-items: center; min-block-size: 44px; }
</style>
