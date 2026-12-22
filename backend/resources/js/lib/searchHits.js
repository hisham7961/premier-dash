/*
 * Where a search hit opens.
 *
 * Most records have a page of their own under their list. A legal record opens its register on the
 * legal entity it belongs to, so the server sends that address whole. A register with no page of its
 * own yet opens the entity: the record is about it, and an address nobody listens to is worse.
 */
import { legalModuleAt } from './legalModules.js';

export function hitAddress(hit) {
    if (!hit.to) return `${hit.route}/${hit.id}`;

    return legalModuleAt(hit.to.split('?')[0]) !== null
        ? hit.to
        : `/legal/entities?entity=${hit.legal_entity_id}`;
}
