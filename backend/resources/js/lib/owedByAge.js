/*
 * What customers owe, by its age, as the finance page is told it: what is not due yet, and what is late with the oldest last. The hue goes from
 * money that is on its way over what should be looked at to what is at risk.
 */
import { isAvailable } from './metric.js';

const AGES = [['current', 'azure', 'finance.ageingCurrent'], ['overdue_1_30', 'amber'], ['overdue_31_60', 'amber'], ['overdue_61_90', 'coral'], ['overdue_90_plus', 'coral']];

/**
 * @param {Record<string, object>|null|undefined} ageing the server's own five amounts
 * @param {(key: string) => string} t
 * @returns {Array<{ key: string, name: string, value: string|null, hue: string }>} one the server could not state has no value
 */
export const agesOf = (ageing, t) => (ageing ? AGES.map(([key, hue, word]) => ({ key, hue, name: t(word ?? `finance.${key}`), value: isAvailable(ageing[key]) ? ageing[key].value : null })) : []);
