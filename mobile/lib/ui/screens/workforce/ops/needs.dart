/// One thing that needs somebody, wherever the pages of the tower tell it: what it is, why, whose, how long it has been so,
/// and the one act it asks for. The act is said to whoever hears the row, and written where it is the first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../closed_office.dart' show listOfActs;
import '../gov/gov_words.dart' show requestCalled;
import '../parts/states.dart';
import '../parts/who.dart';
import 'ops_words.dart';

typedef Need = ({String title, String? why, Somebody? who, String whose, String act, String? to});

typedef _Told = ({
  String title,
  String? why,

  /// How it stands, where [why] is a sentence that does not say it.
  String? state,
  Somebody? who,
  Object? since,
  String act,
  String? to,
});

Need _need(BuildContext context, Object? asOf, _Told told) {
  final strings = Strings.of(context);
  final who = told.who;

  return (
    title: told.title,
    why: told.why,
    who: who,
    whose: together(strings, [
      if (who != null) isolated(who.name(strings)),
      if (told.state case final state?) who == null ? state : amidLine(state),
      ?sinceSaid(context, told.since, asOf, isAfter: who != null || told.state != null),
    ]),
    act: told.act,
    to: told.to,
  );
}

/// Reads [row] of the list behind the number [key].
Need needOf(BuildContext context, Strings strings, String key, Json row, Object? asOf) {
  String why(String name) => opsPhone(strings, 'why.$name');
  // The state says what it is waiting for where no sentence of its own does.
  String stands(StateOf of, Object? state, [String? why]) =>
      [stateWord(strings, of, state), ?why].join('. ');

  switch (key.split('.').first) {
    case 'approvals':
      return _need(context, asOf, (
        title: isolated(requestCalled(strings, row)),
        why: why('forYou'),
        state: null,
        who: Somebody.from(row['asked_by']),
        since: row['asked_at'],
        act: 'approvals',
        to: '/workforce/approvals/${row['id']}',
      ));
    case 'schedules':
      final isProposed = row['state'] == 'proposed';
      final last = mapOrNull(row['last']);
      final own = heldBy(strings, row) ?? saidIn(strings, last?['why']);
      final state = standsAs(row);
      return _need(context, asOf, (
        title: scheduleCalled(strings, row),
        why: own ?? (isProposed ? why('proposed') : stands(StateOf.schedule, state)),
        state: own == null ? null : stateWord(strings, StateOf.schedule, state),
        who: Somebody.from(row['who']),
        since: isProposed ? null : last?['at'],
        act: !listOfActs(row).contains('turn_on')
            ? 'missed'
            : isProposed
            ? 'turnOn'
            : 'again',
        to: '/workforce/schedules/${row['id']}',
      ));
    case 'quality' || 'projects':
      final isLook = key.startsWith('quality');
      final title = saidIn(strings, row['title']);
      return _need(context, asOf, (
        title: title == null ? opsSay(strings, 'list.closedLook') : isolated(title),
        why: isLook
            ? why('look')
            : stands(
                StateOf.project,
                row['state'],
                why(switch (key) {
                  'projects.late' => 'late',
                  'projects.stuck' => 'project',
                  _ => 'decide',
                }),
              ),
        state: null,
        who: null,
        since: row['at'],
        act: isLook
            ? 'quality'
            : key == 'projects.to_decide'
            ? 'decide'
            : 'held',
        to: row['to'] as String?,
      ));
    default:
      final title = row['title'] as String?;
      final own = inLanguage(strings, mapOf(row['why'])['text'], mapOf(row['why'])['text_ar']);
      return _need(context, asOf, (
        title: title == null ? opsSay(strings, 'list.closed') : isolated(title),
        why:
            own ??
            stands(StateOf.order, row['stage'], switch (key) {
              'work.late' => why('late'),
              'work.failed_today' => why('failed'),
              'work.at_risk' => why('soon'),
              _ => null,
            }),
        state: own == null ? null : stateWord(strings, StateOf.order, row['stage']),
        who: Somebody.from(row['who']),
        since: row['since'],
        act: switch (row['stage']) {
          'needs_answer' => 'answer',
          'needs_approval' => 'approval',
          'failed' => 'failed',
          _ => key == 'work.stuck' ? 'held' : 'late',
        },
        to: title == null ? null : row['to'] as String?,
      ));
  }
}

/// A row of what needs somebody: their face, what it is, why, and since when.
class NeedRow extends StatelessWidget {
  const NeedRow(
    this.count,
    this.row, {
    super.key,
    required this.asOf,
    required this.tap,
    this.isWhyTold = false,
  });

  /// `work.stuck`.
  final String count;
  final Json row;
  final Object? asOf;
  final Tap tap;

  /// Why it waits stands in the row above it already.
  final bool isWhyTold;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final it = needOf(context, strings, count, row, asOf);
    final open = tap(it.to);

    return Semantics(
      hint: open == null ? null : opsPhone(strings, 'act.${it.act}'),
      child: EntryRow(
        name: it.title,
        about: [if (!isWhyTold) ?it.why, if (it.whose.isNotEmpty) it.whose].join('\n'),
        lead: switch (it.who) {
          final who? => WhoFace(who, size: 38, isMarked: false),
          null => SignMark(count.startsWith('schedules') ? Signs.calendar : Signs.layers),
        },
        onTap: open,
      ),
    );
  }
}
