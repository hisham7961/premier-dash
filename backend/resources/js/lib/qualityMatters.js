/*
 * One matter where one cause was found many times: thirty sets of data of one account that are behind are one thing to do and
 * not thirty. Rows of one check, one account and one company, as grave as each other, stand together where the check says the
 * same of each of them; what differs, which set or which model, is kept as the name of each.
 */

/** From so many on they are one matter. Two are read as quickly as they are counted. */
export const TOGETHER_FROM = 3;

/** Checks that find one thing once for each model, and say the model within the sentence and not before it. */
const PER_MODEL = ['missing_optional_fields', 'missing_fields'];

const parted = (title) => {
    const at = String(title ?? '').indexOf(': ');

    return at < 1 ? null : { name: title.slice(0, at), says: title.slice(at + 2) };
};

/** What a finding is about, apart from what is said of it. Null where the two cannot be told apart. */
export function parts(row, say) {
    if (PER_MODEL.includes(row.check) && row.evidence?.model) return { name: row.evidence.model, says: null };

    return parted(say(row.title));
}

/**
 * The findings, with those of one cause as one row that holds them in `members`, where the first of them stood.
 *
 * @param {object[]} rows  as the server sent them, each with an `id`
 * @param {(pair: object) => string} say  a pair of languages in the one that is read
 */
export function mattersOf(rows, say) {
    const keyed = rows.map((row) => {
        const part = parts(row, say);

        return { row, part, key: part === null ? row.id : JSON.stringify([row.check, row.connection_id, row.company_id, row.state, row.severity, part.says]) };
    });
    const together = Map.groupBy ? Map.groupBy(keyed, ({ key }) => key) : keyed.reduce((map, one) => map.set(one.key, [...(map.get(one.key) ?? []), one]), new Map());

    return [...together.values()].flatMap((held) => (held.length < TOGETHER_FROM
        ? held.map(({ row }) => row)
        : [{ ...held[0].row, id: `together-${held[0].row.id}`, says: held[0].part.says, members: held.map(({ row, part }) => ({ ...row, name: part.name })) }]));
}
