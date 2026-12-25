/*
 * A list of the center whose filters and page stand in the address. The office and what the frame narrows
 * by come with it.
 *
 *     const list = useWorkforceList((ask, params) => ask('/orders', params), ['state', 'q']);
 *     <DataTable :rows="list.rows.value" … />
 *     <TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
 */
import { listOver } from './centerList.js';
import { useWorkforceResource, useWorkforceView } from './useWorkforceView.js';

export const useWorkforceList = listOver(useWorkforceView, useWorkforceResource);
