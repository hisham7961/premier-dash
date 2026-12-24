/*
 * Whether an address can be followed: this client has the page, and it is one of this reader's.
 *
 * The one question behind the menus, the search and every link, whoever gave the address. A row that
 * leads nowhere is a line of text and not a link.
 */
import { useRouter } from 'vue-router';
import { mayFollow } from '../lib/outsider.js';
import { IN_NO_TABLE, isOffered } from '../lib/pages.js';
import { useAuthStore } from '../stores/auth.js';

export function useOpenable() {
    const router = useRouter();
    const auth = useAuthStore();

    /** @returns the address, a path or a named page as it was given, or null */
    return (address) => {
        if (typeof address === 'string' ? !/^\/(?!\/)/.test(address) : !address) return null;
        const found = router.resolve(address);
        // An address that was moved is as open as the page it leads to.
        const moved = found.matched.at(-1)?.redirect;
        const page = moved ? router.resolve(moved) : found;
        if (page.name === 'not-found') return null;
        if (auth.isFromOutside) return mayFollow(auth.engagement, page) ? address : null;

        return IN_NO_TABLE.includes(page.name) || isOffered(auth.pageOf(page.name)) ? address : null;
    };
}
