/*
 * Whose record something is, where a record belongs to a legal entity and to one of its companies.
 */

/**
 * Each entity with each company it is verified to run and the reader holds, as one choice.
 *
 * @param {Array<object>} entities rows of `/legal/entities`
 */
export function holderOptions(entities) {
    return entities.flatMap((entity) => {
        const companies = (entity.company_links ?? []).filter((link) => link.link_state === 'verified');

        // One that comes without its name is not the reader's, and nothing can be recorded for it.
        return companies.filter((link) => link.company_name).map((link) => ({
            value: `${entity.id}:${link.company_id}`,
            label: companies.length === 1 ? entity.display_name : `${entity.display_name} (${link.company_name})`,
        }));
    });
}

/** The choice above, as the two ids a request takes. */
export function holderOf(value) {
    const [entity, company] = String(value).split(':').map(Number);

    return { legal_entity_id: entity, company_id: company };
}

/** A request whose body names its holder by that choice. */
export const heldBy = (send) => ({ holder, ...rest }) => send({ ...holderOf(holder), ...rest });
