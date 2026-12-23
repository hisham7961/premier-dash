/*
 * The engagement one of an adviser's own pages is about, and answers that follow it.
 *
 * Nothing is asked for one that does not stand today: the page says what became of it instead. One
 * that ends while its page is open is refused by the server, and the reader's own list is then read
 * again, so that the page can say that it ended and when.
 */
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { engagementFor, entityNamed } from '../lib/outsider.js';
import { followed } from './useLegalScope.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';

export function useMyEngagement() {
    const auth = useAuthStore();
    const filters = useFilterStore();
    const route = useRoute();
    const router = useRouter();

    const all = computed(() => auth.user?.engagements ?? []);
    // Kept while the page is being left, because the address changes before the page is gone.
    const engagement = computed((before) => (route.meta.fromOutside ? engagementFor(all.value, entityNamed(route), filters.entity) : before ?? null));
    const stands = computed(() => engagement.value?.state === 'standing');
    const entityId = computed(() => engagement.value?.entity.id ?? null);

    watch(entityId, (id) => { if (id !== null) filters.setEntity(id); }, { immediate: true });

    async function heldTo(ask) {
        try {
            return await ask();
        } catch (error) {
            if (String(error?.error ?? '').startsWith('engagement_')) await auth.refresh().catch(() => {});
            throw error;
        }
    }

    return {
        all,
        engagement,
        stands,
        entityId,
        choose: (id) => router.push({ path: route.meta.within ? router.resolve({ name: route.meta.within }).path : route.path, query: { entity: id } }),
        /** `loader(entityId, signal)`, asked while the engagement stands and again when another is chosen. */
        asks: (loader, also = () => null) => followed(
            () => stands.value,
            (signal) => heldTo(() => loader(entityId.value, signal)),
            [entityId, stands, also],
        ),
    };
}
