/*
 * The way to where a request of the center is answered: among all requests for whoever may open that page, and for anybody else to what
 * waits for them in the tower, which has nothing to do with the legal center. Null where this reader has neither.
 */
import { computed } from 'vue';
import { useEnterpriseView } from './useEnterpriseView.js';
import { useOpenable } from './useOpenable.js';

export function useApprovalsWay() {
    const opens = useOpenable();
    const { company } = useEnterpriseView();

    return computed(() => opens('/legal/approvals') ?? opens({ path: '/enterprise', query: { view: 'tower.decisions', ...(company.value ? { entity: company.value.id } : {}) } }));
}
