/*
 * What a page of the connectivity center is about, and an answer that follows it: `centerView.js` says how. A page takes
 * `useEnterpriseView`, reads with `useEnterpriseResource((ask) => ask('/views/marketing.course'))` and acts through
 * `useEnterpriseApi`; the frame keeps the address.
 */
import { computed } from 'vue';
import { addressIn, enterprise, namedIn } from '../api/enterprise.js';
import { useEnterpriseStore } from '../stores/enterprise.js';
import { centerView } from './centerView.js';

export const {
    useView: useEnterpriseView, useAnswer: useEnterpriseResource, useApi: useEnterpriseApi, useAddress: useEnterpriseAddress,
} = centerView({ useStore: useEnterpriseStore, get: enterprise.get, addressIn, namedIn });

/** The companies the page is about, one or several, each as the center has it (`state`, `sources`, `may`). */
export function useCompaniesInView() {
    const store = useEnterpriseStore();

    return computed(() => (store.group === null ? [store.company].filter(Boolean) : store.companies.filter(({ id }) => store.group.includes(id))));
}
