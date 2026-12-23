/*
 * Taking a copy of a paper, for whoever is reading.
 *
 * Somebody from outside the business may take one where their engagement says so, and on their own
 * pages: asked for anywhere else it is refused, and the refusal stands in a log the business reads.
 * So what they may not have is not offered, and what they may have is asked for where it is given.
 */
import { computed } from 'vue';
import { legal, myEngagement } from '../api/endpoints.js';
import { useAuthStore } from '../stores/auth.js';

export function useCopies() {
    const auth = useAuthStore();

    return {
        mayTake: computed(() => !auth.isFromOutside || auth.can('reports.export')),
        /** The file of a paper on the register. `here` is how somebody who works here is given it. */
        fileOf: (entity, paper, here = () => legal.downloadDocument(entity, paper)) => (auth.isFromOutside ? myEngagement.paperFile(entity, paper) : here()),
    };
}
