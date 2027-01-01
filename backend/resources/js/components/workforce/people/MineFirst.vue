<script setup>
/* The first thing that is asked of the reader, by itself: whose it is, what it is about, why it waits, and what can be done with it here. */
import { computed } from 'vue';
import DueDay from '../shared/DueDay.vue';
import MineActs from './MineActs.vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import Tile from '../../layout/Tile.vue';
import WhoLine from '../shared/WhoLine.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { inOffice } from '../../../lib/workforce/filters.js';
import { isolateFigures } from '../../figureText.js';
import { noteOf } from '../../../lib/workforce/work.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    order: { type: Object, required: true },
    acts: { type: Array, required: true },
    busy: { type: String, default: null },
    leads: { type: String, default: null },
    /** It asks something of the reader: it stands on the signal. */
    asks: { type: Boolean, default: false },
    /** In whose hands it is stands with it where that is not the reader. */
    own: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['act']);
const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.mine.${key}`, values);
const why = computed(() => inLocale(props.order.why, 'text', locale.value));
</script>

<template>
  <Tile class="first" :title="word('first')" :hue="asks ? 'lime' : 'sky'" :grips="grips">
    <div class="first__in">
      <h3><OpenableName :to="inOffice(order.to, order.office.id)"><bdi>{{ inLocale(order, 'title', locale) }}</bdi></OpenableName></h3>
      <WhoLine v-if="!own" :who="order.who ?? null" :size="60" />
      <div class="first__says">
        <p v-if="order.note" class="first__note"><bdi>{{ isolateFigures(noteOf(order, locale)) }}</bdi></p>
        <p v-if="why">{{ isolateFigures(why) }}</p>
        <p class="first__about"><StateMark of="order" :state="order.stage" /><StatusChip v-if="['high', 'urgent'].includes(order.priority)" :tone="order.priority === 'urgent' ? 'danger' : 'warning'" :label="t(`workforce.parts.priority.${order.priority}`)" /><DueDay v-if="order.due" :on="order.due" :late="order.is_overdue" /><bdi>{{ inLocale(order.office, 'name', locale) }}</bdi><bdi v-if="order.accepted_at">{{ isolateFigures(word('accepted', { when: formatDateTime(order.accepted_at, locale) })) }}</bdi></p>
      </div>
      <MineActs prime :order="order" :acts="acts" :busy="busy" :leads="leads" @act="$emit('act', $event)" />
    </div>
  </Tile>
</template>

<style scoped>
.first :deep(.tile__body) { display: grid; }
.first__in { display: flex; flex-direction: column; gap: var(--space-4); }
.first__in > :last-child { margin-block-start: auto; }
.first h3 { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); overflow-wrap: anywhere; }
.first__says { display: grid; gap: var(--space-2); }
.first__says p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
/* On a desk the matter fills the piece as high as the kinds beside it. */
@media (min-width: 1080px) { .first__says { gap: var(--space-4); } .first__says .first__note { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); } }
.first__says .first__about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-1); }
</style>
