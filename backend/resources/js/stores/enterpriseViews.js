/*
 * Which page of an area was read last, so that going back to the area opens it again. It is a convenience of this tab
 * and no permission: the server says each time which pages there are.
 */
import { ref } from 'vue';
import { defineStore } from 'pinia';

const STORAGE_KEY = 'premier.enterprise.views';

function restored() {
    try {
        const kept = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? '{}');

        return Object.fromEntries(Object.entries(kept).filter(([area, view]) => typeof view === 'string' && view.startsWith(`${area}.`)));
    } catch {
        return {};
    }
}

export const useEnterpriseViewsStore = defineStore('enterpriseViews', () => {
    const last = ref(restored());
    const write = () => { try { sessionStorage.setItem(STORAGE_KEY, JSON.stringify(last.value)); } catch { /* Without storage it lasts as long as the page does. */ } };

    return {
        last,
        remember(area, view) { last.value = { ...last.value, [area]: view }; write(); },
        $reset() { last.value = {}; write(); },
    };
});
