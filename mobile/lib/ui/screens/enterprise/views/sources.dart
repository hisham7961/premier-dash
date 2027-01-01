/// What an answer rests on: each source with how it stands, for which days, when it was last heard and what is
/// missing, and the one line over a page that opens on all of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/enterprise_view.dart';
import '../../../../models/papers.dart' show amidLine;
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' show nameOf;
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import 'figures.dart';
import 'view_scope.dart';

String daysSaid(Formats formats, Days days) => formats.range(days.start, days.end) ?? '';

class SourceRow extends StatelessWidget {
  const SourceRow(this.source, {super.key});

  final Covered source;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (from, to) = (source.from ?? source.to, source.to ?? source.from);

    return RowTile(
      title: source.name.of(strings),
      company: whoseIs(context, source),
      chips: [coveredChip(strings, source.state)],
      lines: [
        if (from != null && to != null)
          groundSay(strings, 'covers', {'days': daysSaid(formats, (start: from, end: to))}),
        if (source.seenAt case final at?)
          groundSay(strings, 'seenAt', {'at': isolated(formats.dateTime(at))}),
        // Only where somebody knows what the whole is.
        if (source.share case final share?)
          groundSay(strings, 'shareOfAll', {
            'share': valueSaid(
              strings,
              share,
              const Metric(state: MetricState.ok, meta: {'unit': 'percent'}),
            ),
          }),
        source.why?.of(strings),
      ],
    );
  }
}

const _states = {
  'ready': Signal.positive,
  'partial': Signal.warning,
  'stale': Signal.warning,
  'empty': Signal.none,
  'withheld': Signal.none,
  'unavailable': Signal.none,
};

StateChip answerChip(Strings strings, String state) => StateChip(
  _states.containsKey(state)
      ? groundSay(strings, 'state.$state')
      : phoneSay(strings, 'unknownState'),
  _states[state] ?? Signal.none,
);

/// Whether everything is there, up to when, and what is not. Behind it every source, what the answer does not know,
/// whose it leaves out and how it was worked out.
class CoverageLine extends StatelessWidget {
  const CoverageLine(this.told, {super.key, this.isAsked = true});

  /// Off where no piece over it says what the page answers.
  final bool isAsked;

  final ViewAnswer told;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;
    // One that never told anything is not something this rests on.
    final there = told.coverage.where((one) => one.state != 'unavailable').length;
    final weak =
        told.coverage.where((one) => carries[one.state] != 'good').length +
        told.leftOut.length +
        told.gaps.length;
    final about = told.view.about?.of(strings);
    final restsOn = [
      if (there > 0) strings.plural('enterprise.ground.restsOn', there),
      if (told.asOf case final at?)
        groundSay(strings, 'asOf', {'at': isolated(formats.dateTime(at))}),
      if (weak > 0) strings.plural('enterprise.ground.toKnow', weak),
    ];
    // What the page answers stands with its name in the line that opens, or where nothing else would stand there.
    final isAbout = !isAsked || restsOn.isEmpty;
    Widget head(String key) => Padding(
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 4),
      child: Semantics(
        header: true,
        child: Text(groundSay(strings, key), style: Theme.of(context).textTheme.labelLarge),
      ),
    );
    Widget line(String words) => Padding(
      padding: const EdgeInsets.fromLTRB(16, 2, 16, 4),
      child: ProseText(words, style: small),
    );

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Folded(
        title: _states.containsKey(told.state)
            ? groundSay(strings, 'state.${told.state}')
            : phoneSay(strings, 'unknownState'),
        flush: true,
        subtitle: Padding(
          padding: const EdgeInsets.only(top: 4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 4,
            children: [
              if (isAbout && about != null) ProseText(about, style: small),
              if (restsOn.isNotEmpty)
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 6,
                  children: [
                    if (weak > 0) const ToneMark('watch'),
                    Expanded(
                      child: ProseText(
                        restsOn.indexed
                            .map((one) => one.$1 == 0 ? one.$2 : amidLine(one.$2))
                            .join(strings.isArabic ? '، ' : ', '),
                        style: small,
                      ),
                    ),
                  ],
                ),
            ],
          ),
        ),
        children: [
          if (!isAbout && about != null) line(about),
          // A figure without its days and its tax is not a figure.
          line(
            [
              if (told.view.isOfDays)
                if (told.days case final days?) daysSaid(formats, days),
              if (told.against case final days? when told.againstIs != null)
                strings
                    .or('enterprise.ground.against.${told.againstIs}Days', '{days}')
                    .replaceAll('{days}', daysSaid(formats, days)),
              strings.or('enterprise.ground.tax.${told.taxBasis}', ''),
              told.currency == null
                  ? groundSay(strings, 'eachItsOwn')
                  : groundSay(strings, 'inCurrency', {'currency': isolated(told.currency!)}),
            ].where((words) => words.isNotEmpty).join(groundSay(strings, 'apart')),
          ),
          // One line under what it all rests on; the rows after it are held apart by their own room.
          if (told.coverage.isNotEmpty) const Divider(),
          for (final source in told.coverage) SourceRow(source),
          if (told.gaps.isNotEmpty) ...[
            const SizedBox(height: Space.three),
            head('gaps'),
            for (final gap in told.gaps) line(gap.of(strings)),
          ],
          if (told.leftOut.isNotEmpty) ...[
            const SizedBox(height: Space.three),
            head('leftOut'),
            for (final one in told.leftOut)
              line(
                '${isolated(nameOf(strings, one) ?? '')}: ${Told.from(one['says'])?.of(strings) ?? ''}',
              ),
          ],
          if (told.method?.of(strings) case final method?) ...[
            const SizedBox(height: Space.three),
            head('method'),
            line(method),
          ],
          const SizedBox(height: 8),
        ],
      ),
    );
  }
}
