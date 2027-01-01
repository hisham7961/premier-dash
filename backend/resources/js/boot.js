/*
 * The boot payload, read from the page.
 *
 * It arrives as a data attribute on the mount element rather than as an inline <script>,
 * because the content security policy allows first-party scripts only and an inline script
 * is not one. A data attribute is inert: the browser will not execute it whatever it holds.
 *
 * This module is imported first in app.js, before anything else, because a few modules read
 * the API base and the timezone at the top level — ES modules evaluate in the order their
 * imports are declared, so first means first. What an older browser lacks comes before even this.
 */
import './platform/older.js';

const FALLBACK = {
    appName: 'Premier Dashboard',
    locale: 'ar',
    timezone: 'Asia/Kuwait',
    demoMode: false,
    apiBase: '/api/v1',
};

function read() {
    const element = document.getElementById('app');
    const raw = element?.dataset?.boot;

    if (!raw) return FALLBACK;

    try {
        return { ...FALLBACK, ...JSON.parse(raw) };
    } catch {
        // A malformed payload is a server-side bug. Falling back keeps the page usable
        // enough to show the error it will get from the API.
        return FALLBACK;
    }
}

window.__PREMIER__ = read();

export const boot = window.__PREMIER__;
