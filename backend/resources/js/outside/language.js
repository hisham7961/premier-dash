/*
 * The language of the pages outside the shell.
 *
 * The choice is the one the application keeps on this device, so that an adviser who reads their
 * invitation in English signs in on an English page. Without a choice it is what the browser asked
 * for, which the server put in the page.
 */
import { computed, reactive } from 'vue';
import { boot } from '../boot.js';
import { isolateFigures } from '../components/figureText.js';
import words from './words.js';

const CHOSEN = 'premier.locale';

export const LANGUAGES = [
    { key: 'ar', label: 'العربية', dir: 'rtl' },
    { key: 'en', label: 'English', dir: 'ltr' },
];

const known = (key) => LANGUAGES.some((language) => language.key === key);

function chosen() {
    try {
        const kept = localStorage.getItem(CHOSEN);

        return known(kept) ? kept : null;
    } catch {
        // No storage in this window. What the browser asked for stands.
        return null;
    }
}

const state = reactive({ locale: chosen() ?? (known(boot.locale) ? boot.locale : 'ar') });

export const locale = computed(() => state.locale);

export function applyLanguage() {
    document.documentElement.lang = state.locale;
    document.documentElement.dir = LANGUAGES.find(({ key }) => key === state.locale).dir;
}

/** The reader's own choice, remembered on this device. */
export function choose(next) {
    if (!known(next)) return;

    try {
        localStorage.setItem(CHOSEN, next);
    } catch {
        // Nothing to remember it with; it holds for this page.
    }

    state.locale = next;
    applyLanguage();
}

/** What is known of whoever the page is for. Their own choice on this device outranks it. */
export function suggest(next) {
    if (chosen() !== null || !known(next)) return;

    state.locale = next;
    applyLanguage();
}

const phrase = (key) => key.split('.').reduce((group, part) => group[part], words)[state.locale];
const filled = (text, values) => text.replace(/\{(\w+)\}/g, (match, name) => values[name] ?? match);

export const say = (key, values = {}) => filled(phrase(key), values);

/** The form of a phrase that goes with this many. */
export function count(key, n) {
    const forms = phrase(key);

    return filled(forms[new Intl.PluralRules(state.locale).select(n)] ?? forms.other, { n });
}

/** One of the two the server sent, or the other where only that one was written. */
export const either = (english, arabic) => isolateFigures(state.locale === 'ar' ? arabic || english : english || arabic) || null;

/** The words of a box for a password (`components/ui/SecretInput.vue`), in the language of the moment. */
export const secretWords = computed(() => ({ show: say('invitation.show'), hide: say('invitation.hide'), caps: say('invitation.caps'), arabic: say('invitation.arabicKeys') }));
