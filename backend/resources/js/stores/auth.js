/*
 * Who is signed in, and what they may see.
 *
 * `can()` is a convenience for hiding controls the server would refuse anyway. It is not a
 * security boundary: every one of these permissions is enforced again server-side on each
 * request, and the UI's copy of the list is only as fresh as the last /auth/me.
 */

import { defineStore } from 'pinia';
import { auth as authApi } from '../api/endpoints.js';
import { setToken, getToken, setForbiddenHandler, setRequestEntity, setUnauthenticatedHandler, tokenExpiresAt } from '../api/client.js';
import { setLocale } from '../i18n/index.js';
import { remainingMs } from '../lib/session.js';
import { engagementFor } from '../lib/outsider.js';
import { resetReaderScopedStores } from './readerScoped.js';
import { useFilterStore } from './filters.js';
import { useLegalEntityStore } from './legalEntities.js';

/** How old the number beside the legal center may grow before the way to another page asks for it again. */
const WAITING_KEEPS_MS = 15 * 60_000;

/** The reading of an adviser's engagements that is under way, if any. */
let rereading = null;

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
        /** Why the server could not be asked who is signed in, while the session is kept. */
        unreached: null,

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

        /** When it was last heard how much waits in the legal center. */
        waitingHeardAt: Date.now(),
    }),

    getters: {
        isAuthenticated: (state) => state.status === 'authenticated' && state.user !== null,
        isOwner: (state) => Boolean(state.user?.is_owner),
        /** Somebody from outside the business, let in for one engagement or more and for nothing else. */
        isFromOutside: (state) => Boolean(state.user?.from_outside),
        /**
         * The engagement they are working under now. What one business opened to them is not open in
         * another, so everything drawn for them is drawn from this one. Null for everybody who works here.
         */
        engagement: (state) => (state.user?.from_outside ? engagementFor(state.user.engagements ?? [], null, useFilterStore().entity) : null),
        permissions() {
            return this.engagement?.permissions ?? this.user?.permissions ?? [];
        },
        mustChangePassword: (state) => Boolean(state.user?.security?.must_change_password),
        twoFactorEnabled: (state) => Boolean(state.user?.security?.two_factor_enabled),
        companies: (state) => state.user?.companies ?? [],
        reportingCurrency: (state) => state.user?.preferences?.reporting_currency ?? 'KWD',
        /** How much waits for this reader in the legal center, in every company they may open. */
        legalWaiting: (state) => state.user?.legal_waiting ?? null,
        /** The companies a permission was given for by name, where it is not held for every one of them. */
        givenFor: (state) => (permission) => state.user?.company_permissions?.[permission] ?? [],
        /**
         * Whether they may, with what is on the page. What was given for named companies counts while
         * every company chosen is one of them, or every company behind the legal entity on show. The
         * server asks again about the record itself.
         */
        can() {
            return (permission) => {
                if (!this.user) return false;
                if (this.user.is_owner || this.permissions.includes(permission)) return true;

                const given = this.givenFor(permission);
                const covers = (companies) => companies.length > 0 && companies.every((id) => given.includes(id));

                return given.length > 0 && (covers(useFilterStore().companies) || covers(useLegalEntityStore().companies));
            };
        },
        /** The same for the books one legal entity keeps here, which can be given for that entity alone. */
        canAt() {
            return (permission, entity) => this.can(permission) || (this.user?.entity_permissions?.[permission] ?? []).includes(entity);
        },
        canAny() {
            return (list) => list.some((permission) => this.can(permission));
        },
        /** Whether they may anywhere at all, which is what opens a page. The page says for which company it stays closed. */
        canSomewhere() {
            return (permission) => this.can(permission) || this.givenFor(permission).length > 0;
        },

        /** Milliseconds left in this session, or null when the server named no end. */
        sessionRemainingMs: (state) => remainingMs(state.endsAt, state.now),
    },

    actions: {
        /** Called once at boot: resume an existing token, or fall back to the login screen. */
        async bootstrap() {
            setUnauthenticatedHandler(() => this.forceSignOut('expired'));
            setRequestEntity(() => (this.engagement?.state === 'standing' ? this.engagement.entity.id : null));
            // Reading them can be refused too, and must not wait for its own end: no page would ever be told.
            setForbiddenHandler((error, path) => (path === '/auth/me' ? null : this.rereadEngagements()));
            this.endsAt = tokenExpiresAt();

            if (!getToken()) {
                this.status = 'guest';
                return;
            }

            this.status = 'loading';
            try {
                await this.refresh();
                this.unreached = null;
            } catch (error) {
                // Only the server can end a session. One that does not answer has not done so.
                this.unreached = error.isUnauthenticated ? null : error;
                this.status = error.isUnauthenticated ? 'guest' : 'unreached';
            }
        },

        async refresh() {
            const payload = await authApi.me();
            this.user = payload.user;
            this.demoMode = Boolean(payload.demo_mode);
            this.serverTime = payload.server_time;
            this.status = 'authenticated';
            this.waitingHeardAt = Date.now();
            if (this.user?.preferences?.locale) setLocale(this.user.preferences.locale);
            this.confineSelection();
            return this.user;
        },

        /**
         * An engagement can end, or open less, while its adviser reads, and a refusal is how that is
         * heard of. The requests of one page are refused together, so one reading answers for them all.
         */
        rereadEngagements() {
            if (!this.isFromOutside) return null;
            rereading ??= authApi.me()
                // Whoever signed out meanwhile is not brought back by an answer that was on its way.
                .then(({ user }) => { if (user?.id === this.user?.id) this.user = user; })
                .catch(() => {})
                .finally(() => { rereading = null; });

            return rereading;
        },

        /** The pages that list what waits are told how much it is, so the menu takes it from them. */
        heardWaiting(count) {
            if (!this.user || !Number.isInteger(count)) return;
            this.user.legal_waiting = count;
            this.waitingHeardAt = Date.now();
        },

        /**
         * A tab can stay open all day, and the number beside the menu grows old in it.
         *
         * Only that number is taken from the answer: the reader's language and companies are not
         * to move under them because they went to another page.
         */
        async recountWaiting() {
            if (!this.isAuthenticated || !this.can('legal.view') || Date.now() - this.waitingHeardAt < WAITING_KEEPS_MS) return;
            this.waitingHeardAt = Date.now();
            const payload = await authApi.me().catch(() => null);
            if (payload?.user?.id === this.user?.id) this.heardWaiting(payload?.user?.legal_waiting);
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
            this.waitingHeardAt = Date.now();
            this.endsAt = payload.expires_at ?? null;
            this.endedReason = null;
            this.now = Date.now();
            if (this.user?.preferences?.locale) setLocale(this.user.preferences.locale);
            this.confineSelection();
        },

        /*
         * The grant has just arrived, and with it the answer to whose figures these are.
         *
         * `filters.restore()` read a company selection out of `sessionStorage` before any of
         * this, and it may name a company this reader does not hold or nothing at all.
         */
        confineSelection() {
            // An adviser reads the books their engagement opens, all of them, and has no company to choose.
            if (this.isFromOutside) {
                useFilterStore().setCompanies([]);
                return;
            }

            useFilterStore().confineToGranted(
                this.companies,
                this.user?.selected_company_ids ?? [],
                this.can('reports.view_combined'),
            );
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
            this.unreached = null;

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
