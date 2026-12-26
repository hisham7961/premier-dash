/*
 * The addresses of the connectivity center, by the door they stand behind: `/enterprise/views…` names its companies
 * beside the question, one of them or several; everything else about one company has it in the address; the rest is
 * the installation's. No request goes out without saying whose records it asks for.
 *
 * A page does not call these. It asks through `useEnterpriseResource` and acts through `useEnterpriseApi`, which know
 * what is in view.
 */
import { api } from './client.js';

const isView = (path) => /^\/views(\/|$)/.test(path);

/** @param {{kind: 'company', id: number}|{kind: 'group', ids: number[]}|{kind: 'center'}} scope */
export const addressIn = (scope, path = '') => {
    if (isView(path)) return `/enterprise${path}`;
    if (scope.kind === 'group') throw new Error(`${path} is asked of one company, and several are in view.`);

    return scope.kind === 'center' ? `/enterprise/center${path}` : `/enterprise/companies/${scope.id}${path}`;
};

/** What names the companies where the address does not. */
export const namedIn = (scope, path = '') => (isView(path) && scope.kind !== 'center' ? { companies: scope.kind === 'group' ? scope.ids.join(',') : String(scope.id) } : {});

/** A company as every center has it: what closes it to the reader, apart from being off. */
const asInACenter = (one) => ({ ...one, is_on: one.on === true, closed: ['part_of_the_books', 'not_permitted'].includes(one.state) ? one.state : null });

export const enterprise = {
    get: (scope, path, params, signal) => api.get(addressIn(scope, path), { params: { ...params, ...namedIn(scope, path) }, signal }),
    /** Whether the center is on, the companies somebody can choose between in it, and its areas as they have them. */
    center: async (signal) => {
        const answer = await api.get('/enterprise/center', { signal });

        return { ...answer, data: { ...answer.data, is_on: answer.data.on, companies: answer.data.companies.map(asInACenter) } };
    },
    turnCenter: (body) => api.put('/enterprise/center/switch', body),
    turnCompany: (id, body) => api.put(`/enterprise/companies/${id}/switch`, body),
};
