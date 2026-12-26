/// The pages of the connectivity center by the id the server and both clients know them by, each with its
/// address on the web. They join [pageAddresses], which is held to the server's own table.
library;

const enterpriseAddresses = <String, String>{
  'enterprise': '/enterprise',
  'enterprise.integrations': '/enterprise/integrations',
  'enterprise.files': '/enterprise/integrations/files',
  'enterprise.file': '/enterprise/integrations/files/:id',
  'enterprise.data': '/enterprise/data',
  'enterprise.marketing': '/enterprise/marketing',
  'enterprise.commerce': '/enterprise/commerce',
  'enterprise.treasury': '/enterprise/treasury',
  'enterprise.supply': '/enterprise/supply',
  'enterprise.technology': '/enterprise/technology',
  'enterprise.excellence': '/enterprise/excellence',
  'enterprise.events': '/enterprise/events',
  'enterprise.event': '/enterprise/events/:event',
  'enterprise.follows': '/enterprise/events/follows',
  'enterprise.messages': '/enterprise/messages',
  'enterprise.matches': '/enterprise/matches',
  'enterprise.match': '/enterprise/matches/:match',
  'enterprise.thing': '/enterprise/things/:thing',
  'enterprise.cases': '/enterprise/cases',
  'enterprise.case': '/enterprise/cases/:case',
  'enterprise.tolerances': '/enterprise/cases/tolerances',
  'enterprise.money': '/enterprise/money',
  'enterprise.money.way': '/enterprise/money/:kind/:origin/:key',
  'enterprise.questions': '/enterprise/questions',
  'enterprise.conflict': '/enterprise/questions/conflicts/:conflict',
  'enterprise.authority': '/enterprise/authority',
  'enterprise.settings': '/enterprise/settings',
};
