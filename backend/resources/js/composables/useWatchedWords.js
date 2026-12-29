/*
 * One followed thing in words. When it was tried and when it was seen are two days, and both are said where
 * they differ: a site that let nobody in has not been seen, however often it was asked.
 */
import { formatDate, formatDateTime } from '../lib/format.js';
import { inLocale } from '../lib/bilingual.js';
import { said } from '../lib/legalDuty.js';
import { sentencesOf } from '../lib/strategy/words.js';
import { STANDS_TONES } from '../lib/strategy/look.js';
import { useI18n } from '../i18n/index.js';

export function useWatchedWords() {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`strategy.look.item.${key}`, values);
    const at = (value) => (value ? formatDateTime(value, locale.value) : null);

    /** Why it is not looked at, or what became of the last try, or null where it was simply seen. */
    function trouble(item) {
        if (item.stands.code === 'snoozed') return word('restsUntil', { day: formatDate(item.snoozed_until, locale.value) });
        if (item.stands.code === 'paused') return item.paused_because ? word('pausedBecause', { because: item.paused_because }) : null;
        if (item.last.asked_at === null || (item.seen_at !== null && item.last.reason === null && !['cannot', 'stale', 'held'].includes(item.stands.code))) return null;
        const came = said(item.last.reason, locale.value) ?? said(item.last.came_to, locale.value);

        return came === null || item.last.asked_at === item.seen_at ? null : word('tried', { when: at(item.last.asked_at), what: came });
    }

    const seen = (item) => (item.seen_at ? word('seen', { when: at(item.seen_at) }) : word('notSeen'));
    const next = (item) => (item.next_at ? word(Date.parse(item.next_at) <= Date.now() ? 'nextDue' : 'next', { when: at(item.next_at) }) : null);

    const row = (item, { list = false } = {}) => ({
        key: item.id, name: item.name, to: `/strategy/watched/${item.id}`, state: said(item.stands, locale.value), tone: STANDS_TONES[item.stands.code],
        about: item.stands.code === 'suggested'
            ? [said(item.kind, locale.value), ...sentencesOf(item.because, locale.value)]
            : [
                [said(item.kind, locale.value), list ? inLocale(item.list, 'name', locale.value) : null, item.changed_at ? word('changed', { when: at(item.changed_at) }) : null].filter(Boolean).join('. '),
                [seen(item), next(item)].filter(Boolean).join('. '),
                trouble(item) ? { text: trouble(item), tone: ['cannot'].includes(item.stands.code) ? 'danger' : null } : null,
            ],
    });

    /** One followed thing as a lane of `SeenLanes`: when it was seen, when it was due, and what there is to say of it (`tries`: with what became of the last try also where it is only late). */
    const lane = (item, { list = false, tries = false } = {}) => ({
        id: item.id, name: item.name, to: `/strategy/watched/${item.id}`, stand: item.stands.code, item, seen: item.seen_at ? Date.parse(item.seen_at) : null, due: item.next_at ? Date.parse(item.next_at) : null,
        says: [said(item.kind, locale.value), list && item.list ? inLocale(item.list, 'name', locale.value) : null, item.stands.code === 'fresh' ? null : said(item.stands, locale.value), ['suggested', 'snoozed', 'paused', 'stopped'].includes(item.stands.code) ? null : seen(item), item.stands.code === 'stale' && !tries ? null : trouble(item), item.stands.code === 'fresh' ? next(item) : null, item.changed_at ? word('changed', { when: at(item.changed_at) }) : null].filter(Boolean).map((text) => text.replace(/\.$/, '')).join('. '),
    });

    return { row, trouble, seen, next, at, lane };
}
