import { formatList } from './format.js';
import { asWritten } from './bilingual.js';

/**
 * The companies somebody else's access opens, as this reader may be told them: those they hold
 * themselves by name, and how many there are besides. Empty where there is none at all.
 */
export function companiesHeld({ companies, other_companies: others = 0 }, tn, locale) {
    return formatList([...companies.map(({ name }) => asWritten(name)), ...(others > 0 ? [tn('permissions.otherCompanies', others)] : [])], locale);
}
