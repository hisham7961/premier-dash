/*
 * The places a law belongs to, as a menu offers them: "Dubai (United Arab Emirates)" where a place
 * is part of another.
 */
import { inLanguage } from './legalRisk.js';

/** @param {object} place a row of `/legal/jurisdictions`, or one of the places a study or a plan names */
export function placeName(place, locale) {
    const name = inLanguage(locale, place.name, place.name_ar);
    const within = place.parent ? inLanguage(locale, place.parent.name, place.parent.name_ar) : inLanguage(locale, place.within, place.within_ar);

    return within ? `${name} (${within})` : name;
}

/** @param {Array<object>|undefined} places rows of `/legal/jurisdictions` */
export const placeOptions = (places, locale) => (places ?? [])
    .map((place) => ({ value: place.id, label: placeName(place, locale) }))
    .sort((a, b) => a.label.localeCompare(b.label, locale));

/**
 * The places a law on file reaches first, and the rest saying that none does.
 *
 * @param {Array<object>|undefined} places `places` of `/legal/expansion-choices`
 * @param {(name: string) => string} unread words for a place nobody has reviewed the rules of
 */
export const placesByCoverage = (places, locale, unread) => (places ?? [])
    .map((place) => ({ value: place.id, covered: place.is_covered, label: place.is_covered ? placeName(place, locale) : unread(placeName(place, locale)) }))
    .sort((a, b) => Number(b.covered) - Number(a.covered) || a.label.localeCompare(b.label, locale));
