/*
 * The pages of the enterprise center that the server tells: what there is for this reader, one of them, and a file of it.
 *
 * Every request names its companies itself: `companies` here are companies of the center and no accounts of Odoo.
 */
import { api } from './client.js';

export const enterpriseViews = {
    list: (params, signal) => api.get('/enterprise/views', { params, signal }),
    show: (view, params, signal) => api.get(`/enterprise/views/${view}`, { params, signal }),
    /** A file of the answer to the same question. The companies stand in the address, where the door of the center reads them. */
    file: (view, { companies, ...body }) => api.post(`/enterprise/views/${view}/file`, body, { params: { companies } }),
};
