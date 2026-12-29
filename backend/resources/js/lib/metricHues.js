/** The hue of the matter each group of figures is of: sold and earned, money, people, goods, what goes out, what is under way. */
const MATTERS = { sales: 'violet', profit: 'violet', stores: 'violet', subscriptions: 'violet', subscribers: 'orchid', customers: 'orchid', products: 'amber', quantity: 'amber', inventory: 'amber', purchasing: 'coral', advertising: 'coral', finance: 'violet', gateways: 'azure', bank: 'azure', logistics: 'teal', parcels: 'teal' };
const MONEY_IN = /^(collection|settled|payment|average_payment|cash)/;

/** The hue one figure alone is drawn in, or null for one that is of no matter in particular. */
export function hueOfMetric(definition) {
    if (definition?.group === 'finance') return MONEY_IN.test(definition.id) ? 'azure' : 'violet';

    return MATTERS[definition?.group] ?? null;
}
