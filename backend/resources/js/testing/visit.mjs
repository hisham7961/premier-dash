/*
 * Open a page of the Legal & Compliance Center, look at it, and close it again whatever happened.
 *
 * What the shell asks for on every page is answered here, so that a test names only what its own
 * page asks. It answers with everything the page says.
 */
import { openPage } from './openPage.mjs';
import { legalEntities } from './legal.mjs';

export async function visit(path, answers, options = {}, look = () => {}) {
    const page = await openPage(path, {
        ...options,
        answers: { '/legal/entities': legalEntities(), '/analytics/metrics': { data: [], meta: {} }, '/ai/capabilities': { data: {} }, ...answers },
    });

    try {
        await look(page);

        return page.text();
    } finally {
        page.close();
    }
}

/** How often something is said. */
export const times = (text, words) => text.split(words).length - 1;

/** Each of these is said, and in this order. What stands between them is another test's business. */
export function inOrder(text, ...parts) {
    let from = 0;

    for (const part of parts) {
        const at = text.indexOf(part, from);
        if (at < 0) throw new Error(`"${part}" is not said${from > 0 ? ` after "${parts[parts.indexOf(part) - 1]}"` : ''} in:\n${text}`);
        from = at + part.length;
    }
}

/** Press the button of the form that is open, where the page behind it has one that says the same. */
export async function press(page, label) {
    const form = page.all('div').find((piece) => piece.props.role === 'dialog');
    const found = form?.all('button').find((button) => button.text().trim() === label);
    if (!found) throw new Error(form ? `the open form has nothing to press that says "${label}"` : 'no form is open');
    await page.fire(found, 'click');
}

/** Which of these the page has a button for. */
export const offers = (page, ...labels) => labels.filter((label) => page.all('button').some((button) => button.text().trim() === label));

/** What the page wrote: the method and address, and the body where there is one. */
export const written = (page) => page.asked
    .filter(({ method }) => method !== 'GET')
    .map(({ method, path, body }) => (body === undefined || body === null ? [`${method} ${path}`] : [`${method} ${path}`, body]));
