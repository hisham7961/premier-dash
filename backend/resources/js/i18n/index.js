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

const state = reactive({
    locale: window.__PREMIER__?.locale === 'en' ? 'en' : 'ar',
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

export function setLocale(locale) {
    if (!dictionaries[locale]) return;
    state.locale = locale;
    applyDocumentLocale();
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

/** Composition-API access. */
export function useI18n() {
    return { t, tn, locale, direction, setLocale };
}
