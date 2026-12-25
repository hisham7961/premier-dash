/// What the pages of the adviser are said with: its words, the tone of its states, the order of a day.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/officer_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart';
import '../parts/said.dart';
import '../parts/told.dart';

String told(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.cso.officer.$key', args);

/// Whose adviser it is, what is asked of it, and what this reader may open.
class OfficerDesk extends CenterReader {
  const OfficerDesk({required super.auth, required super.filters, required super.subject});

  AdviserRepository get repository => AdviserRepository(subject.desk);

  /// A page of the adviser at the company in view.
  VoidCallback? opens(BuildContext context, String what) =>
      tap(context, '/strategy/officer?entity=${subject.company['id']}&$what');
}

/// The key of a coded value of the server, `{key, text, text_ar}`.
Object? keyOf(Object? coded) => mapOf(coded)['key'];

const _runs = {'open': Signal.info, 'stopped': Signal.warning};
const _mandates = {'proposed': Signal.info, 'in_force': Signal.positive, 'refused': Signal.warning};
const _work = {
  'waits_for_a_yes': Signal.warning,
  'at_work': Signal.info,
  'done': Signal.positive,
  'partly': Signal.warning,
  'refused': Signal.warning,
  'failed': Signal.danger,
};

Widget runChip(BuildContext context, Json run) =>
    StateChip(told(context, 'days.states.${run['state']}'), _runs[run['state']] ?? Signal.none);

Widget _chip(BuildContext context, Object? state, Map<String, Signal> signals) =>
    StateChip(sentence(context, state) ?? '', signals[keyOf(state)] ?? Signal.none);

/// How a mandate stands. One that is still in force while its last day is over says that it is over.
Widget mandateChip(BuildContext context, Json mandate, {Object? standing}) =>
    mandate['day_passed'] == true || standing == 'mandate_ended'
    ? StateChip(told(context, 'stands.mandate_ended'), Signal.warning)
    : _chip(context, mandate['state'], _mandates);

Widget workChip(BuildContext context, Object? state) => _chip(context, state, _work);

/// The work of a day in the order it is read in: what asks for an answer first, then what did not succeed.
/// The last three are only opened by whoever looks for them.
const _groups = {
  'asks': ['waits_for_a_yes'],
  'open': ['failed', 'refused', 'partly'],
  'now': ['at_work'],
  'done': ['done'],
  'next': ['waiting'],
  'nothing': ['nothing'],
  'left': ['left_out'],
};

/// Every state a piece of work can be in, in that order.
final workStates = [for (final states in _groups.values) ...states];

List<({String key, bool isFolded, List<Json> steps})> inGroups(List<Json> steps) => [
  for (final MapEntry(:key, value: states) in _groups.entries)
    if (steps.where((one) => states.contains(keyOf(one['state']))).toList() case final its
        when its.isNotEmpty)
      (key: key, isFolded: const {'next', 'nothing', 'left'}.contains(key), steps: its),
];

/// Entries of a list in the order they came, those under one sentence together.
List<({Object? says, List<Json> items})> bySentence(Iterable<Json> items) {
  final groups = <Object?, ({Object? says, List<Json> items})>{};
  for (final one in items) {
    groups.putIfAbsent(keyOf(one['says']), () => (says: one['says'], items: [])).items.add(one);
  }

  return groups.values.toList();
}

/// Who did it and when. Null where nobody has yet.
String? doneBy(BuildContext context, Object? who, Object? at) => who is String && at is String
    ? told(context, 'mandate.decided', {
        'who': isolated(who),
        'when': isolated(moment(context, at)!),
      })
    : null;

/// Short lines under one another, each behind a dot.
class Dotted extends StatelessWidget {
  const Dotted(this.lines, {super.key});

  final List<String> lines;

  @override
  Widget build(BuildContext context) {
    final style = Theme.of(context).textTheme.bodyMedium;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 5,
      children: [
        for (final line in lines)
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ExcludeSemantics(child: Text('•  ', style: style)),
              Expanded(child: ProseText(line, style: style)),
            ],
          ),
      ],
    );
  }
}

/// The names of several things, in the words of the server.
List<String> namesOf(BuildContext context, Iterable<Json> all) => [
  for (final one in all) ?sentenceOf(Strings.of(context), one['name']),
];
