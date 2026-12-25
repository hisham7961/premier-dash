/*
 * A list of the center whose filters and page stand in the address, so that a link opens on the same
 * rows and the way back returns to them. Whom it is about and what the frame narrows by come with it.
 *
 *     const list = useStrategyList((ask, params) => ask('/parties', params), ['state', 'q']);
 *     <DataTable :rows="list.rows.value" … />
 *     <TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
 */
import { listOver } from './centerList.js';
import { useStrategyResource, useStrategyView } from './useStrategyView.js';

export const useStrategyList = listOver(useStrategyView, useStrategyResource);
