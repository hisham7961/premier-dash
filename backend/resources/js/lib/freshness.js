/*
 * What the freshness envelope says, as the questions a banner asks it.
 *
 * These lived inline in FreshnessBanners.vue, which no test in this repository can reach: the
 * web suite is node:test over plain modules and mounts no single-file components. So the rule
 * deciding which honesty banner appears sat in the one place nothing could check — and it was
 * wrong. `isStale` asked only `state`, and `state` carries the single most serious fact and
 * nothing else, so a response reading `never_synced` while naming a month-cold `invoices` in
 * `stale_models` drew the never-read banner and said nothing whatsoever about the cold data.
 *
 * The server never files one dataset under two headings: Freshness::overall() sorts each sync
 * step into exactly one of failing / never-read / late, and `state` is only the most serious
 * of the three. Two lists with names in them therefore describe two different datasets, and
 * the reader is owed both sentences.
 *
 * Deliberately mirrors the getters on the Flutter client's Freshness model. The same response
 * must draw the same banners on a handset and in a browser, or the parity is a claim rather
 * than a fact.
 */

/** @param {Record<string, unknown> | null | undefined} freshness */
const names = (freshness, key) => {
    const value = freshness?.[key];

    return Array.isArray(value) ? value : [];
};

export const failingModels = (freshness) => names(freshness, 'failing_models');
export const staleModels = (freshness) => names(freshness, 'stale_models');
export const neverSyncedModels = (freshness) => names(freshness, 'never_synced_models');

export const isDemo = (freshness) => freshness?.demo === true;

export const isFailing = (freshness) =>
    freshness?.state === 'failing' || failingModels(freshness).length > 0;

export const isStale = (freshness) =>
    freshness?.state === 'stale' || staleModels(freshness).length > 0;

/* Matched by neither of the two above, which is how a dashboard whose figures had never been
   measured once drew no banner at all. */
export const isNeverSynced = (freshness) =>
    freshness?.state === 'never_synced' || neverSyncedModels(freshness).length > 0;

/**
 * How many datasets have never been read, when the server named them; `null` when it only
 * said the state. Never written as zero — an unnamed count is not a count of none.
 */
export const neverSyncedCount = (freshness) => {
    const named = neverSyncedModels(freshness);

    return named.length > 0 ? named.length : null;
};

/**
 * Does this response warrant the "older than expected" banner?
 *
 * A named dataset always does. It exists, it was read successfully, and the last success is
 * older than its own cadence allows — a fact about real data that no other banner states, and
 * one the more serious headline above it does not contain.
 *
 * When the server named nothing and only said `stale`, there is no second dataset to speak
 * for, so the banner stands down for failing or never-read: each says more about the same
 * silence, and three vague sentences are worse than one precise one.
 */
export const staleBannerApplies = (freshness) =>
    staleModels(freshness).length > 0 ||
    (freshness?.state === 'stale' && !isFailing(freshness) && !isNeverSynced(freshness));
