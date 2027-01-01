/// What the guardians found, drawn: since when each of it is open, and the gravest that nobody has.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../parts/asked_acts.dart';
import '../parts/lights.dart';
import '../parts/said.dart';
import 'guard_words.dart';

/// Whether it still stands there as open: nobody took it yet, or somebody works on it.
bool isLive(Json one) => one['state'] == 'open' || one['state'] == 'taken';

/// The gravest that nobody has; of equally grave ones the one that has been open longest.
Json? gravestOfNobody(List<Json> incidents) =>
    ([
          for (final one in incidents)
            if (one['state'] == 'open' && one['holder'] == null) one,
        ]..sort((one, other) {
          final grave =
              severities.indexOf('${one['severity']}') - severities.indexOf('${other['severity']}');

          return grave != 0 ? grave : '${one['opened_at']}'.compareTo('${other['opened_at']}');
        }))
        .firstOrNull;

/// The day of a moment as the business counts it, for its place on the scale.
DateTime? _dayOf(BuildContext context, Object? moment) =>
    DateTime.tryParse(formatsOf(context).dayOn(moment));

/// A lane for each guardian that found something, and in it a strand for each of what it found: from the day it opened to
/// the day it was found last, thicker the graver it is. A touch on a lane leaves that guardian's alone. Days run from left
/// to right in both languages.
class OpenLanes extends StatelessWidget {
  const OpenLanes(this.incidents, {super.key, required this.onlyOf, this.grip});

  final List<Json> incidents;

  /// Narrows the list to one guardian. Null where it is narrowed to one already.
  final void Function(String guardian)? onlyOf;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final quiet = context.type.bodySmall;
    final formats = formatsOf(context);
    final lanes = <String, List<Json>>{};
    for (final one in incidents) {
      if (_dayOf(context, one['opened_at']) != null) (lanes['${one['guardian']}'] ??= []).add(one);
    }
    if (lanes.isEmpty) return const SizedBox.shrink();
    String oldest(List<Json> lane) =>
        lane.map((one) => '${one['opened_at']}').reduce((a, b) => a.compareTo(b) < 0 ? a : b);
    final first = oldest(lanes.values.expand((lane) => lane).toList());
    final from = _dayOf(context, first)!;
    final today = _dayOf(context, DateTime.now().toUtc().toIso8601String())!;
    final days = math.max(1, today.difference(from).inDays);
    double at(DateTime day) => (day.difference(from).inDays / days).clamp(0, 1).toDouble();
    final strands = {
      for (final MapEntry(:key, value: lane) in lanes.entries)
        key: [
          for (final one in lane)
            _Strand(
              at(_dayOf(context, one['opened_at'])!),
              at(_dayOf(context, one['last_seen_at']) ?? _dayOf(context, one['opened_at'])!),
              hueOfGravity(one['severity'], context.hues)!.hue,
              isGrave: one['severity'] == 'critical',
              isOpen: isLive(one),
            ),
        ]..sort((a, b) => a.from.compareTo(b.from)),
    };
    final isGoneSince = strands.values.any((lane) => lane.any((one) => one.isOpen && one.to < 1));
    final grave = [
      for (final severity in severities)
        if (incidents.any((one) => one['severity'] == severity)) severity,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        for (final MapEntry(key: guardian, value: lane) in lanes.entries)
          _lane(
            context,
            guardian,
            lane,
            strands[guardian]!,
            since: say(context, lane.length == 1 ? 'incidents.sinceDay' : 'incidents.oldestSince', {
              'day': isolated(formats.dayInList(oldest(lane))),
            }),
          ),
        ExcludeSemantics(
          child: Directionality(
            textDirection: TextDirection.ltr,
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  formats.dayInList(first),
                  style: quiet,
                  textDirection: Directionality.of(context),
                ),
                Text(say(context, 'incidents.today'), style: context.type.labelLarge),
              ],
            ),
          ),
        ),
        const SizedBox(height: Space.one),
        Wrap(
          spacing: Space.four,
          runSpacing: Space.one,
          children: [
            for (final severity in grave)
              Row(
                mainAxisSize: MainAxisSize.min,
                spacing: Space.two,
                children: [
                  ExcludeSemantics(
                    child: PointLight(hueOfGravity(severity, context.hues), size: Space.two),
                  ),
                  Text(gravity(context, severity), style: quiet),
                ],
              ),
          ],
        ),
        AboveGrip(
          grip,
          child: Text(
            say(context, 'incidents.${isGoneSince ? 'strandSince' : 'strand'}'),
            style: quiet,
          ),
        ),
      ],
    );
  }

  Widget _lane(
    BuildContext context,
    String guardian,
    List<Json> lane,
    List<_Strand> strands, {
    required String since,
  }) {
    final press = onlyOf;
    final name = sentence(context, lane.first['guardian_name']) ?? '';

    return Semantics(
      button: press != null,
      label: '$name: ${sayMany(context, 'incidents.counted', lane.length)}, $since',
      excludeSemantics: true,
      onTap: press == null ? null : () => press(guardian),
      child: InkWell(
        onTap: press == null ? null : () => press(guardian),
        borderRadius: BorderRadius.circular(Corner.mark),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.one),
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 40),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                NameAndFigure(
                  least: 0,
                  way: Directionality.of(context),
                  children: [
                    Text.rich(
                      TextSpan(
                        text: name,
                        children: [
                          TextSpan(
                            text: '  ${isolated(countOf(context, lane.length))}',
                            style: context.type.titleMedium,
                          ),
                        ],
                      ),
                      style: context.type.bodyMedium,
                    ),
                    Text(since, style: context.type.bodySmall),
                  ],
                ),
                Column(spacing: _gap, children: [for (final one in strands) one]),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

const _gap = 3.0;

/// One incident along its days, its places from nought to one: whole while it was found, a thin line since then.
class _Strand extends StatelessWidget {
  const _Strand(this.from, this.to, this.hue, {required this.isGrave, required this.isOpen});

  final double from;
  final double to;
  final Color hue;
  final bool isGrave;
  final bool isOpen;

  static const _parts = 1000;

  @override
  Widget build(BuildContext context) {
    // One day is a point, and a point has to be seen.
    final long = math.max(((to - from) * _parts).round(), 14);
    final before = math.min((from * _parts).round(), _parts - long);
    final after = _parts - before - long;

    return Directionality(
      textDirection: TextDirection.ltr,
      child: SizedBox(
        height: isGrave ? Space.two : _gap,
        child: Row(
          children: [
            if (before > 0) Spacer(flex: before),
            Expanded(
              flex: long,
              child: DecoratedBox(decoration: bead(context, hue), child: const SizedBox.expand()),
            ),
            if (after > 0)
              Expanded(
                flex: after,
                child: isOpen
                    ? Divider(height: 1, thickness: 1, color: hue.withValues(alpha: 0.55))
                    : const SizedBox.shrink(),
              ),
          ],
        ),
      ),
    );
  }
}

/// The gravest that nobody has, with what was found and since when. It is taken here by whoever may take it: the sheet
/// names it, says how sure it is, and only then sends what the page of the incident sends.
class NobodyHas extends StatelessWidget {
  const NobodyHas(this.one, {super.key, required this.desk, this.grip});

  final Json one;
  final GuardDesk desk;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final open = desk.tap(context, '/strategy/incidents/${one['id']}');
    final said = sentence(context, one['said']);
    final facts = formatsOf(context).facts([
      gravity(context, '${one['severity']}'),
      say(context, 'incidents.sinceDay', {
        'day': isolated(dayOf(context, one['opened_at']) ?? notKnown(context)),
      }),
    ]);
    final raised = switch (dayOf(context, one['escalated_at'])) {
      final day? => say(context, 'incident.escalated', {'day': isolated(day)}),
      null => null,
    };

    return Tile(
      rank: desk.mayPrepare ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(say(context, 'incidents.nobody'), about: facts)),
            LargeSentence(
              isolated(sentence(context, one['title']) ?? notKnown(context)),
              style: context.type.titleLarge,
            ),
            if (said != null) ProseText(said),
            quietly(context, [
              sentence(context, one['guardian_name']),
              '${say(context, 'incident.urgency')}: '
                  '${sentence(context, one['urgency_said']) ?? notKnown(context)}',
            ]),
            if (raised != null) Text(raised, style: context.type.bodySmall),
            if (open != null && desk.mayPrepare)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(say(context, 'incidents.read'), onPressed: open),
              ),
            AboveGrip(
              grip,
              child: Align(
                alignment: AlignmentDirectional.centerStart,
                child: desk.mayPrepare
                    ? Act(
                        say(context, 'incident.take'),
                        kind: ActKind.main,
                        onPressed: () => _take(context).form!(context),
                      )
                    : open == null
                    ? const SizedBox.shrink()
                    : Act(say(context, 'incidents.read'), after: Signs.onward, onPressed: open),
              ),
            ),
          ],
        ),
      ),
    );
  }

  PageAct _take(BuildContext context) => askAct(
    say(context, 'incident.take'),
    record: sentence(context, one['title']),
    body: sentence(context, one['said']),
    head: [ConfidenceNote(mapOf(one['confidence']))],
    follows: say(context, 'incidents.takeFollows'),
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => desk.repository.onIncident((shareOf(one['id']) ?? 0).toInt(), 'take'),
    done: say(context, 'incident.taken'),
  );
}
