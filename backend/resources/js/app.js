/*
 * Bootstrap.
 *
 * Nothing renders until the auth store has had a chance to resume a token, so the first
 * paint is either the dashboard or the login screen — never a flash of one before the other.
 */

// First, and deliberately: it puts window.__PREMIER__ in place before any module that
// reads the API base or the timezone at its top level is evaluated.
import './boot.js';

import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import { router } from './router.js';
import { i18nPlugin, applyDocumentLocale } from './i18n/index.js';
import { useAuthStore } from './stores/auth.js';
import { useUiStore } from './stores/ui.js';
import { readerScopedPlugin } from './stores/readerScoped.js';
import { listen as listenForFaults } from './platform/reporter.js';
import { openAnewWhereCodeIsGone } from './platform/pageCode.js';
import { lettersCome } from './lib/letters.js';
import { movePages } from './lib/pageMotion.js';

const app = createApp(App);

/*
 * Before anything else is wired: a fault during bootstrap is the one most worth hearing about, and
 * a reporter installed after `mount()` would miss exactly the faults that stop the app from
 * starting. Reporting is swallowed and never awaited, so installing it this early costs nothing.
 */
listenForFaults(app);

const pinia = createPinia();
// Before any store is used: the plugin only sees a store created after it is installed, and
// a store it never saw is a store sign-out would never clear.
pinia.use(readerScopedPlugin);

app.use(pinia);
app.use(i18nPlugin);

const auth = useAuthStore(pinia);
const ui = useUiStore(pinia);

ui.applyTheme();
applyDocumentLocale();

// Before the first address is opened, whose code can be gone as well.
openAnewWhereCodeIsGone(router);
movePages(router);

Promise.allSettled([auth.bootstrap(), lettersCome()]).then(() => {
    app.use(router);
    app.mount('#app');
});
