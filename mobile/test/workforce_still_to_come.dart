/// Pages of the workforce center that the web has and this app has not yet. Written by `tools/v5/phone_waits.py`.
/// None is left when the center is finished.
library;

const workforceStillToCome = <String>{
  'workforce',
  'workforce.tower',
  'workforce.tower.count',
  'workforce.day',
  'workforce.schedules',
  'workforce.schedules.item',
  'workforce.work',
  'workforce.work.item',
  'workforce.ask',
  'workforce.projects',
  'workforce.projects.item',
  'workforce.results',
  'workforce.results.item',
  'workforce.mine',
  'workforce.performance',
  'workforce.performance.item',
  'workforce.performance.advice',
  'workforce.models',
  'workforce.costs',
  'workforce.costs.budgets',
  'workforce.costs.lines',
  'workforce.costs.load',
  'workforce.quality',
  'workforce.quality.item',
  'workforce.quality.reviews',
  'workforce.quality.rules',
  'workforce.approvals',
  'workforce.approvals.one',
  'workforce.governance',
  'workforce.health',
  'workforce.emergency',
  'workforce.trail',
};

/// Pages this app has and the table of the server names not yet, while the pieces of the center are joined one
/// after another. Nobody can open one of them before it does. A page that has arrived there and still stands
/// here fails `reader_pages_test.dart`.
const workforceAheadOfTheServer = <String>{};
