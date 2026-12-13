/*
 * Theme, navigation state and toasts.
 */

import { defineStore } from 'pinia';
import { setLocale as applyLocale, locale } from '../i18n/index.js';

const THEME_KEY = 'premier.theme';

export const useUiStore = defineStore('ui', {
    state: () => ({
        theme: localStorage.getItem(THEME_KEY) ?? 'system',
        navOpen: false,
        toasts: [],
        online: navigator.onLine,
    }),

    getters: {
        locale: () => locale.value,
        resolvedTheme: (state) => {
            if (state.theme !== 'system') return state.theme;
            return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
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

        setLocale(next) {
            applyLocale(next);
        },

        toggleNav(open = null) {
            this.navOpen = open === null ? !this.navOpen : open;
        },

        toast(message, tone = 'info', ttl = 5000) {
            const id = Date.now() + Math.random();
            this.toasts.push({ id, message, tone });
            if (ttl > 0) {
                window.setTimeout(() => this.dismissToast(id), ttl);
            }
            return id;
        },

        dismissToast(id) {
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
        },

        watchConnectivity() {
            window.addEventListener('online', () => {
                this.online = true;
            });
            window.addEventListener('offline', () => {
                this.online = false;
            });
            window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
                if (this.theme === 'system') this.applyTheme();
            });
        },
    },
});
