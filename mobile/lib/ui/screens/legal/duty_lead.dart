/// What a duty opens on: how far off its day is over its time so far, and, gripping into that, how it stands and why, with the
/// one thing its reader is asked for.
library;

import 'package:material_ui/material_ui.dart';

import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords, gripped;
import 'compliance_pieces.dart' show LeadWord, RecordName;
import 'duty_evidence.dart';
import 'duty_part.dart';
import 'duty_pieces.dart';
import 'duty_work.dart';
import 'paper_pieces.dart';

/// What this reader is asked for, with what has to be read before it is answered.
typedef _Asked = ({Widget Function(DutyPart on) told, List<RecordAct> acts});

class DutyLead extends DutyPart {
  DutyLead(super.page) : super.of();

  late final _evidence = DutyEvidence(this);
  late final _work = DutyWork(this);

  /// Without accepted evidence a duty is never shown as met, so that is what one waits for.
  bool get asksForEvidence =>
      _isAsked == null &&
      mayWork &&
      !settled &&
      duty['applicability'] == 'yes' &&
      rowsOf(duty['evidence']).isEmpty;

  /// Somebody waits for this reader: to step in, to approve another status, to decide on what was recorded.
  late final _Asked? _isAsked = switch ((_work.asksYou, _work.asksApproval, _evidence.waits)) {
    (final call?, _, _) => (told: (on) => DutyWork(on).called(call), acts: const []),
    (_, final row?, _) => (told: (on) => DutyWork(on).judged(row), acts: const []),
    (_, _, final piece?) => (
      told: (on) => DutyEvidence(on).told(piece, isAsked: true),
      acts: [if (mayWork) _evidence.adds],
    ),
    _ => null,
  };

  /// That nothing is on record yet is said with the button that changes it, and nowhere else.
  late final _Asked _wantsEvidence = (
    told: (on) => on.quiet(w('evidence.none')),
    acts: [_evidence.adds.leading],
  );

  String? get _due => duty['due_on'] as String?;

  List<Widget> get pieces {
    final asked = _isAsked ?? (asksForEvidence ? _wantsEvidence : null);

    return gripped(
      context,
      above: _day,
      below: _due != null
          ? (grip) => _stands(grip, asked)
          : asked != null
          ? (grip) => _asks(grip, asked)
          : missesFirst
          ? _misses
          : null,
    );
  }

  /// Nothing can be said of the day, nothing is asked, and something nobody recorded stands in the way: that is what comes
  /// first then.
  bool get missesFirst =>
      _due == null && _isAsked == null && !asksForEvidence && rowsOf(duty['missing']).isNotEmpty;

  Widget _misses(Cuts? grip) => Tile(
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(w('needed'))),
          MissingLines(rowsOf(duty['missing']), link: linkerOf(context, desk)),
        ],
      ),
    ),
  );

  /// Its name, its day and how far that is, over the time it has run. A duty without a day opens on how it stands.
  Widget _day(Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final due = _due;
        final small = context.type.bodySmall;
        final undated = rowsOf(duty['missing'])
            .where((piece) => piece['stops'] == 'date')
            .map((piece) => saidOf(strings, piece['why']))
            .firstOrNull;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            // A company's name is long, so it has the line to itself.
            RecordName(
              saidOf(strings, duty['title']) ?? '',
              beneath: named(inLanguage(strings, duty['legal_entity'], duty['legal_entity_ar'])),
              about: [
                placeAndPeriod(
                  strings,
                  inLanguage(strings, duty['jurisdiction_name'], duty['jurisdiction_name_ar']),
                  duty['period_key'],
                ),
              ],
            ),
            if (due == null) ...[
              _OneLine(strings('legal.status.${status['status']}')),
              ..._why(context),
              // Why there is no date: the first piece that stops one, in the words of that piece, unless it is told beneath.
              SmallWords([w('noDate'), if (!missesFirst) undated]),
            ] else ...[
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // How far a day is says nothing any more once the duty is met or gone.
                  if (!settled) _OneLine(howFar(strings, daysBetween('${meta['today']}', due))),
                  settled
                      ? _OneLine(formatsOf(context).date(due))
                      : Text(
                          isolated(formatsOf(context).date(due)),
                          style: context.type.titleMedium,
                        ),
                ],
              ),
              ?_time(due),
            ],
            if (grip != null || duty['owner'] == null)
              AboveGrip(
                grip,
                child: ProseText(
                  duty['owner'] == null
                      ? w('work.unheld')
                      : '${w('heldBy')} ${named(duty['owner'])}',
                  style: small,
                ),
              ),
          ],
        );
      },
    ),
  );

  /// From the first day of its period to the day it is due, or to today where that has passed, with what was put on record.
  Widget? _time(String due) {
    final starts = duty['period_start'];
    if (starts is! String) return null;
    final (from, day, now) = (
      DateTime.parse(starts),
      DateTime.parse(due),
      DateTime.parse('${meta['today']}'),
    );
    if (!from.isBefore(day)) return null;
    final isLate = !settled && day.isBefore(now);

    return InHue(
      (hues) => settled ? hues.teal : hues.sky,
      child: LifeLine(
        from: from,
        to: isLate ? now : day,
        starts: isolated(formatsOf(context).date(starts)),
        ends: isLate ? strings('legal.when.today') : w('due'),
        late: isLate ? day : null,
        on: settled || isLate || !now.isBefore(day) || now.isBefore(from) ? null : now,
        happened: [
          for (final piece in rowsOf(duty['evidence']))
            if (piece['occurred_on'] case final String on) DateTime.parse(on),
        ],
      ),
    );
  }

  /// How it stands, why, and since when, on the colour of that; on lime where this reader is asked for something.
  Widget _stands(Cuts? grip, _Asked? asked) {
    final code = status['status'];

    return _Ground(
      grip: grip,
      isSignal: asked != null && code != 'non_compliant',
      hue: switch (code) {
        'non_compliant' => (hues) => hues.coral,
        'at_risk' => (hues) => hues.amber,
        'under_review' => (hues) => hues.sky,
        'compliant' => (hues) => hues.teal,
        _ => null,
      },
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Text(strings('legal.status.$code'), style: context.type.titleLarge),
            ),
            ..._why(context),
            if (asked != null) ..._answer(context, asked),
          ],
        ),
      ),
    );
  }

  Widget _asks(Cuts? grip, _Asked asked) => _Ground(
    grip: grip,
    isSignal: true,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(strings('legal.tower.needsYou'))),
          ..._answer(context, asked),
        ],
      ),
    ),
  );

  List<Widget> _answer(BuildContext context, _Asked asked) => [
    asked.told(DutyOn(context, this)),
    if (asked.acts.isNotEmpty) ActRow(asked.acts),
  ];

  /// Why it reads so: worked out, or judged by somebody in place of that.
  List<Widget> _why(BuildContext context) {
    final override = mapOf(status['override']);

    return [
      ProseText(
        override['state'] == 'in_force'
            ? [
                w('judgedInstead', {
                  'name': named(override['requested_by']),
                  'date': dayOf(override['decided_at']),
                  'reason': quoted(override['reason']),
                }),
                w('wouldBe', {'status': strings('legal.status.${status['worked_out_status']}')}),
                if (override['until'] != null) w('judgedUntil', {'date': dayOf(override['until'])}),
              ].join(' ')
            : saidOf(strings, status['because']) ?? '',
        style: context.type.bodyMedium?.copyWith(color: context.shades.text),
      ),
      if (status['since'] != null)
        ProseText(w('since', {'date': dayOf(status['since'])}), style: context.type.bodySmall),
    ];
  }
}

/// An answer that stays in its line: with larger letters it is as large as that line has room for.
class _OneLine extends StatelessWidget {
  const _OneLine(this.words);

  final String words;

  @override
  Widget build(BuildContext context) => FittedBox(
    fit: BoxFit.scaleDown,
    alignment: AlignmentDirectional.centerStart,
    child: LeadWord(words),
  );
}

/// The ground of what grips into the day: the signal, a whole colour, or the usual one.
class _Ground extends StatelessWidget {
  const _Ground({required this.grip, required this.isSignal, this.hue, required this.child});

  final Cuts? grip;
  final bool isSignal;
  final HueStep Function(Spectrum hues)? hue;
  final Widget child;

  @override
  Widget build(BuildContext context) => isSignal
      ? Tile(rank: Rank.signal, grip: grip, child: child)
      : Tile(grip: grip, block: hue, child: child);
}
