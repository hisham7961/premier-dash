/*
 * Theme, navigation state and toasts.
 */

import { defineStore } from 'pinia';
import { setLocale as applyLocale, locale } from '../i18n/index.js';

const THEME_KEY = 'premier.theme';
const RAIL_KEY = 'premier.rail';

export const useUiStore = defineStore('ui', {
    state: () => ({
        // Dark is home (`docs/design/SYSTEM.md`): it greets whoever never chose. Whoever chose keeps the choice.
        theme: localStorage.getItem(THEME_KEY) ?? 'dark',
        /** Whether the device is dark: held here, so that whatever follows it is drawn again when it changes. */
        deviceIsDark: window.matchMedia('(prefers-color-scheme: dark)').matches,
        /** The map of all centers and pages, and whether it was opened to look for something. */
        navOpen: false,
        mapLooks: false,
        /** The rail with its names and the pages under them, for whoever keeps it so. At rest it is a row of round buttons. */
        railOpen: localStorage.getItem(RAIL_KEY) === 'open',
        toasts: [],
        online: navigator.onLine,
        /*
         * What the contextual assistant is open about, or null.
         *
         * `{ kind, id, label }` — the kind and id are what gets sent; the label is the page's
         * own heading, used for the panel's heading only. The server reads the authoritative
         * label off the record and returns it on the stored question.
         *
         * It lives here rather than in each page because the panel is mounted once, in the
         * shell: a panel per page would be a panel that closes when the reader follows a
         * source link out of the answer they just read.
         */
        askSubject: null,
    }),

    getters: {
        locale: () => locale.value,
        resolvedTheme: (state) => {
            if (state.theme !== 'system') return state.theme;
            return state.deviceIsDark ? 'dark' : 'light';
        },
    },

    actions: {
        applyTheme() {
            document.documentElement.setAttribute('data-theme', this.resolvedTheme);
        },

        setTheme(theme) {
            this.theme = theme;
            localStorage.setItem(THEME_KEY, theme);
            this.applyTheme();
        },

        /*
         * The language switch in the app bar. `chosen` is what tells `setLocale` this is a
         * person's decision rather than the server restating a stored preference, so it is
         * written to this device and the next boot does not undo it.
         */
        setLocale(next) {
            applyLocale(next, true);
        },

        openMap({ looks = false } = {}) {
            this.mapLooks = looks;
            this.navOpen = true;
        },

        keepRail(open) {
            this.railOpen = open;
            localStorage.setItem(RAIL_KEY, open ? 'open' : 'narrow');
        },

        toggleNav(open = null) {
            this.navOpen = open === null ? !this.navOpen : open;
        },

        /** Open the assistant beside the screen, about one record. */
        openAsk(subject) {
            this.askSubject = subject;
            // On a handset the panel is a sheet over the page; the navigation drawer behind it
            // would otherwise still be open underneath.
            this.navOpen = false;
        },

        closeAsk() {
            this.askSubject = null;
        },

        /**
         * Stays long enough to be read: two sentences of a policy do not fit in five seconds. `act` is `{ label, run }`, for what can be
         * taken back while it is said, and gives it a little longer.
         */
        toast(message, tone = 'info', ttl = Math.max(5000, String(message).length * 70), act = null) {
            const id = Date.now() + Math.random();
            const stays = act && ttl > 0 ? Math.max(ttl, 8000) : ttl;
            this.toasts.push({ id, message, tone, act, ttl: stays, timer: stays > 0 ? window.setTimeout(() => this.dismissToast(id), stays) : null });
            return id;
        },

        /** Whoever points at it or has the keyboard in it reads it to the end. */
        holdToast(id) {
            window.clearTimeout(this.toasts.find((toast) => toast.id === id)?.timer);
        },

        releaseToast(id) {
            const toast = this.toasts.find((one) => one.id === id);
            if (toast?.ttl > 0) toast.timer = window.setTimeout(() => this.dismissToast(id), 2500);
        },

        dismissToast(id) {
            this.holdToast(id);
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
        },

        watchConnectivity() {
            window.addEventListener('online', () => {
                this.online = true;
            });
            window.addEventListener('offline', () => {
                this.online = false;
            });
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', ({ matches }) => {
                this.deviceIsDark = matches;
                if (this.theme === 'system') this.applyTheme();
            });
        },
    },
});
