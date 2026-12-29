<script setup>
/*
 * A record that cannot be shown, on its own page or beside its list: it is not there, the reader's role does not open it, or the server did
 * not answer. It names the kind of record and has one way back to the list it belongs to.
 *
 *     <RecordAway kind="order" :state="state" :error="error" page back="/orders" :list="t('orders.title')" @retry="load" />
 *     <RecordAway kind="order" :state="opened.state.value" :error="opened.error.value" :list="…" @retry="opened.load" @back="opened.open.value = null" />
 *
 * The way back is drawn for whoever can open the list; whoever cannot is given none.
 *
 * Trying again helps only where the server did not answer; `StateBlock` offers it there and nowhere else.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import StateBlock from '../StateBlock.vue';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `order`, `invoice`, `payment`, `delivery`, `purchase`, `customer`, `supplier`, `product`. */
    kind: { type: String, required: true },
    state: { type: String, required: true },
    error: { type: Object, default: null },
    page: { type: Boolean, default: false },
    /** Where its list stands; without it the press says `back` to whoever shows it. */
    back: { type: String, default: null },
    /** What the list is called. */
    list: { type: String, required: true },
});
defineEmits(['retry', 'back']);
const { t } = useI18n();
const opens = useOpenable();
const way = computed(() => (props.back ? opens(props.back) : null));
const is = computed(() => (props.error?.status === 404 ? 'missing' : props.state));
const title = computed(() => ({ missing: t(`records.away.${props.kind}`), forbidden: t(`records.closed.${props.kind}`) })[is.value] ?? null);
const body = computed(() => (is.value === 'missing' ? t('records.awayBody') : null));
</script>

<template>
  <StateBlock :state="is" :title="title" :body="body" :page="page" @retry="$emit('retry')">
    <template v-if="is !== 'loading'">
      <RouterLink v-if="way" :to="way" class="back">{{ t('records.backTo', { list }) }}</RouterLink>
      <button v-else-if="!back" type="button" class="back" @click="$emit('back')">{{ t('records.backTo', { list }) }}</button>
    </template>
  </StateBlock>
</template>

<style scoped>
.back { display: inline-flex; align-items: center; min-block-size: 44px; margin-block-start: var(--space-3); padding-inline: var(--space-5); border: 0; border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); text-decoration: none; cursor: pointer; }
.back:hover { text-decoration: underline; text-underline-offset: 4px; }
</style>
