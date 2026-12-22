/*
 * How a closing period is put into words and colours. A colour only ever repeats the word beside it.
 */
import { figure } from '../components/figureText.js';
import { formatList, formatNumber } from './format.js';

export const STAGE_TONES = { open: 'neutral', in_progress: 'info', in_review: 'brand', approved: 'positive', reopened: 'warning' };

export const STANDING_TONES = {
    blocked: 'warning', ready_for_review: 'neutral', review_recorded: 'neutral', approval_recorded: 'positive', approval_invalidated: 'danger',
};

/** The signature a later change undid: the final approval where one was given, else the review. */
export function undoneBy({ approval }) {
    const given = approval.chain.filter(({ status }) => status === 'approved');

    return given.find(({ operation }) => operation.endsWith('approve')) ?? given[0] ?? null;
}

/** The name of where it stands. A change can undo a review before anybody approves the close. */
export const standingName = (readiness) => (readiness.state === 'approval_invalidated' && undoneBy(readiness)?.operation.endsWith('review')
    ? 'review_invalidated'
    : readiness.state);

/** Reasons a close is held that the page already shows as rows of their own: a step, a question. */
const ROWS = ['checklist_item_outstanding', 'missing_data_unanswered'];

/** What holds the close and is nobody's step: the calendar, and the books themselves. */
export const heldByTheBooks = (readiness) => readiness.holding_the_close.filter(({ reason }) => !ROWS.includes(reason));

/** What is still to be done on one period: "3 steps and 1 answer missing". Null when nothing is. */
export function stillOpen(work, { tn, locale }) {
    const said = [
        work?.steps > 0 && tn('legal.closing.steps', work.steps),
        work?.missing > 0 && tn('legal.closing.answers', work.missing),
    ].filter(Boolean);

    return said.length > 0 ? formatList(said, locale) : null;
}

/** A period not finished comes before one whose filing is further away, and an older one before a newer. */
export function bySoonest(a, b) {
    const due = (row) => row.next_filing?.due_on ?? '9999-12-31';

    return due(a).localeCompare(due(b)) || a.period_start.localeCompare(b.period_start);
}

const MB = 1024 * 1024;

/** The size of a file, in the unit a person reads. */
export function fileSize(bytes, locale) {
    if (!Number.isFinite(bytes)) return null;
    const [n, unit] = bytes >= MB ? [Math.round((bytes / MB) * 10) / 10, 'MB'] : [Math.max(1, Math.round(bytes / 1024)), 'KB'];

    return figure(formatNumber(n, { locale, decimals: Number.isInteger(n) ? 0 : 1 }), unit);
}
