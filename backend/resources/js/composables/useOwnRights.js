/*
 * What follows when the rights of whoever is signed in move while they are at work.
 *
 * Another company chosen, a tab looked at again after a while, a role changed by somebody else, an
 * engagement that ran out: each comes down to reading again who this is, and to the way to the page
 * they are on being asked for again. A page that is still theirs stays, with what they typed on it.
 */
import { onBeforeUnmount, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { permissionGuard } from '../router.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';

export function useOwnRights() {
    const auth = useAuthStore();
    const filters = useFilterStore();
    const route = useRoute();
    const router = useRouter();

    watch(() => auth.user, async (now, before) => {
        // Signing in and out are navigations of their own.
        if (!now || !before || now.id !== before.id) return;
        if (now.authority === before.authority && now.authority !== undefined) return;
        const way = await permissionGuard(route);
        if (way !== true) router.replace(way);
    });

    watch(() => filters.companies.join(), (now, before) => {
        if (auth.isAuthenticated && !auth.isFromOutside && now !== before) auth.reread().catch(() => {});
    });

    watch(() => route.path, () => auth.recountWaiting());

    const seen = () => { if (document.visibilityState !== 'hidden') auth.lookedAtAgain(); };
    onMounted(() => document.addEventListener('visibilitychange', seen));
    onBeforeUnmount(() => document.removeEventListener('visibilitychange', seen));
}
