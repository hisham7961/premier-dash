<script setup>
/*
 * In what order the rows stand, for a register whose rows are lines and have no headings to press.
 *
 *     <SortField :sort="query.sort" :direction="query.direction" :fields="[{ key: 'date', label: t('orders.date') }]" @sort="setSort" />
 *
 * It says what a pressed heading says, `{ sort, direction }`, so a page takes it where it took the heading. A field that is
 * a name begins at its beginning (`first: 'asc'`), a day or an amount at its largest.
 */
import { computed } from 'vue';
import UiField from './UiField.vue';
import UiIcon from './UiIcon.vue';
import UiSelect from './UiSelect.vue';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    sort: { type: String, default: null },
    direction: { type: String, default: 'desc' },
    /** `[{ key, label, first? }]`, each one a field the server sorts by. */
    fields: { type: Array, required: true },
});
const emit = defineEmits(['sort']);

const { t } = useI18n();
const options = computed(() => props.fields.map(({ key, label }) => ({ value: key, label })));
const isUp = computed(() => props.direction === 'asc');

const choose = (key) => emit('sort', { sort: key, direction: props.fields.find((one) => one.key === key)?.first ?? 'desc' });
const turn = () => emit('sort', { sort: props.sort, direction: isUp.value ? 'desc' : 'asc' });
</script>

<template>
  <div class="order">
    <UiField :label="t('table.sortBy')">
      <UiSelect :model-value="sort" :options="options" @update:model-value="choose" />
    </UiField>
    <button type="button" class="order__way" :aria-label="t(isUp ? 'table.ascending' : 'table.descending')" :title="t(isUp ? 'table.ascending' : 'table.descending')" @click="turn">
      <UiIcon :name="isUp ? 'sortUp' : 'sortDown'" :size="16" />
    </button>
  </div>
</template>

<style scoped>
/* One pill: what the rows are sorted by, and at its end which way. */
.order { display: flex; align-items: center; min-width: 0; max-width: 100%; padding-inline-start: var(--space-4); border-radius: var(--corner-tile); background: var(--control-ground, var(--tile)); }
.order > :deep(.field) { display: flex; flex: 1 1 auto; flex-direction: row; align-items: center; gap: var(--space-2); min-width: 0; }
.order > :deep(.field) > .field__label { flex: none; color: var(--text-3); font-size: var(--type-1); font-weight: 400; }
.order > :deep(.field) > .select { inline-size: auto; min-inline-size: 0; padding-inline: var(--space-1) var(--space-2); border: 0; background-color: transparent; }
.order__way { display: grid; flex: none; place-items: center; inline-size: 44px; block-size: 44px; padding: 0; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); cursor: pointer; }
.order__way:hover { color: var(--text); }
.order > :deep(.field) > :focus-visible, .order__way:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; }
@media (max-width: 640px) { .order { flex: 1 1 calc(50% - var(--space-2)); align-self: stretch; } .order > :deep(.field) > .field__label { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); } }
</style>
