/// What was chosen against the incidents, drawn: the one that waits, and the others each on its own way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/lights.dart';
import '../parts/said.dart';
import '../parts/standing_of.dart';
import 'guard_words.dart';

const _steps = ['waiting', 'approved', 'underway', 'done', 'measured'];

/// Whether it still goes on: a yes is awaited, it is worked on, or its result is.
bool goesOn(Json one) => const {'waiting', 'approved', 'underway', 'done'}.contains(one['state']);

/// Whether its day went by before anybody approved it or began. The server calls late only what is under way.
bool _hasGone(BuildContext context, Json one) =>
    const {'waiting', 'approved'}.contains(one['state']) &&
    one['due_on'] != null &&
    '${one['due_on']}'.compareTo(
          formatsOf(context).dayOn(DateTime.now().toUtc().toIso8601String()),
        ) <
        0;

/// The one that wants somebody: of those that wait for a yes the one with the earliest day, and where none waits the one
/// that is late.
Json? firstRemedy(List<Json> remedies) {
  Json? soonest(bool Function(Json one) which) =>
      (remedies.where(which).toList()..sort((one, other) {
            final day = '${one['due_on'] ?? '9999'}'.compareTo('${other['due_on'] ?? '9999'}');

            return day != 0 ? day : (shareOf(one['id']) ?? 0).compareTo(shareOf(other['id']) ?? 0);
          }))
          .firstOrNull;

  return soonest((one) => one['state'] == 'waiting') ?? soonest((one) => one['is_late'] == true);
}

/// The day that comes next for it, or the last one it had. Null for what was never chosen and for what was refused or
/// dropped: it is due on no day any more.
String? nextOfRemedy(BuildContext context, Json one) {
  String on(String key, Object? day) =>
      say(context, 'remedies.$key', {'day': isolated(dayOf(context, day) ?? '')});

  if (mapOrNull(one['result'])?['measured_at'] case final day?) return on('measured', day);
  if (one['done_on'] != null) {
    return one['measure_on'] == null
        ? say(context, 'work.notMeasured')
        : on('measureOn', one['measure_on']);
  }
  if (const {'refused', 'dropped', 'offered'}.contains(one['state'])) return null;
  if (one['due_on'] == null) return say(context, 'remedies.noDay');

  return on(
    one['is_late'] == true
        ? 'lateSince'
        : _hasGone(context, one)
        ? 'dayGone'
        : 'due',
    one['due_on'],
  );
}

/// Who does it. That nobody does is said while it goes on, and of nothing that is over.
String? _holderOf(BuildContext context, Json one) => switch (mapOrNull(one['holder'])) {
  final holder? => '${say(context, 'remedies.holder')}: ${isolated('${holder['name']}')}',
  null => goesOn(one) ? say(context, 'incidents.nobody') : null,
};

/// The one that wants somebody, with its day large. What waits is answered where the request lies, by whoever may approve
/// it; everybody else reads the incident it is against.
class RemedyWaits extends StatelessWidget {
  const RemedyWaits(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final GuardDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final waits = one['state'] == 'waiting';
    final request = waits && desk.mayApprove && one['approval_id'] != null
        ? desk.tap(context, '/strategy/decisions/requests/${one['approval_id']}')
        : null;
    final incident = desk.tap(context, '/strategy/incidents/${one['incident_id']}');
    final isYours = request != null || (!waits && desk.mayPrepare);

    return Tile(
      rank: isYours ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                waits ? sentence(context, one['state_said']) ?? '' : say(context, 'work.late'),
              ),
            ),
            LargeSentence(
              isolated(sentence(context, one['name']) ?? notKnown(context)),
              style: context.type.titleLarge,
            ),
            ProseText(isolated(sentence(context, mapOf(one['incident'])['title']) ?? '')),
            if (nextOfRemedy(context, one) case final day?)
              LargeSentence(day, style: FigureSize.high.words(context)),
            quietly(context, [
              if (one['asked_by'] case final name?)
                say(context, 'remedies.askedBy', {'name': isolated('$name')}),
              _holderOf(context, one),
              // Of one that is late its head says only that.
              if (!waits) sentence(context, one['state_said']),
              sentence(context, one['waits_for']),
            ]),
            if (request != null && incident != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(say(context, 'remedies.read'), onPressed: incident),
              ),
            AboveGrip(
              grip,
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: (request ?? incident) == null
                    ? const SizedBox.shrink()
                    : Act(
                        say(context, request != null ? 'remedies.answer' : 'remedies.read'),
                        kind: isYours ? ActKind.main : ActKind.usual,
                        after: request == null ? Signs.onward : null,
                        onPressed: request ?? incident,
                      ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// One remedy: what is done, against what, how far it came on its way, and its next day. One that needs no approval
/// begins at the work. One that is over, or was never chosen, says how it ended instead.
class RemedyRow extends StatelessWidget {
  const RemedyRow(
    this.one, {
    super.key,
    required this.desk,
    this.isStateSaid = false,
    this.isAgainstSaid = false,
  });

  final Json one;
  final GuardDesk desk;

  /// The list is narrowed to one state, which its pick names.
  final bool isStateSaid;

  /// What it is against stands over it, for all that are against the same.
  final bool isAgainstSaid;

  @override
  Widget build(BuildContext context) {
    final open = desk.tap(context, '/strategy/incidents/${one['incident_id']}');
    final outcome = mapOrNull(one['result']);
    final steps = one['needs_approval'] == false ? _steps.skip(2).toList() : _steps;
    final isLate = one['is_late'] == true;
    final next = nextOfRemedy(context, one);
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return EntryRow(
      name: isolated(sentence(context, one['name']) ?? notKnown(context)),
      about: isAgainstSaid
          ? null
          : isolated(sentence(context, mapOf(one['incident'])['title']) ?? notKnown(context)),
      state: isLate
          ? NewsMark(say(context, 'work.late'), news: News.critical)
          : outcome != null
          ? NewsMark(
              sentence(context, outcome['outcome_said']) ?? '',
              news: switch (outcome['outcome']) {
                'reached' => News.good,
                'missed' => News.watch,
                'worse' => News.critical,
                _ => News.calm,
              },
            )
          : goesOn(one) || isStateSaid
          ? null
          : NewsMark(sentence(context, one['state_said']) ?? ''),
      beneath: next == null && one['holder'] == null && one['waits_for'] == null
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (goesOn(one)) ...[
                  StageBar(
                    steps: [for (final step in steps) say(context, 'work.steps.$step')],
                    at: steps.indexOf('${one['state']}'),
                    isNamedAbove: true,
                  ),
                  NameAndFigure(
                    least: 0,
                    way: Directionality.of(context),
                    children: [
                      Text(
                        sentence(context, one['state_said']) ?? '',
                        style: context.type.bodyMedium,
                      ),
                      Text(
                        next ?? '',
                        style: isLate ? context.type.labelLarge : context.type.bodyMedium,
                      ),
                    ],
                  ),
                ] else if (next != null)
                  Text(next, style: quiet),
                if (_holderOf(context, one) case final holder?) Text(holder, style: quiet),
                if (sentence(context, one['waits_for']) case final waits?)
                  ProseText(waits, style: quiet),
              ],
            ),
      goesOn: open != null,
      onTap: open,
    );
  }
}
