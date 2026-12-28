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
