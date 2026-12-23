/// The days nobody works in a place: its weekend and its holidays year by year, and recording them.
///
/// Nothing here comes with the platform. A year nobody recorded is not a year without holidays, and
/// which of the two it is has to be said.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/places_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/dates.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'form_asks.dart' show bothAsks, rowsAsk;
import 'paper_pieces.dart';
import 'source_pieces.dart';

class WorkingDays extends StatelessWidget {
  const WorkingDays({super.key, required this.desk, required this.known});

  final Desk desk;

  /// `meta.working_days` of the calendar.
  final List<Json> known;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String day(int day) => weekdayName(day, strings.locale.languageCode);

    Widget line(String words, String act, Widget Function() sheet) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ProseText(words, style: theme.textTheme.bodyMedium),
        if (desk.keepsSources)
          ActRow(
            [RecordAct.asking(act, sheet, quiet: true)],
            done: (_) async {
              sayDone(context, strings('legal.calendar.saved'));
              await SectionedPage.refresh(context);
            },
          ),
      ],
    );

    return FoldedParts([
      (
        title: strings('legal.calendar.workingDays'),
        said: strings('legal.calendar.workingDaysIntro'),
        children: [
          for (final (index, (:place, :weekend, :years)) in byPlace(known).indexed) ...[
            if (index > 0) const SizedBox(height: 12),
            Text(isolated(nameOf(strings, place) ?? ''), style: theme.textTheme.labelLarge),
            line(
              weekend == null
                  ? strings('legal.calendar.weekendUnknown')
                  : strings('legal.calendar.weekendIs', {
                      'days': formatsOf(context).list([for (final one in weekend) day(one)]),
                    }),
              strings(
                weekend == null ? 'legal.calendar.recordWeekend' : 'legal.calendar.changeWeekend',
              ),
              () => _weekend(place, years.first.year),
            ),
            for (final (:year, :whole, :lacking) in years)
              line(
                strings(
                  switch (whole) {
                    null => 'legal.calendar.year.none',
                    true => 'legal.calendar.year.whole',
                    false when lacking.isNotEmpty => 'legal.calendar.year.partAbove',
                    false => 'legal.calendar.year.part',
                  },
                  {
                    'year': isolated('$year'),
                    'places': formatsOf(context)
                        .list([for (final one in lacking) isolated(nameOf(strings, one) ?? '')]),
                  },
                ),
                strings(whole == null ? 'legal.calendar.recordYear' : 'legal.calendar.changeYear', {
                  'year': isolated('$year'),
                }),
                () => _year(place, year),
              ),
          ],
        ],
      ),
    ]);
  }

  PlacesRepository get _places => PlacesRepository(desk.auth.api);

  static FormAsk _source(Strings strings) => FormAsk.words(
    'source_reference',
    strings('legal.calendar.readWhere'),
    hint: strings('legal.calendar.readWhereHint'),
    required: true,
  );

  /// What is on record is fetched first: a form that opened without it would lose it on saving.
  Widget _weekend(Json place, int year) => ReadySheet<Json>(
    load: () => _places.holidays(idOf(place['id']), year),
    builder: (context, known) {
      final strings = Strings.of(context);
      final weekend = mapOf(known['weekend']);
      final days = [
        for (final day in [7, 1, 2, 3, 4, 5, 6])
          ('$day', weekdayName(day, strings.locale.languageCode), null as String?),
      ];

      return AskSheet(
        title: strings('legal.calendar.weekendTitle', {'place': named(nameOf(strings, place))}),
        action: strings('app.save'),
        held: {
          'days': [
            for (final day in days)
              if (listOf(weekend['days']).any((one) => '$one' == day.$1)) day,
          ],
          'source_reference': weekend['source_reference'],
        },
        asks: (answers) => [
          severalAsk('days', strings('legal.calendar.weekendDays'), days),
          if (listOf(answers['days']).isNotEmpty) _source(strings),
        ],
        // With no day chosen the record is taken back: the weekend is then unknown again, not "none".
        send: (body) => _places
            .recordWeekend(
              idOf(place['id']),
              listOf(body['days']).isEmpty ? const {'days': null} : body,
            )
            .then((_) => true),
      );
    },
  );

  Widget _year(Json place, int year) => ReadySheet<Json>(
    load: () => _places.holidays(idOf(place['id']), year),
    builder: (context, known) {
      final strings = Strings.of(context);
      final formats = formatsOf(context);
      String w(String key, [Map<String, Object?>? slots]) => strings('legal.calendar.$key', slots);

      return AskSheet(
        title: w('holidaysTitle', {
          'place': named(nameOf(strings, place)),
          'year': isolated('$year'),
        }),
        body: w('holidaysIntro'),
        action: strings('app.save'),
        held: {
          // A day read in a notice of its own keeps it when the list is saved again.
          'days': [
            for (final day in rowsOf(known['days']))
              {
                ...day,
                'source_reference': day['source_reference'] == known['source_reference']
                    ? null
                    : day['source_reference'],
              },
          ],
          'is_complete': known['is_complete'],
          'source_reference': known['source_reference'],
        },
        asks: (_) => [
          rowsAsk(
            'days',
            w('holidays'),
            add: w('addDay'),
            of: (_) => [
              FormAsk.day(
                'on',
                w('day'),
                required: true,
                from: DateTime(year),
                to: DateTime(year, 12, 31),
              ),
              ...bothAsks(strings, 'name', w('itsName'), required: true),
              FormAsk.words('source_reference', w('readElsewhere')),
            ],
            said: (row) => nameOf(strings, row) ?? '',
            detail: (row) => formats.date(row['on'] as String?),
          ),
          yesNoAsk(strings, 'is_complete', w('isWhole'), hint: w('isWholeHint'), required: true),
          _source(strings),
        ],
        send: (body) => _places
            .recordHolidays(idOf(place['id']), year, {
              ...body,
              'days': [
                for (final day in rowsOf(body['days']))
                  {
                    for (final key in ['on', 'name', 'name_ar', 'source_reference'])
                      if ('${day[key] ?? ''}'.trim().isNotEmpty) key: '${day[key]}'.trim(),
                  },
              ],
            })
            .then((_) => true),
      );
    },
  );
}
