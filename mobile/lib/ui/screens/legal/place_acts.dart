/// What somebody who keeps the places does to them: adding one, putting it right, taking it off the
/// list, and the authorities that apply its law.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/places_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart' show plainNumber;
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart' show Asking;
import 'form_asks.dart' show bothAsks;
import 'law_pieces.dart' show RulesOf;
import 'paper_pieces.dart';
import 'source_pieces.dart' show choicesOf;
import 'sources_looked_for.dart' show authorityAsks;

const _yearParts = ['fiscal_year_start_month', 'fiscal_year_start_day'];

/// The form that adds a place, and the one that puts [held] right. A place inside another one has the
/// country of the place around it, and is not asked for it.
class _PlaceSheet extends StatelessWidget {
  const _PlaceSheet({required this.desk, this.held});

  final Desk desk;
  final Json? held;

  @override
  Widget build(BuildContext context) => ReadySheet<Json>(
    load: desk.rules.places,
    builder: (context, list) {
      final strings = Strings.of(context);
      final formats = formatsOf(context);
      final places = PlacesRepository(desk.auth.api);
      final held = this.held;
      String w(String key) => strings('legal.place.$key');

      final around = [
        for (final row in inTree(strings, rowsOf(list['data'])))
          if (held == null || idOf(row.place['id']) != idOf(held['id'])) row,
      ];
      Json? above(Object? id) =>
          around.where((row) => '${row.place['id']}' == '${id ?? ''}').firstOrNull?.place;

      return AskSheet(
        title: held == null
            ? w('add')
            : strings('legal.source.correctOf', {'name': named(nameOf(strings, held))}),
        body: held == null ? w('addBody') : null,
        action: held == null ? w('add') : strings('app.save'),
        held: held == null
            ? const {}
            : {
                ...held,
                'parent_id': held['parent_id'] == null ? null : '${held['parent_id']}',
                for (final part in _yearParts) part: held[part]?.toString(),
              },
        asks: (answers) => [
          ...bothAsks(strings, 'name', w('name'), required: true),
          FormAsk.choice(
            'level',
            w('level'),
            choicesOf(strings, mapOf(list['meta'])['levels']),
            required: true,
          ),
          FormAsk.choice('parent_id', w('liesIn'), [
            for (final row in around)
              (
                '${row.place['id']}',
                nameOf(strings, row.place) ?? '',
                row.within.isEmpty
                    ? null
                    : row.within.reversed.join(strings.isArabic ? '، ' : ', '),
              ),
          ], hint: w('liesInNothing')),
          FormAsk.words('code', w('code'), hint: w('codeHint'), required: true),
          if (answers['parent_id'] == null)
            FormAsk.words(
              'country_code',
              w('countryCode'),
              hint: w('countryCodeHint'),
              required: true,
            ),
          FormAsk.words('currency_code', w('currency'), hint: w('currencyHint')),
          FormAsk.words('timezone', w('timezone'), hint: w('timezoneHint')),
          FormAsk.choice(_yearParts.first, w('yearMonth'), [
            for (var month = 1; month <= 12; month++) ('$month', formats.monthName(month), null),
          ], hint: w('yearHint')),
          FormAsk.words(_yearParts.last, w('yearDay'), number: true),
          FormAsk.words('notes', w('notes'), lines: 3),
        ],
        send: (body) async {
          final around = above(body['parent_id']);
          final sent = {
            ...body,
            if (around != null) ...{
              'parent_id': around['id'],
              'country_code': around['country_code'],
            },
            for (final part in _yearParts)
              if (body[part] != null) part: plainNumber(body[part]),
          };
          held == null ? await places.add(sent) : await places.correct(idOf(held['id']), sent);

          return held == null ? w('added') : strings('app.saved');
        },
      );
    },
  );
}

/// Adding a place, and the ones the platform suggests while some of them are [missing].
class PlacesActs extends StatelessWidget {
  const PlacesActs({super.key, required this.desk, required this.missing});

  final Desk desk;
  final int missing;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ActRow(
      [
        RecordAct.asking(strings('legal.place.add'), () => _PlaceSheet(desk: desk)),
        if (missing > 0)
          RecordAct(strings.plural('legal.place.addFirst', missing), () async {
            final added = await PlacesRepository(desk.auth.api).addFirst();

            return strings.plural('legal.place.firstAdded', added);
          }, quiet: true),
      ],
      done: (answer) async {
        if (answer is String) sayDone(context, answer);
        if (context.mounted) await SectionedPage.refresh(context);
      },
    );
  }
}

RecordAct correctPlace(Strings strings, Desk desk, Json place) => RecordAct.asking(
  strings('legal.source.correct'),
  () => _PlaceSheet(desk: desk, held: place),
  quiet: true,
);

/// Offered only where nothing refers to the place. Its page is left once it is gone.
RecordAct removePlace(BuildContext context, Strings strings, Desk desk, Json place) =>
    RecordAct.asking(
      strings('legal.place.remove'),
      () => FormSheet(
        title: strings('legal.place.removeOf', {'name': named(nameOf(strings, place))}),
        body: strings('legal.place.removeBody'),
        action: strings('legal.place.remove'),
        danger: true,
        send: (_) =>
            PlacesRepository(desk.auth.api).remove(idOf(place['id'])).then((_) => const Removed()),
      ),
      quiet: true,
    );

/// What removing answers with: there is nothing left to read again.
class Removed {
  const Removed();
}

/// Entering an authority of [place], or putting [held] right. [kinds] is what one can be.
RecordAct writeAuthority(BuildContext context, Desk desk, Json place, Object? kinds, {Json? held}) {
  final asking = Asking(context, desk.auth);
  final strings = asking.strings;
  final places = PlacesRepository(desk.auth.api);
  final text = mapOf(held?['text']);
  final version = text['source_version_id'] ?? held?['legal_source_version_id'];
  final id = idOf(place['id']);

  return RecordAct.asking(
    strings(held == null ? 'legal.place.addAuthority' : 'legal.source.correct'),
    () => AskSheet(
      title: held == null
          ? strings('legal.place.addAuthority')
          : strings('legal.source.correctOf', {'name': named(nameOf(strings, held))}),
      body: strings('legal.place.knownFromHint'),
      action: strings(held == null ? 'legal.place.addAuthority' : 'app.save'),
      held: {
        ...?held,
        'legal_source_version_id': version == null
            ? null
            : ('$version', nameOf(strings, text) ?? '$version', null),
      },
      asks: (answers) => authorityAsks(asking, kinds, answers),
      send: (body) async {
        held == null
            ? await places.addAuthority(id, body)
            // Where in a text it is named goes with the text.
            : await places.correctAuthority(id, idOf(held['id']), {
                ...body,
                if (version != null && body['legal_source_version_id'] == null)
                  'source_locator': null,
              });

        return strings('app.saved');
      },
    ),
    quiet: held != null,
  );
}

RecordAct removeAuthority(Strings strings, Desk desk, Json place, Json one) => RecordAct.asking(
  strings('legal.place.remove'),
  () => FormSheet(
    title: strings('legal.place.removeOf', {'name': named(nameOf(strings, one))}),
    body: strings('legal.place.removeAuthorityBody'),
    action: strings('legal.place.remove'),
    danger: true,
    send: (_) =>
        PlacesRepository(desk.auth.api)
            .removeAuthority(idOf(place['id']), idOf(one['id']))
            .then((_) => true),
  ),
  quiet: true,
);

/// Begins on a subject nobody has recorded anything about: an empty pack under its name. Answers with
/// its number.
RecordAct beginSubject(Strings strings, Desk desk, Json place, List<Json> subjects) =>
    RecordAct.asking(
      strings('legal.place.beginOn'),
      () => AskSheet(
        title: strings('legal.place.beginOn'),
        body: strings('legal.place.beginHint'),
        action: strings('legal.place.beginOn'),
        asks: (_) => [
          FormAsk.choice('topic', strings('legal.place.subject'), [
            for (final one in subjects)
              ('${one['topic']}', saidOf(strings, one['name']) ?? '${one['topic']}', null),
          ], required: true),
        ],
        send: (body) {
          final name = mapOf(
            subjects.firstWhere((one) => '${one['topic']}' == '${body['topic']}')['name'],
          );

          return desk.rules.begin({
            'jurisdiction_id': idOf(place['id']),
            'topic': body['topic'],
            'code': '${place['code']}.${body['topic']}',
            'title': name['en'],
            'title_ar': name['ar'],
          });
        },
      ),
    );
