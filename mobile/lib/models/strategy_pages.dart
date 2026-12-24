/// The pages of the strategic center by the id the server and both clients know them by, each with its
/// address on the web. They join [pageAddresses], which is held to the server's own table.
library;

const strategyAddresses = <String, String>{
  'strategy.onboarding': '/strategy/onboarding',
  'strategy.knowledge': '/strategy/knowledge',
  'strategy.assets': '/strategy/assets',
  'strategy.brands': '/strategy/brands',
  'strategy.brand': '/strategy/brands/:brand',
  'strategy.budget': '/strategy/budget',
  'strategy.sources': '/strategy/sources',
  'strategy.site': '/strategy/sources/sites/:host',
  'strategy.readPage': '/strategy/sources/pages/:page',
  'strategy.opportunities': '/strategy/pipeline',
  'strategy.opportunity': '/strategy/pipeline/:opportunity',
  'strategy.papers': '/strategy/papers',
  'strategy.paper': '/strategy/papers/:paper',
  'strategy.expansion': '/strategy/expansion',
  'strategy.entry': '/strategy/expansion/:entry',
  'strategy.markets': '/strategy/markets',
  'strategy.market': '/strategy/markets/:market',
  'strategy.gaps': '/strategy/gaps',
  'strategy.partners': '/strategy/partners',
  'strategy.partner': '/strategy/partners/:party',
  'strategy.settings': '/strategy/settings',
};
