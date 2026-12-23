/*
 * The code of a page is fetched when the page is first opened. An update gives its files other names,
 * so a tab that was open before asks for one that is gone, and pressing the link did nothing at all.
 *
 * The address is opened anew then, which brings the files of today. Once for an address: where that
 * did not help, or where there is no network to fetch anything over, the page that is open stays and
 * the reader is told.
 */
import { t } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

const TRIED = 'premier.opened-anew';

/** What browsers say of a file of code or of style that did not arrive. */
const NOT_ARRIVED = /dynamically imported module|importing a module script failed|unable to preload css/i;

export function didNotArrive(cause) {
    return NOT_ARRIVED.test(String(cause?.message ?? cause ?? ''));
}

export function openAnewWhereCodeIsGone(router, open = (address) => window.location.assign(address)) {
    router.onError((cause, to) => {
        if (!didNotArrive(cause)) return;

        if (navigator.onLine !== false && sessionStorage.getItem(TRIED) !== to.fullPath) {
            sessionStorage.setItem(TRIED, to.fullPath);
            open(router.resolve(to.fullPath).href);

            return;
        }

        useUiStore().toast(t('app.pageNotLoaded'), 'danger');
    });

    router.afterEach((to, from, failure) => {
        if (!failure && sessionStorage.getItem(TRIED) === to.fullPath) sessionStorage.removeItem(TRIED);
    });
}
