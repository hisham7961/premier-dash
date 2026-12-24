/* Markets: where the company sells and could sell, what is missing there, going in, and who could help. */
const at = (id, to, key, place, component) => ({ id: `strategy.${id}`, to: `/strategy/${to}`, key, ...place, of: 'company', takes: [], component });

export default [
    at('expansion', 'expansion', 'expansion', { group: 'market' }, () => import('../../../pages/strategy/markets/ExpansionPage.vue')),
    at('entry', 'expansion/:entry(\\d+)', 'entry', { within: 'strategy.expansion' }, () => import('../../../pages/strategy/markets/EntryPage.vue')),
    at('markets', 'markets', 'markets', { group: 'market' }, () => import('../../../pages/strategy/markets/MarketsPage.vue')),
    at('market', 'markets/:market(\\d+)', 'market', { within: 'strategy.markets' }, () => import('../../../pages/strategy/markets/MarketPage.vue')),
    at('gaps', 'gaps', 'gaps', { group: 'market' }, () => import('../../../pages/strategy/markets/GapsPage.vue')),
    at('partners', 'partners', 'partners', { group: 'opportunities' }, () => import('../../../pages/strategy/markets/PartnersPage.vue')),
    at('partner', 'partners/:party(\\d+)', 'partner', { within: 'strategy.partners' }, () => import('../../../pages/strategy/markets/PartnerPage.vue')),
];
