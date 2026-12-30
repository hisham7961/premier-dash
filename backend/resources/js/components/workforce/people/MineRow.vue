<script setup>
/* A piece of work that is mine or waits for my word, with its office and what can be done with it right here. */
import { computed } from 'vue';
import MineActs from './MineActs.vue';
import OrderRow from '../shared/OrderRow.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { inOffice } from '../../../lib/workforce/filters.js';
import { noteOf } from '../../../lib/workforce/work.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    order: { type: Object, required: true },
    /** Of `useWorkActs().offered`. */
    acts: { type: Array, required: true },
    busy: { type: String, default: null },
    /** What the reader has to come to on the page of the work, in a word: `to_review`. It leads there and stands before every act. */
    leads: { type: String, default: null },
    /** What every row of its list says, `{ stage, why }`, and whether the office stands over them. */
    usual: { type: Object, default: null },
    inOne: { type: Boolean, default: false },
    /** In whose hands it is stands with it where that is not the reader. */
    own: { type: Boolean, default: false },
});
defineEmits(['act']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.${key}`, values);
/** The page of the work names its office, whichever is open. */
const line = computed(() => ({ ...props.order, to: inOffice(props.order.to, props.order.office.id) }));
const about = computed(() => [!props.inOne && inLocale(props.order.office, 'name', locale.value), props.order.accepted_at && word('mine.accepted', { when: formatDateTime(props.order.accepted_at, locale.value) })].filter(Boolean));
</script>

<template>
  <OrderRow :order="line" :own="own" :usual="usual">
    <div class="mine">
      <p v-if="order.note" class="mine__note"><bdi>{{ isolateFigures(noteOf(order, locale)) }}</bdi></p>
      <p v-if="about.length > 0" class="mine__about"><bdi v-for="text in about" :key="text">{{ isolateFigures(text) }}</bdi></p>
      <MineActs :order="order" :acts="acts" :busy="busy" :leads="leads" @act="$emit('act', $event)" />
    </div>
  </OrderRow>
</template>

<style scoped>
.mine { display: grid; gap: var(--space-2); }
.mine__note { max-width: 72ch; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.mine__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
