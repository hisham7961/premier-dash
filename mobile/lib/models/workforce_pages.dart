/// The pages of the workforce center by the id the server and both clients know them by, each with its
/// address on the web. They join [pageAddresses], which is held to the server's own table.
library;

const workforceAddresses = <String, String>{
  'workforce.studio': '/workforce/studio',
  'workforce.studio.new': '/workforce/studio/new',
  'workforce.studio.templates': '/workforce/studio/templates',
  'workforce.studio.template': '/workforce/studio/templates/:template',
  'workforce.studio.version': '/workforce/studio/versions/:version',
  'workforce.studio.preview': '/workforce/studio/versions/:version/preview',
  'workforce.studio.compare': '/workforce/studio/versions/:version/compare',
  'workforce.skills': '/workforce/skills',
  'workforce.skillReviews': '/workforce/skills/review',
  'workforce.skill': '/workforce/skills/:skill',
  'workforce.memory': '/workforce/memory',
  'workforce.memoryItem': '/workforce/memory/:knowledge',
  'workforce.preferences': '/workforce/preferences',
  'workforce.publicKnowledge': '/workforce/public-knowledge',
  'workforce.settings': '/workforce/settings',
  'workforce.organisation': '/workforce/organisation',
  'workforce.employees': '/workforce/employees',
  'workforce.employee': '/workforce/employees/:deployment',
  'workforce.people': '/workforce/people',
  'workforce.person': '/workforce/people/:person',
};
