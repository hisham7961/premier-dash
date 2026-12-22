/*
 * What is sent when a paper is added.
 */

/**
 * The form one paper goes up as. Only the file is needed: what was left blank is not sent, so the
 * server reads it from the paper and marks it as a proposal.
 *
 * @param {File} file
 * @param {Record<string, unknown>} fields
 */
export function documentForm(file, fields = {}) {
    const form = new FormData();
    form.append('file', file, file.name);

    for (const [name, value] of Object.entries(fields)) {
        if (value === null || value === undefined || value === '' || value === false) continue;
        form.append(name, value === true ? '1' : String(value));
    }

    return form;
}

/**
 * What a person changed on a form, to send and nothing else.
 *
 * A date sent back unchanged would be recorded as written by whoever pressed save, in place of the
 * person who confirmed it. An emptied box is an answer: it says there is none.
 */
export function changedFields(before, after) {
    return Object.fromEntries(Object.entries(after)
        .filter(([name, value]) => String(value ?? '') !== String(before[name] ?? ''))
        .map(([name, value]) => [name, value === '' ? null : value]));
}

/** Whether a file is too large to send, said before it travels and not after. */
export const isTooLarge = (file, vocabulary) => Number.isFinite(vocabulary?.max_bytes) && file.size > vocabulary.max_bytes;

/** What the file chooser offers: ".pdf,.png,…". The server decides from the bytes whatever is chosen. */
export const acceptedKinds = (vocabulary) => (vocabulary?.accepted_extensions ?? []).map((extension) => `.${extension}`).join(',');

/** "1.4 MB" or "819 KB" of a file, as a number and the key of its unit. */
export function sizeOf(bytes) {
    return bytes >= 1024 * 1024
        ? { unit: 'legal.document.about.megabytes', n: Math.round(bytes / (1024 * 102.4)) / 10 }
        : { unit: 'legal.document.about.kilobytes', n: Math.max(1, Math.round(bytes / 1024)) };
}
