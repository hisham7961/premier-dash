/*
 * Why the server would not do something, as sentences for the person who asked.
 *
 * It answers in one of three shapes: a sentence for each problem in both languages (`details`), a
 * message in both, or a line for each field it would not take, already in the reader's language.
 */
const inLanguage = (locale, english, arabic) => (locale === 'ar' ? arabic || english : english || arabic) || null;

/** @returns {string[]} never empty: something the reader cannot act on still says that it failed */
export function refusalsOf(error, t, locale) {
    if (error?.status === 0) return [t('legal.frame.refusedOffline')];

    const { details, message, message_ar: messageAr, refusals } = error?.payload ?? {};

    const said = [...(details ?? []), ...(refusals ?? [])].map(({ en, ar }) => inLanguage(locale, en, ar)).filter(Boolean);
    if (said.length > 0) return [...new Set(said)];

    if (messageAr) return [inLanguage(locale, message, messageAr)];

    const fields = Object.values(error?.errors ?? {}).flat();
    if (fields.length > 0) return [...new Set(fields)];

    return [t(error?.status === 403 ? 'legal.frame.refusedForbidden' : 'legal.frame.refusedUnknown')];
}
