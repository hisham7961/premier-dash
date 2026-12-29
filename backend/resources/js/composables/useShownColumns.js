/*
 * Which columns of a list this reader wants to see. The choice is kept in this browser for each list and sent nowhere.
 *
 *     const choice = useShownColumns('suppliers', columns, () => meta.value?.sort);
 * One place that shows one list after another gives the name as a getter, and each list has its own choice.
 *
 *     <ColumnsMenu :choice="choice" />   <DataTable :columns="choice.shown.value" … />
 *
 * The column that names the row cannot leave, and the one the rows are in the order of stays as long as they are: an order whose reason is
 * out of sight reads as none. What is kept is what was put away, so that a column which is new, or newly this reader's, is seen.
 */
import { computed, ref, toValue, watch } from 'vue';

const KEY = 'premier.columns.';

function read(list) {
    try {
        const kept = JSON.parse(globalThis.localStorage?.getItem(KEY + list) ?? '[]');
        return Array.isArray(kept) ? kept.filter((key) => typeof key === 'string') : [];
    } catch { return []; }
}

export function useShownColumns(list, columns, sort = () => null) {
    const away = ref(read(toValue(list)));
    if (typeof list === 'function') watch(list, (name) => { away.value = read(name); }, { flush: 'sync' });
    const keep = (keys) => {
        away.value = keys;
        try { globalThis.localStorage?.setItem(KEY + toValue(list), JSON.stringify(keys)); } catch { /* A browser that keeps nothing keeps the choice for this page. */ }
    };
    const names = (column, at) => column.primary || (at === 0 && !columns.value.some(({ primary }) => primary));
    const choices = computed(() => columns.value.map((column, at) => {
        const stays = Boolean(names(column, at) || column.key === sort());
        return { key: column.key, label: column.label, stays, isShown: stays || !away.value.includes(column.key) };
    }));

    return {
        choices,
        shown: computed(() => columns.value.filter((_, at) => choices.value[at].isShown)),
        hidden: computed(() => choices.value.filter(({ isShown }) => !isShown).length),
        turn: (key) => keep(away.value.includes(key) ? away.value.filter((one) => one !== key) : [...away.value, key]),
        all: () => keep([]),
    };
}
