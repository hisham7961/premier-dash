/*
 * What the program says, a language at a time.
 *
 * The words of the two languages weigh more than all else a first page asks for. Those of the language a window opens in are asked for
 * at once, beside the program itself (`first.js`). The other's come when nothing waits for them, so that turning to it, and looking
 * for a page by its name in it, take no longer than if they had been there from the start.
 */
const files = { ar: () => import('./ar.js'), en: () => import('./en.js') };

/** Asks for the words of a language, once. What did not arrive is asked for again the next time. */
export function askFor(from) {
    const asked = {};

    return (language) => {
        asked[language] ??= from[language]().then((words) => words.default, (cause) => {
            delete asked[language];
            throw cause;
        });

        return asked[language];
    };
}

export const wordsOf = askFor(files);

/** The language whose words a reader needs: their own, and English under a language that the owner added. */
export const spokenIn = (locale) => (locale in files ? locale : 'en');

/**
 * Turns a page to a language: at once where its words are there, and otherwise when they come. Until then the page stays as it is,
 * for it could say nothing. Of two that were asked for the last one counts, and `tell` hears of one whose words did not arrive.
 */
export function turner({ isThere, bring, turnTo, tell }) {
    let wanted = null;

    return async (locale) => {
        wanted = locale;
        if (!isThere(locale)) {
            try {
                await bring(locale);
            } catch {
                if (wanted === locale) tell(locale);

                return;
            }
        }
        if (wanted === locale) turnTo(locale);
    };
}
