/* What a block holds, by its kind: the list that is empty where there is nothing in it. */
const HOLDS = {
    figures: 'tiles', bars: 'bars', shares: 'parts', funnel: 'stages', table: 'rows', cohorts: 'rows', points: 'points', paths: 'activities',
    beside: 'things', timeline: 'entries', said: 'sentences', trust: 'sources', leads: 'leads', course: 'steps', steps: 'steps',
};

export const KINDS = [...Object.keys(HOLDS), 'found'];

/** Those that can stand on a dashboard of somebody's own. */
export const ON_A_DASHBOARD = ['figures', 'course', 'bars', 'table'];

/**
 * Findings are not among them: that nothing is open is an answer, and the block says it itself. A page of rows past the
 * last one is no empty table.
 */
export const holdsNothing = (block) => !(block.all > 0) && HOLDS[block.kind] !== undefined && (block[HOLDS[block.kind]] ?? []).length === 0;

/**
 * How many there are in all where a block shows the first of them and says so ("Shown: 4 of 9"): the server's own figure, out of its
 * own sentence. Any other sentence, or none, leaves the number of the rows.
 */
export function allOf(block) {
    const found = block.says?.key === 'enterprise_tower.today.of_all' ? /of ([\d,]+)$/.exec(block.says.text) : null;

    return found === null ? block.all : Number(found[1].replaceAll(',', ''));
}
