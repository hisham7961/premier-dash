/*
 * The addresses of the strategic center, by whose they are: one company, several asked for by name, or
 * the installation. The company is in the address itself, so no request of the center goes out without
 * saying whose records it asks for.
 *
 * A page does not call these. It asks through `useStrategyResource` and acts through `useStrategyApi`,
 * which know what is in view.
 */
import { api } from './client.js';

const DOORS = {
    company: ({ id }) => `/strategy/companies/${id}`,
    group: () => '/strategy/group',
    center: () => '/strategy/center',
};

/** @param {{kind: 'company', id: number}|{kind: 'group', ids: number[]}|{kind: 'center'}} scope */
export const addressIn = (scope, path = '') => DOORS[scope.kind](scope) + path;

/** What names the companies where the address does not. */
export const namedIn = (scope) => (scope.kind === 'group' ? { entities: scope.ids.join(',') } : {});

export const strategy = {
    get: (scope, path, params, signal) => api.get(addressIn(scope, path), { params: { ...params, ...namedIn(scope) }, signal }),
    /** Whether the center is on, and the companies somebody can choose between in it. */
    companies: (signal) => api.get('/strategy/center/companies', { signal }),
    /** What the profile of a company names that its center can be narrowed to. */
    choices: (id, signal) => api.get(`/strategy/companies/${id}/choices`, { signal }),
    search: (id, params, signal) => api.get(`/strategy/companies/${id}/search`, { params, signal }),
    views: (id, signal) => api.get(`/strategy/companies/${id}/views`, { signal }),
    keepView: (id, view) => api.post(`/strategy/companies/${id}/views`, view),
    dropView: (id, view) => api.delete(`/strategy/companies/${id}/views/${view}`),
    /** A draft of a plan, an opportunity or a decision, as an answer of the adviser offered it. */
    draft: (id, what, body) => api.post(`/strategy/companies/${id}/${what}`, body),
    settings: (signal) => api.get('/strategy/center/settings', { signal }),
    turnCenter: (body) => api.put('/strategy/center/switch', body),
    turnCompany: (id, body) => api.put(`/strategy/center/companies/${id}/switch`, body),
};
