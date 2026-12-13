<script setup>
/*
 * Pagination driven by the API's own meta block: { page, per_page, total, last_page }.
 */
import { computed } from 'vue';
import UiButton from './UiButton.vue';
import UiSelect from './UiSelect.vue';
import { formatNumber } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    meta: { type: Object, default: null },
    perPageOptions: { type: Array, default: () => [25, 50, 100] },
});
const emit = defineEmits(['page', 'per-page']);

const { t, locale } = useI18n();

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
        <p class="t-body-sm pager__count num">
            {{ t('table.total', { n: formatNumber(total, { locale }) }) }}
        </p>

        <div class="pager__controls">
            <label class="t-body-sm pager__perpage">
                <span>{{ t('table.perPage') }}</span>
                <UiSelect
                    :model-value="meta.per_page"
                    :options="options"
                    @update:model-value="$emit('per-page', Number($event))"
                />
            </label>

            <UiButton size="sm" variant="secondary" :disabled="page <= 1" @click="$emit('page', page - 1)">
                {{ t('table.previous') }}
            </UiButton>
            <span class="t-body-sm pager__page num">{{ t('table.page', { page, pages: lastPage }) }}</span>
            <UiButton size="sm" variant="secondary" :disabled="page >= lastPage" @click="$emit('page', page + 1)">
                {{ t('table.next') }}
            </UiButton>
        </div>
    </div>
</template>

<style scoped>
.pager {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    padding: 12px 4px 0;
}
.pager__count,
.pager__page {
    margin: 0;
    color: var(--text-muted);
}
.pager__controls {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}
.pager__perpage {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--text-muted);
}
.pager__perpage :deep(.select) {
    width: auto;
    min-width: 72px;
}
</style>
