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
  'strategy.settings': '/strategy/settings',
  'strategy.guard': '/strategy/guardians',
  'strategy.guardian': '/strategy/guardians/:guardian',
  'strategy.incidents': '/strategy/incidents',
  'strategy.incident': '/strategy/incidents/:incident',
  'strategy.remedies': '/strategy/remediation',
  'strategy.forecasts': '/strategy/forecasts',
};
