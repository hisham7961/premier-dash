/*
 * What the window is called: after the page that is open in it. With one name for all of them nobody
 * finds a page again among open windows or in the history.
 */
import { onBeforeUnmount, ref, watchEffect } from 'vue';
import { useI18n } from '../i18n/index.js';

/** The tab that is open. The pages of one module stand under one title, and the tabs tell them apart. */
export const tabShown = ref(null);

/** Whoever names the window now. A state on a page stands over its heading and gives the name back when it goes. */
const naming = [];

/** The page that is open, by the first of its names. */
export const pageName = () => naming.at(-1)?.first ?? null;

/** @param {() => Array<?string>} parts what the page is called, the nearest first */
export function useWindowName(parts) {
    const { t, locale } = useI18n();
    if (typeof document === 'undefined') return;

    const mine = { said: '', first: null };
    naming.push(mine);
    watchEffect(() => {
        // Some of them are sentences, and in a row of names their stop stands before the comma.
        const said = new Set([...parts(), t('app.name')].filter(Boolean).map((one) => one.replace(/\.$/, '')));
        mine.first = [...said][0];
        mine.said = [...said].join(locale.value === 'ar' ? '، ' : ', ');
        document.title = naming.at(-1).said;
    });
    onBeforeUnmount(() => {
        naming.splice(naming.indexOf(mine), 1);
        document.title = naming.at(-1)?.said ?? t('app.name');
    });
}
