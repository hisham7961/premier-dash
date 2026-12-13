/*
 * Bootstrap.
 *
 * Nothing renders until the auth store has had a chance to resume a token, so the first
 * paint is either the dashboard or the login screen — never a flash of one before the other.
 */

import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import { router } from './router.js';
import { i18nPlugin, applyDocumentLocale } from './i18n/index.js';
import { useAuthStore } from './stores/auth.js';
import { useUiStore } from './stores/ui.js';

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
app.use(i18nPlugin);

const auth = useAuthStore(pinia);
const ui = useUiStore(pinia);

ui.applyTheme();
applyDocumentLocale();

auth.bootstrap().finally(() => {
    app.use(router);
    app.mount('#app');
});
