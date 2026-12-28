import { createApp } from 'vue';
import { createPinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';
import '../../backend/resources/css/app.css';
import '../../backend/resources/css/tokens.css';
import './gallery.css';
import { i18nPlugin } from '../../backend/resources/js/i18n/index.js';
import Gallery from './Gallery.vue';

const Nothing = { template: '<p />', render: () => null };
const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: Nothing }, { path: '/:rest(.*)*', component: Nothing }] });
createApp(Gallery).use(createPinia()).use(router).use(i18nPlugin).mount('#app');
