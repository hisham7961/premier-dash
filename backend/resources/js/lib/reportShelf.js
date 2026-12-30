/**
 * The reports of one shelf: those that answer, then those that cannot yet, which are told apart once and not one by one.
 *
 * @param {{ reports: Array<{ available: boolean }> }} category
 * @returns {Array<{ key: string, isNone: boolean, rows: object[] }>} only the groups that hold something
 */
export const groupsOf = ({ reports }) => [
    { key: 'ready', isNone: false, rows: reports.filter(({ available }) => available) },
    { key: 'none', isNone: true, rows: reports.filter(({ available }) => !available) },
].filter(({ rows }) => rows.length > 0);
