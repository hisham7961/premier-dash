/*
 * Where a search hit opens: its own page. A legal record's address says whose it is as well, so the
 * server sends that one whole.
 */
export const hitAddress = (hit) => hit.to ?? `${hit.route}/${hit.id}`;
