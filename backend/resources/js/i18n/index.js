/*
 * Translation.
 *
 * Small on purpose: two dictionaries (`words.js`), a lookup by dotted key, {placeholder} interpolation and
 * plural forms by way of Intl.PluralRules. A full i18n library would add a dependency for
 * features this app does not use — no message compiler, no ICU syntax.
 *
 * Arabic is the default. A missing key falls back to English and then to the key itself, so a
 * gap shows up as an obviously wrong label rather than an empty box.
 *
 * Counted nouns go through `tn`. English has two plural forms and Arabic six, so a single
 * template cannot serve both — written as one string the page reads "1 orders" in English and
 * "1 شركات" in Arabic, which is the kind of thing an owner notices before they notice anything
 * else on the screen.
 */

import { reactive, computed, shallowReactive } from 'vue';
import { asWritten, drawsIn } from '../lib/bilingual.js';
import { setRequestLocale } from '../api/client.js';
import { chosenLocale, LOCALE_KEY, opening, state } from './locale.js';
import { spokenIn, turner, wordsOf } from './words.js';

/** The words that have come, by language. Whatever is written in them is written again when more come. */
const dictionaries = shallowReactive({});

/*
 * The two compiled in. These are the FLOOR: a language the owner adds from the dashboard layers
 * over them and never replaces them, so the app renders a complete screen before it has reached
 * the server at all and no row the owner deletes can empty one.
 */
export const BUILT_IN = ['ar', 'en'];

export const LOCALES = reactive([
    { key: 'ar', label: 'العربية', dir: 'rtl', builtIn: true, coverage: null },
    { key: 'en', label: 'English', dir: 'ltr', builtIn: true, coverage: null },
]);

/*
 * Messages the server sent, by locale. Merged at lookup time rather than into `dictionaries`,
 * which keeps the two sources distinguishable: `t()` asks the served layer first, then the
 * compiled one, then English. A language that is 2% written therefore renders the other 98% in
 * English rather than as a page of keys — and the coverage figure on the language menu is what
 * tells the reader that is what they are looking at.
 */
const served = reactive({});

state.locale = opening();

const bring = async (language) => { dictionaries[language] ??= await wordsOf(language); };

/** Who tells the reader that the words of the language they chose did not arrive. */
let tell = () => {};
export const whereWordsAreMissing = (teller) => { tell = teller; };

const turn = turner({
    isThere: (locale) => Boolean(dictionaries[spokenIn(locale)]),
    bring: (locale) => bring(spokenIn(locale)),
    turnTo(locale) {
        state.locale = locale;
        applyDocumentLocale();
    },
    tell: () => tell(),
});

/** What the page waits for before it can say anything: the words it opens in, and those of the reader's own language after them. */
let [first, coming] = [null, null];
export const wordsCome = () => Promise.all([first, coming]);

/** The words of the other language, once nothing waits for them. */
export const restOfWordsComes = () => Promise.allSettled(BUILT_IN.map(bring));

if (import.meta.env) {
    first = bring(spokenIn(state.locale)).then(applyDocumentLocale);
    first.catch(() => {}); // Whoever waits for it hears of it.
} else {
    // Where no window waits to be drawn, as in a test, everything is there from the first line on.
    await Promise.all(BUILT_IN.map(bring));
}

function lookup(dict, path) {
    return path.split('.').reduce((node, key) => (node == null ? undefined : node[key]), dict);
}

/**
 * Whether these words end in a stop of their own ("W.L.L.") that stands where the stop of the sentence would. A name in
 * the other script ends at the other side, and the sentence round it keeps its own.
 */
function closesItself(said) {
    const read = said.replace(/[\u2066-\u2069\u200e\u200f]+/g, '');
    if (!read.endsWith('.')) return false;
    const last = read.match(/\p{L}(?=\P{L}*$)/u)?.[0];

    return last === undefined || /\p{Script=Arabic}/u.test(last) === (direction.value === 'rtl');
}

/**
 * The words with what belongs into them. A sentence whose last word brings a stop along is closed by that one, and a name of the other
 * script keeps to itself where a figure comes after it ("{name}, {day}").
 */
function interpolate(template, values) {
    const words = String(template);

    return words.replace(/\{(\w+)\}(\.(?![.\p{L}\p{N}]))?/gu, (match, key, stop, at) => {
        if (!(key in values)) return match;
        const said = String(values[key]);
        const [, follows] = /^(?:[,.;،؛]\s*)(\{\w+\}|\d)/u.exec(words.slice(at + key.length + 2)) ?? [];
        const next = follows?.startsWith('{') ? values[follows.slice(1, -1)] : follows;
        const held = drawsIn(said, next, direction.value === 'rtl' ? 'ar' : 'en') ? asWritten(said) : said;

        return stop !== undefined && closesItself(said) ? held : held + (stop ?? '');
    });
}

export function t(key, values = {}, fallback = null) {
    const found = served[state.locale]?.[key]
        ?? lookup(dictionaries[state.locale], key)
        ?? lookup(dictionaries.en, key);
    if (found === undefined || typeof found === 'object') {
        return fallback ?? key;
    }
    return interpolate(found, values);
}

/**
 * What a key says in one of the two languages everything here is written in, whichever the reader's
 * own is: a page is looked for by either of its names.
 */
export function tIn(language, key) {
    const found = lookup(dictionaries[language], key);

    return typeof found === 'string' ? found : key;
}

const plurals = {};

/**
 * A counted noun, in the plural form the language actually uses.
 *
 * The dictionary entry is an object keyed by CLDR plural category — `one`/`other` is enough
 * for English, while Arabic uses `zero`, `one`, `two`, `few`, `many` and `other`. Any category
 * the dictionary leaves out falls back to `other`, so a translator need only write the forms
 * their language distinguishes. Intl.PluralRules does the selecting; it is in every browser
 * this app supports, so no library is needed for it.
 */
export function tn(key, count, values = {}) {
    const rules = (plurals[state.locale] ??= new Intl.PluralRules(state.locale));
    const number = Number.isFinite(count) ? count : 0;

    /*
     * Counted nouns are NOT taken from the served layer. A plural form is an object keyed by CLDR
     * category, and the served bundle is a flat map of strings — a served value here would be one
     * form standing in for all six, which reads as "1 شركات" on the screen. The owner translating
     * a counted noun needs the form-aware editor the dashboard has yet to grow; until then the
     * compiled dictionary governs, which is correct for the two languages that have one.
     */
    const forms = lookup(dictionaries[state.locale], key) ?? lookup(dictionaries.en, key);
    if (forms === null || typeof forms !== 'object') {
        // Not written as a counted noun: fall back to the plain lookup rather than the key.
        return t(key, { n: number, ...values });
    }

    const form = forms[rules.select(number)] ?? forms.other ?? Object.values(forms)[0];
    return interpolate(form, { n: number, ...values });
}

/**
 * Switch language.
 *
 * @param {string} locale
 * @param {boolean} chosen whether a person chose it, as against the server stating a stored
 *   preference. A choice is remembered and wins over the preference on the next load; the
 *   preference is applied and not written down, so it cannot overwrite a choice.
 */
export function setLocale(locale, chosen = false) {
    // A language is switchable if it is compiled in OR the server offered it. Checking only
    // the first is what would make an owner's new language un-selectable after it arrived.
    if (!BUILT_IN.includes(locale) && !LOCALES.some((l) => l.key === locale)) return;

    // A stored preference must not undo a choice made on this device. `auth.refresh()` and
    // `auth.acceptToken()` both call this on every boot, which is what used to flip the
    // language back one request after the reader had changed it.
    if (!chosen && chosenLocale() !== null) return;

    if (chosen) {
        try {
            localStorage.setItem(LOCALE_KEY, locale);
        } catch {
            // Nothing to remember it with; the switch still works for this page.
        }
    }

    coming = turn(locale);
}

/** Forget the choice, so the reader's stored preference governs again. */
export function forgetChosenLocale() {
    try {
        localStorage.removeItem(LOCALE_KEY);
    } catch {
        // Nothing stored, nothing to forget.
    }
}

export function applyDocumentLocale() {
    const entry = LOCALES.find((l) => l.key === state.locale) ?? LOCALES[0];
    setRequestLocale(entry.key, { unreached: t('states.offlineTitle'), unreadable: t('states.errorBody') });
    document.documentElement.lang = entry.key;
    document.documentElement.dir = entry.dir;
}

export const locale = computed(() => state.locale);

/*
 * Read from the language's own entry rather than from `locale === 'ar'`. The hardcoded comparison
 * was right while there were two languages and would silently render Persian or Urdu as a
 * left-to-right page in a right-to-left script — which is the one i18n bug a reader cannot work
 * around.
 */
export const direction = computed(
    () => LOCALES.find((l) => l.key === state.locale)?.dir ?? 'ltr',
);

/** Injected into every component as `$t` / `$locale`. */
export const i18nPlugin = {
    install(app) {
        app.config.globalProperties.$t = t;
        app.config.globalProperties.$tn = tn;
        app.config.globalProperties.$locale = locale;
        app.provide('i18n', { t, tn, locale, direction, setLocale });
    },
};

/**
 * Composition-API access.
 *
 * The `setLocale` handed to a component is the choosing one: the only callers in a template
 * are the two language switches, in the app bar and on the sign-in screen, and both are a
 * person deciding. The module's own `setLocale` — the one `stores/auth.js` calls with a
 * stored preference — leaves the choice alone by default.
 */
export function useI18n() {
    return { t, tn, locale, direction, setLocale: (next) => setLocale(next, true) };
}

/**
 * Take the languages the server offers, and switch away from one it has withdrawn.
 *
 * Called with the `locales` list from `/platform/state`. The built-in two are never removed from the
 * menu whatever arrives — their words are in this bundle, so denying them would be denying a
 * language the screen is already rendering.
 *
 * @param {Array<{code: string, native_name: string, direction: string, is_built_in: boolean}>} list
 */
export function adoptServedLocales(list) {
    if (!Array.isArray(list)) return;

    const next = [];

    for (const entry of list) {
        if (typeof entry?.code !== 'string') continue;

        next.push({
            key: entry.code,
            label: entry.native_name || entry.code,
            dir: entry.direction === 'rtl' ? 'rtl' : 'ltr',
            builtIn: Boolean(entry.is_built_in) || BUILT_IN.includes(entry.code),
            coverage: entry.coverage ?? null,
        });
    }

    // Whatever the server said, the compiled languages stay on the menu.
    for (const code of BUILT_IN) {
        if (!next.some((l) => l.key === code)) {
            next.push({
                key: code,
                label: code === 'ar' ? 'العربية' : 'English',
                dir: code === 'ar' ? 'rtl' : 'ltr',
                builtIn: true,
                coverage: null,
            });
        }
    }

    LOCALES.splice(0, LOCALES.length, ...next);

    /*
     * A reader sitting on a language the owner has just withdrawn. Moved to Arabic rather than left
     * where they are: the alternative is a reader whose screen half-reverts as each served string
     * stops resolving, which looks like the app breaking rather than like a language being removed.
     */
    if (!LOCALES.some((l) => l.key === state.locale)) {
        forgetChosenLocale();
        setLocale('ar', false);
    }
}

/**
 * Merge a served dictionary in.
 *
 * Replaces that locale's served layer rather than merging into it, so a key the owner DELETED stops
 * being served — a merge would leave the removed translation in memory until the next reload, and
 * the owner correcting a mistranslation by deleting it would watch nothing happen.
 *
 * @param {string} code
 * @param {Record<string, string>} messages
 */
export function adoptServedMessages(code, messages) {
    if (typeof code !== 'string' || !messages || typeof messages !== 'object') return;

    served[code] = { ...messages };
}

/** What the reader is reading, for a screen that wants to say so. */
export const activeLocaleEntry = computed(
    () => LOCALES.find((l) => l.key === state.locale) ?? LOCALES[0],
);
