/// What went between a business and its adviser, drawn for either of them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide daysOf;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'adviser_pieces.dart';
import 'holds_along.dart' show Hold;

bool _isOpen(Json row) => row['state'] == 'open';

/// What went between the business and its adviser, each thing along its own days.
class BetweenUs extends StatelessWidget {
  const BetweenUs(
    this.one, {
    super.key,
    required this.from,
    required this.until,
    required this.now,
    this.isOwn = false,
  });

  final Json one;
  final DateTime from;
  final DateTime until;
  final DateTime now;

  /// The adviser reads it, for whom what was asked is theirs or put to them.
  final bool isOwn;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key) => strings('legal.adviser.between.$key');
    String day(Object? on) => isolated(formats.dayInList('$on'));

    AskedSide side(
      Object? rows,
      String name,
      HueStep Function(Spectrum hues) hue,
      String dueKey,
      String dueSays,
      String Function(Json row) nameOf,
    ) => (
      name: strings(name),
      hue: hue,
      asked: [
        for (final row in rowsOf(rows))
          if (const {'open', 'answered', 'closed'}.contains(row['state']) &&
              row['asked_at'] != null)
            () {
              final due = Hold.day(row[dueKey]);
              final answered = row['answered_at'] ?? row['closed_at'];

              return WasAsked(
                nameOf(row),
                from: Hold.day(row['asked_at'])!,
                until: _isOpen(row)
                    ? (due != null && due.isAfter(now) ? due : now)
                    : Hold.day(answered),
                how: !_isOpen(row)
                    ? WasAnswered.done
                    : due != null && due.isBefore(now)
                    ? WasAnswered.late
                    : WasAnswered.open,
                says: together(strings, [
                  strings('legal.adviser.between.asked', {'date': day(row['asked_at'])}),
                  if (_isOpen(row) && due != null)
                    amidLine(strings('legal.adviser.$dueSays', {'date': day(row[dueKey])})),
                  if (!_isOpen(row) && row['answered_at'] != null)
                    strings('legal.adviser.between.answered', {'date': day(row['answered_at'])}),
                ]),
              );
            }(),
      ],
    );

    // The adviser's side is orchid on either side of the door.
    return InHue(
      (hues) => hues.orchid,
      child: Exchange(
        from: from,
        until: until,
        how: one['state'] == 'standing'
            ? Holding.stands
            : one['state'] == 'not_begun'
            ? Holding.ahead
            : Holding.over,
        today: now,
        above: side(
          one['requests'],
          isOwn ? 'legal.portal.tabs.requests' : 'legal.adviser.requests',
          (hues) => hues.amber,
          'needed_on',
          'neededOn',
          (row) => '${row['title'] ?? ''}',
        ),
        below: side(
          one['reviews'],
          isOwn ? 'legal.portal.tabs.reviews' : 'legal.adviser.reviews',
          (hues) => hues.sky,
          'wanted_by',
          'wantedBy',
          (row) => subjectName(strings, row['subject']),
        ),
        says: daysOf(context, one),
        dayIn: (day) => formats.dayInList(day.toIso8601String().substring(0, 10)),
        names: (
          today: strings('legal.shared.today'),
          done: t('done'),
          open: t('open'),
          late: t('late'),
        ),
      ),
    );
  }
}
