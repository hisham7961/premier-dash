/*
 * The contextual question — "analyse this", from inside the module.
 *
 * §33 wants the assistant reachable from the record itself; §42 wants it to open beside the
 * screen rather than only on a page of its own. What travels with the question is a *subject*
 * and the scope the subject was being read under, and this file is the one place the web
 * client builds that object.
 *
 * It is deliberately thin, and deliberately not a translation layer:
 *
 *  - **The client sends a kind and an id, not a name.** The server reads the label off the
 *    record. A caption written here would be a caption the server could not verify, and the
 *    chip over the answer has to say what was actually asked about.
 *  - **The client sends which button was pressed, not a question.** The question text is
 *    written on the server, once, so the handset and the browser ask the model the same thing.
 *    A prose question composed here would also be untrusted prose handed to a model.
 *  - **The scope comes from the global filter.** The period, currency and tax basis on the
 *    screen are the period, currency and tax basis the answer is computed over, which is the
 *    whole reason the subject is worth sending.
 *
 * The companies are not sent at all. The server intersects the request with the reader's own
 * grants on every question, so a list here would be either ignored or a lie.
 */

/**
 * The `context` object for `POST /ai/conversations/ask`.
 *
 * @param {{kind: string, id?: string|number|null, range?: {preset: string, start?: string, end?: string}}} subject what the reader is looking at
 * @param {{range: string, start: ?string, end: ?string, currency: ?string, tax: string}} filters
 *        the global filter, as the store holds it
 */
export function askContext(subject, filters) {
    // What is in a contract does not depend on the period or the currency of the page behind.
    if (subject.kind === 'agreement') return { kind: subject.kind, id: String(subject.id) };

    // A subject that is about certain days is asked about over those, and not over the days, the currency
    // and the tax basis of a page it has nothing to do with.
    if (subject.range) return { kind: subject.kind, id: String(subject.id), range: subject.range };

    // The strategic center has its own days, and what is asked about a company there names them itself.
    if (subject.kind === 'strategy_company') return { kind: subject.kind, id: String(subject.id) };

    const range = { preset: filters.range };

    if (filters.range === 'custom') {
        range.start = filters.start;
        range.end = filters.end;
    }

    const context = { kind: subject.kind, range };

    // The dashboard is the one subject with no record behind it: the reader is asking about
    // their own dashboard, whatever that resolves to today.
    if (subject.id !== null && subject.id !== undefined && subject.id !== '') {
        context.id = String(subject.id);
    }

    if (filters.currency) context.currency = filters.currency;
    if (filters.tax) context.tax = filters.tax;

    return context;
}

/**
 * Whether this reader may ask about this kind at all.
 *
 * A courtesy, not the check: the server refuses the same thing again on every question. It
 * exists so a button is never drawn on a module the reader cannot open — an action that
 * always fails teaches the reader to ignore the row it sits in.
 */
export function canAskAbout(capabilities, kind) {
    return (capabilities?.ask_about?.kinds ?? []).includes(kind);
}

/** The actions this kind offers, in the order the server put them. */
export function intentsFor(capabilities, kind) {
    if (!canAskAbout(capabilities, kind)) return [];

    return capabilities?.ask_about?.intents?.[kind] ?? [];
}

/** The label on the button, in the reader's language, as the server wrote it. */
export function intentLabel(capabilities, intent) {
    return capabilities?.ask_about?.labels?.[intent] ?? intent;
}

/** The word for a kind — "product", "المنتج" — for the panel's own heading. */
export function kindNoun(capabilities, kind) {
    return capabilities?.ask_about?.nouns?.[kind] ?? kind;
}
