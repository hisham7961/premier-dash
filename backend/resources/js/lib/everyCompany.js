/*
 * A list read over every company its reader may open, and not over the chosen one alone.
 *
 * It is asked at another address than one company's list, answers with the company on every line, and
 * counts for each company apart. Nothing here adds one company's figure to another's.
 */
import { inLocale } from './bilingual.js';

/** What stands in the address and in place of a company's number: `?entity=all`. */
export const EVERY = 'all';

/** What a page is narrowed by. One company has one legal form, so there is no form to choose there. */
export const followedOver = (follows, several) => (several ? follows : follows.filter((part) => part !== 'form'));

/** The company a line is of, by the name the reader's language has for it. */
export const companyOf = (row, locale) => inLocale(row, 'legal_entity', locale);

/** Opening a line under its own company. In a list of one company the address names none. */
export const underItsCompany = (row, every) => (every ? { entity: row.legal_entity_id } : undefined);

/** The columns of a list, with the company after the first where the list is of several. */
export const withCompany = (columns, every, label) => (every ? [columns[0], { key: 'company', label }, ...columns.slice(1)] : columns);
