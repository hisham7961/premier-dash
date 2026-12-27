/* The questions of the enterprise center, what is tried over them, and what was kept. Every request names its companies. */
import { api } from './client.js';

const at = '/enterprise/views/what-if';
const of = (companies, signal) => ({ params: { companies }, signal });

export const whatIfModels = {
    all: (companies, signal) => api.get(at, of(companies, signal)),
    question: (model, params, signal) => api.get(`${at}/models/${model}`, { params, signal }),
    run: (model, companies, body) => api.post(`${at}/models/${model}/run`, body, of(companies)),
    keep: (companies, body) => api.post(`${at}/scenarios`, body, of(companies)),
    scenario: (id, companies, signal) => api.get(`${at}/scenarios/${id}`, of(companies, signal)),
    compare: (ids, companies, signal) => api.get(`${at}/scenarios/compare`, { params: { companies, ids }, signal }),
    again: (id, companies) => api.post(`${at}/scenarios/${id}/again`, {}, of(companies)),
    ask: (id, companies, company) => api.post(`${at}/scenarios/${id}/board`, { company }, of(companies)),
    forget: (id, companies) => api.delete(`${at}/scenarios/${id}`, of(companies)),
};
