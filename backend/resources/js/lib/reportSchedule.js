/* When a file is made by itself, and in which kind: what the form of it holds, and what the server is told. */

/** The cadences that name a day of the month: the quarter's first month, and January. */
export const ON_A_DAY_OF_THE_MONTH = ['monthly', 'quarterly', 'annual'];
export const CADENCES = ['daily', 'weekly', ...ON_A_DAY_OF_THE_MONTH];

/** What a schedule names where it is about a page of the connectivity center and no report. */
export const OF_A_VIEW = 'enterprise_view';
export const isOfAView = (definition) => definition?.report === OF_A_VIEW;

/** The form as it opens: of a schedule there is, or of a new one. A file is read rather than opened in a spreadsheet, so PDF where there is one. */
export const planFrom = (row = null, { name = '', formats = ['pdf'] } = {}) => ({
    name: row?.name ?? name,
    format: row?.format ?? (formats.includes('pdf') ? 'pdf' : formats[0]),
    cadence: row?.cadence ?? 'monthly',
    hour: row?.hour ?? 7,
    weekday: row?.weekday ?? 0,
    day_of_month: row?.day_of_month ?? 1,
});

/** As the server takes it: a day only where the cadence has one. */
export const planned = (plan) => ({
    name: plan.name.trim(),
    format: plan.format,
    cadence: plan.cadence,
    hour: Number(plan.hour),
    weekday: plan.cadence === 'weekly' ? Number(plan.weekday) : null,
    day_of_month: ON_A_DAY_OF_THE_MONTH.includes(plan.cadence) ? Number(plan.day_of_month) : null,
});
