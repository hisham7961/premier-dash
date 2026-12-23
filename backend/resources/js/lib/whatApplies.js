/*
 * What a page says about the answers the rules gave, from the counts the server sends.
 */
import { inLocale } from './bilingual.js';
import { formatDateTime } from './format.js';
import { inOneLine, said } from './legalDuty.js';

/** Every answer but the one a page leads with, in the order that asks for attention first. */
export const OTHER_ANSWERS = ['unknown', 'exempt', 'no'];

export const ANSWER_TONES = { yes: 'info', exempt: 'positive', no: 'neutral', unknown: 'warning' };

/**
 * When a company was last gone through. One nobody has gone through says that, and one whose last
 * time broke off says so beside the last that did not: the counts are from that one.
 */
export function goneThrough(pass, { t, locale }) {
    if (!pass) return t('legal.applies.notYet');

    const last = pass.finished_at ? formatDateTime(pass.finished_at, locale) : null;
    if (['failed', 'refused'].includes(pass.state.code)) {
        return last ? t('legal.applies.brokeOffAfter', { when: last }) : t('legal.applies.brokeOff');
    }

    return last ?? t('legal.applies.goingThrough');
}

/** Nothing is known of a company nobody has gone through to the end, so its noughts are not counts. */
export const isGoneThrough = (pass) => Boolean(pass?.finished_at);

/**
 * The lines of what each activity brings: those with counts and those no approved rule speaks for, by
 * activity and company. What is asked of every business comes after them, and what only asks about an
 * activity nobody confirmed comes last, with what to confirm.
 */
export function linesByActivity({ data, meta }, { t, locale }) {
    const line = (row, places, { what, at, isKnown = true, about = null }) => ({
        ...row.counts,
        id: [at, isKnown, row.legal_entity_id, row.activity_code, places.map(({ id }) => id)].join(':'),
        what,
        at,
        about,
        isKnown,
        research: row.research,
        companyName: inLocale(row.company, 'name', locale),
        where: inOneLine(places.map((place) => inLocale(place, 'name', locale)), locale),
        // The company's duties there, or what the company does where that has to be confirmed or researched.
        to: isKnown && at < 2
            ? { name: 'legal.discovery.duties', query: { entity: row.company.id, jurisdiction_id: places[0].id, activity_code: row.activity_code || undefined } }
            : { name: 'legal.industries', query: { entity: row.company.id } },
    });

    return [
        ...data.filter((row) => row.is_confirmed).map((row) => line(row, [row.place], { what: said(row.activity, locale), at: 0 })),
        ...meta.activities_with_nothing_researched.map((row) => line(row, row.places, { what: said(row.activity, locale), at: 0, isKnown: false })),
        ...data.filter((row) => row.applies_regardless_of_activity).map((row) => line(row, [row.place], { what: t('legal.industries.group.regardless'), at: 1 })),
        ...meta.not_confirmed.map((row) => line(row, [row.place], {
            what: t('legal.applies.notConfirmed'), at: 2, about: t('legal.applies.asksAbout', { activities: inOneLine(row.activities.map((one) => said(one, locale)), locale) }),
        })),
    ].sort((one, other) => one.at - other.at
        || one.what.localeCompare(other.what, locale)
        || one.companyName.localeCompare(other.companyName, locale)
        || Number(other.isKnown) - Number(one.isKnown)
        || one.where.localeCompare(other.where, locale));
}
