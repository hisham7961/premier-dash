/*
 * Everything this reader's session put in the client, cleared in one place.
 *
 * `forceSignOut()` used to name the stores to clear by hand — one line, `useTerminologyStore()
 * .reset()` — beneath a comment promising that "anything else this reader's session put in a
 * store goes with them". It did not. A store written after that line opted out of the reset by
 * existing, silently, and two had:
 *
 *  - `ui.askSubject` held the previous reader's invoice number and customer name, and the
 *    assistant panel re-mounted with it as its heading the moment the next reader signed in on
 *    the same tab (the server re-resolves the subject from scratch and refuses it, so nothing
 *    crossed but the caption — but the caption is a customer's name);
 *  - `filters` held the previous reader's period, currency and company selection, and the next
 *    reader's first screens were read under a scope they did not choose.
 *
 * Sign-out is a single-page navigation here — `TopBar` pushes `/login`, there is no reload —
 * so nothing else resets Pinia between one reader and the next.
 *
 * Two mechanisms, because the client has two kinds of state:
 *
 *  1. A Pinia plugin sees every store the moment it is first used, so a store added later is
 *     covered by having been written, not by being remembered here.
 *  2. `registerReaderScopedReset()` for state that is not in Pinia at all — the metric
 *     dictionary is a module-global cache behind `useMetricDictionary.js`, and a Pinia-only
 *     plugin would never touch it.
 *
 * A store that must survive sign-out says so with `readerScoped: false` in its options; the
 * default is that it does not. The default is the safe direction: forgetting to mark a store
 * loses a preference, where forgetting the other way shows one reader another's work.
 */

/** Every store instance Pinia has created, in creation order. */
const stores = new Set();

/** Resets for state outside Pinia. */
const external = new Set();

/**
 * The Pinia plugin. Install it on the app's pinia instance in `app.js`.
 *
 * @param {{store: object, options: object}} context
 */
export function readerScopedPlugin({ store, options }) {
    if (options?.readerScoped === false) return;
    stores.add(store);
}

/**
 * Register a reset for state Pinia does not hold.
 *
 * @param {() => void} reset
 * @returns {() => void} a function that unregisters it again
 */
export function registerReaderScopedReset(reset) {
    external.add(reset);

    return () => external.delete(reset);
}

/**
 * Put every reader-scoped store back to the state a reader who has never signed in would see.
 *
 * A store with its own `reset()` action gets that — `terminology` has to drop a watcher and
 * bump an epoch so a reply already in flight cannot land, and `filters` has to clear what it
 * wrote to `sessionStorage` or `$reset()` would read the previous reader's selection straight
 * back out of it. Everything else gets Pinia's own `$reset()`.
 */
export function resetReaderScopedStores() {
    for (const store of stores) {
        if (typeof store.reset === 'function') store.reset();
        else store.$reset();
    }

    for (const reset of external) reset();
}

/** For tests: forget the stores of a pinia instance that has been thrown away. */
export function forgetReaderScopedStores() {
    stores.clear();
}
