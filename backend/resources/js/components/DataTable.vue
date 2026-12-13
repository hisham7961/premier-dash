<script setup>
/*
 * The one table in the app.
 *
 * Sorting is server-side by design: the browser holds one page, so sorting what it holds
 * would reorder 25 rows out of 1,179 and look like a bug. A click on a sortable header
 * emits the field and lets the page re-query.
 *
 * Columns are declared by the page as
 *   { key, label, sortable, align, width, mono, numeric }
 * and the row cell is rendered by a named slot `cell-<key>` when the page needs more than
 * plain text.
 */
import { useI18n } from '../i18n/index.js';
import StateBlock from './StateBlock.vue';

const props = defineProps({
    columns: { type: Array, required: true },
    rows: { type: Array, default: () => [] },
    rowKey: { type: String, default: 'id' },
    sort: { type: String, default: null },
    direction: { type: String, default: 'desc' },
    loading: { type: Boolean, default: false },
    error: { type: Boolean, default: false },
    emptyText: { type: String, default: null },
    rowTo: { type: Function, default: null },
});
const emit = defineEmits(['sort', 'retry']);

const { t } = useI18n();

function onSort(column) {
    if (!column.sortable) return;
    const nextDirection = props.sort === column.key && props.direction === 'desc' ? 'asc' : 'desc';
    emit('sort', { sort: column.key, direction: props.sort === column.key ? nextDirection : column.defaultDirection ?? 'desc' });
}

function ariaSort(column) {
    if (!column.sortable) return undefined;
    if (props.sort !== column.key) return 'none';
    return props.direction === 'asc' ? 'ascending' : 'descending';
}
</script>

<template>
    <div class="table-wrap">
        <StateBlock v-if="loading" state="loading" :rows="6" />
        <StateBlock v-else-if="error" state="error" @retry="$emit('retry')" />
        <StateBlock v-else-if="!rows.length" state="empty" :body="emptyText ?? t('table.noResults')" :retryable="false" />

        <table v-else class="table">
            <thead>
                <tr>
                    <th
                        v-for="column in columns"
                        :key="column.key"
                        scope="col"
                        :style="column.width ? { width: column.width } : undefined"
                        :class="[`align-${column.align ?? 'start'}`, { 'th--sortable': column.sortable }]"
                        :aria-sort="ariaSort(column)"
                    >
                        <button v-if="column.sortable" type="button" class="th__button" @click="onSort(column)">
                            {{ column.label }}
                            <span v-if="sort === column.key" aria-hidden="true" class="th__arrow">
                                {{ direction === 'asc' ? '↑' : '↓' }}
                            </span>
                        </button>
                        <template v-else>{{ column.label }}</template>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in rows"
                    :key="row[rowKey]"
                    :class="{ 'tr--link': rowTo }"
                    @click="rowTo ? $router.push(rowTo(row)) : null"
                >
                    <td
                        v-for="column in columns"
                        :key="column.key"
                        :class="[`align-${column.align ?? 'start'}`, { mono: column.mono, num: column.numeric }]"
                    >
                        <slot :name="`cell-${column.key}`" :row="row" :value="row[column.key]">
                            <!-- bdi, because a cell often holds a name in the other script. -->
                            <bdi>{{ row[column.key] ?? '—' }}</bdi>
                        </slot>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<style scoped>
.table-wrap {
    width: 100%;
    overflow-x: auto;
}
.table {
    width: 100%;
    border-collapse: collapse;
    font-size: 14px;
}
.table th {
    text-align: start;
    font-size: 12.5px;
    font-weight: 600;
    letter-spacing: 0.02em;
    color: var(--text-muted);
    padding: 10px 12px;
    border-bottom: 1px solid var(--border);
    background: var(--surface-sunken);
    white-space: nowrap;
}
.table td {
    padding: 11px 12px;
    border-bottom: 1px solid var(--border);
    color: var(--text);
    vertical-align: middle;
}
.table tbody tr:last-child td {
    border-bottom: 0;
}
.tr--link {
    cursor: pointer;
}
.tr--link:hover td {
    background: var(--surface-sunken);
}
.align-start { text-align: start; }
.align-end { text-align: end; }
.align-center { text-align: center; }
.th__button {
    border: 0;
    background: transparent;
    font: inherit;
    font-weight: 600;
    color: inherit;
    cursor: pointer;
    padding: 0;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}
.th__arrow {
    font-size: 11px;
    color: var(--brand-600);
}
</style>
