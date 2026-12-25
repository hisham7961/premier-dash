/*
 * Who is signed in, and what they may see.
 *
 * `can()` is a convenience for hiding controls the server would refuse anyway. It is not a
 * security boundary: every one of these permissions is enforced again server-side on each
 * request, and the UI's copy of the list is only as fresh as the last /auth/me.
 */

import { defineStore } from 'pinia';
import { auth as authApi } from '../api/endpoints.js';
import { setAuthorityHandler, setToken, getToken, setForbiddenHandler, setRequestEntity, setUnauthenticatedHandler, tokenExpiresAt } from '../api/client.js';
import { setLocale } from '../i18n/index.js';
import { remainingMs } from '../lib/session.js';
import { engagementFor, isGiven } from '../lib/outsider.js';
import { closedPart, covers } from '../lib/pages.js';
import { resetReaderScopedStores } from './readerScoped.js';
import { useFilterStore } from './filters.js';
import { useLegalEntityStore } from './legalEntities.js';

/** How old the number beside the legal center may grow before the way to another page asks for it again. */
const WAITING_KEEPS_MS = 15 * 60_000;

/** After how long away a tab asks again what its reader may open. */
const AWAY_FOR_LONG_MS = 5 * 60_000;

/** The reading of who is signed in that is under way, if any. */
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
        /** When it was last heard what they may open. */
        readAt: Date.now(),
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
        /**
         * Whether a figure or a list over the whole entity may be asked for, by the name it is given
         * under. It always may by whoever works here, whose permissions decide.
         */
        opensWhole() {
            return (given) => !this.isFromOutside || isGiven(this.engagement, given);
        },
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

                return given.length > 0 && (covers(given, useFilterStore().companies) || covers(given, useLegalEntityStore().companies));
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
        /** Whether several companies may be read as one. */
        mayCombine() {
            return this.can('reports.view_combined');
        },

        /** What the server said of a page by its name, or null where it is not one of theirs. */
        pageOf: (state) => (name) => state.user?.pages?.[name] ?? null,
        /** The section of a page that stays closed for the companies being looked at, or null where it is open. */
        closedPartOf() {
            return (name, part) => closedPart(this.pageOf(name), part, useFilterStore().companies, useLegalEntityStore().companies);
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
            setForbiddenHandler((error, path) => (path === '/auth/me' || !this.isFromOutside ? null : this.reread().catch(() => {})));
            setAuthorityHandler((mark) => this.hearAuthority(mark));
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
            this.waitingHeardAt = this.readAt = Date.now();
            if (this.user?.preferences?.locale) setLocale(this.user.preferences.locale);
            this.confineSelection();
            return this.user;
        },

        /**
         * Ask again who this is and what they may open.
         *
         * After another company was chosen, when a tab is looked at again, and whenever an answer says
         * that the rights it was given under are not those this tab holds. What is asked for together is
         * answered by one reading.
         */
        reread() {
            rereading ??= authApi.me()
                // Whoever signed out meanwhile is not brought back by an answer that was on its way.
                .then(({ user }) => { if (user?.id !== undefined && user.id === this.user?.id) this.take(user); })
                .finally(() => { rereading = null; });

            return rereading;
        },

        /**
         * What was read again, while somebody is at work.
         *
         * Their language and the companies they are looking at do not move under them. Where their rights
         * are others now, every answer on the screen was given under the old ones and is asked for again:
         * `useResource` has the mark in its question. What is being typed stays.
         */
        take(user) {
            const changed = user.authority !== this.user.authority || user.authority === undefined;
            this.readAt = this.waitingHeardAt = Date.now();
            this.user = { ...user, preferences: this.user.preferences };
            if (!changed) return;

            const filters = useFilterStore();
            this.confineSelection();
            // Whatever follows the chosen companies drops what it holds, here as well.
            filters.companies = this.companies.length === 0 && !this.isFromOutside ? [] : [...filters.companies];
        },

        /**
         * An answer came under these rights.
         *
         * @returns {Promise<boolean>} whether they were not the ones this tab held, which it has read again by now
         */
        async hearAuthority(mark) {
            const held = this.user?.authority;
            if (held === undefined || held === mark) return false;
            await this.reread();

            return true;
        },

        /** A tab that was left alone for a while asks before its menus are believed. */
        lookedAtAgain() {
            return this.isAuthenticated && Date.now() - this.readAt >= AWAY_FOR_LONG_MS ? this.reread().catch(() => {}) : null;
        },

        /** The pages that list what waits are told how much it is, so the menu takes it from them. */
        heardWaiting(count) {
            if (!this.user || !Number.isInteger(count)) return;
            this.user.legal_waiting = count;
            this.waitingHeardAt = Date.now();
        },

        /** A tab can stay open all day, and the number beside the menu grows old in it. */
        async recountWaiting() {
            if (!this.isAuthenticated || !this.can('legal.view') || Date.now() - this.waitingHeardAt < WAITING_KEEPS_MS) return;
            this.waitingHeardAt = Date.now();
            await this.reread().catch(() => {});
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
            this.waitingHeardAt = this.readAt = Date.now();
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
                this.mayCombine,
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
