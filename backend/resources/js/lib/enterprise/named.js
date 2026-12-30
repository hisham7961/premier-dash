/** What is the company's on a page of one company: the page says whose it is, and a name on a picture does not say it again. */
export function withoutCompany(text, company) {
    if (!text || !company) return text;
    for (const own of [company.name_ar, company.name]) for (const comma of ['، ', ', ']) if (own && text.includes(`${comma}${own}${comma}`)) return text.replace(`${comma}${own}${comma}`, comma);
    for (const own of [company.name_ar, company.name]) for (const comma of ['، ', ', ']) if (own && text.startsWith(`${own}${comma}`)) return text.slice(own.length + comma.length);

    return text;
}

/** A long name by its first words, where the whole of it stands just above: a sentence about three of them is then still a sentence. */
export function shortName(name, most = 32) {
    if (!name || name.length <= most) return name;
    const at = name.lastIndexOf(' ', most);

    return `${name.slice(0, at > most / 2 ? at : most).replace(/[،,;:.]+$/, '')}…`;
}

/** A name as it was given, in its own direction: “Shop 1” stays so within an Arabic sentence. */
export const named = (name) => (name ? `\u2068${name}\u2069` : '');
