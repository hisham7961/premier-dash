/*
 * What there is to say about how far the figures of a page can be trusted, driven by meta.freshness:
 *
 *  - demo:         generated figures, not the business's data. Permanent, never dismissible.
 *  - never_synced: a data set has never been read from Odoo at all. The figures resting on it
 *                  are absent, not zero, and that is a different sentence from "stale".
 *  - failing:      a data set did not synchronise, so figures may be incomplete.
 *  - switched_off: somebody switched the account off, and its figures stand as they were last read.
 *  - stale:        the last successful synchronisation is older than its own cadence allows.
 *
 * None of these is ever hidden to make the dashboard look calmer: quietly serving a zero for a dataset nobody has read is a
 * lie, and so is an old figure served as a new one. The two that take figures away or leave them incomplete are `grave` and
 * stand over the page. The others change what a figure is and not whether it is right: they are a word in the command bar that
 * is always in sight, with the sentence behind it.
 *
 * Which of them a response earns, and of which account, is decided in lib/freshness.js.
 */
import { computed } from 'vue';
import { asWritten } from '../lib/bilingual.js';
import { formatDateTime, formatAge } from '../lib/format.js';
import { bannersOf, failingModels, neverSyncedCount } from '../lib/freshness.js';
import { useI18n } from '../i18n/index.js';

const LOOKS = {
    demo: { title: 'demo' },
    never_synced: { title: 'neverSynced', grave: true },
    failing: { title: 'failing', grave: true },
    switched_off: { title: 'switchedOff' },
    stale: { title: 'stale' },
};

/**
 * @param {() => ?object} freshness
 * @param {() => boolean} demoMode of the whole installation
 * @returns {import('vue').ComputedRef<Array<{key: string, kind: string, grave: boolean, title: string, body: string}>>}
 */
export function useFreshnessNotes(freshness, demoMode) {
    const { t, tn, locale } = useI18n();

    const when = (envelope) =>
        envelope?.data_as_of
            ? `${formatDateTime(envelope.data_as_of, locale.value)} (${formatAge(envelope.age_seconds, tn)})`
            : t('freshness.never');

    /* The count is only stated when the server named the datasets. `never_synced` with no names
       at all means nothing has been read whatsoever, which is a different sentence from "two of
       them" and must not be written as "0 data sets". */
    function neverSyncedBody(envelope, account) {
        const count = neverSyncedCount(envelope);

        // Beside another account the figures are not blank: they are without what this one holds.
        if (account !== null) {
            return count === null ? t('freshness.neverSyncedOfBodyAll') : tn('freshness.neverSyncedOfBody', count);
        }

        return count === null ? t('freshness.neverSyncedBodyAll') : tn('freshness.neverSyncedBody', count);
    }

    function body({ kind, account, envelope }) {
        switch (kind) {
            case 'demo':
                return t(account === null ? 'freshness.demoBody' : 'freshness.demoOfBody');
            case 'never_synced':
                return neverSyncedBody(envelope, account);
            case 'failing':
                return tn('freshness.failingBody', failingModels(envelope).length);
            case 'switched_off':
                return t('freshness.switchedOffBody', { when: when(envelope) });
            default:
                return t(account === null ? 'freshness.staleBody' : 'freshness.staleOfBody', { when: when(envelope) });
        }
    }

    return computed(() => bannersOf(freshness(), Boolean(demoMode())).map((banner) => {
        const { title, grave = false } = LOOKS[banner.kind];
        const what = t(`freshness.${title}`);

        return {
            key: `${banner.kind}:${banner.account ?? ''}`,
            kind: banner.kind,
            grave,
            title: banner.account ? t('freshness.ofAccount', { what, account: asWritten(banner.account) }) : what,
            body: body(banner),
        };
    }));
}
