/* What the pages of cases and of the way of money share. */

/** How a case stands: what waits for somebody, what is only late, and what is closed. */
export const CASE_TONES = { open: 'warning', reopened: 'danger', explained: 'info', settled: 'positive', accepted: 'neutral' };

/** Where the way of a record is shown. A record its reader may not see, or that is a whole day, has none. */
export const wayOf = (side, query = {}) => (side.hidden || side.gone || !side.key ? null : { path: `/enterprise/money/${side.kind.key}/${encodeURIComponent(side.origin)}/${encodeURIComponent(side.key)}`, query });

/** The company a page is about stays in its links. */
export const entityOf = (route) => (route.query.entity ? { entity: route.query.entity } : {});

/** Evidence as the list of reasons reads it: a word both sides share stands once. */
export const asReasons = (evidence) => evidence.map(({ title, said }) => ({ code: title.key, title, ours: said, theirs: said, percent: null }));
