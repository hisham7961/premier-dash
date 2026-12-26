/// Pages of the workforce center that the web has and this app has not yet. Written by `tools/v5/phone_waits.py`.
/// None is left when the center is finished.
library;

const workforceStillToCome = <String>{
  'workforce',
  'workforce.office',
  'workforce.rooms',
  'workforce.rooms.arrange',
  'workforce.rooms.versions',
  'workforce.tower',
  'workforce.tower.count',
  'workforce.day',
  'workforce.schedules',
  'workforce.schedules.item',
  'workforce.employee.look',
  'workforce.look',
  'workforce.academy',
  'workforce.academyEmployee',
  'workforce.trial',
  'workforce.materials',
  'workforce.material',
  'workforce.exercises',
  'workforce.feedback',
  'workforce.lessons',
  'workforce.lesson',
  'workforce.health',
};

/// Pages this app has and the table of the server names not yet, while the pieces of the center are joined one
/// after another. Nobody can open one of them before it does. A page that has arrived there and still stands
/// here fails `reader_pages_test.dart`.
const workforceAheadOfTheServer = <String>{};
