/*
 * Every API path the dashboard uses, in one list.
 *
 * Keeping them here rather than inline means a route rename is one edit, and it is possible
 * to see at a glance exactly which surface of the API the browser touches.
 */

import { api } from './client.js';
import { EVERY } from '../lib/everyCompany.js';

/*
 * One list of the legal center: of one legal entity at its own address, or of every one the reader
 * may open at the address that names each of them. Several together cost a permission of their own,
 * which the server asks for whatever the page believes. `path` is the same word at both.
 */
const listOf = (entity, path, params, signal) => (entity === EVERY
    ? api.get(`/legal/${path}`, { params: { ...params, companies: EVERY, entities: EVERY }, signal })
    : api.get(`/legal/entities/${entity}/${path}`, { params, signal }));

export const auth = {
    login: (payload) => api.post('/auth/login', payload),
    twoFactor: (payload) => api.post('/auth/login/two-factor', payload),
    me: () => api.get('/auth/me'),
    /** What one page needs of its reader, and who can give it: asked where a link led to a page that is not theirs. */
    whyClosed: (page, signal) => api.get(`/auth/pages/${encodeURIComponent(page)}`, { signal }),
    logout: () => api.post('/auth/logout'),
    logoutAll: () => api.post('/auth/logout-all'),
    sessions: () => api.get('/auth/sessions'),
    revokeSession: (id) => api.delete(`/auth/sessions/${id}`),
    changePassword: (payload) => api.put('/auth/password', payload),
    reauthenticate: (payload) => api.post('/auth/reauthenticate', payload),
    twoFactorBegin: (payload) => api.post('/auth/two-factor/begin', payload),
    twoFactorConfirm: (payload) => api.post('/auth/two-factor/confirm', payload),
    twoFactorDisable: (payload) => api.delete('/auth/two-factor', { body: payload }),

    // V4-OPS. `federatedLink` is behind reauthentication on the server, so a 403 carrying
    // `reauth_required` is the ordinary answer here and not a fault.
    federatedIdentities: () => api.get('/auth/federated'),
    federatedLink: (payload) => api.post('/auth/federated', payload),
    federatedUnlink: (provider) => api.delete(`/auth/federated/${provider}`),
    recoveryCodes: (payload) => api.post('/auth/two-factor/recovery-codes', payload),
    devices: () => api.get('/auth/devices'),
    registerDevice: (payload) => api.post('/auth/devices', payload),
    removeDevice: (id) => api.delete(`/auth/devices/${id}`),
};

export const analytics = {
    companies: () => api.get('/companies'),
    /*
     * Choosing which company the reader is looking at — the one request that stores a
     * selection, and the owner's decision of 2026-12-19.
     *
     * Every scoped read carries `companies` once the reader has a selection (see
     * `stores/filters.js`), and the server used to read the presence of that parameter as a
     * choice and write it down. So a second tab, a deep link or a background poll moved the
     * reader's other surfaces mid-session. Reads are now only answered; this is what chooses.
     * An empty list clears the stored choice, and the next silent request lands on the first.
     */
    chooseCompanies: (companies) => api.put('/companies/selection', { companies }),
    dashboard: (params, signal) => api.get('/dashboard', { params, signal }),
    sales: (params, signal) => api.get('/sales', { params, signal }),
    finance: (params, signal) => api.get('/finance', { params, signal }),
    inventory: (params, signal) => api.get('/inventory', { params, signal }),
    definitions: () => api.get('/kpis/definitions'),
};

/*
 * The Business Intelligence engine. One question goes in, one answer comes back, and the
 * same code answers it wherever it is asked — the Statistics Centre, the Data Explorer and
 * a saved analysis are three ways of composing the same request.
 */
export const intelligence = {
    /*
     * The metric catalogue, and with it the business profile `BusinessProfile::describe()`
     * publishes in `meta`. `params` carries the scope — `{ companies: [...] }` — because the
     * profile is computed from the companies in scope and a request that names none is
     * answered for whichever single company `ScopeSelection` fell back to. A caller that only
     * wants the catalogue passes nothing and the query string stays empty, as it always was.
     */
    metrics: (params) => api.get('/analytics/metrics', { params }),
    dimensions: () => api.get('/analytics/dimensions'),
    coverage: (params, signal) => api.get('/analytics/coverage', { params, signal }),
    query: (payload, signal) => api.post('/analytics/query', payload, { signal }),
    /*
     * The same question as a file. The body is the query body plus a format and a scope, so
     * the file cannot be a different question from the one on the screen; the answer is an
     * export record and the bytes come from /exports/download/{token}.
     */
    exportQuery: (payload) => api.post('/analytics/query/export', payload),
    forecast: (payload, signal) => api.post('/analytics/forecast', payload, { signal }),

    statistics: (params, signal) => api.get('/statistics', { params, signal }),
    panel: (id, params, signal) => api.get(`/statistics/panels/${id}`, { params, signal }),
    explore: (payload, signal) => api.post('/statistics/explore', payload, { signal }),
};

/*
 * The Reports Centre. The catalogue says which reports this reader may run and which of them
 * the imported data can actually answer; running one returns either the engine's own answer
 * envelope (an analytical report) or declared columns and rows (a record report).
 */
/*
 * What stands out this period. Computed server-side by detectors, so the list is the same for
 * the same data and every item arrives with the figures it was built from. The three parts of
 * the reply matter equally: findings, what could not be checked, and what this reader may not
 * see — a screen that renders only the first cannot tell the owner which of those it is.
 */
export const insights = {
    list: (params, signal) => api.get('/insights', { params, signal }),
};

export const reports = {
    catalogue: (params, signal) => api.get('/reports', { params, signal }),
    run: (id, params, signal) => api.get(`/reports/${id}`, { params, signal }),
};

/*
 * A report kept the way somebody set it up. What travels is the setup, never the answer, so
 * a setup shared with a colleague is answered against that colleague's own companies and
 * permissions — see the saved-report controller, which resolves both again on every run.
 */
export const savedReports = {
    list: (params, signal) => api.get('/reports/saved', { params, signal }),
    show: (id) => api.get(`/reports/saved/${id}`),
    create: (payload) => api.post('/reports/saved', payload),
    update: (id, payload) => api.put(`/reports/saved/${id}`, payload),
    remove: (id) => api.delete(`/reports/saved/${id}`),
    run: (id, params, signal) => api.get(`/reports/saved/${id}/run`, { params, signal }),
};

/* A report produced without anybody asking on the day. Personal: never shared, never listed
 * to anyone else, and revalidated against its owner's access at each delivery. */
export const reportSchedules = {
    list: (params, signal) => api.get('/reports/schedules', { params, signal }),
    create: (payload) => api.post('/reports/schedules', payload),
    update: (id, payload) => api.put(`/reports/schedules/${id}`, payload),
    remove: (id) => api.delete(`/reports/schedules/${id}`),
};

export const savedAnalyses = {
    list: (params, signal) => api.get('/saved-analyses', { params, signal }),
    show: (id) => api.get(`/saved-analyses/${id}`),
    create: (payload) => api.post('/saved-analyses', payload),
    update: (id, payload) => api.put(`/saved-analyses/${id}`, payload),
    remove: (id) => api.delete(`/saved-analyses/${id}`),
    run: (id, params, signal) => api.get(`/saved-analyses/${id}/run`, { params, signal }),
};

export const records = {
    orders: (params, signal) => api.get('/orders', { params, signal }),
    order: (id) => api.get(`/orders/${id}`),
    // Customers are keyed by the Odoo commercial partner id, and both calls take the
    // analytics range: the figures against a customer are period figures, not totals.
    customers: (params, signal) => api.get('/customers', { params, signal }),
    customer: (id, params, signal) => api.get(`/customers/${id}`, { params, signal }),
    customerSegments: (params, signal) => api.get('/customers/segments', { params, signal }),
    paymentBehaviour: (params, signal) => api.get('/customers/payment-behaviour', { params, signal }),
    // What one customer buys, aggregated from their own invoice lines — note 3's "المنتجات"
    // tab. Takes the analytics range like the profile beside it, and `basis`: `all_time`, the
    // default, reads every invoice on file, and `period` narrows it to the selected range.
    customerProducts: (id, params, signal) => api.get(`/customers/${id}/products`, { params, signal }),
    // Purchase orders carry no analytics range: a list is for recognising a document, and
    // each amount is the order's own currency as Odoo recorded it.
    purchaseOrders: (params, signal) => api.get('/purchase-orders', { params, signal }),
    purchaseOrder: (id) => api.get(`/purchase-orders/${id}`),
    // Suppliers are keyed by the Odoo commercial partner id, and both calls take the
    // analytics range: the figures against a supplier are period figures, not totals.
    suppliers: (params, signal) => api.get('/suppliers', { params, signal }),
    supplier: (id, params, signal) => api.get(`/suppliers/${id}`, { params, signal }),
    invoices: (params, signal) => api.get('/invoices', { params, signal }),
    invoice: (id) => api.get(`/invoices/${id}`),
    // Payments are the money that actually moved. The list leaves out transfers between the
    // business's own accounts by default and says so in `meta`; the detail adds what the
    // payment settled, walked out of Odoo's own reconciliation records.
    payments: (params, signal) => api.get('/payments', { params, signal }),
    payment: (id) => api.get(`/payments/${id}`),
    // Deliveries, receipts and internal transfers. `date_basis` decides which of a picking's
    // two dates a range filters against, and the server names the choice it made in `meta`.
    deliveries: (params, signal) => api.get('/deliveries', { params, signal }),
    delivery: (id) => api.get(`/deliveries/${id}`),
    products: (params, signal) => api.get('/products', { params, signal }),
    product: (id, params, signal) => api.get(`/products/${id}`, { params, signal }),
    balances: (params, signal) => api.get('/inventory/balances', { params, signal }),
    // Only warehouses that actually hold a stock position, so the picker cannot offer a
    // filter that is guaranteed to return nothing.
    warehouses: (params, signal) => api.get('/inventory/warehouses', { params, signal }),
    lots: (params, signal) => api.get('/inventory/lots', { params, signal }),
    /*
     * The same stock asked the other way round: one row per item, with the warehouses and
     * locations it is held in beneath it, and the item's total across them. `balances` above
     * answers "what is on this shelf"; this answers "where is this item and how much is left in
     * each place", which is note 2's own wording.
     *
     * The whole page's breakdown arrives in this one response — the server reads it in a second
     * aggregate over the (company, product) pairs the page returned — so opening a row on the
     * stock screen costs no request, and opening five costs none either.
     */
    stockByItem: (params, signal) => api.get('/inventory/by-item', { params, signal }),
};

export const search = {
    // A group the reader has no permission for is not searched at all, and meta.skipped names
    // it — so the dropdown can say "you cannot search customers" rather than leave a gap that
    // reads as "there are none".
    all: (params, signal) => api.get('/search', { params, signal }),
};

export const exportsApi = {
    index: (params) => api.get('/exports', { params }),
    create: (payload) => api.post('/exports', payload),
    show: (id) => api.get(`/exports/${id}`),
    cancel: (id) => api.post(`/exports/${id}/cancel`),
    downloadUrl: (token) => `${window.__PREMIER__?.apiBase ?? '/api/v1'}/exports/download/${token}`,
    download: (token) => api.raw(`/exports/download/${token}`),
};

export const notifications = {
    index: (params) => api.get('/notifications', { params }),
    /** Some of them by id, or every one with `{ all: true }`. */
    markRead: (payload) => api.post('/notifications/read', payload),
    /** Take a matter on, for everybody who was told of it. */
    acknowledge: (id) => api.post(`/notifications/${id}/acknowledge`),
    remove: (id) => api.delete(`/notifications/${id}`),
    rules: () => api.get('/notifications/rules'),
    upsertRule: (payload) => api.put('/notifications/rules', payload),
    removeRule: (id) => api.delete(`/notifications/rules/${id}`),
};

export const targets = {
    index: (params) => api.get('/targets', { params }),
    create: (payload) => api.post('/targets', payload),
    update: (id, payload) => api.patch(`/targets/${id}`, payload),
    remove: (id) => api.delete(`/targets/${id}`),
};

/*
 * The AI Core.
 *
 * `status` and `capabilities` are readable by anyone who may use the assistant; everything
 * else needs `ai.manage` and exists only here, on the web. A gateway key is an administrative
 * secret and the mobile app never sees one.
 */
export const conversations = {
    list: (params, signal) => api.get('/ai/conversations', { params, signal }),
    show: (id, signal) => api.get(`/ai/conversations/${id}`, { signal }),
    ask: (body, signal) => api.post('/ai/conversations/ask', body, { signal }),
    update: (id, body) => api.put(`/ai/conversations/${id}`, body),
    remove: (id) => api.delete(`/ai/conversations/${id}`),

    /*
     * Files attached to a conversation.
     *
     * The upload is multipart and the file is the browser's own `File`, streamed by fetch
     * rather than read into a string first. What comes back is the server's account of what
     * it managed to read — which may be "nothing, this is a scan".
     */
    attach: (file, conversationId, signal) => {
        const form = new FormData();
        form.append('file', file);
        if (conversationId) form.append('conversation_id', String(conversationId));

        return api.post('/ai/conversations/attachments', form, { signal });
    },
    detach: (id) => api.delete(`/ai/conversations/attachments/${id}`),

    /*
     * A spoken question, turned into words.
     *
     * Sent to Premier's own gateway rather than to the browser's `SpeechRecognition`, which
     * in Chrome ships the audio to Google — past the outbound data policy, with a customer's
     * name in it. What comes back is text for the composer; nothing here asks the question.
     */
    transcribe: (blob, filename, { language, seconds, signal } = {}) => {
        const form = new FormData();
        form.append('recording', blob, filename);
        if (language) form.append('language', language);
        if (seconds) form.append('seconds', String(Math.round(seconds)));

        return api.post('/ai/conversations/voice/transcribe', form, { signal });
    },
    // Through the API client, so the bearer token travels with it: an uploaded file sits on
    // a private disk and there is no URL that reaches it without one.
    file: (id) => api.raw(`/ai/conversations/attachments/${id}/download`),
};

export const ai = {
    status: () => api.get('/ai/status'),
    capabilities: () => api.get('/ai/capabilities'),

    saveGateway: (payload) => api.put('/ai/gateway', payload),
    probeGateway: () => api.post('/ai/gateway/probe'),
    discoverModels: (payload) => api.post('/ai/gateway/discover', payload),
    savePrivacy: (payload) => api.put('/ai/privacy', payload),
    conversationsKept: () => api.get('/ai/conversations-kept'),
    /** What a period would take, before it is set. Null is no end. */
    conversationsKeptOutlook: (days) => api.get('/ai/conversations-kept/outlook', { params: { days } }),
    keepConversations: (payload) => api.put('/ai/conversations-kept', payload),
    createProvider: (payload) => api.post('/ai/providers', payload),
    updateProvider: (id, payload) => api.put(`/ai/providers/${id}`, payload),
    updateModel: (id, payload) => api.put(`/ai/models/${id}`, payload),
    verifyModel: (id, payload) => api.post(`/ai/models/${id}/verify`, payload),
    createProfile: (payload) => api.post('/ai/profiles', payload),
    updateProfile: (id, payload) => api.put(`/ai/profiles/${id}`, payload),
    saveBudget: (payload) => api.put('/ai/budgets', payload),
};

/*
 * V3 §38's Dashboard Builder. What is stored and fetched here is a LAYOUT — widget kinds and
 * registry identifiers — and the only call that returns figures is `render`, which authorises
 * every widget again against whoever asked.
 */
export const dashboards = {
    list: (signal) => api.get('/dashboards', { signal }),
    catalogue: (signal) => api.get('/dashboards/catalogue', { signal }),
    create: (payload) => api.post('/dashboards', payload),
    show: (id, signal) => api.get(`/dashboards/${id}`, { signal }),
    update: (id, payload) => api.patch(`/dashboards/${id}`, payload),
    remove: (id) => api.delete(`/dashboards/${id}`),
    duplicate: (id) => api.post(`/dashboards/${id}/duplicate`, {}),
    reset: (id) => api.post(`/dashboards/${id}/reset`, {}),
    makeDefault: (id) => api.post(`/dashboards/${id}/default`, {}),
    render: (id, params, signal) => api.get(`/dashboards/${id}/render`, { params, signal }),
};

/*
 * Letting a colleague back in who lost their phone and their recovery codes. `open`, `link` and
 * `approve` take the password and a code for each time, so a page sends them through `useStrongAct()`.
 */
export const recoveries = {
    list: (params, signal) => api.get('/admin/recoveries', { params, signal }),
    people: (params, signal) => api.get('/admin/recoveries/people', { params, signal }),
    one: (id, signal) => api.get(`/admin/recoveries/${id}`, { signal }),
    open: (body) => api.post('/admin/recoveries', body),
    link: (id) => api.post(`/admin/recoveries/${id}/link`),
    approve: (id, body) => api.post(`/admin/recoveries/${id}/approval`, body),
    refuse: (id, body) => api.post(`/admin/recoveries/${id}/refusal`, body),
    withdraw: (id) => api.post(`/admin/recoveries/${id}/withdrawal`),
    terms: (body) => api.put('/admin/recoveries/terms', body),
};

/* The files a malware scan found something in: kept shut or destroyed, and never handed over. */
export const filesAside = {
    list: (params, signal) => api.get('/admin/files', { params, signal }),
    decide: (id, body) => api.post(`/admin/files/${id}/decision`, body),
};

export const admin = {
    users: (params) => api.get('/admin/users', { params }),
    createUser: (payload) => api.post('/admin/users', payload),
    updateUser: (id, payload) => api.patch(`/admin/users/${id}`, payload),
    removeUser: (id) => api.delete(`/admin/users/${id}`),
    restoreUser: (id) => api.post(`/admin/users/${id}/restore`),
    // Setting somebody's password for them. An account need not have an e-mail address since
    // the owner started creating them by hand, so there is no reset link and no mailbox to
    // send one to: this is the only answer to "they forgot it". Behind `reauth` and audited,
    // and it closes every session the account had open.
    setUserPassword: (id, payload) => api.put(`/admin/users/${id}/password`, payload),
    // §28's effective-permission preview: what the application will actually answer for this
    // person, key by key, with where each answer comes from. Read-only, and outside `reauth`.
    userPermissions: (id, signal) => api.get(`/admin/users/${id}/permissions`, { signal }),
    /** Who holds each permission that only an owner gives, which is who may say yes where two people are asked for. */
    whoDecides: (signal) => api.get('/admin/users/who-decides', { signal }),
    /** What one person may do for named companies only, and what this reader may give them. */
    companyPermissions: (id, signal) => api.get(`/admin/users/${id}/company-permissions`, { signal }),
    giveForCompanies: (id, body) => api.post(`/admin/users/${id}/company-permissions`, body),
    takeBackForCompany: (id, grant, reason) => api.post(`/admin/users/${id}/company-permissions/${grant}/revocation`, { reason }),

    roles: () => api.get('/admin/roles'),
    createRole: (payload) => api.post('/admin/roles', payload),
    updateRole: (id, payload) => api.patch(`/admin/roles/${id}`, payload),
    removeRole: (id) => api.delete(`/admin/roles/${id}`),

    companies: () => api.get('/admin/companies'),
    updateCompany: (id, payload) => api.patch(`/admin/companies/${id}`, payload),

    odoo: (id) => api.get(`/admin/odoo/${id}`),
    updateOdoo: (id, payload) => api.patch(`/admin/odoo/${id}`, payload),
    installKey: (id, payload) => api.put(`/admin/odoo/${id}/key`, payload),
    clearKey: (id, payload) => api.delete(`/admin/odoo/${id}/key`, { body: payload ?? {} }),
    switchProvider: (id, payload) => api.post(`/admin/odoo/${id}/provider`, payload),
    // The server refuses a live test without an explicit `confirm: true`; the page asks first.
    testOdoo: (id) => api.post(`/admin/odoo/${id}/test`, { confirm: true }),
    capabilities: (id) => api.get(`/admin/odoo/${id}/capabilities`),
    /*
     * One account's own diagnosis: what is blocking it, what its datasets are sitting on, and the
     * capability ladder it last verified. Per account by its id, because every figure in it is a
     * statement about one database and showing another's under this one's name is the defect this
     * endpoint was added to end.
     */
    odooDiagnostics: (id) => api.get(`/admin/odoo/${id}/diagnostics`),
    /** What is left before this account can be synchronised, and what the last test left to be read. */
    odooSetup: (id) => api.get(`/admin/odoo/${id}/setup`),
    /*
     * P2: which protocol and which Odoo version one account speaks, and optionally a probe of
     * what its server answers. Costs the password again, like the key and the address: it decides
     * how this server talks to somebody else's accounting system.
     */
    setOdooProtocol: (id, payload) => api.post(`/admin/odoo/${id}/protocol`, payload),
    /*
     * Every connected Odoo account, each with its companies, its own key's expiry and its own
     * outstanding error count. This is what the Integration Center is a list of; the screen
     * used to call `odoo(1)` and could show only the account the installer created.
     */
    odooConnections: () => api.get('/admin/odoo'),

    /*
     * Which hosts this installation may reach at all — the wider of the two host questions,
     * and the one that had no interface. The narrower one, which account may use a host, is
     * the per-connection approval below.
     */
    odooHosts: () => api.get('/admin/odoo/hosts'),
    authorizeOdooHost: (payload) => api.post('/admin/odoo/hosts', payload),
    revokeOdooHost: (payload) => api.delete('/admin/odoo/hosts', { body: payload }),

    /* And the narrower one: which account may use a host the installation already allows. */
    approveOdooHost: (id, payload) => api.post(`/admin/odoo/${id}/host-approval`, payload),
    revokeOdooHostApproval: (id, payload) => api.delete(`/admin/odoo/${id}/host-approval`, { body: payload }),

    /* An Odoo inside the company's own network: one address for one account. The server's file allows it, and no route here does. */
    odooPrivate: (id, options) => api.get(`/admin/odoo/${id}/private-destination`, options),
    askOdooPrivate: (id, payload) => api.post(`/admin/odoo/${id}/private-destination`, payload),
    approveOdooPrivate: (id, payload) => api.post(`/admin/odoo/${id}/private-destination/approval`, payload),
    testOdooPrivate: (id, payload) => api.post(`/admin/odoo/${id}/private-destination/test`, payload),
    openOdooPrivate: (id, payload) => api.post(`/admin/odoo/${id}/private-destination/activation`, payload),
    closeOdooPrivate: (id) => api.delete(`/admin/odoo/${id}/private-destination`),
    createOdooConnection: (payload) => api.post('/admin/odoo', payload),
    // What an account holds locally, read before it is removed — the two answers in
    // ConnectionRetention are a decision made with the numbers in hand rather than a click.
    odooData: (id) => api.get(`/admin/odoo/${id}/data`),
    // Refused by the server while the account still holds anything, and the dialog shows that
    // refusal rather than routing around it. Both safeguards are the server's: the reader's
    // own password and the account's name typed back.
    removeOdooConnection: (id, payload) => api.delete(`/admin/odoo/${id}`, { body: payload ?? {} }),

    // `params` carries `{ connection_id }`. Each account is synchronised on its own schedule
    // through its own credentials, so there is no platform-wide synchronisation health — only
    // one account's. Omitted, the server answers for the first active account, as before.
    syncStatus: (params) => api.get('/admin/sync/status', { params }),
    syncErrors: (params) => api.get('/admin/sync/errors', { params }),

    /*
     * ── The platform's own fault store, and what it is allowed to tell anybody else (V4-OPS) ──
     *
     * `platformErrors` reads THIS platform's store rather than a provider's API, so the explorer
     * works when monitoring is off, was never configured, or the fault predates it. `params` carries
     * `{ state, surface, search, limit }`; `state` defaults server-side to the open-ish set, because
     * an explorer that opened on every fault ever recorded would be a list whose first screen is
     * last year.
     *
     * `triagePlatformError` moves a group's state. Moving one to `ignored` needs a written reason:
     * it is the one move that silences something nobody has fixed, and the server refuses it
     * without one — the screen asks for the reason rather than discovering the refusal.
     */
    platformErrors: (params) => api.get('/admin/errors', { params }),
    // Whether the legal work is running: what is counted each hour, and what gave up.
    legalWork: (signal) => api.get('/admin/legal-work', { signal }),
    platformError: (group) => api.get(`/admin/errors/${group}`),
    triagePlatformError: (group, payload) => api.put(`/admin/errors/${group}/state`, payload),

    /*
     * The integration vault. A key typed into this screen is encrypted and never read back, so
     * `integrations` answers with the last four characters and the day it was set and nothing else;
     * a screen that expected to render a key would render four characters and a gap.
     *
     * Three separate writes, because they are three separate decisions: saving a key is not turning
     * a provider on, and turning it on is not deciding what may leave this platform with a fault.
     * Collapsing them into one PUT is how a saved DSN starts sending customer names.
     */
    integrations: () => api.get('/admin/integrations'),
    updateIntegration: (provider, payload) => api.put(`/admin/integrations/${provider}`, payload),
    setIntegrationEnabled: (provider, payload) => api.put(`/admin/integrations/${provider}/enabled`, payload),
    setIntegrationPrivacy: (provider, payload) => api.put(`/admin/integrations/${provider}/privacy`, payload),

    // Sends a real, deliberately-labelled test event: the only way to prove a DSN works is to post
    // to it. It carries no fault message, no trace, no route and no person.
    verifyIntegration: (provider) => api.post(`/admin/integrations/${provider}/verify`, {}),
    resolveSyncErrors: (payload) => api.post('/admin/sync/errors/resolve', payload),
    runSync: (payload) => api.post('/admin/sync/run', payload),
    // Re-read every model's field map from Odoo. Read-only. `payload` carries
    // `{ connection_id }`: a field map describes one Odoo database.
    refreshDiscovery: (payload = {}) => api.post('/admin/sync/discover', payload),
    // Read-only comparison of Odoo with the mirror; heavy, so confirmed explicitly.
    verifySync: (payload = {}) => api.post('/admin/sync/verify', { ...payload, confirm: true }),
    syncCompleteness: (params) => api.get('/admin/sync/completeness', { params }),
    /** Whether the invoice lines are known well enough to count units, and what comes next if not. */
    syncInvoiceLines: (params) => api.get('/admin/sync/invoice-lines', { params }),

    brands: () => api.get('/admin/brands'),
    createBrand: (payload) => api.post('/admin/brands', payload),
    updateBrand: (id, payload) => api.patch(`/admin/brands/${id}`, payload),
    removeBrand: (id) => api.delete(`/admin/brands/${id}`),
    addMapping: (id, payload) => api.post(`/admin/brands/${id}/mappings`, payload),
    removeMapping: (brandId, id) => api.delete(`/admin/brands/${brandId}/mappings/${id}`),

    thresholds: (params) => api.get('/admin/thresholds', { params }),
    createThreshold: (payload) => api.post('/admin/thresholds', payload),
    updateThreshold: (id, payload) => api.patch(`/admin/thresholds/${id}`, payload),
    removeThreshold: (id) => api.delete(`/admin/thresholds/${id}`),

    auditLog: (params) => api.get('/admin/audit-log', { params }),
};

/*
 * What the owner has said about tax, and where that disagrees with Odoo.
 *
 * Reading is a finance matter and changing is an administrative one, which is why these sit
 * apart from `admin` even though the screen that uses them lives in the administration
 * section. Both writers answer with the whole settings payload, so the page re-renders from
 * the server's own view of what it just saved rather than from an optimistic guess.
 */
export const tax = {
    settings: () => api.get('/tax/settings'),
    consistency: (params) => api.get('/tax/consistency', { params }),
    updateSettings: (company, payload) => api.put(`/tax/settings/${company}`, payload),
    assignCategory: (taxId, payload) => api.put(`/tax/taxes/${taxId}/category`, payload),
    /** A change that waits, read and decided by whoever works with tax and not in the compliance center. */
    changes: {
        approval: (id, signal) => api.get(`/tax/changes/${id}`, { signal }),
        approveRequest: (id, payload) => api.post(`/tax/changes/${id}/approval`, payload),
        rejectRequest: (id, payload) => api.post(`/tax/changes/${id}/refusal`, payload),
        withdrawRequest: (id, payload) => api.post(`/tax/changes/${id}/withdrawal`, payload),
    },
};

/*
 * The Legal & Compliance Center — V4 §3's single destination.
 *
 * `tax` above is deliberately *not* folded in here. §3 says to reuse the existing tax routes
 * and forbids "duplicated tax/compliance modules elsewhere"; a second client path to the same
 * four endpoints would be that duplicate, and the tax screen reached from inside the center
 * calls exactly what it called from the administration section. What §3 migrates is where a
 * reader goes, not which endpoint answers.
 *
 * Every figure the control tower returns is a Metric — `{ state, value, reason, detail,
 * detail_ar, basis, meta }` — and `lib/metric.js` is the only correct way to read one. A
 * renderer that prints `value` without branching on `state` prints an empty string where this
 * platform means "not measured", and §4 forbids exactly that: no coverage means unknown, never
 * a clean bill.
 */
export const legal = {
    controlTower: (params, signal) => api.get('/legal/control-tower', { params, signal }),
    controlTowerBrief: (params, signal) => api.get('/legal/control-tower/brief', { params, signal }),
    // The parts of one company's amount of the tower, and what each of them rests on.
    amountMadeOf: (entity, amount, params, signal) => api.get(`/legal/entities/${entity}/amounts/${amount}`, { params, signal }),
    entities: (params, signal) => api.get('/legal/entities', { params, signal }),
    // §5's one entity, with its facts, registrations, establishments and ownership total.
    entity: (entity, signal) => api.get(`/legal/entities/${entity}`, { signal }),
    entityAccess: (entity, signal) => api.get(`/legal/entities/${entity}/access`, { signal }),
    giveEntityAccess: (entity, payload) => api.post(`/legal/entities/${entity}/access`, payload),
    endEntityAccess: (entity, grant, payload) => api.post(`/legal/entities/${entity}/access/${grant}/revocation`, payload),
    // The decision surface. `seenDigest` is echoed back from what the screen rendered, never
    // read from the row: reading it from the row would compare the payload with itself.
    approvals: (params, signal) => api.get('/legal/approvals', { params, signal }),
    approval: (id, signal) => api.get(`/legal/approvals/${id}`, { signal }),
    approveRequest: (id, payload) => api.post(`/legal/approvals/${id}/approval`, payload),
    rejectRequest: (id, payload) => api.post(`/legal/approvals/${id}/refusal`, payload),
    withdrawRequest: (id, payload) => api.post(`/legal/approvals/${id}/withdrawal`, payload),
    /** One that was given already, with why. */
    takeBackApproval: (id, reason) => api.post(`/legal/approvals/${id}/taking-back`, { reason }),
    // The filing period is explicit and is never defaulted: the server requires `from` and `to`,
    // and the screen offers calendar quarters and years rather than the shared analytics range,
    // because "last 30 days" is not a period anybody files.
    taxPosition: (entity, params, signal) => api.get(`/legal/entities/${entity}/tax-position`, { params, signal }),
    // Withholding, payroll and customs over the same filing period. A separate call from the
    // sales tax because it answers a different kind of question: the sales tax has a recorded
    // figure to compare its estimate against and these three have none, so most of what comes
    // back is an honest unavailable with the reason named.
    otherTaxes: (entity, params, signal) => api.get(`/legal/entities/${entity}/other-taxes`, { params, signal }),
    // No period. A threshold has none of its own: each rule states its window and the only
    // question is as at when, which is now — the same reason the Control Tower takes none.
    thresholds: (entity, signal) => api.get(`/legal/entities/${entity}/thresholds`, { signal }),
    thresholdForecast: (entity, signal) => api.get(`/legal/entities/${entity}/thresholds/forecast`, { signal }),

    /*
     * §18's register. The nouns ask and the verbs act — `recording` raises the approval a second
     * person decides, `record` spends it — and the two answer different status codes, so a screen
     * that reads both as success would tell the owner their act was recorded when it is waiting.
     */
    governanceActKinds: (signal) => api.get('/legal/governance-act-kinds', { signal }),
    governanceActs: (entity, params, signal) =>
        api.get(`/legal/entities/${entity}/governance-acts`, { params, signal }),
    governanceAct: (entity, act, signal) =>
        api.get(`/legal/entities/${entity}/governance-acts/${act}`, { signal }),
    governanceStanding: (entity, signal) =>
        api.get(`/legal/entities/${entity}/governance-standing`, { signal }),
    draftGovernanceAct: (entity, payload) =>
        api.post(`/legal/entities/${entity}/governance-acts`, payload),
    reviseGovernanceAct: (entity, act, payload) =>
        api.patch(`/legal/entities/${entity}/governance-acts/${act}`, payload),
    discardGovernanceAct: (entity, act) =>
        api.delete(`/legal/entities/${entity}/governance-acts/${act}`),
    requestGovernanceRecording: (entity, act) =>
        api.post(`/legal/entities/${entity}/governance-acts/${act}/recording`, {}),
    recordGovernanceAct: (entity, act, payload) =>
        api.post(`/legal/entities/${entity}/governance-acts/${act}/record`, payload),
    requestGovernanceWithdrawal: (entity, act, payload) =>
        api.post(`/legal/entities/${entity}/governance-acts/${act}/withdrawal`, payload),
    withdrawGovernanceAct: (entity, act, payload) =>
        api.post(`/legal/entities/${entity}/governance-acts/${act}/withdraw`, payload),
    supersedeGovernanceAct: (entity, act, payload) =>
        api.post(`/legal/entities/${entity}/governance-acts/${act}/supersession`, payload),
    requestGovernanceAttestation: (entity, act, payload) =>
        api.post(`/legal/entities/${entity}/governance-acts/${act}/registrations/attestation`, payload),
    attestGovernanceAct: (entity, act, payload) =>
        api.post(`/legal/entities/${entity}/governance-acts/${act}/registrations/attest`, payload),
    requestGovernanceProofWithdrawal: (entity, act, registration, payload) =>
        api.post(
            `/legal/entities/${entity}/governance-acts/${act}/registrations/${registration}/withdrawal`,
            payload,
        ),
    withdrawGovernanceProof: (entity, act, registration, payload) =>
        api.post(
            `/legal/entities/${entity}/governance-acts/${act}/registrations/${registration}/withdraw`,
            payload,
        ),
    jurisdictions: (signal) => api.get('/legal/jurisdictions', { signal }),
    authorities: (signal) => api.get('/legal/authorities', { signal }),

    /*
     * The papers. A file goes up as a form and everything else as JSON; `actOnDocument` is every
     * act on one paper, each at its own address beneath it. The bytes come back through
     * `downloadDocument` only, because a stored file has no address of its own.
     */
    documentVocabulary: (signal) => api.get('/legal/document-vocabulary', { signal }),
    documents: (entity, params, signal) => listOf(entity, 'documents', params, signal),
    document: (entity, id, signal) => api.get(`/legal/entities/${entity}/documents/${id}`, { signal }),
    addDocument: (entity, form) => api.post(`/legal/entities/${entity}/documents`, form),
    editDocument: (entity, id, payload) => api.patch(`/legal/entities/${entity}/documents/${id}`, payload),
    actOnDocument: (entity, id, act, payload = {}) => api.post(`/legal/entities/${entity}/documents/${id}/${act}`, payload),
    unlinkDocument: (entity, id, link) => api.delete(`/legal/entities/${entity}/documents/${id}/links/${link}`),
    documentLinkTargets: (entity, kind, signal) =>
        api.get(`/legal/entities/${entity}/documents/link-targets`, { params: { kind }, signal }),
    downloadDocument: (entity, id) => api.raw(`/legal/entities/${entity}/documents/${id}/download`),

    /*
     * The letters. Nothing here sends one: `moveLetter` records that a person did, with the proof.
     * `actOnLetter` is every other act on one letter, each at its own address beneath it.
     */
    letterVocabulary: (signal) => api.get('/legal/correspondence-vocabulary', { signal }),
    letters: (entity, params, signal) => listOf(entity, 'correspondence', params, signal),
    letter: (entity, id, signal) => api.get(`/legal/entities/${entity}/correspondence/${id}`, { signal }),
    openLetter: (entity, payload) => api.post(`/legal/entities/${entity}/correspondence`, payload),
    editLetter: (entity, id, payload) => api.patch(`/legal/entities/${entity}/correspondence/${id}`, payload),
    moveLetter: (entity, id, payload) => api.post(`/legal/entities/${entity}/correspondence/${id}/state`, payload),
    actOnLetter: (entity, id, act, payload = {}) =>
        api.post(`/legal/entities/${entity}/correspondence/${id}/${act}`, payload),
    letterDraft: (entity, id, version, signal) =>
        api.get(`/legal/entities/${entity}/correspondence/${id}/drafts/${version}`, { signal }),
    letterSources: (entity, id, signal) => api.get(`/legal/entities/${entity}/correspondence/${id}/sources`, { signal }),
    decideRequirement: (entity, id, item, payload) =>
        api.patch(`/legal/entities/${entity}/correspondence/${id}/requirements/${item}`, payload),
    removeRequirement: (entity, id, item) =>
        api.delete(`/legal/entities/${entity}/correspondence/${id}/requirements/${item}`),
    downloadEvidence: (entity, id, document) =>
        api.raw(`/legal/entities/${entity}/correspondence/${id}/evidence/${document}/download`),
    mailboxes: (signal) => api.get('/legal/mailboxes', { signal }),
    authoriseMailbox: (payload) => api.post('/legal/mailboxes', payload),
    withdrawMailbox: (mailbox) => api.post(`/legal/mailboxes/${mailbox}/withdrawal`, {}),

    updateTask: (task, payload) => api.patch(`/legal/tasks/${task}`, payload),
    openTask: (obligation, payload) => api.post(`/legal/obligations/${obligation}/tasks`, payload),
};

/* What has gone wrong or may: the register, what it could cost, and closing what was dealt with. */
const risksOf = (entity) => `/legal/entities/${entity}/risks`;

export const risks = {
    vocabulary: (signal) => api.get('/legal/risk-vocabulary', { signal }),
    places: (signal) => api.get('/legal/jurisdictions', { signal }),
    list: (entity, params, signal) => listOf(entity, 'risks', params, signal),
    one: (entity, risk, signal) => api.get(`${risksOf(entity)}/${risk}`, { signal }),
    history: (entity, risk, signal) => api.get(`${risksOf(entity)}/${risk}/history`, { signal }),
    exposure: (entity, params, signal) => api.get(`/legal/entities/${entity}/penalty-exposure`, { params, signal }),
    grid: (entity, params, signal) => api.get(`/legal/entities/${entity}/risk-heatmap`, { params, signal }),
    forecast: (entity, params, signal) => api.get(`/legal/entities/${entity}/penalty-forecast`, { params, signal }),
    record: (entity, payload) => api.post(risksOf(entity), payload),
    correct: (entity, risk, payload) => api.post(`${risksOf(entity)}/${risk}/corrections`, payload),
    rules: (entity, risk, params, signal) => api.get(`${risksOf(entity)}/${risk}/rules`, { params, signal }),
    // The conditions of the rule are read again each time, so nothing sent is a second look.
    nameRule: (entity, risk, payload) => api.put(`${risksOf(entity)}/${risk}/rule`, payload),
    confirm: (entity, risk, payload) => api.post(`${risksOf(entity)}/${risk}/promotion`, payload),
    move: (entity, risk, state) => api.post(`${risksOf(entity)}/${risk}/remediation`, { remediation_state: state }),
    addEvidence: (entity, risk, payload) => api.post(`${risksOf(entity)}/${risk}/evidence`, payload),
    openAction: (entity, risk, payload) => api.post(`${risksOf(entity)}/${risk}/actions`, payload),
    moveAction: (entity, risk, task, payload) => api.post(`${risksOf(entity)}/${risk}/actions/${task}`, payload),
    penaltyRules: (entity, risk, params, signal) => api.get(`${risksOf(entity)}/${risk}/penalty-rules`, { params, signal }),
    estimates: (entity, risk, signal) => api.get(`${risksOf(entity)}/${risk}/penalty-estimates`, { signal }),
    estimate: (entity, risk, payload) => api.post(`${risksOf(entity)}/${risk}/penalty-estimates`, payload),
    // What an authority decided: what the form chooses from, the decision, and what is paid of it.
    fineChoices: (entity, risk, signal) => api.get(`${risksOf(entity)}/${risk}/fine`, { signal }),
    recordFine: (entity, risk, payload) => api.post(`${risksOf(entity)}/${risk}/fine`, payload),
    putFineOnItsTax: (entity, risk, payload) => api.post(`${risksOf(entity)}/${risk}/fine/tax-register`, payload),
    payFine: (entity, risk, payload) => api.post(`${risksOf(entity)}/${risk}/fine/payments`, payload),
    loosenPayment: (entity, risk, cost) => api.delete(`${risksOf(entity)}/${risk}/fine/payments/${cost}`),
    // Asking and closing are two acts with a second person's decision between them.
    askToClose: (entity, risk, payload) => api.post(`${risksOf(entity)}/${risk}/closure-approval`, payload),
    close: (entity, risk, approval) => api.post(`${risksOf(entity)}/${risk}/closure`, { approval_id: approval }),
};

/*
 * Behind /legal/audit, and two engines that stay two. The first half is about the records of one
 * company the entity answers for; `comparisons` are the entity's past periods, each against the rules
 * in force on its own dates.
 */
const booksAudit = (entity) => `/legal/entities/${entity}/books-audit`;
const periodAudit = (entity) => `/legal/entities/${entity}/audit-runs`;

export const audit = {
    books: (entity, params, signal) => api.get(booksAudit(entity), { params, signal }),
    findings: (entity, params, signal) => api.get(`${booksAudit(entity)}/findings`, { params, signal }),
    finding: (entity, finding, signal) => api.get(`${booksAudit(entity)}/findings/${finding}`, { signal }),
    askToPutRight: (entity, finding, payload) => api.post(`${booksAudit(entity)}/findings/${finding}/remediation-requests`, payload),
    explain: (entity, finding, explanation) => api.put(`${booksAudit(entity)}/findings/${finding}/explanation`, { explanation }),
    takeBackExplanation: (entity, finding) => api.delete(`${booksAudit(entity)}/findings/${finding}/explanation`),
    /** One check asked now, about days the reader names. */
    check: (entity, check, params, signal) => api.get(`${booksAudit(entity)}/checks/${check}`, { params, signal }),
    run: (entity, run, signal) => api.get(`${booksAudit(entity)}/sweeps/${run}`, { signal }),
    runs: (entity, params, signal) => api.get(`${booksAudit(entity)}/sweeps`, { params, signal }),
    startRun: (entity, payload) => api.post(`${booksAudit(entity)}/sweeps`, payload),
    stopRun: (entity, run) => api.post(`${booksAudit(entity)}/sweeps/${run}/stop`, {}),
    makeFile: (entity, payload) => api.post(`${booksAudit(entity)}/export`, payload),

    comparisons: (entity, signal) => api.get(periodAudit(entity), { signal }),
    /** `period` opens one year of duties. */
    comparison: (entity, run, params, signal) => api.get(`${periodAudit(entity)}/${run}`, { params, signal }),
    startComparison: (entity, payload) => api.post(periodAudit(entity), payload),
    /** The next few periods of one that goes forward with its page, or another start for one whose work was lost. */
    continueComparison: (entity, run) => api.post(`${periodAudit(entity)}/${run}/passes`, {}),
    askAboutPeriod: (entity, finding, payload) => api.post(`/legal/entities/${entity}/audit-findings/${finding}/remediation-requests`, payload),
};

/*
 * The registers, requirements and tools behind /legal/controls and /legal/technology.
 *
 * A module is a declaration the server sends, so these calls name no module and no register of
 * their own. A refused write answers sentences in both languages (`payload.explained`), which the
 * forms print as they are: see `lib/compliance.js`.
 */
const entityAt = (entity) => `/legal/entities/${entity}`;
/** One entity's reports are at its own address. Several are asked about together at another, by name. */
const reportsAt = (entity, question) => (question.entities ? '/legal/compliance-reports' : `${entityAt(entity)}/compliance-reports`);

export const compliance = {
    modules: (entity, workspace, signal) => api.get('/legal/compliance-modules', { params: { legal_entity_id: entity, workspace }, signal }),
    module: (entity, module, signal) => api.get(`${entityAt(entity)}/compliance-modules/${module}`, { signal }),
    due: (entity, params, signal) => api.get(`${entityAt(entity)}/compliance-due-items`, { params, signal }),

    // What a form chooses from
    places: (signal) => api.get('/legal/compliance-places', { signal }),
    jurisdictions: (signal) => api.get('/legal/jurisdictions', { signal }),
    documents: (entity, signal) => api.get(`${entityAt(entity)}/documents`, { signal }),
    duties: (entity, signal) => api.get('/legal/obligations', { params: { legal_entity_id: entity, per_page: 200 }, signal }),
    risks: (entity, signal) => api.get(`${entityAt(entity)}/risks`, { signal }),

    records: (entity, params, signal) => listOf(entity, 'compliance-records', params, signal),
    record: (entity, record, signal) => api.get(`${entityAt(entity)}/compliance-records/${record}`, { signal }),
    addRecord: (entity, payload) => api.post(`${entityAt(entity)}/compliance-records`, payload),
    reviseRecord: (entity, record, payload) => api.patch(`${entityAt(entity)}/compliance-records/${record}`, payload),
    addVersion: (entity, record, payload) => api.post(`${entityAt(entity)}/compliance-records/${record}/versions`, payload),
    moveRecord: (entity, record, status) => api.patch(`${entityAt(entity)}/compliance-records/${record}/status`, { status }),
    confirmRecord: (entity, record) => api.post(`${entityAt(entity)}/compliance-records/${record}/confirmation`, {}),
    /** One thing read in its document: `{ about, reading, outcome: 'taken' | 'left', …what a clause's entry says }`. */
    compareWithPaper: (entity, record, payload) => api.post(`${entityAt(entity)}/compliance-records/${record}/readings`, payload),
    /** What an entry of the register of contracts would begin with, from the paper of one. */
    contractFrom: (entity, document) => api.get(`${entityAt(entity)}/documents/${document}/contract-entry`),
    askForDecision: (entity, record, payload) => api.post(`${entityAt(entity)}/compliance-records/${record}/decision-request`, payload),
    draftNotice: (entity, record, payload) => api.post(`${entityAt(entity)}/compliance-records/${record}/notices`, payload),

    reviseNotice: (entity, notice, payload) => api.patch(`${entityAt(entity)}/compliance-notices/${notice}`, payload),
    askForNoticeApproval: (entity, notice, payload) => api.post(`${entityAt(entity)}/compliance-notices/${notice}/approval-request`, payload),
    recordHandover: (entity, notice, payload) => api.post(`${entityAt(entity)}/compliance-notices/${notice}/handover`, payload),
    withdrawNotice: (entity, notice, payload) => api.post(`${entityAt(entity)}/compliance-notices/${notice}/withdrawal`, payload),

    requirements: (entity, params, signal) => listOf(entity, 'compliance-requirements', params, signal),
    requirement: (entity, requirement, signal) => api.get(`${entityAt(entity)}/compliance-requirements/${requirement}`, { signal }),
    addRequirement: (entity, payload) => api.post(`${entityAt(entity)}/compliance-requirements`, payload),
    askTheRules: (entity) => api.post(`${entityAt(entity)}/compliance-requirements/derivation`, {}),
    reviseRequirement: (entity, requirement, payload) => api.patch(`${entityAt(entity)}/compliance-requirements/${requirement}`, payload),
    assess: (entity, requirement, payload) => api.post(`${entityAt(entity)}/compliance-requirements/${requirement}/assessments`, payload),
    linkControl: (entity, requirement, control) => api.post(`${entityAt(entity)}/compliance-requirements/${requirement}/controls`, { compliance_control_id: control }),
    unlinkControl: (entity, requirement, control) => api.delete(`${entityAt(entity)}/compliance-requirements/${requirement}/controls/${control}`),

    // `subject` is `compliance-records/12`, `compliance-requirements/12` or a workflow's step
    attach: (entity, subject, payload) => api.post(`${entityAt(entity)}/${subject}/evidence`, payload),
    detach: (entity, subject, evidence) => api.delete(`${entityAt(entity)}/${subject}/evidence/${evidence}`),
    askForReview: (entity, subject, payload) => api.post(`${entityAt(entity)}/${subject}/review-task`, payload),

    workflows: (entity, signal) => api.get(`${entityAt(entity)}/compliance-workflows`, { signal }),
    workflowRun: (entity, run, signal) => api.get(`${entityAt(entity)}/compliance-workflows/runs/${run}`, { signal }),
    addWorkflow: (entity, payload) => api.post(`${entityAt(entity)}/compliance-workflows`, payload),
    reviseWorkflow: (entity, workflow, payload) => api.patch(`${entityAt(entity)}/compliance-workflows/${workflow}`, payload),
    startRun: (entity, workflow, payload) => api.post(`${entityAt(entity)}/compliance-workflows/${workflow}/runs`, payload),
    stopRun: (entity, run, payload) => api.post(`${entityAt(entity)}/compliance-workflows/runs/${run}/stop`, payload),
    completeStep: (entity, step, payload) => api.post(`${entityAt(entity)}/compliance-workflows/run-steps/${step}/completion`, payload),

    sanctionsLists: (signal) => api.get('/legal/sanctions-lists', { signal }),
    addSanctionsList: (form) => api.post('/legal/sanctions-lists', form),
    screenings: (entity, signal) => api.get(`${entityAt(entity)}/sanctions-runs`, { signal }),
    screen: (entity, payload) => api.post(`${entityAt(entity)}/sanctions-runs`, payload),
    decideMatch: (entity, match, payload) => api.patch(`${entityAt(entity)}/sanctions-matches/${match}`, payload),
    riskOfMatch: (entity, match, payload) => api.post(`${entityAt(entity)}/sanctions-matches/${match}/risk`, payload),
    liftMatch: (entity, match, payload) => api.post(`${entityAt(entity)}/sanctions-matches/${match}/lifting`, payload),

    controls: (entity, signal) => api.get(`${entityAt(entity)}/internal-controls`, { signal }),
    addControl: (entity, payload) => api.post(`${entityAt(entity)}/internal-controls`, payload),
    reviseControl: (entity, control, payload) => api.patch(`${entityAt(entity)}/internal-controls/${control}`, payload),
    recordTest: (entity, control, payload) => api.post(`${entityAt(entity)}/internal-controls/${control}/tests`, payload),
    planRemedy: (entity, exception, payload) => api.patch(`${entityAt(entity)}/internal-controls/exceptions/${exception}`, payload),
    closeException: (entity, exception, payload) => api.post(`${entityAt(entity)}/internal-controls/exceptions/${exception}/closure`, payload),

    cases: (entity, signal) => api.get(`${entityAt(entity)}/cases`, { params: { open: 1 }, signal }),
    invoiceReadiness: (entity, params, signal) => api.get(`${entityAt(entity)}/invoice-readiness`, { params, signal }),
    knowledge: (entity, q, signal) => api.get(`${entityAt(entity)}/legal-knowledge`, { params: { q }, signal }),

    reports: (entity, signal) => api.get(`${entityAt(entity)}/compliance-reports`, { signal }),
    report: (entity, dataset, params, signal) => api.get(`${reportsAt(entity, params)}/${dataset}`, { params, signal }),
    exportReport: (entity, payload) => api.post(`${reportsAt(entity, payload)}/exports`, payload),
    evidencePackage: (entity) => api.post(`${entityAt(entity)}/compliance-reports/evidence-package`, {}),
    saveReport: (entity, payload) => api.post(`${entityAt(entity)}/compliance-reports/saved`, payload),
    forgetReport: (entity, report) => api.delete(`${entityAt(entity)}/compliance-reports/saved/${report}`),

    costs: (entity, signal) => api.get(`${entityAt(entity)}/legal-costs`, { signal }),
    costBudget: (entity, params, signal) => api.get(`${entityAt(entity)}/cost-budget`, { params, signal }),
    costEntries: (entity, params, signal) => api.get(`${entityAt(entity)}/legal-cost-entries`, { params, signal }),
    addCost: (entity, payload) => api.post(`${entityAt(entity)}/legal-cost-entries`, payload),
    reviseCost: (entity, cost, payload) => api.patch(`${entityAt(entity)}/legal-cost-entries/${cost}`, payload),
    removeCost: (entity, cost) => api.delete(`${entityAt(entity)}/legal-cost-entries/${cost}`),
};

/* What a form of the center offers to choose from, asked for when the form is opened. */
export const legalChoices = {
    // The center's own records by a word in them. `meta.skipped` names what the reader may not search.
    search: (params, signal) => api.get('/legal/search', { params, signal }),
    // The countries, their parts and the activities every page of the center can be narrowed to.
    view: (signal) => api.get('/legal/choices/view', { signal }),
    places: (signal) => api.get('/legal/jurisdictions', { signal }),
    // One place, with the authorities recorded in it.
    place: (place, signal) => api.get(`/legal/jurisdictions/${place}`, { signal }),
    acceptedTexts: (search) => api.get('/legal/choices/accepted-texts', { params: { search } }),
    documents: (entity, params) => api.get(`/legal/entities/${entity}/documents`, { params }),
    letters: (entity, params) => api.get(`/legal/entities/${entity}/correspondence`, { params }),
    duties: (entity, params) => api.get('/legal/obligations', { params: { legal_entity_id: entity, ...params } }),
};

/*
 * Products and what each market makes of them. Every write to a market file answers with the whole
 * file again, so a page shows what is now on record instead of what it expected to be.
 */
export const productFiles = {
    vocabulary: (signal) => api.get('/legal/product-vocabulary', { signal }),
    summary: (params, signal) => api.get('/legal/product-summary', { params, signal }),
    // Those whose missing registration or licence matters first, an answer for each Odoo account.
    priorities: (params, signal) => api.get('/legal/product-priorities', { params, signal }),
    products: (params, signal) => api.get('/legal/products', { params, signal }),
    product: (product, signal) => api.get(`/legal/products/${product}`, { signal }),
    batches: (product, signal) => api.get(`/legal/products/${product}/batches`, { signal }),
    open: (product, payload) => api.post(`/legal/products/${product}/files`, payload),
    recordFormulation: (product, payload) => api.post(`/legal/products/${product}/formulations`, payload),
    recordClaim: (product, payload) => api.post(`/legal/products/${product}/claims`, payload),
    retireClaim: (claim) => api.post(`/legal/product-claims/${claim}/retire`),

    file: (file, signal) => api.get(`/legal/product-files/${file}`, { signal }),
    update: (file, payload) => api.patch(`/legal/product-files/${file}`, payload),
    // classifications, documents, parties, site-certificates, labels, safety-documents, import-restrictions
    add: (file, what, payload) => api.post(`/legal/product-files/${file}/${what}`, payload),
    change: (file, what, id, payload) => api.patch(`/legal/product-files/${file}/${what}/${id}`, payload),
    suggestVerdict: (file, claim, payload) => api.post(`/legal/product-files/${file}/claims/${claim}/verdicts`, payload),
    // decision-request asks a second person; approve spends what they decided; reject needs neither.
    verdict: (file, verdict, step, payload) => api.post(`/legal/product-files/${file}/verdicts/${verdict}/${step}`, payload),

    parties: (params, signal) => api.get('/legal/product-parties', { params, signal }),
    recordParty: (entity, payload) => api.post(`/legal/entities/${entity}/product-parties`, payload),
    recordSite: (party, payload) => api.post(`/legal/product-parties/${party}/sites`, payload),
    recordCertificate: (site, payload) => api.post(`/legal/product-sites/${site}/certificates`, payload),
    withdrawCertificate: (certificate, payload) => api.patch(`/legal/product-site-certificates/${certificate}`, payload),

    reports: (params, signal) => api.get('/legal/product-adverse-events', { params, signal }),
    report: (report, signal) => api.get(`/legal/product-adverse-events/${report}`, { signal }),
    recordReport: (payload) => api.post('/legal/product-adverse-events', payload),
    moveReport: (report, payload) => api.patch(`/legal/product-adverse-events/${report}`, payload),
    // corrections, tasks, letters
    addToReport: (report, what, payload) => api.post(`/legal/product-adverse-events/${report}/${what}`, payload),

    recalls: (params, signal) => api.get('/legal/product-recalls', { params, signal }),
    recall: (recall, signal) => api.get(`/legal/product-recalls/${recall}`, { signal }),
    openRecall: (payload) => api.post('/legal/product-recalls', payload),
    changeRecall: (recall, payload) => api.patch(`/legal/product-recalls/${recall}`, payload),
    // tasks, texts, letters
    addToRecall: (recall, what, payload) => api.post(`/legal/product-recalls/${recall}/${what}`, payload),
    recallText: (recall, text, step, payload) => api.post(`/legal/product-recalls/${recall}/texts/${text}/${step}`, payload),
};

/* What an entity does, where, and which requirements that brings. */
export const industries = {
    scope: (entity, params, signal) => api.get(`/legal/entities/${entity}/activities`, { params, signal }),
    record: (entity, payload) => api.post(`/legal/entities/${entity}/activities`, payload),
    confirm: (entity, fact, payload) => api.post(`/legal/entities/${entity}/activities/${fact}/confirmation`, payload),
    end: (entity, fact, payload) => api.post(`/legal/entities/${entity}/activities/${fact}/end`, payload),
    coverage: (params, signal) => api.get('/legal/activity-coverage', { params, signal }),
};

/*
 * Supplies, people, agreements and money that leave one country for another. Everything about one
 * entity is under it; a treaty and a link between two entities belong to neither.
 */
const under = (entity, path) => `/legal/entities/${entity}/${path}`;

export const crossBorder = {
    crossings: (entity, params, signal) => api.get(under(entity, 'crossings'), { params, signal }),
    // `about` is documents or classes.
    crossing: (entity, about, id, signal) => api.get(under(entity, `crossings/${about}/${id}`), { signal }),
    describe: (entity, invoice, payload) => api.post(under(entity, `crossings/documents/${invoice}/description`), payload),
    ask: (entity, about, id) => api.post(under(entity, `crossings/${about}/${id}/determination`)),
    recordClass: (entity, payload) => api.post(under(entity, 'crossings/classes'), payload),
    confirmRecord: (entity, record, payload) => api.post(under(entity, `crossings/records/${record}/confirmation`), payload),
    endRecord: (entity, record, payload) => api.post(under(entity, `crossings/records/${record}/end`), payload),
    classifications: (entity, params, signal) => api.get(under(entity, 'crossings/classifications'), { params, signal }),
    classify: (entity, payload) => api.post(under(entity, 'crossings/classifications'), payload),
    confirmClassification: (entity, id, payload) => api.post(under(entity, `crossings/classifications/${id}/confirmation`), payload),

    presences: (entity, params, signal) => api.get(under(entity, 'presences'), { params, signal }),
    recordPresence: (entity, payload) => api.post(under(entity, 'presences'), payload),
    confirmPresence: (entity, presence, payload) => api.post(under(entity, `presences/${presence}/confirmation`), payload),
    endPresence: (entity, presence, payload) => api.post(under(entity, `presences/${presence}/end`), payload),
    askPresence: (entity, payload) => api.post(under(entity, 'presences/determination'), payload),
    askConclusion: (entity, answer, payload) => api.post(under(entity, `presences/answers/${answer}/conclusion-request`), payload),
    conclude: (entity, answer, payload) => api.post(under(entity, `presences/answers/${answer}/conclusion`), payload),

    // Whom it sold to, was paid by and paid, country by country, and the records behind a line of it.
    dealings: (entity, params, signal) => api.get(under(entity, 'dealings'), { params, signal }),
    dealingRecords: (entity, params, signal) => api.get(under(entity, 'dealings/records'), { params, signal }),
    traded: (entity, params, signal) => api.get(under(entity, 'dealings/traded'), { params, signal }),

    parties: (entity, params, signal) => api.get(under(entity, 'related-parties'), { params, signal }),
    counterparties: (entity, params, signal) => api.get(under(entity, 'related-parties/counterparties'), { params, signal }),
    transactions: (entity, params, signal) => api.get(under(entity, 'related-parties/transactions'), { params, signal }),
    recordParty: (entity, payload) => api.post(under(entity, 'related-parties'), payload),
    confirmParty: (entity, party, payload) => api.post(under(entity, `related-parties/${party}/confirmation`), payload),
    endParty: (entity, party, payload) => api.post(under(entity, `related-parties/${party}/end`), payload),
    recordPartyFact: (entity, party, payload) => api.post(under(entity, `related-parties/${party}/facts`), payload),
    confirmPartyFact: (entity, party, fact, payload) => api.post(under(entity, `related-parties/${party}/facts/${fact}/confirmation`), payload),
    endPartyFact: (entity, party, fact, payload) => api.post(under(entity, `related-parties/${party}/facts/${fact}/end`), payload),
    ledgers: (entity, party, params, signal) => api.get(under(entity, `related-parties/${party}/ledgers`), { params, signal }),
    pair: (entity, party, payload) => api.post(under(entity, `related-parties/${party}/pairs`), payload),
    unpair: (entity, party, link) => api.delete(under(entity, `related-parties/${party}/pairs/${link}`)),

    // What each entity owes, one beside another. `entities: 'all'` costs the permission to combine.
    compare: (params, signal) => api.get('/legal/group-comparison', { params, signal }),
    links: (signal) => api.get('/legal/intercompany-links', { signal }),
    askLink: (payload) => api.post('/legal/intercompany-links', payload),
    approveLink: (link, payload) => api.post(`/legal/intercompany-links/${link}/approval`, payload),
    revokeLink: (link, payload) => api.post(`/legal/intercompany-links/${link}/revocation`, payload),

    agreements: (entity, params, signal) => listOf(entity, 'arrangements', params, signal),
    agreement: (entity, id, params, signal) => api.get(under(entity, `arrangements/${id}`), { params, signal }),
    recordAgreement: (entity, payload) => api.post(under(entity, 'arrangements'), payload),
    changeAgreement: (entity, id, payload) => api.patch(under(entity, `arrangements/${id}`), payload),
    // entries, evidence, withholding
    addToAgreement: (entity, id, what, payload) => api.post(under(entity, `arrangements/${id}/${what}`), payload),
    removeFromAgreement: (entity, id, what, row) => api.delete(under(entity, `arrangements/${id}/${what}/${row}`)),

    workpapers: (entity, params, signal) => api.get(under(entity, 'transfer-pricing'), { params, signal }),
    workpaper: (entity, id, signal) => api.get(under(entity, `transfer-pricing/${id}`), { signal }),
    draftWorkpaper: (entity, payload) => api.post(under(entity, 'transfer-pricing'), payload),
    changeWorkpaper: (entity, id, payload) => api.patch(under(entity, `transfer-pricing/${id}`), payload),
    // approval-request, approval, export
    workpaperStep: (entity, id, step, payload) => api.post(under(entity, `transfer-pricing/${id}/${step}`), payload),

    treaties: (params, signal) => api.get('/legal/treaties', { params, signal }),
    treatyCoverage: (params, signal) => api.get('/legal/treaties/coverage', { params, signal }),
    recordTreaty: (payload) => api.post('/legal/treaties', payload),
    draftVersion: (treaty, payload) => api.post(`/legal/treaties/${treaty}/versions`, payload),
    changeVersion: (treaty, version, payload) => api.put(`/legal/treaties/${treaty}/versions/${version}`, payload),
    // verification, activation-request, activation, withdrawal
    versionStep: (treaty, version, step, payload) => api.post(`/legal/treaties/${treaty}/versions/${version}/${step}`, payload),
};

/** Duties: what is met, on what evidence, how fresh that is, and what nobody can say. */
export const duties = {
    /** Every entity in reach, a line each. */
    entities: (params, signal) => api.get('/legal/status', { params, signal }),
    report: (entity, params, signal) => api.get(`/legal/status/${entity}`, { params, signal }),
    /** The duties of every company the reader may open, a line each with its company. */
    ofEvery: (params, signal) => listOf(EVERY, 'status/duties', params, signal),
    /** Which duties the rules put on every company in view, and on one of them with the reasons. */
    whatApplies: (params, signal) => api.get('/legal/discovery', { params, signal }),
    whatAppliesTo: (entity, params, signal) => api.get(`/legal/discovery/${entity}`, { params, signal }),
    byActivity: (params, signal) => api.get('/legal/obligations/matrix', { params, signal }),
    /** What a person may add to a company by hand: the duties its rules describe, and the subjects of one of its own. */
    toAdd: (entity) => api.get(`/legal/entities/${entity}/obligations/choices`),
    add: (entity, body) => api.post(`/legal/entities/${entity}/obligations`, body),
    one: (duty, signal) => api.get(`/legal/obligations/${duty}`, { signal }),
    history: (duty, params, signal) => api.get(`/legal/obligations/${duty}/evaluations`, { params, signal }),
    /** One old answer, worked out again from what was kept with it. */
    again: (duty, evaluation) => api.get(`/legal/obligations/${duty}/evaluations/${evaluation}/replay`),
    addEvidence: (duty, body) => api.post(`/legal/obligations/${duty}/evidence`, body),
    /** What was paid and billed in the books of its companies, to name one as evidence. */
    transactions: (duty, words) => api.get(`/legal/obligations/${duty}/transactions`, { params: { q: words } }),
    /** `act` is accept, reject, withdraw, hold or release. */
    decideEvidence: (duty, evidence, act, body = {}) => api.post(`/legal/obligations/${duty}/evidence/${evidence}/${act}`, body),
    judge: (duty, body) => api.post(`/legal/obligations/${duty}/overrides`, body),
    /** `act` is approve, reject or end. */
    decideJudgement: (duty, override, act, body = {}) => api.post(`/legal/obligations/${duty}/overrides/${override}/${act}`, body),
    assign: (duty, body) => api.post(`/legal/obligations/${duty}/assign`, body),
    progress: (duty, body) => api.post(`/legal/obligations/${duty}/progress`, body),
    escalate: (duty, body) => api.post(`/legal/obligations/${duty}/escalate`, body),
    answer: (duty, escalation, body = {}) => api.post(`/legal/obligations/${duty}/escalations/${escalation}/answer`, body),
    close: (duty, body) => api.post(`/legal/obligations/${duty}/close`, body),
};

/** What falls on which day, read off the records that say so, and the days nobody works. */
export const legalCalendar = {
    dates: (params, signal) => api.get('/legal/calendar', { params, signal }),
    holidays: (place, year, signal) => api.get(`/legal/jurisdictions/${place}/holidays`, { params: { year }, signal }),
    recordHolidays: (place, year, body) => api.put(`/legal/jurisdictions/${place}/holidays/${year}`, body),
    recordWeekend: (place, body) => api.put(`/legal/jurisdictions/${place}/weekend`, body),
};

/** What waits for the person signed in, and the work that comes round by itself. */
export const legalWork = {
    inbox: (params, signal) => api.get('/legal/inbox', { params, signal }),
    /** Who has each piece of work: `{ entity, company, jurisdiction_id, assigned_to, unassigned, work, due, state, page, per_page }`. */
    everybodys: (params, signal) => api.get('/legal/inbox/everybody', { params, signal }),
    /** How far along its holder is: in_progress, blocked with a reason, or done. */
    progress: (task, body) => api.post(`/legal/inbox/tasks/${task}/progress`, body),
    /** Who work of one kind can be given to: `{ kind, entity, company }`. Every form that names somebody asks here. */
    holders: (asked, signal) => api.get('/legal/tasks/people', { params: asked, signal }),
    handOver: (task, person) => api.post(`/legal/tasks/${task}/assignment`, { assigned_to: person }),
    recurring: (params, signal) => api.get('/legal/standing-tasks', { params, signal }),
    addRecurring: (body) => api.post('/legal/standing-tasks', body),
    /** The whole of it again: how often and on which day change together. */
    changeRecurring: (id, body) => api.put(`/legal/standing-tasks/${id}`, body),
    removeRecurring: (id) => api.delete(`/legal/standing-tasks/${id}`),
};

/** What is looked at without anybody asking, and what became of each look. */
export const legalMonitoring = {
    subjects: (entity, signal) => api.get('/legal/monitoring/subjects', { params: { entity }, signal }),
    /** The latest first, fifty at a time. */
    looks: (params, signal) => api.get('/legal/monitoring/runs', { params, signal }),
};

/** What works by itself on one entity: on whose leave, what each run made, and what it put forward. */
export const legalOfficer = {
    standing: (entity, signal) => api.get(`/legal/entities/${entity}/officer`, { signal }),
    allow: (entity, body) => api.put(`/legal/entities/${entity}/officer/leave`, body),
    stop: (entity) => api.delete(`/legal/entities/${entity}/officer/leave`),
    workNow: (entity) => api.post(`/legal/entities/${entity}/officer/runs`, {}),
    runs: (entity, params, signal) => api.get(`/legal/entities/${entity}/officer/runs`, { params, signal }),
    run: (run, signal) => api.get(`/legal/officer/runs/${run}`, { signal }),
    suggestions: (entity, params, signal) => api.get(`/legal/entities/${entity}/officer/suggestions`, { params, signal }),
    accept: (suggestion, body) => api.post(`/legal/officer/suggestions/${suggestion}/accept`, body),
    decline: (suggestion, body) => api.post(`/legal/officer/suggestions/${suggestion}/decline`, body),
};

/** One entity with the assistant: what the executives made of it together, and its legal history. */
export const legalWorkspace = {
    reviews: (entity, params, signal) => api.get(`/legal/entities/${entity}/executive-reviews`, { params, signal }),
    review: (entity, review, signal) => api.get(`/legal/entities/${entity}/executive-reviews/${review}`, { signal }),
    askForReview: (entity, body) => api.post(`/legal/entities/${entity}/executive-reviews`, body),
    history: (entity, params, signal) => api.get(`/legal/entities/${entity}/memory`, { params, signal }),
    /** The papers an adviser or an auditor asks for, as one file. */
    advisorPack: (entity, body) => api.post(`/legal/entities/${entity}/advisor-packs`, body),
};

const contractTextAt = (entity, text, rest = '') => `/legal/entities/${entity}/contract-texts/${text}${rest}`;

/** Contracts written here: the templates a company keeps, and the drafts made from them. */
export const contractTexts = {
    /** Kinds of contract, the headings of each, and the places that fill themselves. Nobody's data. */
    words: (signal) => api.get('/legal/contract-words', { signal }),
    list: (entity, params, signal) => api.get(`/legal/entities/${entity}/contract-texts`, { params, signal }),
    one: (entity, text, signal) => api.get(contractTextAt(entity, text), { signal }),
    version: (entity, text, version, signal) => api.get(contractTextAt(entity, text, `/versions/${version}`), { signal }),
    /** A template (`kind: 'template'`), or a draft of one contract. */
    begin: (entity, payload) => api.post(`/legal/entities/${entity}/contract-texts`, payload),
    /** `act` is versions, places, wording, wording-accepted, paper, approval-request or ending. */
    act: (entity, text, act, payload = {}) => api.post(contractTextAt(entity, text, `/${act}`), payload),
};

/** What has to be done outside for one entity: asked for, approved, recorded as done, and tried from here. */
export const legalOutside = {
    read: (entity, signal) => api.get(`/legal/entities/${entity}/outward`, { signal }),
    records: (entity, params) => api.get(`/legal/entities/${entity}/outward/records`, { params }),
    ask: (entity, body) => api.post(`/legal/entities/${entity}/outward/approvals`, body),
    attempt: (entity, body) => api.post(`/legal/entities/${entity}/outward/attempts`, body),
    record: (entity, body) => api.post(`/legal/entities/${entity}/outward/outcomes`, body),
};

const engagementAt = (entity, engagement, rest = '') => `/legal/entities/${entity}/engagements/${engagement}${rest}`;

/** People from outside the business: who they are, what each is engaged for, and what passes between them and it. */
export const legalAdvisers = {
    all: (signal) => api.get('/legal/advisors', { signal }),
    one: (adviser, signal) => api.get(`/legal/advisors/${adviser}`, { signal }),
    /** Answers with the link they set their password with, and never answers with it again. */
    invite: (body) => api.post('/legal/advisors', body),
    inviteAgain: (adviser) => api.post(`/legal/advisors/${adviser}/invitation`, {}),
    withdrawInvitation: (adviser) => api.post(`/legal/advisors/${adviser}/invitation/withdrawal`, {}),
    /** A second colleague's word that the account is the adviser's own. */
    vouch: (adviser, body) => api.post(`/legal/advisors/${adviser}/vouching`, body),
    takeVouchingBack: (adviser, body) => api.post(`/legal/advisors/${adviser}/vouching/withdrawal`, body),
    recordStanding: (adviser, body) => api.post(`/legal/advisors/${adviser}/credentials`, body),
    withdrawStanding: (adviser, standing, body) => api.post(`/legal/advisors/${adviser}/credentials/${standing}/withdrawal`, body),

    engagements: (entity, params, signal) => listOf(entity, 'engagements', params, signal),
    engage: (entity, body) => api.post(`/legal/entities/${entity}/engagements`, body),
    engagement: (entity, engagement, signal) => api.get(engagementAt(entity, engagement), { signal }),
    end: (entity, engagement, body) => api.post(engagementAt(entity, engagement, '/end'), body),
    activity: (entity, engagement, params, signal) => api.get(engagementAt(entity, engagement, '/activity'), { params, signal }),
    askable: (entity, engagement, params) => api.get(engagementAt(entity, engagement, '/askable'), { params }),
    ask: (entity, engagement, body) => api.post(engagementAt(entity, engagement, '/reviews'), body),
    /** What the adviser was given to see: records one by one, and pages about the whole entity by name. */
    assigned: (entity, engagement, signal) => api.get(engagementAt(entity, engagement, '/assignments'), { signal }),
    assignable: (entity, engagement, params) => api.get(engagementAt(entity, engagement, '/assignable'), { params }),
    assign: (entity, engagement, body) => api.post(engagementAt(entity, engagement, '/assignments'), body),
    takeAssignedBack: (entity, engagement, assignment, body) => api.post(engagementAt(entity, engagement, `/assignments/${assignment}/end`), body),
    withdrawQuestion: (entity, engagement, review) => api.post(engagementAt(entity, engagement, `/reviews/${review}/withdrawal`), {}),
    writeNote: (entity, engagement, body) => api.post(engagementAt(entity, engagement, '/notes'), body),
    answer: (entity, engagement, request, body) => api.post(engagementAt(entity, engagement, `/requests/${request}/answer`), body),
};

const portalAt = (entity, rest = '') => `/legal/portal/entities/${entity}${rest}`;

/** The pages of somebody from outside, about the one entity they are engaged for. Nobody else is answered here. */
export const myEngagement = {
    start: (entity, signal) => api.get(portalAt(entity), { signal }),
    activity: (entity, params, signal) => api.get(portalAt(entity, '/activity'), { params, signal }),
    reviews: (entity, signal) => api.get(portalAt(entity, '/reviews'), { signal }),
    review: (entity, review, signal) => api.get(portalAt(entity, `/reviews/${review}`), { signal }),
    reviewFile: (entity, review) => api.raw(portalAt(entity, `/reviews/${review}/file`)),
    /** `how` is `verdict`, or `rule-signature` and `report-approval` where the answer is a signature. */
    answer: (entity, review, how, body) => api.post(portalAt(entity, `/reviews/${review}/${how}`), body),
    notes: (entity, signal) => api.get(portalAt(entity, '/notes'), { signal }),
    writeNote: (entity, body) => api.post(portalAt(entity, '/notes'), body),
    markNote: (entity, note, privileged) => api.post(portalAt(entity, `/notes/${note}/mark`), { privileged }),
    requests: (entity, signal) => api.get(portalAt(entity, '/requests'), { signal }),
    raise: (entity, body) => api.post(portalAt(entity, '/requests'), body),
    close: (entity, request) => api.post(portalAt(entity, `/requests/${request}/closure`), {}),
    papers: (entity, signal) => api.get(portalAt(entity, '/documents'), { signal }),
    bring: (entity, { file, ...said }) => upload(portalAt(entity, '/documents'), { file, ...said }),
    paperFile: (entity, paper) => api.raw(portalAt(entity, `/documents/${paper}/download`)),
    reportFile: (entity, report) => api.raw(portalAt(entity, `/reports/${report}/file`)),
    /** A room of papers that was assigned to them, entered without a link. */
    room: (entity, room, signal) => api.get(portalAt(entity, `/rooms/${room}`), { signal }),
    roomPaper: (entity, room, paper) => api.raw(portalAt(entity, `/rooms/${room}/documents/${paper}`)),
    roomCopy: (entity, room, paper) => api.raw(portalAt(entity, `/rooms/${room}/documents/${paper}/copy`)),
};

const roomAt = (entity, room, rest = '') => `/legal/entities/${entity}/data-rooms/${room}${rest}`;

/** Rooms of papers for one person outside, who comes in through a link and has no account. */
export const legalRooms = {
    all: (entity, params, signal) => listOf(entity, 'data-rooms', params, signal),
    one: (entity, room, signal) => api.get(roomAt(entity, room), { signal }),
    make: (entity, body) => api.post(`/legal/entities/${entity}/data-rooms`, body),
    change: (entity, room, body) => api.patch(roomAt(entity, room), body),
    putIn: (entity, room, body) => api.post(roomAt(entity, room, '/documents'), body),
    takeOut: (entity, room, paper) => api.post(roomAt(entity, room, `/documents/${paper}/removal`), {}),
    release: (entity, room, body) => api.post(roomAt(entity, room, '/release'), body),
    /** Answers with the link, and never answers with it again. */
    issueLink: (entity, room, body) => api.post(roomAt(entity, room, '/links'), body),
    takeLinkBack: (entity, room, link) => api.post(roomAt(entity, room, `/links/${link}/revocation`), {}),
    end: (entity, room, body) => api.post(roomAt(entity, room, '/end'), body),
    activity: (entity, room, params, signal) => api.get(roomAt(entity, room, '/activity'), { params, signal }),
    /** Which link a file somebody holds was given out through, by the digest of the file. */
    proof: (entity, room, sha256) => api.get(roomAt(entity, room, '/proof'), { params: { sha256 } }),
};

/** A copy of a paper with passages taken out of it: the words to choose from, and making it. */
export const redaction = {
    words: (entity, document, signal) => api.get(`/legal/entities/${entity}/documents/${document}/words`, { signal }),
    make: (entity, document, body) => api.post(`/legal/entities/${entity}/documents/${document}/redacted-copies`, body),
};

/** How the center is run: which decisions take two people, how often it looks, what it may spend. */
export const legalSettings = {
    read: (signal) => api.get('/legal/settings', { signal }),
    /** Only what changes. The decisions that take two people are sent as the whole list. */
    change: (body) => api.patch('/legal/settings', body),
};

/** The parts of the center: which are on, and what each needs from outside. */
export const legalParts = {
    all: (signal) => api.get('/legal/modules', { signal }),
    /** `on` is true, false, or null to take the decision back. For one place or one entity when it is named. */
    decide: (part, body) => api.put(`/legal/modules/${part}`, body),
    /** What stays owed, filed and registered if a register is turned off: for everybody, one place or one entity. */
    stays: (part, params, signal) => api.get(`/legal/modules/${part}/stays`, { params, signal }),
};

/** Where the law is published, what was read there, and the texts recorded from it. */
export const legalSources = {
    all: (params, signal) => api.get('/legal/sources', { params, signal }),
    one: (source, signal) => api.get(`/legal/sources/${source}`, { signal }),
    looks: (source, signal) => api.get(`/legal/sources/${source}/checks`, { signal }),
    copies: (source, signal) => api.get(`/legal/sources/${source}/texts`, { signal }),
    /** One copy with its words. */
    copy: (source, text, signal) => api.get(`/legal/sources/${source}/texts/${text}`, { signal }),
    askedFor: (params, signal) => api.get('/legal/sources/requests', { params, signal }),
    /** How far each place is supported, and who signed for it. */
    places: (params, signal) => api.get('/legal/sources/coverage', { params, signal }),
    /** Texts behind rules in force that nobody has compared with the original, each with those rules. */
    uncompared: (params, signal) => api.get('/legal/sources/uncompared', { params, signal }),
    add: (body) => api.post('/legal/sources', body),
    correct: (source, body) => api.patch(`/legal/sources/${source}`, body),
    review: (source, body) => api.post(`/legal/sources/${source}/review`, body),
    nameReader: (source, person) => api.put(`/legal/sources/${source}/reader`, { user_id: person }),
    allowReading: (source, allowed) => api.put(`/legal/sources/${source}/fetch-permission`, { fetch_allowed: allowed }),
    /** Read now and not at its hour. */
    readNow: (source) => api.post(`/legal/sources/${source}/readings`),
    /** A file, or the words themselves. */
    bring: (source, { file, text }) => {
        if (!file) return api.post(`/legal/sources/${source}/texts`, { text });
        const form = new FormData();
        form.append('file', file);

        return api.post(`/legal/sources/${source}/texts`, form);
    },
    recordText: (source, body) => api.post(`/legal/sources/${source}/versions`, body),
    /** `act` is accept, reject or withdraw. */
    decideText: (source, version, act, body) => api.post(`/legal/sources/${source}/versions/${version}/${act}`, body),
    /** How a text came out beside the original. */
    compare: (source, version, body) => api.post(`/legal/sources/${source}/versions/${version}/comparisons`, body),
    askToSign: (place, body) => api.post(`/legal/sources/coverage/${place}/certification`, body),
    sign: (place, body) => api.post(`/legal/sources/coverage/${place}/certify`, body),
};

/** Texts that no longer say what they said, and what is done about each. */
export const legalChanges = {
    list: (params, signal) => api.get('/legal/changes', { params, signal }),
    toCome: (params, signal) => api.get('/legal/changes/forthcoming', { params, signal }),
    one: (change, signal) => api.get(`/legal/changes/${change}`, { signal }),
    impact: (change, params, signal) => api.get(`/legal/changes/${change}/impact`, { params, signal }),
    read: (change, body) => api.patch(`/legal/changes/${change}`, body),
    recordText: (change, body) => api.post(`/legal/changes/${change}/version`, body),
    ask: (change, body) => api.post(`/legal/changes/${change}/decision`, body),
    /** `act` is accept or refuse. */
    decide: (change, act, body) => api.post(`/legal/changes/${change}/${act}`, body),
    propose: (change, body) => api.post(`/legal/changes/${change}/recommendations`, body),
    /** `act` is accept or reject. */
    decideStep: (change, step, act, body) => api.post(`/legal/changes/${change}/recommendations/${step}/${act}`, body),
    /** Approved rules that answer one question differently. */
    disagreeing: (params, signal) => api.get('/legal/rules/conflicts', { params, signal }),
    /** What was settled under a rule that has changed since. */
    settledEarlier: (params, signal) => api.get('/legal/restatements', { params: { state: 'open', ...params }, signal }),
    answerSettled: (id, body) => api.post(`/legal/restatements/${id}/answer`, body),
};

/** Countries and the places in them, and how much of their law is held here. */
export const legalPlaces = {
    tree: (signal) => api.get('/legal/jurisdictions/coverage', { signal }),
    one: (place, signal) => api.get(`/legal/jurisdictions/${place}`, { signal }),
    /** Its law subject by subject, on the day in `params`. */
    law: (place, params, signal) => api.get(`/legal/jurisdictions/${place}/coverage`, { params, signal }),
    inForce: (place, params, signal) => api.get('/legal/rules/in-force', { params: { jurisdiction_id: place, ...params }, signal }),
    /** The forms a company may take there, and what its rules in force ask of each. */
    forms: (place, params, signal) => api.get(`/legal/jurisdictions/${place}/forms-of-company`, { params, signal }),
    add: (body) => api.post('/legal/jurisdictions', body),
    addFirst: () => api.post('/legal/jurisdictions/first-places'),
    correct: (place, body) => api.patch(`/legal/jurisdictions/${place}`, body),
    remove: (place) => api.delete(`/legal/jurisdictions/${place}`),
    addAuthority: (place, body) => api.post(`/legal/jurisdictions/${place}/authorities`, body),
    correctAuthority: (place, authority, body) => api.patch(`/legal/jurisdictions/${place}/authorities/${authority}`, body),
    removeAuthority: (place, authority) => api.delete(`/legal/jurisdictions/${place}/authorities/${authority}`),
    /** The exchange rates its authority publishes, newest list first. */
    rates: (place, params, signal) => api.get(`/legal/jurisdictions/${place}/exchange-rates`, { params, signal }),
    recordRates: (place, body) => api.post(`/legal/jurisdictions/${place}/exchange-rates`, body),
    correctRates: (place, list, body) => api.put(`/legal/jurisdictions/${place}/exchange-rates/${list}`, body),
    /** `approve`, `refuse` or `withdraw`. */
    decideRates: (place, list, act, body) => api.post(`/legal/jurisdictions/${place}/exchange-rates/${list}/${act}`, body),
    /** The times a model was asked to draft its rules, and in `meta` whether and over what it can be asked. */
    drafting: (place, signal) => api.get(`/legal/jurisdictions/${place}/rule-research`, { signal }),
    draftsOf: (place, run, signal) => api.get(`/legal/jurisdictions/${place}/rule-research/${run}`, { signal }),
    askForDrafts: (place, body) => api.post(`/legal/jurisdictions/${place}/rule-research`, body),
    /** The times the web was searched for where its law is published, and in `meta` what is missing to search it. */
    searches: (place, params, signal) => api.get(`/legal/jurisdictions/${place}/source-searches`, { params, signal }),
    search: (place, search, signal) => api.get(`/legal/jurisdictions/${place}/source-searches/${search}`, { signal }),
    askForSources: (place, body) => api.post(`/legal/jurisdictions/${place}/source-searches`, body),
    /** Put what it brought up aside, or back. It is entered by adding a source or an authority with its number in `found`. */
    decideOnFind: (place, search, find, body) => api.put(`/legal/jurisdictions/${place}/source-searches/${search}/finds/${find}`, body),
};

/** The law as it is looked for by itself: the sites it is read from, the walks through them, and what turned up. */
export const lawSearch = {
    rules: (signal) => api.get('/legal/law-research', { signal }),
    setRules: (body) => api.put('/legal/law-research', body),
    listSite: (body) => api.post('/legal/law-research/sites', body),
    removeSite: (site) => api.delete(`/legal/law-research/sites/${site}`),
    found: (params, signal) => api.get('/legal/observed-sources', { params, signal }),
    one: (source, signal) => api.get(`/legal/observed-sources/${source}`, { signal }),
    /** `take-up`, `set-aside` or `put-back`. */
    decide: (source, act, body) => api.post(`/legal/observed-sources/${source}/${act}`, body),
    walks: (place, params, signal) => api.get(`/legal/jurisdictions/${place}/discoveries`, { params, signal }),
    walk: (place, walk, signal) => api.get(`/legal/jurisdictions/${place}/discoveries/${walk}`, { signal }),
    askForWalk: (place, body) => api.post(`/legal/jurisdictions/${place}/discoveries`, body),
    /** What a model drafted, each beside the approved rule it would replace. */
    besideTheLaw: (place, run, signal) => api.get(`/legal/jurisdictions/${place}/rule-research/${run}/comparison`, { signal }),
    ofCompany: (entity, params, signal) => api.get(`/legal/entities/${entity}/law-research`, { params, signal }),
    prefer: (entity, body) => api.put(`/legal/entities/${entity}/law-research`, body),
    askForCompany: (entity, body) => api.post(`/legal/entities/${entity}/law-research/walks`, body),
};

/** One subject of one place's law, version by version. */
export const legalPacks = {
    list: (params, signal) => api.get('/legal/packs', { params, signal }),
    /** Versions somebody is preparing, and what each waits for. */
    inHand: (params, signal) => api.get('/legal/packs/in-hand', { params, signal }),
    one: (pack, signal) => api.get(`/legal/packs/${pack}`, { signal }),
    /** Its rules, each with the version of it that applies today. */
    rules: (pack, signal) => api.get(`/legal/packs/${pack}/rules`, { signal }),
    open: (body) => api.post('/legal/packs', body),
    correct: (pack, body) => api.patch(`/legal/packs/${pack}`, body),
    version: (pack, version, params, signal) => api.get(`/legal/packs/${pack}/versions/${version}`, { params, signal }),
    begin: (pack, body) => api.post(`/legal/packs/${pack}/versions`, body),
    /** A new version that starts with the rules of this one. */
    next: (pack, version, body) => api.post(`/legal/packs/${pack}/versions/${version}/next`, body),
    correctVersion: (pack, version, body) => api.patch(`/legal/packs/${pack}/versions/${version}`, body),
    tryOut: (pack, version) => api.post(`/legal/packs/${pack}/versions/${version}/dry-run`),
    impact: (pack, version, params, signal) => api.get(`/legal/packs/${pack}/versions/${version}/impact`, { params, signal }),
    mark: (pack, version, body) => api.post(`/legal/packs/${pack}/versions/${version}/status`, body),
    askToPublish: (pack, version) => api.post(`/legal/packs/${pack}/versions/${version}/publication`),
    publish: (pack, version, approval) => api.post(`/legal/packs/${pack}/versions/${version}/publish`, { approval_id: approval }),
    withdraw: (pack, version, body) => api.post(`/legal/packs/${pack}/versions/${version}/withdraw`, body),
    file: (pack, version) => api.get(`/legal/packs/${pack}/versions/${version}/file`),
    /** What a file would add, with nothing written. */
    readFile: (body) => api.post('/legal/packs/import/preview', body),
    bringIn: (body) => api.post('/legal/packs/import', body),
    /** Pairs of rules somebody thinks are one. `act` is decision, approve, reject or withdraw. */
    pairs: (pack, signal) => api.get(`/legal/packs/${pack}/merge-reviews`, { signal }),
    raisePair: (pack, body) => api.post(`/legal/packs/${pack}/merge-reviews`, body),
    decidePair: (pack, pair, act, body) => api.post(`/legal/packs/${pack}/merge-reviews/${pair}/${act}`, body),
};

/** One rule, and each version of it. */
export const legalRules = {
    /** What a rule may be made of, with every choice in words. */
    grammar: (signal) => api.get('/legal/rule-grammar', { signal }),
    sheet: (version, signal) => api.get(`/legal/rule-versions/${version}`, { signal }),
    add: (pack, body) => api.post(`/legal/packs/${pack}/rules`, body),
    correct: (pack, rule, body) => api.patch(`/legal/packs/${pack}/rules/${rule}`, body),
    write: (pack, rule, body) => api.post(`/legal/packs/${pack}/rules/${rule}/versions`, body),
    rewrite: (pack, rule, version, body) => api.put(`/legal/packs/${pack}/rules/${rule}/versions/${version}`, body),
    setCases: (pack, rule, version, cases) => api.put(`/legal/packs/${pack}/rules/${rule}/versions/${version}/cases`, { cases }),
    cite: (pack, rule, version, body) => api.post(`/legal/packs/${pack}/rules/${rule}/versions/${version}/citations`, body),
    uncite: (pack, rule, version, text) => api.delete(`/legal/packs/${pack}/rules/${rule}/versions/${version}/citations/${text}`),
    mark: (pack, rule, version, body) => api.post(`/legal/packs/${pack}/rules/${rule}/versions/${version}/status`, body),
    answerFor: (pack, rule, version, body) => api.post(`/legal/packs/${pack}/rules/${rule}/versions/${version}/responsibility`, body),
    askToActivate: (pack, rule, version) => api.post(`/legal/packs/${pack}/rules/${rule}/versions/${version}/activation`),
    activate: (pack, rule, version, approval) => api.post(`/legal/packs/${pack}/rules/${rule}/versions/${version}/activate`, { approval_id: approval }),
    tryIt: (pack, rule, version, evidence) => api.post(`/legal/packs/${pack}/rules/${rule}/versions/${version}/simulate`, { evidence }),
};

/** A file and what it is attached to, sent as a browser sends one. */
function upload(path, parts) {
    const form = new FormData();
    Object.entries(parts).forEach(([name, value]) => { if (value !== null && value !== undefined && value !== '') form.append(name, value); });

    return api.post(path, form);
}

/** The closing of each set of books, period by period. */
const periodAt = (period, rest = '') => `/legal/closing/periods/${period}${rest}`;

export const closing = {
    catalogue: (signal) => api.get('/legal/closing/catalogue', { signal }),
    periods: (signal) => api.get('/legal/closing/periods', { signal }),
    open: (body) => api.post('/legal/closing/periods', body),
    period: (period, signal) => api.get(periodAt(period), { signal }),
    move: (period, status) => api.patch(periodAt(period), { status }),
    complete: (period, step, body) => api.put(periodAt(period, `/checklist/${step}`), body),
    undo: (period, step) => api.delete(periodAt(period, `/checklist/${step}`)),
    /** The colleagues who could be asked for something this period needs. */
    peopleToAsk: (period, signal) => api.get(periodAt(period, '/missing-data/people'), { signal }),
    askFor: (period, body) => api.post(periodAt(period, '/missing-data'), body),
    settle: (entry, body) => api.post(`/legal/closing/missing-data/${entry}`, body),
    /** Whether the period waits for what an adviser asked for. It is answered on the page of their engagement. */
    awaitRequest: (period, request) => api.put(periodAt(period, `/adviser-requests/${request}`)),
    awaitNoLonger: (period, request) => api.delete(periodAt(period, `/adviser-requests/${request}`)),
    explain: (period, check, body) => api.put(periodAt(period, `/findings/${check}/explanation`), body),
    withdrawExplanation: (period, check) => api.delete(periodAt(period, `/findings/${check}/explanation`)),
    bankAndCash: (period, signal) => api.get(periodAt(period, '/bank-and-cash'), { signal }),
    tax: (period, signal) => api.get(periodAt(period, '/tax'), { signal }),
    taxWorkingPaper: (period, signal) => api.get(periodAt(period, '/tax-working-paper'), { signal }),
    reviewers: (period, signal) => api.get(periodAt(period, '/reviewers'), { signal }),
    nameReviewer: (period, reviewer) => api.put(periodAt(period, '/reviewer'), { reviewer_id: reviewer }),
    /** `stage` is `review` or `approval`. */
    ask: (period, stage) => api.post(periodAt(period, `/${stage}`), {}),
    decide: (period, stage, body) => api.post(periodAt(period, `/${stage}/decision`), body),
    reopen: (period, reason) => api.post(periodAt(period, '/reopening'), { reason }),
    /** What is missing by the fingerprint it was read with, why, and until when. */
    askException: (period, body) => api.post(periodAt(period, '/exceptions'), body),
    history: (period, signal) => api.get(periodAt(period, '/history'), { signal }),
    version: (period, number, signal) => api.get(periodAt(period, `/versions/${number}`), { signal }),
    /** Who may take which part of a close in each company, and what was given to whom for a time. */
    people: (signal) => api.get('/legal/closing/authority', { signal }),
    documents: (period, signal) => api.get(periodAt(period, '/documents'), { signal }),
    attach: (period, file, step) => upload(periodAt(period, '/documents'), { file, item_key: step }),
    detach: (document) => api.delete(`/legal/closing/documents/${document}`),
    document: (document) => api.raw(`/legal/closing/documents/${document}/download`),
    packages: (period, signal) => api.get(periodAt(period, '/packages'), { signal }),
    /** Of the period as it is, or of an earlier version of it. */
    makePackage: (period, kind, version) => api.post(periodAt(period, '/packages'), { kind, ...(version ? { version } : {}) }),
    package: (id) => api.raw(`/legal/closing/packages/${id}/download`),
};

/**
 * One company's own record: who it is, who owns and runs it, where it works, what it was allowed to
 * do, and how it is formed or closed. Every address names the company, so nothing typed about one
 * can be saved to another.
 */
const recordOf = (entity, rest = '') => `/legal/entities/${entity}${rest}`;
/** What a file of a company is about, and the address it is sent to. */
const FILES_AT = { facts: 'facts', evidence: 'evidence', duties: 'obligations' };
const fileOf = (entity, holds, rest = '') => recordOf(entity, `/${FILES_AT[holds]}/from-file${rest}`);

export const entityRecord = {
    factKinds: (signal) => api.get('/legal/fact-keys', { signal }),
    /** What the law asks of the form this company has, and the forms its place knows. */
    formOfCompany: (entity, signal) => api.get(recordOf(entity, '/form-of-company'), { signal }),
    places: (signal) => api.get('/legal/jurisdictions', { signal }),
    place: (id, signal) => api.get(`/legal/jurisdictions/${id}`, { signal }),
    papers: (entity, params, signal) => api.get(recordOf(entity, '/documents'), { params, signal }),

    twin: (entity, signal, params = {}) => api.get(recordOf(entity, '/twin'), { params, signal }),
    /** What was written in its record, the latest first: what each particular says now and said before. */
    changes: (entity, params, signal) => api.get(recordOf(entity, '/changes'), { params, signal }),
    timeline: (entity, params, signal) => api.get(recordOf(entity, '/timeline'), { params, signal }),
    calendar: (entity, params, signal) => api.get(recordOf(entity, '/calendar'), { params, signal }),
    footprint: (entity, signal) => api.get(recordOf(entity, '/footprint'), { signal }),
    ownership: (entity, params, signal) => api.get(recordOf(entity, '/ownership'), { params, signal }),
    capital: (entity, signal, params = {}) => api.get(recordOf(entity, '/capital'), { params, signal }),
    authorities: (entity, params, signal) => api.get(recordOf(entity, '/authorities'), { params, signal }),
    successions: (entity, signal) => api.get(recordOf(entity, '/successions'), { signal }),
    lifecycle: (entity, signal) => api.get(recordOf(entity, '/lifecycle'), { signal }),

    changeParticulars: (entity, payload) => api.patch(recordOf(entity), payload),
    linkCompany: (entity, payload) => api.post(recordOf(entity, '/companies'), payload),
    confirmCompany: (entity, link) => api.post(recordOf(entity, `/companies/${link}/verify`), {}),
    unlinkCompany: (entity, link, reason) => api.delete(recordOf(entity, `/companies/${link}`), { body: { reason } }),

    facts: (entity, params, signal) => api.get(recordOf(entity, '/facts'), { params, signal }),
    writeFact: (entity, payload) => api.post(recordOf(entity, '/facts'), payload),
    factAct: (entity, fact, act, payload) => api.post(recordOf(entity, `/facts/${fact}/${act}`), payload),

    establishments: (entity, params, signal) => api.get(recordOf(entity, '/establishments'), { params, signal }),
    writeEstablishment: (entity, payload) => api.post(recordOf(entity, '/establishments'), payload),
    changeEstablishment: (entity, place, payload) => api.patch(recordOf(entity, `/establishments/${place}`), payload),
    establishmentAct: (entity, place, act, payload) => api.post(recordOf(entity, `/establishments/${place}/${act}`), payload),

    registrations: (entity, params, signal) => api.get(recordOf(entity, '/registrations'), { params, signal }),
    writeRegistration: (entity, payload) => api.post(recordOf(entity, '/registrations'), payload),
    changeRegistration: (entity, registration, payload) => api.patch(recordOf(entity, `/registrations/${registration}`), payload),
    checkRegistration: (entity, registration, payload) => api.post(recordOf(entity, `/registrations/${registration}/verify`), payload),

    transfer: (entity, payload) => api.post(recordOf(entity, '/ownership/transfers'), payload),
    succeed: (entity, payload) => api.post(recordOf(entity, '/successions'), payload),
    withdrawSuccession: (entity, succession, payload) => api.post(recordOf(entity, `/successions/${succession}/withdraw`), payload),
    /** That an owner was paid of a dividend. It pays nobody. */
    dividendPaid: (entity, act, payload) => api.post(recordOf(entity, `/governance-acts/${act}/dividend-payments`), payload),
    takeBackDividendPayment: (entity, act, payment, payload) => api.post(recordOf(entity, `/governance-acts/${act}/dividend-payments/${payment}/withdraw`), payload),
    ledTo: (entity, act, payload) => api.post(recordOf(entity, `/governance-acts/${act}/outcome`), payload),

    openCase: (entity, payload) => api.post(recordOf(entity, '/lifecycle/cases'), payload),
    giveUpCase: (entity, one, payload) => api.post(recordOf(entity, `/lifecycle/cases/${one}/give-up`), payload),
    assignStage: (entity, stage, payload) => api.patch(recordOf(entity, `/lifecycle/stages/${stage}`), payload),
    settleStage: (entity, stage, payload) => api.post(recordOf(entity, `/lifecycle/stages/${stage}/outcome`), payload),
    promote: (entity, payload) => api.post(recordOf(entity, '/promotion'), payload),
    askBank: (entity, payload) => api.post(recordOf(entity, '/bank-openings'), payload),
    changeBankRequest: (entity, opening, payload) => api.patch(recordOf(entity, `/bank-openings/${opening}`), payload),
    bankAnswered: (entity, opening, payload) => api.post(recordOf(entity, `/bank-openings/${opening}/answer`), payload),

    books: (entity, signal) => api.get(recordOf(entity, '/books'), { signal }),
    book: (entity, one, signal) => api.get(recordOf(entity, `/books/${one}`), { signal }),
    readBooks(entity, { file, ...payload }) {
        const form = new FormData();
        form.append('file', file);
        Object.entries(payload).filter(([, value]) => value !== undefined && value !== null && value !== '').forEach(([key, value]) => form.append(key, value));

        return api.post(recordOf(entity, '/books'), form);
    },
    /** A file that counts, or a word on quiet months, with the reason. */
    withdrawBooks: (entity, one, payload) => api.post(recordOf(entity, `/books/${one}/withdraw`), payload),
    discardDraft: (entity, one) => api.delete(recordOf(entity, `/books/entries/${one}`)),
    /** One step of a record on its way: `hand-in`, `review`, `return`, `approve`. */
    bookStep: (entity, one, step, payload = {}) => api.post(recordOf(entity, `/books/${one}/${step}`), payload),
    booksInHand: (entity, signal) => api.get(recordOf(entity, '/books/records'), { signal }),
    changeEntry: (entity, one, payload) => api.put(recordOf(entity, `/books/entries/${one}`), payload),
    /** How far its books are known to be complete, and what that rests on. */
    booksComplete: (entity, params, signal) => api.get(recordOf(entity, '/books/completeness'), { params, signal }),
    monthComplete: (entity, month, signal) => api.get(recordOf(entity, `/books/completeness/${month}`), { signal }),
    putMonth: (entity, month) => api.post(recordOf(entity, `/books/completeness/${month}/put-forward`), {}),
    approveMonth: (entity, month, payload) => api.post(recordOf(entity, `/books/completeness/${month}/approve`), payload),
    takeBackMonth: (entity, month, payload) => api.post(recordOf(entity, `/books/completeness/${month}/withdraw`), payload),
    expectInBooks: (entity, payload) => api.post(recordOf(entity, '/books/expectations'), payload),
    expectNoLonger: (entity, one, payload) => api.post(recordOf(entity, `/books/expectations/${one}/end`), payload),
    showBalance: (entity, payload) => api.post(recordOf(entity, '/books/balances'), payload),
    takeBackBalance: (entity, one, payload) => api.post(recordOf(entity, `/books/balances/${one}/withdraw`), payload),
    noteGap: (entity, payload) => api.post(recordOf(entity, '/books/gaps'), payload),
    settleGap: (entity, one, payload) => api.post(recordOf(entity, `/books/gaps/${one}/settle`), payload),
    acceptGap: (entity, one, payload) => api.post(recordOf(entity, `/books/gaps/${one}/accept`), payload),
    /** Who may do what in them. */
    booksRights: (entity, signal) => api.get(recordOf(entity, '/books/rights'), { signal }),
    giveBooksRight: (entity, payload) => api.post(recordOf(entity, '/books/rights'), payload),
    takeBooksRight: (entity, one, payload) => api.post(recordOf(entity, `/books/rights/${one}/revocation`), payload),
    sayBooksRule: (entity, payload) => api.post(recordOf(entity, '/books/rule'), payload),
    closeAccount: (entity, payload) => api.post(recordOf(entity, '/books/closed-accounts'), payload),
    closeBooks: (entity, one, payload) => api.post(recordOf(entity, `/books/${one}/close`), payload),
    bookMonths: (entity, params, signal) => api.get(recordOf(entity, '/books/months'), { params, signal }),
    bookedIn: (entity, month, signal) => api.get(recordOf(entity, '/books/entries'), { params: { month }, signal }),
    bookEntry: (entity, payload) => api.post(recordOf(entity, '/books/entries'), payload),
    reverseEntry: (entity, one, payload) => api.post(recordOf(entity, `/books/entries/${one}/reverse`), payload),
    nothingBooked: (entity, payload) => api.post(recordOf(entity, '/books/quiet-months'), payload),
    /** What its own entries come to, and what the checks of them find. Left without days, over its financial year so far. */
    statement: (entity, statement, over, signal) => api.get(recordOf(entity, `/books/statements/${statement}`), { params: over, signal }),
    /** Written into a file that is fetched afterwards, by whoever may take these books away. */
    exportStatement: (entity, which, payload) => api.post(recordOf(entity, `/books/statements/${which}/export`), payload),
    booksChecked: (entity, over, signal) => api.get(recordOf(entity, '/books/checks'), { params: over, signal }),

    /** `holds` is `facts`, `evidence` or `duties`. */
    fileNeeds: (entity, holds, signal) => api.get(fileOf(entity, holds), { signal }),
    lookAtFile: (entity, holds, payload) => upload(fileOf(entity, holds, '/look'), payload),
    takeFile: (entity, holds, payload) => upload(fileOf(entity, holds), payload),

    onboardings: (signal) => api.get('/legal/onboarding', { signal }),
    /** Who a company of this name might already be, among all the reader may open. */
    alike: (params) => api.get('/legal/entities/duplicates', { params }),
    begin: (payload) => api.post('/legal/onboarding', payload),
    onboarding: (entity, signal) => api.get(recordOf(entity, '/onboarding'), { signal }),
    sayOfPart: (entity, payload) => api.patch(recordOf(entity, '/onboarding'), payload),
    finishOnboarding: (entity) => api.post(recordOf(entity, '/onboarding/finish'), {}),
};

/*
 * V3's predictive and decision surfaces, and the two centres that watch the mirror itself.
 *
 * Grouped by the question each answers rather than by the controller behind it, because that is
 * how the navigation is grouped and how a reader thinks about them. Every one of these is a
 * read of figures the server computed under the request's own company scope — none of them
 * accepts a figure from the browser, and none of them is a place where a client could widen
 * what it is allowed to see.
 */
export const subscriptions = {
    movement: (params, signal) => api.get('/analytics/subscriptions/movement', { params, signal }),
    series: (params, signal) => api.get('/analytics/subscriptions/series', { params, signal }),
    renewals: (params, signal) => api.get('/analytics/subscriptions/renewals', { params, signal }),
    cohorts: (params, signal) => api.get('/analytics/subscriptions/cohorts', { params, signal }),
    coverage: (params, signal) => api.get('/analytics/subscriptions/coverage', { params, signal }),
};

/*
 * What this platform holds back or lets through, the policies that say so, and what became of each
 * hold. Releasing one operation once is an ordinary approval, so it is under `legal`.
 */
export const guardrails = {
    vocabulary: (signal) => api.get('/legal/guardrail-vocabulary', { signal }),
    standing: (entity, signal) => api.get(`/legal/entities/${entity}/guardrails`, { signal }),
    holds: (signal) => api.get('/legal/guardrails/holds', { signal }),
    decisions: (params, signal) => api.get('/legal/guardrails/decisions', { params, signal }),
    decision: (id, signal) => api.get(`/legal/guardrails/decisions/${id}`, { signal }),
    override: (id, payload) => api.post(`/legal/guardrails/decisions/${id}/override`, payload),
    correct: (id, payload) => api.post(`/legal/guardrails/decisions/${id}/correction`, payload),
    releaseInAnEmergency: (id, payload) => api.post(`/legal/guardrails/decisions/${id}/emergency-release`, payload),
    askMorePeople: (id) => api.post(`/legal/guardrails/decisions/${id}/escalation`),
    takeBack: (release, payload) => api.post(`/legal/guardrails/releases/${release}/revocation`, payload),
    policies: (signal) => api.get('/legal/guardrails/policies', { signal }),
    policy: (id, signal) => api.get(`/legal/guardrails/policies/${id}`, { signal }),
    policyForm: (signal) => api.get('/legal/guardrails/policy-form', { signal }),
    write: (payload) => api.post('/legal/guardrails/policies', payload),
    revise: (id, payload) => api.post(`/legal/guardrails/policies/${id}/versions`, payload),
    goBack: (id, payload) => api.post(`/legal/guardrails/policies/${id}/rollback`, payload),
    end: (id, payload) => api.post(`/legal/guardrails/policies/${id}/ending`, payload),
    putInForce: (version) => api.post(`/legal/guardrails/versions/${version}/activation`),
    tryVersion: (version, days, signal) => api.get(`/legal/guardrails/versions/${version}/dry-run`, { params: { days }, signal }),
    tryWords: (payload, signal) => api.post('/legal/guardrails/dry-run', payload, { signal }),
};

export const abc = {
    options: (signal) => api.get('/analytics/abc/options', { signal }),
    run: (params, signal) => api.get('/analytics/abc', { params, signal }),
};

/** The expense accounts Odoo gives no kind for, and what two people say they are for. */
export const accountKinds = {
    list: (signal) => api.get('/finance/account-kinds', { signal }),
    propose: (company, payload) => api.post(`/finance/account-kinds/${company}`, payload),
    approve: (company, id, payload) => api.post(`/finance/account-kinds/${company}/${id}/approval`, payload),
    refuse: (company, id, payload) => api.post(`/finance/account-kinds/${company}/${id}/refusal`, payload),
    withdraw: (company, id, payload) => api.post(`/finance/account-kinds/${company}/${id}/withdrawal`, payload),
};

export const cashFlow = {
    statement: (params, signal) => api.get('/analytics/cash-flow', { params, signal }),
    /** Money somebody expects and no document shows yet: entered, then approved, refused or taken back. */
    plans: (signal) => api.get('/analytics/cash-flow/assumptions', { signal }),
    plan: (payload) => api.post('/analytics/cash-flow/assumptions', payload),
    decidePlan: (id, payload) => api.patch(`/analytics/cash-flow/assumptions/${id}`, payload),
};

export const reorder = {
    list: (params, signal) => api.get('/analytics/reorder', { params, signal }),
    decisions: (params, signal) => api.get('/analytics/reorder/decisions', { params, signal }),
    history: (params, signal) => api.get('/analytics/reorder/decisions/history', { params, signal }),
    decide: (payload) => api.post('/analytics/reorder/decisions', payload),
    exportCsv: (payload) => api.post('/analytics/reorder/export', payload),
};

export const whatIf = {
    levers: (signal) => api.get('/analytics/what-if/levers', { signal }),
    run: (payload, signal) => api.post('/analytics/what-if', payload, { signal }),
    scenarios: (params, signal) => api.get('/analytics/what-if/scenarios', { params, signal }),
    saveScenario: (payload) => api.post('/analytics/what-if/scenarios', payload),
    updateScenario: (id, payload) => api.patch(`/analytics/what-if/scenarios/${id}`, payload),
    removeScenario: (id) => api.delete(`/analytics/what-if/scenarios/${id}`),
    runScenario: (id, payload) => api.post(`/analytics/what-if/scenarios/${id}/run`, payload),
    compare: (payload) => api.post('/analytics/what-if/scenarios/compare', payload),
    exportScenario: (payload) => api.post('/analytics/what-if/scenarios/export', payload),
};

export const budgets = {
    list: (params, signal) => api.get('/budgets', { params, signal }),
    measures: (signal) => api.get('/budgets/measures', { signal }),
    create: (payload) => api.post('/budgets', payload),
    update: (id, payload) => api.patch(`/budgets/${id}`, payload),
    remove: (id, params) => api.delete(`/budgets/${id}`, { params }),
    plans: (signal) => api.get('/budgets/plans', { signal }),
    createPlan: (payload) => api.post('/budgets/plans', payload),
    updatePlan: (id, payload) => api.patch(`/budgets/plans/${id}`, payload),
    removePlan: (id, params) => api.delete(`/budgets/plans/${id}`, { params }),
    exportCsv: (payload) => api.post('/budgets/export', payload),
};

export const decisions = {
    list: (params, signal) => api.get('/insights/decisions', { params, signal }),
    record: (payload) => api.post('/insights/decisions', payload),
    undo: (id) => api.delete(`/insights/decisions/${id}`),
};

/*
 * The two centres that look at the mirror rather than through it.
 *
 * `quality` contacts nothing: every check reads rows already here. Those that read whole tables ran
 * after the last reading that changed something, and `again` has them run now. `reconciliation`
 * does contact Odoo, read-only, which is why running one is a POST with an explicit
 * confirmation rather than something a page load does on its own.
 */
export const quality = {
    report: (params, signal) => api.get('/admin/data-quality', { params, signal }),
    again: () => api.post('/admin/data-quality/again'),
};

export const reconciliation = {
    latest: (params, signal) => api.get('/admin/reconciliation', { params, signal }),
    run: (payload) => api.post('/admin/reconciliation/run', { ...payload, confirm: true }),
    exportCsv: (params) => api.raw('/admin/reconciliation/export', { params }),
};

/* What the owner has said about which account is which kind of expense or revenue. */
export const classification = {
    expenses: (params, signal) => api.get('/admin/expense-categories', { params, signal }),
    classifyExpense: (accountId, payload) => api.patch(`/admin/expense-categories/${accountId}`, payload),
    discoverExpenses: (payload) => api.post('/admin/expense-categories/discover', payload),
    revenues: (params, signal) => api.get('/admin/revenue-categories', { params, signal }),
    classifyRevenue: (accountId, payload) => api.patch(`/admin/revenue-categories/${accountId}`, payload),
    discoverRevenues: (payload) => api.post('/admin/revenue-categories/discover', payload),
    /** The accounts Odoo has no type for: owners, lenders, later income, stock. A null role takes it back. */
    roles: (params, signal) => api.get('/admin/account-roles', { params, signal }),
    giveRole: (accountId, payload) => api.patch(`/admin/account-roles/${accountId}`, payload),
};

/* §40's benchmark centre. Planning a run is the only call here that can cost money. */
export const benchmarks = {
    overview: (signal) => api.get('/ai/benchmarks', { signal }),
    history: (params, signal) => api.get('/ai/benchmarks/history', { params, signal }),
    show: (id, signal) => api.get(`/ai/benchmarks/${id}`, { signal }),
    compare: (batch, signal) => api.get(`/ai/benchmarks/compare/${batch}`, { signal }),
    plan: (payload) => api.post('/ai/benchmarks', payload),
    stop: (id) => api.post(`/ai/benchmarks/${id}/stop`, {}),
    promote: (id, payload) => api.post(`/ai/benchmarks/${id}/promote`, payload),
};

/** The case file: each matter, what it contests, and the papers only some people may know of. */
const casesOf = (entity) => `/legal/entities/${entity}/cases`;
export const cases = {
    list: (entity, params, signal) => listOf(entity, 'cases', params, signal),
    one: (entity, id, signal) => api.get(`${casesOf(entity)}/${id}`, { signal }),
    history: (entity, id, signal) => api.get(`${casesOf(entity)}/${id}/history`, { signal }),
    open: (entity, payload) => api.post(casesOf(entity), payload),
    revise: (entity, id, payload) => api.patch(`${casesOf(entity)}/${id}`, payload),
    // A new date or a corrected particular of a case that is under way, with why.
    correct: (entity, id, payload) => api.post(`${casesOf(entity)}/${id}/corrections`, payload),
    move: (entity, id, payload) => api.post(`${casesOf(entity)}/${id}/stage`, payload),
    linkRisk: (entity, id, payload) => api.post(`${casesOf(entity)}/${id}/risks`, payload),
    contest: (entity, id, contested) => api.post(`${casesOf(entity)}/${id}/contest`, { contests_case_id: contested }),
    papers: (entity, id, signal) => api.get(`${casesOf(entity)}/${id}/privileged-documents`, { signal }),
    documents: (entity, signal) => api.get(`/legal/entities/${entity}/documents`, { signal }),
    markPaper: (entity, document, payload) => api.post(`/legal/entities/${entity}/documents/${document}/privilege`, payload),
    liftPaper: (entity, document, payload) => api.post(`/legal/entities/${entity}/documents/${document}/privilege-lift`, payload),
};

/* Comparing places before a company is opened there. A study holds the question; the comparison is
   worked out again each time it is asked for. */
export const expansion = {
    subjects: (signal) => api.get('/legal/expansion-dimensions', { signal }),
    choices: (signal) => api.get('/legal/expansion-choices', { signal }),
    list: (signal) => api.get('/legal/expansion-studies', { signal }),
    one: (id, signal) => api.get(`/legal/expansion-studies/${id}`, { signal }),
    /** `on` is the day whose rules are read, today where it is empty. */
    comparison: (id, on, signal) => api.get(`/legal/expansion-studies/${id}/comparison`, { params: on ? { as_of: on } : {}, signal }),
    suggestions: (id, on, signal) => api.get(`/legal/expansion-studies/${id}/recommendations`, { params: on ? { as_of: on } : {}, signal }),
    save: (payload) => api.post('/legal/expansion-studies', payload),
    record: (place, subject, payload) => api.put(`/legal/jurisdictions/${place}/research/${subject}`, payload),
};

export const simulations = {
    kinds: (signal) => api.get('/legal/simulation-types', { signal }),
    vocabulary: (params, signal) => api.get('/legal/simulation-vocabulary', { params, signal }),
    list: (signal) => api.get('/legal/simulations', { signal }),
    compare: (ids, signal) => api.get('/legal/simulations/comparison', { params: { ids }, signal }),
    outcome: (id, signal) => api.get(`/legal/simulations/${id}/outcome`, { signal }),
    runs: (id, signal) => api.get(`/legal/simulations/${id}/runs`, { signal }),
    run: (id, run, signal) => api.get(`/legal/simulations/${id}/runs/${run}`, { signal }),
    save: (payload) => api.post('/legal/simulations', payload),
    remove: (id) => api.delete(`/legal/simulations/${id}`),
    ask: (id, payload) => api.post(`/legal/simulations/${id}/approval`, payload),
    adopt: (id, payload) => api.post(`/legal/simulations/${id}/adoption`, payload),
};

/** What is filed with each authority, from the first draft to the answer. */
const filingAt = (filing, rest = '') => `/legal/filings/${filing}${rest}`;

export const filings = {
    list: (entity, params, signal) => (entity === EVERY
        ? listOf(entity, 'filings', params, signal)
        : api.get('/legal/filings', { params: { legal_entity_id: entity, ...params }, signal })),
    options: (entity, signal) => api.get(`/legal/entities/${entity}/filing-options`, { signal }),
    open: (body) => api.post('/legal/filings', body),
    one: (filing, signal) => api.get(filingAt(filing), { signal }),
    chooseForm: (filing, form) => api.patch(filingAt(filing), { form_definition_id: form }),
    answer: (filing, answers) => api.put(filingAt(filing, '/answers'), { answers }),
    amend: (filing, reason) => api.post(filingAt(filing, '/amendments'), { reason }),
    make: (filing, body) => api.post(filingAt(filing, '/documents'), body),
    document: (document) => api.raw(`/legal/filings/documents/${document}/download`),
    /** `stage` is `review` or `approval`. */
    ask: (filing, stage) => api.post(filingAt(filing, `/${stage}`), {}),
    decide: (filing, stage, body) => api.post(filingAt(filing, `/${stage}/decision`), body),
    handIn: (filing, body) => api.post(filingAt(filing, '/submissions'), body),
    receipt: (submission, document) => api.put(`/legal/filings/submissions/${submission}/receipt`, { receipt_document_id: document }),
    outcome: (submission, body) => api.put(`/legal/filings/submissions/${submission}/outcome`, body),
    /** Whether the platform could hand it over itself, and what is missing. */
    sending: (filing, signal) => api.get(filingAt(filing, '/submission'), { signal }),
    askToSend: (filing) => api.post(filingAt(filing, '/external-approval'), {}),
    send: (filing) => api.post(filingAt(filing, '/submit'), {}),
    check: (submission) => api.post(`/legal/filings/submissions/${submission}/check`, {}),
    /** The papers of one entity that came from an authority: a receipt, a letter. */
    papers: (entity, signal) => api.get(`/legal/entities/${entity}/documents`, { params: { classification: 'government_correspondence' }, signal }),
    addPaper: (entity, file, { title, title_ar: titleAr }) => upload(`/legal/entities/${entity}/documents`, {
        file, classification: 'government_correspondence', title, title_ar: titleAr,
    }),
};

/** What an authority's forms and taxonomies look like here, and how far a connection to it has come. */
export const filingForms = {
    list: (signal) => api.get('/legal/filing-forms', { signal }),
    /** What a field may be filled from. With an authority, what its forms leave for a person to answer too. */
    vocabulary: (authority, signal) => api.get('/legal/filing-forms/vocabulary', { params: authority ? { authority_id: authority } : {}, signal }),
    one: (form, signal) => api.get(`/legal/filing-forms/${form}`, { signal }),
    describe: (body) => api.post('/legal/filing-forms', body),
    change: (form, body) => api.patch(`/legal/filing-forms/${form}`, body),
    discard: (form) => api.delete(`/legal/filing-forms/${form}`),
    askApproval: (form) => api.post(`/legal/filing-forms/${form}/approval`, {}),
    retire: (form) => api.post(`/legal/filing-forms/${form}/retirement`, {}),
};

/** How an authority wants the file of a form laid out. The versions there are come with the form. */
export const filingLayouts = {
    one: (layout, signal) => api.get(`/legal/filing-layouts/${layout}`, { signal }),
    /** Such a file, made of invented figures. */
    preview: (layout, signal) => api.get(`/legal/filing-layouts/${layout}/preview`, { signal }),
    describe: (body) => api.post('/legal/filing-layouts', body),
    change: (layout, body) => api.patch(`/legal/filing-layouts/${layout}`, body),
    discard: (layout) => api.delete(`/legal/filing-layouts/${layout}`),
    addPart: (layout, contents, path) => upload(`/legal/filing-layouts/${layout}/files`, { contents, path }),
    removePart: (layout, part) => api.delete(`/legal/filing-layouts/${layout}/files/${part}`),
    askApproval: (layout) => api.post(`/legal/filing-layouts/${layout}/approval`, {}),
    retire: (layout) => api.post(`/legal/filing-layouts/${layout}/retirement`, {}),
};

export const taxonomies = {
    list: (authority, signal) => api.get('/legal/taxonomies', { params: authority ? { authority_id: authority } : {}, signal }),
    one: (taxonomy, signal) => api.get(`/legal/taxonomies/${taxonomy}`, { signal }),
    /** Only the concepts that take a value like `figure`, which is named as the vocabulary names it. */
    concepts: (taxonomy, { search, figure }, signal) => api.get(`/legal/taxonomies/${taxonomy}/concepts`, { params: { search, figure }, signal }),
    /** What a concept is broken down by, and into which members. */
    breakdown: (taxonomy, { namespace, name }, signal) => api.get(`/legal/taxonomies/${taxonomy}/breakdown`, { params: { concept_namespace: namespace, concept_name: name }, signal }),
    describe: (body) => api.post('/legal/taxonomies', body),
    change: (taxonomy, body) => api.patch(`/legal/taxonomies/${taxonomy}`, body),
    discard: (taxonomy) => api.delete(`/legal/taxonomies/${taxonomy}`),
    addPart: (taxonomy, contents, path) => upload(`/legal/taxonomies/${taxonomy}/parts`, { contents, path }),
    removePart: (taxonomy, part) => api.delete(`/legal/taxonomies/${taxonomy}/parts/${part}`),
    map: (taxonomy, body) => api.put(`/legal/taxonomies/${taxonomy}/mappings`, body),
    unmap: (taxonomy, mapping) => api.delete(`/legal/taxonomies/${taxonomy}/mappings/${mapping}`),
    askApproval: (taxonomy) => api.post(`/legal/taxonomies/${taxonomy}/approval`, {}),
    retire: (taxonomy) => api.post(`/legal/taxonomies/${taxonomy}/retirement`, {}),
};

export const filingConnections = {
    list: (signal) => api.get('/legal/filing-connections', { signal }),
    add: (body) => api.post('/legal/filing-connections', body),
    verify: (endpoint, from) => api.post(`/legal/filing-connections/${endpoint}/verification`, { verified_from: from }),
    allow: (endpoint) => api.post(`/legal/filing-connections/${endpoint}/permission`, {}),
    remove: (endpoint) => api.delete(`/legal/filing-connections/${endpoint}`),
};

/** Reports made here from the platform's own measures, for an authority that asks for its own layout. */
export const customReports = {
    list: (signal) => api.get('/legal/custom-reports', { signal }),
    make: (body) => api.post('/legal/custom-reports', body),
    change: (report, body) => api.put(`/legal/custom-reports/${report}`, body),
    discard: (report) => api.delete(`/legal/custom-reports/${report}`),
    run: (report, signal) => api.get(`/legal/custom-reports/${report}/run`, { signal }),
    /** A file in the format the report was saved with. */
    export: (report) => api.post(`/legal/custom-reports/${report}/export`, {}),
    /** What that file looks like, for whoever writes the program that reads it. */
    schema: (report, format) => api.raw(`/legal/custom-reports/${report}/schema/${format}`),
};

/*
 * Tax beside the books: what is owed and what was paid, and the registers of credits, provisions
 * and results. A register is `credits`, `provisions` or `period-results`.
 */
const taxEntry = (register, entry, step) => `/legal/tax-${register}/${entry}/${step}`;

export const taxLedger = {
    settlements: (entity, params, signal) => listOf(entity, 'tax-settlements', params, signal),
    lateness: (entity, params, signal) => api.get(under(entity, 'tax-lateness'), { params, signal }),
    pay: (entity, body) => api.post(under(entity, 'tax-payments'), body),
    takeBackPayment: (payment, reason) => api.delete(`/legal/tax-payments/${payment}`, { body: { reason } }),
    addPaper: (payment, document) => api.post(`/legal/tax-payments/${payment}/document`, { document_id: document }),
    claim: (entity, body) => api.post(under(entity, 'tax-refund-claims'), body),
    addStep: (claim, body) => api.post(`/legal/tax-refund-claims/${claim}/steps`, body),
    nameEntry: (entity, body) => api.post(under(entity, 'tax-book-entries'), body),
    proveEntry: (entry, document) => api.post(`/legal/tax-book-entries/${entry}/document`, { document_id: document }),
    forgetEntry: (entry, reason) => api.delete(`/legal/tax-book-entries/${entry}`, { body: { reason } }),
    /** What changed a liability without being a payment: assessed, a penalty, reversed, cancelled or settled another way. */
    recordEvent: (entity, body) => api.post(under(entity, 'tax-liability-events'), body),
    takeBackEvent: (event, reason) => api.delete(`/legal/tax-liability-events/${event}`, { body: { reason } }),
    /** Whether the registers that keep tax records are turned on for an entity, since when not and why. */
    registers: (entity, signal) => api.get(under(entity, 'tax-registers'), { signal }),

    register: (entity, register, signal) => api.get(under(entity, `tax-${register}`), { signal }),
    propose: (entity, register, body) => api.post(under(entity, `tax-${register}`), body),
    revise: (register, entry, body) => api.post(taxEntry(register, entry, 'supersede'), body),
    /** `step` is approval, approve, reject, withdraw, release-approval or release. */
    step: (register, entry, step, body = {}) => api.post(taxEntry(register, entry, step), body),
    losses: (entity, params, signal) => api.get(under(entity, 'tax-loss-schedule'), { params, signal }),
    /** Tax that customers in other countries held back, from the documents of one period, and putting one country's on the register. */
    heldBackAbroad: (entity, params, signal) => api.get(under(entity, 'tax-withheld-abroad'), { params, signal }),
    putHeldBackAbroad: (entity, body) => api.post(under(entity, 'tax-withheld-abroad'), body),
};

/** Which taxes an entity is registered for, which matters have a rule behind them, and where it stands abroad. */
export const taxRegister = {
    all: (entity, signal, params = {}) => listOf(entity, 'tax-registrations', params, signal),
    ask: (entity, body) => api.post(under(entity, 'tax-standing'), body),
    askConclusion: (entity, answer, body) => api.post(under(entity, `tax-standing/${answer}/conclusion-request`), body),
    conclude: (entity, answer, body) => api.post(under(entity, `tax-standing/${answer}/conclusion`), body),
};

/** How a tax figure was reached, what stands beside it, and what the law would allow instead. */
export const taxFigures = {
    reconciliation: (entity, params, signal) => api.get(under(entity, 'tax-reconciliation'), { params, signal }),
    /** The other places where the entity is registered for a tax, each by its own rules and in its currency. */
    abroad: (entity, params, signal) => api.get(under(entity, 'taxes-abroad'), { params, signal }),
    working: (entity, params, signal) => api.get(under(entity, 'tax-working'), { params, signal }),
    kept: (entity, params, signal) => api.get(under(entity, 'tax-workings'), { params, signal }),
    keep: (entity, body) => api.post(under(entity, 'tax-workings'), body),
    opened: (working, signal) => api.get(`/legal/tax-workings/${working}`, { signal }),
    makeWorkpaper: (working, body) => api.post(`/legal/tax-workings/${working}/workpaper`, body),
    alternatives: (entity, params, signal) => api.get(under(entity, 'tax-alternatives'), { params, signal }),
    withholding: (entity, params, signal) => api.get(under(entity, 'tax-withholding'), { params, signal }),
};

/** What the tax on profit adds back or leaves out, from one set of books. */
export const taxAdjustments = {
    list: (entity, params, signal) => api.get(`/legal/entities/${entity}/tax-adjustments`, { params, signal }),
    record: (entity, body) => api.post(`/legal/entities/${entity}/tax-adjustments`, body),
    remove: (adjustment, reason) => api.delete(`/legal/tax-adjustments/${adjustment}`, { body: { reason } }),
    /** What was earned, sold, paid or owned in one of the places that tax the profit. */
    recordPlace: (entity, body) => api.post(`/legal/entities/${entity}/tax-place-figures`, body),
    removePlace: (figure, reason) => api.delete(`/legal/tax-place-figures/${figure}`, { body: { reason } }),
};

/*
 * Several companies of a group added up: what it rests on, the dealings between its companies, and
 * the reports worked out from them. A kind of paper is `structures`, `policies`, `charts` or `entries`.
 */
const ofGroup = (group, rest = '') => `/finance/consolidation/groups/${group}${rest}`;

export const consolidation = {
    options: (signal) => api.get('/finance/consolidation/options', { signal }),
    groups: (params, signal) => api.get('/finance/consolidation/groups', { params, signal }),
    open: (body) => api.post('/finance/consolidation/groups', body),
    group: (group, signal) => api.get(ofGroup(group), { signal }),
    rename: (group, body) => api.put(ofGroup(group), body),
    putAway: (group) => api.post(ofGroup(group, '/archive')),
    addCompany: (group, company) => api.post(ofGroup(group, '/companies'), { company_id: company }),
    removeCompany: (group, company) => api.delete(ofGroup(group, `/companies/${company}`)),

    papers: (group, kind, params, signal) => api.get(ofGroup(group, `/${kind}`), { params, signal }),
    paper: (group, kind, paper, signal) => api.get(ofGroup(group, `/${kind}/${paper}`), { signal }),
    draft: (group, kind, body) => api.post(ofGroup(group, `/${kind}`), body),
    change: (group, kind, paper, body) => api.put(ofGroup(group, `/${kind}/${paper}`), body),
    drop: (group, kind, paper) => api.delete(ofGroup(group, `/${kind}/${paper}`)),
    /** `step` is put-up, take-back, approve or refuse. The last two send back the digest of what was read. */
    step: (group, kind, paper, step, body = {}) => api.post(ofGroup(group, `/${kind}/${paper}/${step}`), body),
    /** The accounts of one company, each with the account of the group it stands on. */
    accounts: (group, chart, params, signal) => api.get(ofGroup(group, `/charts/${chart}/accounts`), { params, signal }),
    place: (group, chart, placings) => api.put(ofGroup(group, `/charts/${chart}/placings`), { placings }),
    reverse: (group, entry, body) => api.post(ofGroup(group, `/entries/${entry}/reverse`), body),

    matches: (group, params, signal) => api.get(ofGroup(group, '/matches'), { params, signal }),
    /** Documents between two companies of the group that stand beside nothing. */
    alone: (group, params, signal) => api.get(ofGroup(group, '/matches/alone'), { params, signal }),
    findMatches: (group, body) => api.post(ofGroup(group, '/matches/find'), body),
    match: (group, match, signal) => api.get(ofGroup(group, `/matches/${match}`), { signal }),
    /** Two documents put together by hand: `{ sold_id, bought_id }`. */
    pair: (group, body) => api.post(ofGroup(group, '/matches'), body),
    /** Verifying sends back the digest of the two as they were shown, `seen_digest`, or `seen_digests` by number. */
    decideMatch: (group, match, body) => api.post(ofGroup(group, `/matches/${match}/decision`), body),
    decideMatches: (group, body) => api.post(ofGroup(group, '/matches/decisions'), body),
    /** Contacts in the books that may be a company of the group, and what was said of each. */
    contacts: (group, signal) => api.get(ofGroup(group, '/matches/contacts'), { signal }),
    /** `{ contact_id, company_id, note }`, with null for a contact that is no company of the group. */
    settleContact: (group, body) => api.post(ofGroup(group, '/matches/contacts'), body),

    reports: (group, params, signal) => api.get(ofGroup(group, '/reports'), { params, signal }),
    ask: (group, body) => api.post(ofGroup(group, '/reports'), body),
    report: (group, report, signal) => api.get(ofGroup(group, `/reports/${report}`), { signal }),
    parts: (group, report, line, params, signal) => api.get(ofGroup(group, `/reports/${report}/lines/${line}/parts`), { params, signal }),
    entries: (group, report, part, params, signal) => api.get(ofGroup(group, `/reports/${report}/parts/${part}/entries`), { params, signal }),
    export: (group, report, format) => api.post(ofGroup(group, `/reports/${report}/export`), { format }),
};
