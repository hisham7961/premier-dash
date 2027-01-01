/// What an answer rests on: each source with how it stands, for which days, when it was last heard and what is
/// missing, and the one line over a page that opens on all of it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/enterprise_view.dart';
import '../../../../models/papers.dart' show amidLine, nameOf;
import '../../../../models/metric.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart';
import '../hub/event_days.dart' show usualOf;
import 'figures.dart';
import 'table.dart' show newsOfTone;
import 'view_scope.dart';

String daysSaid(Formats formats, Days days) => formats.range(days.start, days.end) ?? '';

/// The sources of an answer as one list: what most of them agree on is said once over them, those that lack something
/// come first, and a row says its name, up to when it was heard and what sets it apart.
///
/// The same source told for orders and for payouts with the same words is one row: nothing in it would tell the two
/// apart.
class SourcesTold extends StatelessWidget {
  const SourcesTold(this.sources, {super.key});

  final List<Covered> sources;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final seen = <String>{};
    final rows = [
      for (final one in sources)
        if (seen.add(
          [
            one.company,
            one.name.of(strings),
            one.state,
            one.from,
            one.to,
            one.seenAt,
            one.share,
            one.why?.of(strings),
          ].join('|'),
        ))
          one,
    ];
    bool isWeak(Covered one) => carries[one.state] != 'good';
    final weak = rows.where(isWeak).toList();
    final well = [
      for (final one in rows)
        if (!isWeak(one)) one,
    ];
    final usualState = usualOf([for (final one in well) one.state]);
    final usualDays = usualOf([for (final one in well) ?_covers(strings, formats, one)]);
    // Only where the days said once for most of them say where those begin.
    final usualFrom = usualDays == null
        ? null
        : well.firstWhere((one) => _covers(strings, formats, one) == usualDays).from;
    final ends = {for (final one in rows) _heard(formats, one)};
    // None of them tells of days, and all were heard at the same moment.
    final isOnlyHeard =
        rows.length > 1 &&
        ends.length == 1 &&
        ends.single != null &&
        rows.every((one) => one.from == null && one.to == null);
    // A word for what is as it should be stands once, and only where there is more than one it is true of.
    final once = [
      if (usualState != null) _stateSaid(strings, usualState),
      ?usualDays,
      if (isOnlyHeard) groundSay(strings, 'seenAt', {'at': ends.single}),
    ];
    final isEndSaid = ends.length == 1 && (usualDays != null || isOnlyHeard);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in weak) _row(context, one, null, null, usualFrom, isEndSaid: false),
        if (once.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: ProseText(
              once.indexed
                  .map((one) => one.$1 == 0 ? one.$2 : amidLine(one.$2))
                  .join(strings.isArabic ? '، ' : ', '),
              style: context.type.bodySmall,
            ),
          ),
        for (final one in well)
          _row(context, one, usualState, usualDays, usualFrom, isEndSaid: isEndSaid),
      ],
    );
  }

  Widget _row(
    BuildContext context,
    Covered one,
    String? usualState,
    String? usualDays,
    String? usualFrom, {
    required bool isEndSaid,
  }) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final isWeak = carries[one.state] != 'good';

    return EntryRow(
      name: one.name.of(strings),
      state: isWeak
          ? NewsMark(_stateSaid(strings, one.state), news: newsOfTone(carries[one.state]))
          : null,
      about: switch ([
        ?whoseIs(context, one),
        if (!isWeak && one.state != usualState) _stateSaid(strings, one.state),
        if (_covers(strings, formats, one) case final days?
            // Where it begins with most of the others, its end stands at the end of its row already.
            when days != usualDays && (one.from == null || one.from != usualFrom))
          days,
        // The day at the end of the row is the last one it covers; when it was heard is another thing then.
        if (one.to != null && one.seenAt != null)
          groundSay(strings, 'seenAt', {'at': formats.momentInList(one.seenAt)}),
        // Only where somebody knows what the whole is.
        if (one.share case final share?)
          groundSay(strings, 'shareOfAll', {
            'share': valueSaid(
              strings,
              share,
              const Metric(state: MetricState.ok, meta: {'unit': 'percent'}),
            ),
          }),
        ?one.why?.of(strings),
      ].where((words) => words.isNotEmpty).join('\n')) {
        '' => null,
        final words => words,
      },
      figureText: isEndSaid ? null : _heard(formats, one),
    );
  }

  static String _stateSaid(Strings strings, String state) => carries.containsKey(state)
      ? groundSay(strings, 'covered.$state')
      : phoneSay(strings, 'unknownState');

  /// The last day it tells of, or when it was last heard where it tells of no days.
  static String? _heard(Formats formats, Covered one) => switch ((one.to ?? one.from, one.seenAt)) {
    (final day?, _) => formats.dayInList(day),
    (_, final at?) => formats.momentInList(at),
    _ => null,
  };

  static String? _covers(Strings strings, Formats formats, Covered one) =>
      switch ((one.from ?? one.to, one.to ?? one.from)) {
        (final from?, final to?) => groundSay(strings, 'covers', {
          'days': formats.rangeInList(from, to) ?? '',
        }),
        _ => null,
      };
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
  const CoverageLine(this.told, {super.key});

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
              // What the page answers is in sight, and waits behind no press.
              if (about != null) ProseText(about, style: small),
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
                ]
                .where((words) => words.isNotEmpty)
                .indexed
                .map((one) => one.$1 == 0 ? one.$2 : amidLine(one.$2))
                .join(groundSay(strings, 'apart')),
          ),
          if (told.coverage.isNotEmpty) ...[
            const Divider(),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: SourcesTold(told.coverage),
            ),
          ],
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
