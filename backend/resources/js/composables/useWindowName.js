/*
 * What the window is called: after the page that is open in it. With one name for all of them nobody
 * finds a page again among open windows or in the history.
 */
import { onBeforeUnmount, ref, watchEffect } from 'vue';
import { useI18n } from '../i18n/index.js';

/** The tab that is open. The pages of one module stand under one title, and the tabs tell them apart. */
export const tabShown = ref(null);

/** @param {() => Array<?string>} parts what the page is called, the nearest first */
export function useWindowName(parts) {
    const { t, locale } = useI18n();
    if (typeof document === 'undefined') return;

    watchEffect(() => {
        // Some of them are sentences, and in a row of names their stop stands before the comma.
        const said = new Set([...parts(), t('app.name')].filter(Boolean).map((one) => one.replace(/\.$/, '')));
        document.title = [...said].join(locale.value === 'ar' ? '، ' : ', ');
    });
    onBeforeUnmount(() => { document.title = t('app.name'); });
}
