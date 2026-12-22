/*
 * The parts of a company's page, and which part of its record each one holds.
 *
 * `sections` are the server's own names for what a record needs, so a gap it names leads to the page
 * where it is filled in.
 */
export const ENTITY_PARTS = [
    { key: 'standing', sections: [] },
    { key: 'who', sections: ['identity', 'presence', 'registrations'] },
    { key: 'ownership', sections: ['ownership'] },
    { key: 'people', sections: ['people'] },
    { key: 'activities', sections: ['activities', 'licences'] },
    { key: 'money', sections: ['tax', 'money'] },
    { key: 'decisions', sections: [] },
    { key: 'lifecycle', sections: [] },
];

/** The address of one part. The first is the company's own address. */
export const partPath = (entity, part) => `/legal/entities/${entity}${part === ENTITY_PARTS[0].key ? '' : `/${part}`}`;

/** Where a section of the record is kept. */
export const partOf = (section) => ENTITY_PARTS.find(({ sections }) => sections.includes(section))?.key ?? 'who';

/** The part an address names, or the first where it names none that exists. */
export const partNamed = (name) => (ENTITY_PARTS.some(({ key }) => key === name) ? name : ENTITY_PARTS[0].key);
