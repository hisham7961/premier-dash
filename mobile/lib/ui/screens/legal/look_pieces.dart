/// What a look at one subject came to: its row in the list, and one look in full.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../core/money.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/looks.dart';

import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'duty_pieces.dart';
import 'paper_pieces.dart';

/// "Every week, last on 22 Dec 2026, next on 26 Dec 2026".
String turnOf(BuildContext context, Json row) {
  final strings = Strings.of(context);
  final last = mapOrNull(row['last']);
  String day(Object? on) => isolated(formatsOf(context).date(on as String?));

  return together(strings, [
    saidOf(strings, row['cadence']),
    if (last != null) strings('legal.monitoring.lastOn', {'date': day(last['started_at'])}),
    if (row['next_on'] case final next?) strings('legal.monitoring.nextOn', {'date': day(next)}),
  ]);
}

/// What one look came to, in a few lines.
///
/// "Nothing found" is said only of a look that finished. What it could not see is said beside what
/// it found, because the two must never read alike.
class LookResult extends StatelessWidget {
  const LookResult(this.look, {super.key, this.brief = false, this.isNewSaid = false});

  final Json look;

  /// All of what stands around it is new and that is said once over it, so no line repeats it.
  final bool isNewSaid;

  /// The findings and the gaps are listed in full elsewhere.
  final bool brief;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    final withheld = (look['findings_withheld'] as num?)?.toInt() ?? 0;
    final gaps = gapsOf(look).length;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        if (isUnfinished(look))
          NewsMark(saidOf(strings, look['state']) ?? '', news: News.critical)
        else if (lookState(look) == 'running')
          NewsMark(saidOf(strings, look['state']) ?? ''),
        if (!brief)
          for (final finding in rowsOf(look['findings'])) ...[
            _Counted(finding, isNewSaid: isNewSaid),
            for (final said in saidOfEach(strings, finding)) ProseText(said, style: small),
          ],
        if (isOneSentence(look)) ProseText(emptyHanded(strings, look), style: small),
        if (withheld > 0)
          ProseText(strings.plural('legal.monitoring.withheld', withheld), style: small),
        if (!brief && gaps > 0)
          NewsMark(strings.plural('legal.monitoring.couldNotSee', gaps), news: News.watch),
      ],
    );
  }
}

/// What was found in a few words, with how many at the end of the line and under it how many of them are new.
class _Counted extends StatelessWidget {
  const _Counted(this.finding, {required this.isNewSaid});

  final Json finding;
  final bool isNewSaid;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    final fresh = (finding['how_many_new'] as num?)?.toInt() ?? 0;
    final news = switch (fresh) {
      0 => null,
      _ when isWhollyNew(finding) => isNewSaid ? null : strings('legal.monitoring.allNew'),
      _ => strings('legal.monitoring.newOfThem', {'new': formatsOf(context).count(fresh)}),
    };

    return MergeSemantics(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.baseline,
        textBaseline: TextBaseline.alphabetic,
        spacing: Space.three,
        children: [
          Expanded(
            child: ProseText(
              [saidOf(strings, finding['what']) ?? '', ?news].join('\n'),
              style: small,
            ),
          ),
          Text(
            formatsOf(context).count((finding['how_many'] as num?)?.toInt() ?? 0),
            style: context.type.labelMedium?.copyWith(color: context.shades.text),
          ),
        ],
      ),
    );
  }
}

/// One look: what it found and where to read it, what it could not see, and who was told.
///
/// A notice written, an attempt to deliver it and a delivery confirmed are three counts, because one
/// of them is not proof of the next.
class LookInFull extends StatelessWidget {
  const LookInFull(
    this.look, {
    super.key,
    required this.desk,
    required this.name,
    this.about,
    this.before = const [],
  });

  final Json look;
  final Desk desk;

  /// What was looked at, and whose it is.
  final String name;
  final String? about;

  /// The looks before it, the latest first, for the course of what was found.
  final List<Json> before;

  List<Json> get _gaps => gapsOf(look);

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      if (Gripping.isFor(context))
        Gripping(above: (grip) => _found(context, grip), below: (grip) => _second(context, grip))
      else ...[
        _found(context, null),
        _second(context, null),
      ],
      if (_gaps.isNotEmpty) _told(context, null),
      _about(context),
    ],
  );

  Widget _second(BuildContext context, Cuts? grip) =>
      _gaps.isEmpty ? _told(context, grip) : _missed(context, grip);

  Widget _found(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final why = saidOf(strings, look['why']);
    final found = foundBy(look);
    final withheld = (look['findings_withheld'] as num?)?.toInt() ?? 0;

    return Tile(
      title: isolated(name),
      about: about,
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final heading = Semantics(
            header: true,
            child: Text(strings('legal.monitoring.whatItFound'), style: context.type.bodySmall),
          );

          return InHue(
            (hues) => found > 0 ? hues.amber : hues.teal,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                if (found > 0 && !isOneSentence(look))
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    spacing: Space.three,
                    children: [
                      Figure(counted(found), kind: MetricKind.count, size: FigureSize.lead),
                      Expanded(
                        child: Padding(
                          padding: const EdgeInsets.only(bottom: Space.two),
                          child: heading,
                        ),
                      ),
                    ],
                  )
                else
                  heading,
                if (isUnfinished(look))
                  Text(saidOf(strings, look['state']) ?? '', style: FigureSize.high.words(context))
                else if (isOneSentence(look))
                  Text(emptyHanded(strings, look), style: FigureSize.high.words(context)),
                if (why != null) ProseText(why, style: context.type.bodyLarge),
                if (before.length > 1) _course(context),
                for (final finding in rowsOf(look['findings'])) _finding(context, finding),
                if (withheld > 0) ProseText(strings.plural('legal.monitoring.withheld', withheld)),
                if (grip != null) const SizedBox(height: Space.six),
              ],
            ),
          );
        },
      ),
    );
  }

  /// One finding by its count, open on what it is about.
  Widget _finding(BuildContext context, Json finding) {
    final strings = Strings.of(context);
    final open = switch (finding['link']) {
      final String link => linkerOf(context, desk)(link),
      _ => null,
    };

    return RowTouch(
      onTap: open,
      padding: const EdgeInsets.symmetric(vertical: Space.one),
      child: Row(
        spacing: Space.three,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                ProseText(findingLine(strings, finding), style: context.type.titleMedium),
                for (final said in saidOfEach(strings, finding))
                  ProseText(said, style: context.type.bodySmall),
                if (mapOf(finding['company'])['name'] case final company?)
                  Text(named(company), style: context.type.bodySmall),
              ],
            ),
          ),
          if (open != null) Icon(Signs.onward, size: 18, color: context.shades.text2),
        ],
      ),
    );
  }

  /// How much each look found, the last one at the end.
  Widget _course(BuildContext context) {
    final strings = Strings.of(context);
    final looks = [look, ...before].take(24).toList().reversed;
    String day(Json one) => isolated(formatsOf(context).date(one['started_at'] as String?));
    // A look that did not come to its end and has nothing to show found nothing that anybody could count.
    int? found(Json one) => isUnfinished(one) && foundBy(one) == 0 ? null : foundBy(one);

    return Course(
      [
        for (final one in looks)
          Plot(day(one), found(one) == null ? null : Decimal.tryParse(found(one)!)),
      ],
      says: [
        for (final one in looks)
          '${day(one)}: '
              '${found(one) == null ? strings('metric.unavailable') : formatsOf(context).count(found(one))}',
      ].join(strings.isArabic ? '، ' : ', '),
      high: 52,
      isDated: true,
    );
  }

  Widget _missed(BuildContext context, Cuts? grip) => Tile(
    block: (hues) => hues.amber,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Semantics(
              header: true,
              child: Headline(Strings.of(context)('legal.monitoring.whatItMissed')),
            ),
          ),
          for (final gap in _gaps)
            ProseText(gapLine(Strings.of(context), gap), style: context.type.titleSmall),
        ],
      ),
    ),
  );

  Widget _told(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final told = mapOf(look['told']);
    final isTold = ((told['notices'] as num?) ?? 0) > 0;

    return Tile(
      block: isTold ? (hues) => hues.orchid : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Semantics(
                header: true,
                child: Headline(strings('legal.monitoring.whoWasTold')),
              ),
            ),
            if (!isTold)
              ProseText(strings('legal.monitoring.nobodyTold'))
            else
              Pairs([
                for (final name in const ['people', 'notices', 'attempts', 'receipts'])
                  (
                    strings('legal.monitoring.$name'),
                    Figure(
                      counted(told[name] as num?),
                      kind: MetricKind.count,
                      size: FigureSize.head,
                    ),
                  ),
              ]),
          ],
        ),
      ),
    );
  }

  Widget _about(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      title: strings('legal.monitoring.about'),
      child: Pairs([
        (
          strings('legal.monitoring.started'),
          isolated(formatsOf(context).dateTime(look['started_at'] as String?)),
        ),
        (strings('legal.monitoring.why'), saidOf(strings, look['cause']) ?? ''),
        (strings('legal.monitoring.state'), saidOf(strings, look['state']) ?? ''),
        (strings('legal.monitoring.companies'), booksRead(strings, look)),
        // Only a look at the law can put a changed text to a model.
        if (mapOf(look['subject'])['code'] == 'regulatory_changes')
          (strings('legal.monitoring.research'), saidOf(strings, look['research']) ?? ''),
      ]),
    );
  }
}
