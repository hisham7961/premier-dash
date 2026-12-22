/*
 * The places a law belongs to, as a menu offers them: "Dubai (United Arab Emirates)" where a place
 * is part of another.
 */
import { inLanguage } from './legalRisk.js';

export function placeName(place, locale) {
    const name = inLanguage(locale, place.name, place.name_ar);
    const within = place.parent ? inLanguage(locale, place.parent.name, place.parent.name_ar) : null;

    return within ? `${name} (${within})` : name;
}

/** @param {Array<object>|undefined} places rows of `/legal/jurisdictions` */
export const placeOptions = (places, locale) => (places ?? [])
    .map((place) => ({ value: place.id, label: placeName(place, locale) }))
    .sort((a, b) => a.label.localeCompare(b.label, locale));
