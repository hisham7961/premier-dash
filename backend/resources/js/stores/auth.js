/*
 * Who is signed in, and what they may see.
 *
 * `can()` is a convenience for hiding controls the server would refuse anyway. It is not a
 * security boundary: every one of these permissions is enforced again server-side on each
 * request, and the UI's copy of the list is only as fresh as the last /auth/me.
 */

import { defineStore } from 'pinia';
import { auth as authApi } from '../api/endpoints.js';
import { setToken, getToken, setUnauthenticatedHandler, tokenExpiresAt } from '../api/client.js';
import { setLocale } from '../i18n/index.js';
import { remainingMs } from '../lib/session.js';
import { resetReaderScopedStores } from './readerScoped.js';
import { useFilterStore } from './filters.js';

export const useAuthStore = defineStore('auth', {
    /*
     * The one store sign-out must not reset generically: `forceSignOut()` has just written
     * `status`, `endedReason` and `endsAt` deliberately, and `$reset()` would wipe the reason
     * the login screen is about to show. It manages its own lifecycle; everything else is
     * cleared for it by `resetReaderScopedStores()`.
     */
    readerScoped: false,

    state: () => ({
        user: null,
        demoMode: Boolean(window.__PREMIER__?.demoMode),
        serverTime: null,
        status: 'unknown', // unknown | loading | authenticated | guest
        twoFactorChallenge: null, // { token, expiresIn }
        lastError: null,

        /*
         * The session's own end, which the server told us at sign-in and nothing read (SEC-09).
         * A token lasts a week and cannot be renewed, so there is nothing to offer but honest
         * notice: the owner gets a quarter of an hour's warning to finish what they are doing,
         * and if it runs out anyway they are told why rather than silently returned to the
         * sign-in screen. `endedReason` is what the sign-in screen reads to explain itself.
         */
        endsAt: null,
        now: Date.now(),
        endedReason: null,
    }),

    getters: {
        isAuthenticated: (state) => state.status === 'authenticated' && state.user !== null,
        isOwner: (state) => Boolean(state.user?.is_owner),
        permissions: (state) => state.user?.permissions ?? [],
        mustChangePassword: (state) => Boolean(state.user?.security?.must_change_password),
        twoFactorEnabled: (state) => Boolean(state.user?.security?.two_factor_enabled),
        companies: (state) => state.user?.companies ?? [],
        reportingCurrency: (state) => state.user?.preferences?.reporting_currency ?? 'KWD',
        can: (state) => (permission) => {
            if (!state.user) return false;
            if (state.user.is_owner) return true;
            return (state.user.permissions ?? []).includes(permission);
        },
        canAny: (state) => (list) => {
            if (!state.user) return false;
            if (state.user.is_owner) return true;
            return list.some((p) => (state.user.permissions ?? []).includes(p));
        },

        /** Milliseconds left in this session, or null when the server named no end. */
        sessionRemainingMs: (state) => remainingMs(state.endsAt, state.now),
    },

    actions: {
        /** Called once at boot: resume an existing token, or fall back to the login screen. */
        async bootstrap() {
            setUnauthenticatedHandler(() => this.forceSignOut('expired'));
            this.endsAt = tokenExpiresAt();

            if (!getToken()) {
                this.status = 'guest';
                return;
            }

            this.status = 'loading';
            try {
                await this.refresh();
            } catch {
                this.status = 'guest';
            }
        },

        async refresh() {
            const payload = await authApi.me();
            this.user = payload.user;
            this.demoMode = Boolean(payload.demo_mode);
            this.serverTime = payload.server_time;
            this.status = 'authenticated';
            if (this.user?.preferences?.locale) setLocale(this.user.preferences.locale);
            this.confineSelection();
            return this.user;
        },

        async signIn({ email, password, deviceName }) {
            this.lastError = null;
            const payload = await authApi.login({ email, password, device_name: deviceName });

            if (payload.two_factor_required) {
                this.twoFactorChallenge = {
                    token: payload.challenge_token,
                    expiresIn: payload.expires_in,
                    recoveryAvailable: Boolean(payload.recovery_available),
                };
                return { twoFactorRequired: true };
            }

            this.acceptToken(payload);
            return { twoFactorRequired: false };
        },

        async submitTwoFactor({ code, recoveryCode }) {
            const payload = await authApi.twoFactor({
                challenge_token: this.twoFactorChallenge?.token,
                ...(recoveryCode ? { recovery_code: recoveryCode } : { code }),
            });
            this.twoFactorChallenge = null;
            this.acceptToken(payload);
            return true;
        },

        acceptToken(payload) {
            setToken(payload.token, payload.expires_at ?? null);
            this.user = payload.user;
            this.status = 'authenticated';
            this.endsAt = payload.expires_at ?? null;
            this.endedReason = null;
            this.now = Date.now();
            if (this.user?.preferences?.locale) setLocale(this.user.preferences.locale);
            this.confineSelection();
        },

        /*
         * The grant has just arrived; narrow the saved selection to it.
         *
         * `filters.restore()` reads the company selection out of `sessionStorage` before any
         * of this, and validated only the two fields that would make a request fail. A
         * company id is the field that carries authority: the server refuses a scope outside
         * the grant rather than serving it, so nothing leaks — but the hero named a company
         * this reader was never granted, and the only control that could clear it writes it
         * back. `CompanyContext` already defines the intersection on the server; this is the
         * same rule, applied the moment the client learns what the grant is.
         */
        confineSelection() {
            useFilterStore().confineToGranted(this.companies);
        },

        /**
         * Keep `now` moving so the countdown is live.
         *
         * Half a minute, because the banner is read to the minute and a tighter tick would
         * wake the tab for nothing. Returns the stop function; the shell owns the timer.
         */
        watchSession(everyMs = 30_000) {
            this.now = Date.now();
            const handle = setInterval(() => {
                this.now = Date.now();
            }, everyMs);

            return () => clearInterval(handle);
        },

        async signOut() {
            try {
                await authApi.logout();
            } catch {
                // A token the server has already dropped is still a successful sign-out here.
            }
            this.forceSignOut();
        },

        forceSignOut(reason = null) {
            setToken(null);
            this.user = null;
            this.status = 'guest';
            this.twoFactorChallenge = null;
            this.endsAt = null;
            this.endedReason = reason;

            /*
             * Anything else this reader's session put in a store goes with them.
             *
             * `TopBar` signs out with `router.push('/login')` — SPA navigation, no page
             * reload — so nothing else in this tab resets Pinia between one reader and the
             * next. This line used to name one store by hand, `useTerminologyStore().reset()`,
             * which meant a store written afterwards opted out of the promise above by
             * existing: `ui.askSubject` kept the last reader's invoice number and customer
             * name as the assistant panel's heading, and `filters` kept their period, currency
             * and company selection for the next reader's first screens. `readerScoped.js`
             * resets every store Pinia has made, plus the caches that are not in Pinia at all.
             */
            resetReaderScopedStores();
        },
    },
});
