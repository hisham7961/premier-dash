/*
 * Translation.
 *
 * Small on purpose: two dictionaries, a lookup by dotted key, {placeholder} interpolation and
 * plural forms by way of Intl.PluralRules. A full i18n library would add a dependency for
 * features this app does not use — no lazy locale loading, no message compiler, no ICU syntax.
 *
 * Arabic is the default. A missing key falls back to English and then to the key itself, so a
 * gap shows up as an obviously wrong label rather than an empty box.
 *
 * Counted nouns go through `tn`. English has two plural forms and Arabic six, so a single
 * template cannot serve both — written as one string the page reads "1 orders" in English and
 * "1 شركات" in Arabic, which is the kind of thing an owner notices before they notice anything
 * else on the screen.
 */

import { reactive, computed } from 'vue';
import { setRequestLocale } from '../api/client.js';
import ar from './ar.js';
import en from './en.js';

const dictionaries = { ar, en };

export const LOCALES = [
    { key: 'ar', label: 'العربية', dir: 'rtl' },
    { key: 'en', label: 'English', dir: 'ltr' },
];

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
const LOCALE_KEY = 'premier.locale';

function chosenLocale() {
    try {
        const kept = localStorage.getItem(LOCALE_KEY);
        if (kept === 'ar' || kept === 'en') return kept;
    } catch {
        // No storage — a private window with it disabled. The server's locale stands.
    }

    return null;
}

const state = reactive({
    locale: chosenLocale() ?? (window.__PREMIER__?.locale === 'en' ? 'en' : 'ar'),
});

function lookup(dict, path) {
    return path.split('.').reduce((node, key) => (node == null ? undefined : node[key]), dict);
}

function interpolate(template, values) {
    return String(template).replace(/\{(\w+)\}/g, (match, key) => (key in values ? String(values[key]) : match));
}

export function t(key, values = {}, fallback = null) {
    const found = lookup(dictionaries[state.locale], key) ?? lookup(dictionaries.en, key);
    if (found === undefined || typeof found === 'object') {
        return fallback ?? key;
    }
    return interpolate(found, values);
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
    if (!dictionaries[locale]) return;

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

    state.locale = locale;
    applyDocumentLocale();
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
    setRequestLocale(entry.key);
    document.documentElement.lang = entry.key;
    document.documentElement.dir = entry.dir;
}

export const locale = computed(() => state.locale);
export const direction = computed(() => (state.locale === 'ar' ? 'rtl' : 'ltr'));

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
