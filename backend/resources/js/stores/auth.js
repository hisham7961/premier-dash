/*
 * Who is signed in, and what they may see.
 *
 * `can()` is a convenience for hiding controls the server would refuse anyway. It is not a
 * security boundary: every one of these permissions is enforced again server-side on each
 * request, and the UI's copy of the list is only as fresh as the last /auth/me.
 */

import { defineStore } from 'pinia';
import { auth as authApi } from '../api/endpoints.js';
import { setToken, getToken, setUnauthenticatedHandler } from '../api/client.js';
import { setLocale } from '../i18n/index.js';

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null,
        demoMode: Boolean(window.__PREMIER__?.demoMode),
        serverTime: null,
        status: 'unknown', // unknown | loading | authenticated | guest
        twoFactorChallenge: null, // { token, expiresIn }
        lastError: null,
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
    },

    actions: {
        /** Called once at boot: resume an existing token, or fall back to the login screen. */
        async bootstrap() {
            setUnauthenticatedHandler(() => this.forceSignOut());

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
            if (this.user?.preferences?.locale) setLocale(this.user.preferences.locale);
        },

        async signOut() {
            try {
                await authApi.logout();
            } catch {
                // A token the server has already dropped is still a successful sign-out here.
            }
            this.forceSignOut();
        },

        forceSignOut() {
            setToken(null);
            this.user = null;
            this.status = 'guest';
            this.twoFactorChallenge = null;
        },
    },
});
