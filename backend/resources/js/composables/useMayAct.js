/*
 * Whether this reader has any right in this part of the house beyond looking at it.
 *
 * Lime says "this waits for you" (`lib/signal.js`). Whoever may only look at a center has nothing that waits for them there, so a piece
 * that would stand on lime keeps its words and stands on graphite. A step that wants one right among several is still asked for by the
 * page itself, with `onSignal(can(…))`.
 *
 *     sayWhoMayAct();                 App.vue, once
 *     itIsTheirs();                   a page of the reader's own work: what waits there waits for them, whatever rights they hold
 *     const may = useMayAct();        layout/Tile, NeedsYou and Register, and whatever lays lime by itself; true where nobody said anything
 */
import { computed, inject, provide, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '../stores/auth.js';
import { centerOf } from '../lib/centerOf.js';

const MAY_ACT = Symbol('may.act');

/** The families of rights a center is worked with. One that knows no act at all leaves the pages as they are. */
const WORKED_WITH = {
    legal: ['legal', 'tax'], strategy: ['strategy'], workforce: ['workforce'], enterprise: ['enterprise'], finance: ['finance', 'books'],
    stock: ['inventory', 'products'], plans: ['finance', 'targets', 'inventory'],
};
const ONLY_LOOKS = /\.(view|use)(_|$)/;

/**
 * @param {string[]} permissions what the reader holds
 * @param {string} center by `lib/centerOf.js`
 */
export function mayActIn(permissions, center) {
    const families = WORKED_WITH[center];

    return families === undefined || permissions.some((one) => families.includes(one.split('.')[0]) && !ONLY_LOOKS.test(one));
}

export function sayWhoMayAct() {
    const [auth, route] = [useAuthStore(), useRoute()];
    // Somebody from outside is asked for what their engagement wants, whatever right it is called by.
    const held = computed(() => [...auth.permissions, ...Object.entries(auth.user?.entity_permissions ?? {}).filter(([, of]) => of.length > 0).map(([one]) => one)]);
    provide(MAY_ACT, computed(() => auth.isOwner || auth.isFromOutside || mayActIn(held.value, centerOf(route.path))));
}

export const itIsTheirs = () => provide(MAY_ACT, ref(true));
export const useMayAct = () => inject(MAY_ACT, ref(true));
