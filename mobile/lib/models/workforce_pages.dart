/// The pages of the workforce center by the id the server and both clients know them by, each with its
/// address on the web. They join [pageAddresses], which is held to the server's own table.
library;

const workforceAddresses = <String, String>{
  'workforce.settings': '/workforce/settings',
  'workforce.organisation': '/workforce/organisation',
  'workforce.employees': '/workforce/employees',
  'workforce.employee': '/workforce/employees/:deployment',
  'workforce.people': '/workforce/people',
  'workforce.person': '/workforce/people/:person',
};
