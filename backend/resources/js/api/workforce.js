/*
 * The addresses of the AI Workforce Center, by whose they are: one office, the reader's own over all
 * their offices, or the installation. The office is in the address itself, so no request of the center
 * goes out without saying whose records it asks for.
 *
 * A page does not call these. It asks through `useWorkforceResource` and acts through `useWorkforceApi`,
 * which know the office it belongs to.
 */
import { api } from './client.js';

const DOORS = {
    office: ({ id }) => `/workforce/offices/${id}`,
    mine: () => '/workforce/mine',
    center: () => '/workforce/center',
};

/** @param {{kind: 'office', id: number}|{kind: 'mine'}|{kind: 'center'}} scope */
export const addressIn = (scope, path = '') => DOORS[scope.kind](scope) + path;

export const workforce = {
    get: (scope, path, params, signal) => api.get(addressIn(scope, path), { params, signal }),
    /** Whether the center is on, and every office somebody can choose between in it, opened or not. */
    offices: (signal) => api.get('/workforce/center/offices', { signal }),
    /** The departments and roles an office can be narrowed to. */
    choices: (id, signal) => api.get(`/workforce/offices/${id}/choices`, { signal }),
    search: (id, params, signal) => api.get(`/workforce/offices/${id}/search`, { params, signal }),
    views: (id, signal) => api.get(`/workforce/offices/${id}/views`, { signal }),
    keepView: (id, view) => api.post(`/workforce/offices/${id}/views`, view),
    dropView: (id, view) => api.delete(`/workforce/offices/${id}/views/${view}`),
    turnCenter: (body) => api.put('/workforce/center/switch', body),
    openOffice: (body) => api.post('/workforce/center/offices', body),
    /** What an employee offered to take as work, at the address its answer named. It is one piece of work however often it is sent. */
    takeWork: (office, employee, body) => api.post(`/workforce/offices/${office}/employees/${employee}/work`, body),
    turnOffice: (id, body) => api.put(`/workforce/offices/${id}/state`, body),
};
