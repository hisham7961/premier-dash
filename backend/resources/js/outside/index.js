/*
 * The pages for somebody who holds a link and no session here.
 *
 * An entry of its own and not routes of the application: no token is looked for, no store is filled
 * and nothing of the center is loaded, so what a stranger is sent is these few files. Another such
 * page is a line in PAGES, its words in `words.js` and its name in `routes/web.php`.
 */
import { boot } from '../boot.js';
import { createApp } from 'vue';
import { applyLanguage } from './language.js';
import InvitationPage from './InvitationPage.vue';
import RecoverPage from './RecoverPage.vue';
import RoomPage from './RoomPage.vue';
import StopRecoveryPage from './StopRecoveryPage.vue';

const PAGES = { invitation: InvitationPage, room: RoomPage, recover: RecoverPage, stop: StopRecoveryPage };

const dark = window.matchMedia('(prefers-color-scheme: dark)');

function applyTheme() {
    let kept = null;

    try {
        kept = localStorage.getItem('premier.theme');
    } catch {
        // No storage in this window.
    }

    // Dark greets whoever never chose, as in the application. Only who asked for the theme of the device follows it.
    document.documentElement.setAttribute('data-theme', kept === 'light' || (kept === 'system' && !dark.matches) ? 'light' : 'dark');
}

applyLanguage();
applyTheme();
dark.addEventListener('change', applyTheme);

// A second link pasted into the same tab changes only what stands behind the `#`, and loads nothing.
window.addEventListener('hashchange', () => window.location.reload());

createApp(PAGES[boot.page]).mount('#app');
