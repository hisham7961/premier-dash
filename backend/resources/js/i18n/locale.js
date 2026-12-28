/*
 * Which language is being read, and nothing of what is said in it.
 *
 * It stands apart from the dictionaries so that a part used outside the shell as well (a box to
 * type in, which writes a day as the language writes it) does not bring a megabyte of words with it.
 */
import { reactive } from 'vue';

/*
 * The reader's own choice of language, remembered on this device.
 *
 * `setLocale()` used to change the language and write nowhere, while `auth.refresh()` and
 * `auth.acceptToken()` re-applied `user.preferences.locale` on every boot — and no route
 * lets a reader write that preference. An Arabic-preferring owner whose stored preference
 * says English therefore switched language on every single page load and had no way to make
 * it stick: a visible control that does not do what it says.
 *
 * `localStorage`, the way the theme is remembered, and for the same reason: it is a choice
 * about this browser, it must survive a reload, and it must not be a request.
 */
export const LOCALE_KEY = 'premier.locale';

export function chosenLocale() {
    try {
        const kept = localStorage.getItem(LOCALE_KEY);

        // Any well-formed tag, not just the two built in: a reader who chose Persian must still be
        // reading Persian after a reload. If the owner later withdraws it, `adoptServedLocales()`
        // puts the reader back on the default rather than leaving them on a language that is gone.
        if (typeof kept === 'string' && /^[a-z]{2,3}(-[a-z0-9]{2,8})*$/.test(kept)) return kept;
    } catch {
        // No storage — a private window with it disabled. The server's locale stands.
    }

    return null;
}

/** The language a window opens in: what was chosen on this device, and before that what the server took it for. */
export const opening = () => chosenLocale() ?? (globalThis.window?.__PREMIER__?.locale === 'en' ? 'en' : 'ar');

export const state = reactive({ locale: opening() });
