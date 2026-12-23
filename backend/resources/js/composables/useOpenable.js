/*
 * Whether an address the server gave can be followed: this client has the page, and this reader
 * holds what it asks for. A row that leads nowhere is a line of text and not a link.
 */
import { useRouter } from 'vue-router';
import { opensPage } from '../lib/outsider.js';
import { useAuthStore } from '../stores/auth.js';

export function useOpenable() {
    const router = useRouter();
    const auth = useAuthStore();

    /** @returns {?string} the address, or null */
    return (address) => {
        if (!address?.startsWith('/')) return null;
        const { name, meta } = router.resolve(address);
        if (name === 'not-found' || (auth.isFromOutside && !meta.fromOutside && !opensPage(auth.engagement, name))) return null;

        return [meta.permission ?? []].flat().every((one) => auth.can(one)) ? address : null;
    };
}
