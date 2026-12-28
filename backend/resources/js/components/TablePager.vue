<script setup>
/*
 * Pagination driven by the API's own meta block: { page, per_page, total, last_page }.
 */
import { computed } from 'vue';
import UiButton from './UiButton.vue';
import UiSelect from './UiSelect.vue';
import { formatNumber } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';
import { isolateFigures } from './figureText.js';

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
        <!-- `.figures`, not `.num`: this is a sentence. `.num` forces the run left to
             right, which turned "1,179 في المجموع" into "المجموع في 1,179". The figure
             inside it is isolated on its own. -->
        <p class="t-body-sm pager__count figures">
            {{ isolateFigures(t('table.total', { n: formatNumber(total, { locale }) })) }}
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
            <span class="t-body-sm pager__page figures">{{ isolateFigures(t('table.page', { page, pages: lastPage })) }}</span>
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
    gap: var(--space-3);
    flex-wrap: wrap;
    padding: var(--space-3) var(--space-1) 0;
}
.pager__count,
.pager__page {
    margin: 0;
    color: var(--text-muted);
}
.pager__controls {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
}
.pager__perpage {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    color: var(--text-muted);
}
.pager__perpage :deep(.select) {
    width: auto;
    min-width: 72px;
}
</style>
