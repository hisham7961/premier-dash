/// The pages of the strategic center by the id the server and both clients know them by, each with its
/// address on the web. They join [pageAddresses], which is held to the server's own table.
library;

const strategyAddresses = <String, String>{
  'strategy.onboarding': '/strategy/onboarding',
  'strategy.knowledge': '/strategy/knowledge',
  'strategy.assets': '/strategy/assets',
  'strategy.brands': '/strategy/brands',
  'strategy.brand': '/strategy/brands/:brand',
  'strategy.settings': '/strategy/settings',
};
