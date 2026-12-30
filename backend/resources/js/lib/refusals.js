/*
 * Why the server would not do something, as sentences for the person who asked.
 *
 * It answers in one of four shapes: a sentence for each problem in both languages (`details`,
 * `refusals` or `reasons`), the name of each problem (`problems`), which `legal.problem` has the
 * words for, a line for each field it would not take, already in the reader's language, or one
 * message in both.
 */
import { isolateFigures } from '../components/figureText.js';

const inLanguage = (locale, english, arabic) => isolateFigures(locale === 'ar' ? arabic || english : english || arabic) || null;

/** The sentence for one problem: its exact name, then its family. Null where nobody wrote one. */
function sentenceFor(problem, t) {
    const name = String(problem);

    return t(`legal.problem.${name}`, {}, '') || t(`legal.problem.${name.split(':')[0]}`, {}, '') || null;
}

/** @returns {string[]} never empty: something the reader cannot act on still says that it failed */
export function refusalsOf(error, t, locale) {
    if (error?.status === 0) return [t('legal.frame.refusedOffline')];

    const { details, message, message_ar: messageAr, problems, reasons, refusals } = error?.payload ?? {};

    const said = [
        ...[...(details ?? []), ...(refusals ?? [])].map(({ en, ar }) => inLanguage(locale, en, ar)),
        ...(reasons ?? []).map(({ text, text_ar: textAr }) => inLanguage(locale, text, textAr)),
    ].filter(Boolean);
    if (said.length > 0) return [...new Set(said)];

    // Stopped by one of the platform's own policies, which says why in both languages.
    const stopped = error?.payload?.guardrail;
    if (stopped) return [inLanguage(locale, stopped.reason_en, stopped.reason_ar)];

    const named = [...new Set((problems ?? []).map((problem) => sentenceFor(problem, t)).filter(Boolean))];
    if (named.length > 0) return named;

    // Ahead of the message, which repeats the first of these and only counts the others.
    const fields = Object.values(error?.errors ?? {}).flat();
    if (fields.length > 0) return [...new Set(fields.map(isolateFigures))];

    if (messageAr) return [inLanguage(locale, message, messageAr)];

    return [t(error?.status === 403 ? 'legal.frame.refusedForbidden' : 'legal.frame.refusedUnknown')];
}

/**
 * What the server says about a page it keeps closed, which names the permission that is missing: its reasons where it lists them, else its
 * message. Null where it only said that the page is closed.
 */
export function whyClosed(error, locale) {
    const { details, message, message_ar: messageAr } = error?.payload ?? {};
    const reasons = new Set((details ?? []).map(({ en, ar }) => inLanguage(locale, en, ar)).filter(Boolean));

    return [...reasons].join(' ') || (messageAr ? inLanguage(locale, message, messageAr) : null);
}

/** One sentence on why a request failed: about this field, or about all of it. What was not a request at all has the page's own. */
export const reasonOf = (error, otherwise, field = null) =>
    (error?.status === undefined ? null : error.errors?.[field]?.[0] ?? error.message) || otherwise;

/**
 * What a form with a line under each of its fields shows of a refusal: the first sentence for every
 * field the server named, or under `_` what it said about the whole, where it named none.
 *
 * @returns {Record<string, string>}
 */
export function linesOf(error) {
    const lines = Object.entries(error?.errors ?? {}).map(([field, said]) => [field, [said].flat()[0]]).filter(([, said]) => said);

    return lines.length > 0 ? Object.fromEntries(lines) : { _: error?.message ?? '' };
}

/**
 * Why each box of a form was not taken, by its key, and what is left to say about the whole of it.
 *
 * The server names the field after the reason (`missing:percentage`), or gives a line for each field.
 * What is about a box that is not on show stays in `rest`, so that no reason is lost.
 *
 * @param {Array<object>} shown the fields on show; `as` is the server's name for one that has another
 * @returns {{fields: Record<string, string>, rest: string[]}}
 */
export function refusedFields(error, shown, locale) {
    const boxOf = (name) => shown.find(({ key, as, currency, type }) => [key, as, currency].includes(name)
        || (String(type).startsWith('both') && name === `${key}_ar`))?.key;
    const said = [
        ...(error?.payload?.details ?? []).map(({ code, en, ar }) => [String(code).split(':').slice(1).join(':'), inLanguage(locale, en, ar)]),
        ...Object.entries(error?.errors ?? {}).flatMap(([key, lines]) => [lines].flat().map((line) => [key.split('.').at(-1), isolateFigures(line)])),
    ].filter(([, sentence]) => sentence);

    const fields = {};
    const rest = new Set();

    for (const [key, sentence] of said) {
        const box = boxOf(key);
        if (!box) rest.add(sentence);
        // The same reason can come twice, under the problem and under the field.
        else if (!fields[box]?.includes(sentence)) fields[box] = fields[box] ? `${fields[box]} ${sentence}` : sentence;
    }

    return { fields, rest: [...rest] };
}
