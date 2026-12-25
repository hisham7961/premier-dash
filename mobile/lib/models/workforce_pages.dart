/// The pages of the workforce center by the id the server and both clients know them by, each with its
/// address on the web. They join [pageAddresses], which is held to the server's own table.
library;

const workforceAddresses = <String, String>{
  'workforce.costs': '/workforce/costs',
  'workforce.costs.budgets': '/workforce/costs/budgets',
  'workforce.costs.lines': '/workforce/costs/lines',
  'workforce.costs.load': '/workforce/costs/load',
  'workforce.quality': '/workforce/quality',
  'workforce.quality.reviews': '/workforce/quality/reviews',
  'workforce.quality.item': '/workforce/quality/reviews/:review',
  'workforce.quality.rules': '/workforce/quality/rules',
  'workforce.performance': '/workforce/performance',
  'workforce.performance.advice': '/workforce/performance/advice',
  'workforce.performance.item': '/workforce/performance/:deployment',
  'workforce.models': '/workforce/models',
  'workforce.approvals': '/workforce/approvals',
  'workforce.approvals.one': '/workforce/approvals/:approval',
  'workforce.governance': '/workforce/governance',
  'workforce.emergency': '/workforce/emergency',
  'workforce.trail': '/workforce/trail',
  'workforce.settings': '/workforce/settings',
  'workforce.organisation': '/workforce/organisation',
  'workforce.employees': '/workforce/employees',
  'workforce.employee': '/workforce/employees/:deployment',
  'workforce.people': '/workforce/people',
  'workforce.person': '/workforce/people/:person',
};
