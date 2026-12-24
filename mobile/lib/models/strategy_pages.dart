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
  'strategy.research': '/strategy/research',
  'strategy.run': '/strategy/research/runs/:run',
  'strategy.finds': '/strategy/finds',
  'strategy.find': '/strategy/finds/:find',
  'strategy.watchlists': '/strategy/watchlists',
  'strategy.watchlist': '/strategy/watchlists/:watchlist',
  'strategy.watched': '/strategy/watched/:item',
  'strategy.coverage': '/strategy/coverage',
  'strategy.exclusions': '/strategy/exclusions',
<<<<<<< HEAD
  'strategy.warRoom': '/strategy/war-room',
  'strategy.boardSession': '/strategy/war-room/:session',
  'strategy.decisions': '/strategy/decisions',
  'strategy.request': '/strategy/decisions/requests/:request',
  'strategy.decision': '/strategy/decisions/:decision',
  'strategy.accountability': '/strategy/accountability',
=======
  'strategy.presence': '/strategy/presence',
  'strategy.presenceSite': '/strategy/presence/:site',
  'strategy.channels': '/strategy/channels',
  'strategy.reputation': '/strategy/reputation',
  'strategy.brandScore': '/strategy/brand-score',
  'strategy.presenceAdvice': '/strategy/presence-advice',
  'strategy.rivals': '/strategy/competitors',
  'strategy.rival': '/strategy/competitors/:party',
  'strategy.rivalsCompare': '/strategy/comparisons',
  'strategy.rivalsChanges': '/strategy/changes',
>>>>>>> wt/int
  'strategy.settings': '/strategy/settings',
};
