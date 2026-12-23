/** A record's own words in the reader's language, or in the one it has: `inLocale(row, 'name', 'ar')`. */
export const inLocale = (row, key, locale) => (locale === 'ar' ? row?.[`${key}_ar`] : null) || row?.[key] || null;

/** A name inside a sentence of ours, which keeps the direction it is written in. */
export const asWritten = (name) => (name ? `\u2068${name}\u2069` : '');

/** Somebody in a list of people. Where two have one name, the server sends what each signs in with. */
export const calledApart = ({ name, sign_in: signIn }) => (signIn ? `${name} (${signIn})` : name);
