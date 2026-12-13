/*
 * Translation.
 *
 * Small on purpose: two dictionaries, a lookup by dotted key and {placeholder} interpolation.
 * A full i18n library would add a dependency for features this app does not use — there is no
 * pluralisation beyond counts, no lazy locale loading worth the complexity for two languages.
 *
 * Arabic is the default. A missing key falls back to English and then to the key itself, so a
 * gap shows up as an obviously wrong label rather than an empty box.
 */

import { reactive, computed } from 'vue';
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

export function setLocale(locale) {
    if (!dictionaries[locale]) return;
    state.locale = locale;
    applyDocumentLocale();
}

export function applyDocumentLocale() {
    const entry = LOCALES.find((l) => l.key === state.locale) ?? LOCALES[0];
    document.documentElement.lang = entry.key;
    document.documentElement.dir = entry.dir;
}

export const locale = computed(() => state.locale);
export const direction = computed(() => (state.locale === 'ar' ? 'rtl' : 'ltr'));

/** Injected into every component as `$t` / `$locale`. */
export const i18nPlugin = {
    install(app) {
        app.config.globalProperties.$t = t;
        app.config.globalProperties.$locale = locale;
        app.provide('i18n', { t, locale, direction, setLocale });
    },
};

/** Composition-API access. */
export function useI18n() {
    return { t, locale, direction, setLocale };
}
