/*
 * How a closing period is put into words and colours. A colour only ever repeats the word beside it.
 */
import { figure } from '../components/figureText.js';
import { asWritten, calledApart } from './bilingual.js';
import { formatList, formatNumber } from './format.js';

export const STAGE_TONES = { open: 'neutral', in_progress: 'info', in_review: 'brand', approved: 'positive', reopened: 'warning' };

export const STANDING_TONES = {
    blocked: 'warning', ready_for_review: 'neutral', review_recorded: 'neutral', approval_recorded: 'positive', approval_invalidated: 'danger',
};

/** The signature a later change undid: the final approval where one was given, else the review. One taken back undid itself. */
export function undoneBy({ approval }) {
    const given = approval.chain.filter(({ status, taken_back: takenBack }) => status === 'approved' && !takenBack);

    return given.find(({ operation }) => operation.endsWith('approve')) ?? given[0] ?? null;
}

/** A review and an approval cover the figures of the period. Agreeing to open it again covers none. */
export const coversTheFigures = ({ about }) => !about.endsWith('reopen');

/** The last signature somebody took back, for as long as nobody was asked again after it. */
export function takenBackLast({ approval }) {
    const at = approval.chain.findIndex((row) => row.taken_back && coversTheFigures(row));
    const since = approval.chain.slice(0, Math.max(at, 0)).filter(({ status }) => status !== 'superseded');

    // The other of two names stands beside it and says nothing new.
    return at >= 0 && since.every(({ beside }) => beside === approval.chain[at].id) ? approval.chain[at] : null;
}

/** A review and a first approval are decided on the period. The rest are decided where every request is. */
export const isDecidedOnThePeriod = (stage) => ['review', 'approval'].includes(stage);

/** A person to choose, told apart by what they sign in with where two have the same name. */
export const personOption = (person) => ({ value: person.id, label: calledApart(person) });

/** Names a line can hold, and how many there are besides. */
const NAMED = 3;
export function someOf(names, { t, locale }) {
    const shown = names.slice(0, NAMED).map(asWritten);

    return names.length > NAMED
        ? t('legal.closing.turn.andMore', { names: formatList(shown, locale), n: formatNumber(names.length - NAMED, { locale }) })
        : formatList(shown, locale);
}

/** The name of where it stands. A change can undo a review before anybody approves the close. */
export const standingName = (readiness) => (readiness.state === 'approval_invalidated' && undoneBy(readiness)?.operation.endsWith('review')
    ? 'review_invalidated'
    : readiness.state);

/** Whether this reader could still review or approve the period. Doing some of the work on it ends that, and is said first. */
export const wouldGiveUp = ({ steps }) => steps.some(({ step, why_not: why }) => step !== 'prepare' && why === null);

/** Reasons a close is held that the page already shows as rows of their own: a step, a question, one of an adviser. */
const ROWS = ['checklist_item_outstanding', 'missing_data_unanswered', 'adviser_request_unanswered'];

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

    // Held together: a line that ends between the two leaves the unit alone at the start of the next.
    return figure(`${formatNumber(n, { locale, decimals: Number.isInteger(n) ? 0 : 1 })}\u00a0${unit}`);
}
