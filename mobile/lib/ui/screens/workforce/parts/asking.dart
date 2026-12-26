/// What is asked before something is done: whom it is about, why, and for a pause or a stop what it means.
///
/// Where the server wants a password it is asked for by the app itself, once and before the act is sent
/// again (`ApiClient.onReauth`), so no sheet has a field for one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../strategy/parts/asked_acts.dart' show askAct;
import 'who.dart';

export '../../strategy/parts/asked_acts.dart'
    show
        PutAway,
        askAct,
        askedIn,
        askedOver,
        doneOrReadAgain,
        keepTyped,
        noteAsk,
        pressAct,
        typedBefore,
        newlyTyped;

/// The one field of a reason, kept with what was done for whoever looks it up later.
FormAsk reasonAsk(Strings strings, {bool required = true}) => FormAsk.words(
  'reason',
  strings('workforce.parts.stop.reason'),
  hint: strings('workforce.parts.stop.reasonHint'),
  required: required,
  lines: 2,
);

/// What was written as a reason, or null.
String? reasonIn(Json answers) => switch ('${answers['reason'] ?? ''}'.trim()) {
  '' => null,
  final words => words,
};

/// Somebody to choose, by [valueOf] what is sent: the name, and beneath it what they are and do.
List<(String, String, String?)> whoChoices(
  Strings strings,
  Iterable<Json> people, {
  String Function(Json one)? valueOf,
}) => [
  for (final one in people)
    if (Somebody.from(one) case final who?)
      (valueOf?.call(one) ?? '${one['id']}', isolated(who.name(strings)), who.about(strings)),
];

/// What a pause or a stop takes in: one piece of work, an employee, a department or an office.
enum HoldOf { work, employee, department, office }

/// Pausing or stopping something: what that means for it is said first, and it takes a reason.
PageAct holdAct(
  Strings strings,
  HoldOf of, {
  required String name,
  required bool isPause,
  required Future<void> Function(String reason) send,
  required String done,
}) {
  final way = isPause ? 'pause' : 'stop';
  String t(String key, [Map<String, Object?>? args]) => strings('workforce.parts.stop.$key', args);

  return askAct(
    t(way),
    title: t('${way}Title.${of.name}', {'name': isolated(name)}),
    body: t('${way}Body.${of.name}'),
    danger: !isPause,
    goesOn: true,
    asks: () async =>
        (_) => [reasonAsk(strings)],
    send: (answers) => send(reasonIn(answers)!),
    done: done,
  );
}

/// A line under a heading that says something is left out, old or not known, in the quiet ink.
class QuietLine extends StatelessWidget {
  const QuietLine(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) =>
      ProseText(words, style: Theme.of(context).textTheme.bodySmall);
}
