/*
 * A `useResource` that asks by itself, first when the page opens and again whenever its question
 * changes. This is how a new page loads what it shows:
 *
 *     const sales = useCompanyResource(
 *         (signal) => analytics.sales(filters.query, signal),
 *         () => filters.query,
 *     );
 *
 * The companies at the top and the reader belong to every question and are named by nobody.
 */
import { watch } from 'vue';
import { useFilterStore } from '../stores/filters.js';
import { useResource } from './useResource.js';

/**
 * The old answer goes first: one company's figures must never stand under another one's name, even
 * for the moment the new ones take. `load()` on what comes back asks the same question again and
 * leaves the answer on screen meanwhile.
 *
 * @param {() => boolean} ready whether there is a question to ask yet
 * @param {(signal: AbortSignal) => Promise<object>} loader
 * @param {Array<() => unknown>} question what the answer depends on
 */
export function followed(ready, loader, question) {
    const resource = useResource(loader, { ready });

    watch(question, () => {
        resource.clear();
        if (ready()) resource.load();
    }, { immediate: true });

    return resource;
}

/**
 * Something about the companies selected at the top of the page: `loader(signal)`.
 *
 * @param {() => unknown} also whatever else the answer depends on: the period, a filter
 * @param {() => boolean} ready whether there is a question to ask yet
 */
export function useCompanyResource(loader, also = () => null, ready = () => true) {
    const filters = useFilterStore();

    return followed(ready, loader, [() => filters.companies, also]);
}
