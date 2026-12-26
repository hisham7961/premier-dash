/*
 * Whether an address can be followed: this client has the page, and it is one of this reader's.
 *
 * The one question behind the menus, the search and every link, whoever gave the address. A row that
 * leads nowhere is a line of text and not a link.
 */
import { useRouter } from 'vue-router';
import { engagementFor, entityNamed, mayFollow } from '../lib/outsider.js';
import { IN_NO_TABLE, isOffered, opensPart } from '../lib/pages.js';
import { useAuthStore } from '../stores/auth.js';
import { canFollow } from '../stores/filters.js';

export function useOpenable() {
    const router = useRouter();
    const auth = useAuthStore();
    // What one business opened to an adviser says nothing about what the next one did: an address that names an
    // entity is judged by the engagement with that one.
    const under = (page) => {
        const named = entityNamed(page);

        return named === null ? auth.engagement : engagementFor(auth.user?.engagements ?? [], named);
    };

    /**
     * @param address a path or a named page
     * @param {?string} part a section of it that is what somebody goes there for: closed to them, the address is no way
     * @returns the address as it was given, or null
     */
    return (address, part = null) => {
        if (typeof address === 'string' ? !/^\/(?!\/)/.test(address) : !address) return null;
        const found = router.resolve(address);
        // An address that was moved is as open as the page it leads to.
        const moved = found.matched.at(-1)?.redirect;
        const page = moved ? router.resolve(moved) : found;
        if (page.name === 'not-found') return null;
        // A figure of companies this reader cannot bring into view is on no page of theirs.
        if (page.name === 'finance' && !canFollow(page.query.companies, auth.companies, auth.mayCombine)) return null;
        if (auth.isFromOutside) return mayFollow(under(page), page) ? address : null;

        return IN_NO_TABLE.includes(page.name) || (isOffered(auth.pageOf(page.name)) && (part === null || opensPart(auth.pageOf(page.name), part))) ? address : null;
    };
}
