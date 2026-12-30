/*
 * How a filing is put into words and colours. A colour only ever repeats the word beside it.
 */
import { formatDate, formatDateRange } from './format.js';
import { asWritten, inLocale, inOneLine } from './bilingual.js';

/** Where a filing stands in the register. */
export const STATUS_TONES = { draft: 'neutral', in_review: 'info', approved: 'info', submitted: 'info', accepted: 'positive', rejected: 'danger' };

export const REVIEW = 'legal.filing.review';
export const APPROVAL = 'legal.filing.approve';
export const SENDING = 'legal.filing.submit_external';

/** A format by the name people call it. They are names, and the same in both languages. */
export const formatName = (format) => ({ ixbrl: 'iXBRL' }[format] ?? String(format).toUpperCase());

/** Which filing it is, for the form that does something to it: what is filed, whose it is and for which days. */
export const filingName = (one, locale) => inOneLine(['obligation', 'legal_entity', 'period'].map((key) => inLocale(one, key, locale)), locale);

/** "PDF, in Arabic", or the authority's own layout where it is in one: what a document is told from the others by. */
export function documentName(row, { t, locale }) {
    const [format, layout] = [formatName(row.format), inLocale(row, 'layout', locale)];

    return layout
        ? t('legal.filing.documents.laidOut', { format, layout: asWritten(layout) })
        : t('legal.filing.documents.called', { format, language: t(`legal.filing.documents.in.${row.language}`) });
}

/** Which periods one version of a form or a taxonomy is for, by the day a period ends. */
export const periodsOf = ({ effective_from: from, effective_to: to }, { t, locale }) => (to
    ? formatDateRange(from, to, locale)
    : t('legal.filing.published.since', { date: formatDate(from, locale) }));

/** One version of a form or a taxonomy among others to choose from. One that was made up says so with its name. */
export function versionName(row, { t, locale }) {
    const name = t('legal.filing.formVersion', { form: inLocale(row, 'title', locale), version: row.version });

    return row.test_only ? t('legal.filing.published.inventedName', { name }) : name;
}

/** The two stages as the addresses name them. */
export const stageOf = (operation) => (operation === APPROVAL ? 'approval' : 'review');

/** The last signature of a stage that still covers the document the filing has now. */
export const signed = (one, operation) => one.requests.find((row) => row.operation === operation && row.stands) ?? null;

/**
 * Where one filing stands, as one word for its page.
 *
 * The register's status is not enough: a filing in review may be waiting for a signature, may have
 * it, or may have changed underneath it.
 */
export function standingOf(one) {
    const { state, may_ask: next } = one.readiness;

    if (state === 'handed_in') return one.status;
    if (one.waiting) return stageOf(one.waiting.operation) === 'review' ? 'askedReview' : 'askedApproval';
    if (state === 'ready_to_submit') return 'approved';
    if (one.status === 'approved') return 'invalidated';
    if (next.includes(APPROVAL)) return 'reviewed';
    if (next.includes(REVIEW)) return 'ready';

    return signed(one, REVIEW) ? 'reviewedHeld' : 'notReady';
}

export const STANDING_TONES = {
    notReady: 'warning', ready: 'neutral', askedReview: 'neutral', reviewedHeld: 'warning', reviewed: 'neutral', askedApproval: 'neutral',
    approved: 'positive', invalidated: 'danger', submitted: 'neutral', accepted: 'positive', rejected: 'danger',
};

/**
 * The fields a person fills in, and whether any of them is still empty. Beside those the form asks for,
 * they are the figures that a company's own books do not say and its papers do.
 */
export const answered = (one) => (one.lines ?? []).filter(({ source, may_be_typed: typed }) => source === 'answer' || typed);
export const unanswered = (one) => answered(one).some(({ state, may_be_typed: typed }) => (typed ? state !== 'filled' : state === 'unanswered'));

const met = (one, key) => one.readiness.checks.find((check) => check.key === key)?.met;

/**
 * The next thing this reader may do about a filing, or null. The page offers it once, at the top;
 * the part of the page it belongs to offers it only while something else comes first.
 */
export function nextOf(one) {
    const { may } = one;

    if (one.waiting?.may_decide) return 'decide';
    if (may.record_outcome) return 'outcome';
    if (may.request_approval) return 'approval';
    if (may.request_review) return 'review';
    if (may.change && unanswered(one)) return 'fill';
    if (may.make_document && met(one, 'fields') && !met(one, 'document')) return 'make';

    // One that is approved can be handed in, and one that moved since it was may already have been.
    return may.record_submission ? 'handIn' : null;
}

/** The lines of a form under the headings it gives them, in its order. */
export function bySection(lines, heading) {
    const sections = [];

    for (const line of lines) {
        const title = heading(line);
        if (sections.at(-1)?.title !== title) sections.push({ title, lines: [] });
        sections.at(-1).lines.push(line);
    }

    return sections;
}

/** The way of a filing: prepared, reviewed, approved, handed in, answered. */
export const STEPS = ['prepare', 'review', 'approve', 'hand_in', 'answer'];
/** How many of them are behind it, by its status in the register or by the word of its own page (`standingOf`). */
const BEHIND = {
    draft: 0, in_review: 1, approved: 3, submitted: 4, accepted: 5, rejected: 4,
    notReady: 0, invalidated: 0, ready: 1, askedReview: 1, reviewedHeld: 2, reviewed: 2, askedApproval: 2,
};

/** Each step and where it stands: `done`, `now` for the one that is not taken yet, `open`, or `bad` where the authority turned it down. */
export const stepsOf = (standing) => STEPS.map((key, n) => {
    if (n < BEHIND[standing]) return { key, at: 'done' };
    if (n > BEHIND[standing]) return { key, at: 'open' };

    return { key, at: standing === 'rejected' ? 'bad' : 'now' };
});
