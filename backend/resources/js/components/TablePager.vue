<script setup>
/*
 * Pagination driven by the API's own meta block: { page, per_page, total, last_page }.
 */
import { computed } from 'vue';
import UiIcon from './UiIcon.vue';
import UiSelect from './UiSelect.vue';
import { formatNumber } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';
import { isolateFigures } from './figureText.js';
import { useCloseRows } from '../composables/useCloseRows.js';

const props = defineProps({
    /** The rows over it are those of a table, which may stand closer. */
    rows: { type: Boolean, default: false },
    meta: { type: Object, default: null },
    perPageOptions: { type: Array, default: () => [25, 50, 100] },
});
const emit = defineEmits(['page', 'per-page']);

const { t, locale } = useI18n();
const { isClose, turn } = useCloseRows();

const page = computed(() => props.meta?.page ?? props.meta?.current_page ?? 1);
const lastPage = computed(() => props.meta?.last_page ?? 1);
const total = computed(() => props.meta?.total ?? 0);
/*
 * The page size in force is always one of the options, even when it is not one of the three
 * offered: a `select` whose value matches no option renders blank, so a link shared with
 * ?per_page=12 showed an empty box where the size should be.
 */
const options = computed(() => {
    const sizes = [...props.perPageOptions];
    const current = Number(props.meta?.per_page);
    if (current > 0 && !sizes.includes(current)) sizes.push(current);
    return sizes.sort((a, b) => a - b).map((n) => ({ value: n, label: String(n) }));
});
</script>

<template>
    <div v-if="meta" class="pager">
        <!-- `.figures`, not `.num`: this is a sentence. `.num` forces the run left to
             right, which turned "1,179 في المجموع" into "المجموع في 1,179". The figure
             inside it is isolated on its own. -->
        <p class="t-body-sm pager__count figures">
            {{ isolateFigures(t('table.total', { n: formatNumber(total, { locale }) })) }}
        </p>

        <div v-if="total > 0" class="pager__controls">
            <button v-if="rows" type="button" class="pager__close" :aria-pressed="isClose" @click="turn">{{ t('records.closeRows') }}</button>
            <label class="t-body-sm pager__perpage">
                <span>{{ t('table.perPage') }}</span>
                <UiSelect
                    :model-value="meta.per_page"
                    :options="options"
                    @update:model-value="$emit('per-page', Number($event))"
                />
            </label>
            <span class="pager__turns">
                <button type="button" :disabled="page <= 1" :aria-label="t('table.previous')" @click="$emit('page', page - 1)"><UiIcon name="chevron" class="mirror pager__back" :size="18" /></button>
                <span class="pager__page figures">{{ isolateFigures(t('table.page', { page, pages: lastPage })) }}</span>
                <button type="button" :disabled="page >= lastPage" :aria-label="t('table.next')" @click="$emit('page', page + 1)"><UiIcon name="chevron" class="mirror" :size="18" /></button>
            </span>
        </div>
    </div>
</template>

<style scoped>
.pager__back { rotate: 180deg; }
/* How many there are at one end, and at the other what turns the page: pills on the ground, like the bar over the list. */
.pager { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); padding: var(--space-3) var(--space-3) var(--space-2); }
.pager__count, .pager__page { margin: 0; color: var(--text-2); font-size: var(--type-1); }
.pager__controls { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.pager__perpage, .pager__close { display: flex; align-items: center; gap: var(--space-2); min-block-size: 44px; padding-inline: var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--control-ground, var(--tile)); color: var(--text-2); font: inherit; font-size: var(--type-1); }
.pager__close { cursor: pointer; }
.pager__close[aria-pressed='true'] { background: var(--bone); color: var(--on-bone); }
.pager__perpage { padding-inline-end: var(--space-1); }
.pager__perpage :deep(.select) { inline-size: auto; min-inline-size: 72px; border: 0; background-color: transparent; }
.pager__turns { display: flex; align-items: center; gap: var(--space-1); padding: var(--space-1); border-radius: var(--corner-pill); background: var(--control-ground, var(--tile)); }
.pager__page { padding-inline: var(--space-2); }
.pager__turns button { display: grid; place-items: center; inline-size: 40px; block-size: 40px; padding: 0; border: 0; border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); cursor: pointer; }
.pager__turns button:disabled { background: none; color: var(--text-3); cursor: default; }
@media (max-width: 640px) { .pager { padding-inline: var(--space-1); } .pager__controls { inline-size: 100%; justify-content: space-between; } .pager__close { display: none; } }
</style>
