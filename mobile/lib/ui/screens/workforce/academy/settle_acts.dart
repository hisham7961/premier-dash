/// Approving and ending an exercise or what has to be known. Both ask first, over the record as it was read.
library;

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../parts/asking.dart';
import 'academy_words.dart';

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    academySay(strings, 'exercises.act.$key', args);

/// What is approved or ended, over what follows from it: the sheet covers the row it was asked from.
String _about(Strings strings, Json one, String key) {
  final name = switch (one['title']) {
    final String title => title,
    final both => wordOf(strings, both) ?? '',
  };

  return [if (name.isNotEmpty) isolated(name), _say(strings, key)].join('\n');
}

/// [where] is `exercises` or `curricula`.
PageAct approveAct(Strings strings, AcademyRepository academy, String where, Json one) => askAct(
  _say(strings, 'approve'),
  title: where == 'exercises'
      ? _say(strings, 'approveTitle')
      : _say(strings, 'approveCurriculumTitle', {
          'title': isolated(wordOf(strings, one['title']) ?? ''),
        }),
  body: where == 'exercises' ? _about(strings, one, 'approveBody') : _say(strings, 'approveBody'),
  about: '$where/${one['id']}',
  asks: () async =>
      (_) => const <FormAsk>[],
  send: (_) => academy.settle(where, one, 'approve'),
  done: _say(strings, 'approved'),
);

PageAct endAct(Strings strings, AcademyRepository academy, String where, Json one) => askAct(
  _say(strings, 'end'),
  title: _say(strings, 'endTitle'),
  body: _about(strings, one, 'endBody'),
  danger: true,
  about: '$where/${one['id']}',
  boxes: const {'say_why': 'why'},
  asks: () async =>
      (_) => [noteAsk('why', _say(strings, 'endWhy'))],
  send: (answers) => academy.settle(where, one, 'end', {'why': answers['why']}),
  done: _say(strings, 'ended'),
);
