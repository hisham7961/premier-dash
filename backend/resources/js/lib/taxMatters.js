/*
 * Where each matter on the owner's list of taxes is read or worked on. One that has no page of its
 * own has none here.
 */

const PAGES = {
    vat: 'legal.taxPosition', gst: 'legal.taxPosition', sales_tax: 'legal.taxPosition',
    corporate_income: 'legal.otherTaxes', digital_services: 'legal.otherTaxes', customs: 'legal.otherTaxes', payroll: 'legal.otherTaxes',
    withholding: 'legal.withholding',
    residency: 'legal.taxStanding', economic_nexus: 'legal.taxStanding', treaties: 'legal.treaties', permanent_establishment: 'legal.presence',
    registration_monitoring: 'legal.thresholds',
    optimization: 'legal.taxAlternatives',
    filing: 'legal.filings',
    payments: 'legal.taxLedger', refunds: 'legal.taxLedger', penalties: 'legal.taxLedger',
};
/** The registers are for whoever may read modelled figures. */
const REGISTERS = { credits: 'credits', losses: 'results', provisions: 'provisions' };

/** @returns {object|null} what a `router-link` takes */
export function pageOfMatter(domain, { mayReadModelled }) {
    if (domain in REGISTERS) return mayReadModelled ? { name: 'legal.taxLedger.register', params: { register: REGISTERS[domain] } } : null;
    if (domain === 'optimization' && !mayReadModelled) return null;

    return domain in PAGES ? { name: PAGES[domain] } : null;
}
