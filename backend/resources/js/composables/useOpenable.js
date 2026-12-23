/*
 * Whether an address the server gave can be followed: this client has the page, and this reader
 * holds what it asks for. A row that leads nowhere is a line of text and not a link.
 */
import { useRouter } from 'vue-router';
import { mayFollow } from '../lib/outsider.js';
import { useAuthStore } from '../stores/auth.js';

export function useOpenable() {
    const router = useRouter();
    const auth = useAuthStore();

    /** @returns the address, a path or a named page as it was given, or null */
    return (address) => {
        if (typeof address === 'string' ? !address.startsWith('/') : !address) return null;
        const page = router.resolve(address);
        if (page.name === 'not-found' || (auth.isFromOutside && !mayFollow(auth.engagement, page))) return null;

        return [page.meta.permission ?? []].flat().every((one) => auth.canSomewhere(one)) ? address : null;
    };
}
