/// A page that was found and that nobody entered: what it says of its days, how it was found, its words,
/// and the one decision there is about it, to take it up as a source or to set it aside.
///
/// Published, changed, taking effect and read here are four days. One the text does not give is said to be
/// missing, and is never filled in with another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/law_search_repository.dart';
import '../../../data/places_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show LinkLine;
import 'duty_pieces.dart';
import 'found_pages_screen.dart' show foundBy;
import 'jurisdiction_screen.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';
import 'source_pieces.dart';
import 'source_screen.dart';

class FoundSource extends StatelessWidget {
  const FoundSource({
    super.key,
    required this.desk,
    required this.found,
    required this.place,
    required this.done,
  });

  final Desk desk;

  /// The answer about it: `data` and `meta`.
  final Json found;

  /// The place it speaks for, with its level and country. Nothing can be taken up without one.
  final Json? place;

  /// Reads the page again after a decision.
  final Future<void> Function(Object answer) done;

  Json get _seen => mapOf(found['data']);
  Json get _meta => mapOf(found['meta']);
  int get _id => idOf(_seen['id']);
  Json? get _aside => mapOrNull(_seen['set_aside']);
  bool get _isObserved => mapOf(_seen['review_state'])['code'] == 'observed';

  /// Nobody has taken it up, so its page says nothing else than this.
  bool get _isEvidence => _isObserved || _aside != null;

  LawSearchRepository get _api => LawSearchRepository(desk.auth.api);

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      _standing(context),
      _days(context),
      if (_isEvidence) _words(context),
      _how(context),
    ].nonNulls.toList(),
  );

  String _decided(BuildContext context) => _aside == null
      ? foundBy(context, 'takenUpBy', _seen['taken_up_by'], _seen['taken_up_at'])
      : foundBy(context, 'setAsideBy', _aside!['by'], _aside!['at']);

  Widget? _standing(BuildContext context) {
    if (!_isEvidence) return null;

    final strings = Strings.of(context);
    String w(String key) => strings('legal.lawSearch.one.$key');

    return NoteBox(
      title: _isObserved ? strings('legal.lawSearch.found.states.observed') : _decided(context),
      lines: [
        if (_isObserved)
          ?saidOf(strings, _seen['standing'])
        else if (_aside?['why'] case final String why)
          isolated(why),
      ],
      action: _meta['may_decide'] != true
          ? null
          : ActRow([
              if (_isObserved) ...[
                if (place != null)
                  RecordAct.asking(w('takeUp'), () => _takeUp(strings), primary: true),
                RecordAct.asking(
                  w('setAside'),
                  () => FormSheet(
                    title: w('setAside'),
                    body: w('setAsideBody'),
                    action: w('setAside'),
                    asks: (_) => [FormAsk.words('why', w('why'), required: true, lines: 3)],
                    send: (answers) =>
                        _api.decide(_id, 'set-aside', {'why': answers['why']}).then((_) => true),
                  ),
                  quiet: true,
                ),
              ] else
                RecordAct(w('putBack'), () => _api.decide(_id, 'put-back').then((_) => true)),
            ], done: done),
    );
  }

  /// It speaks for the place it was found in and stands at its own address, so neither is asked for.
  Widget _takeUp(Strings strings) => LoadedSheet<List<Json>>(
    load: PlacesRepository(desk.auth.api).authorities,
    builder: (context, authorities) {
      List<FormAsk> asks(Json answers) => [
        for (final ask in sourceAsks(
          strings,
          _meta,
          [place!],
          authorities,
          {...answers, 'jurisdiction_id': '${place!['id']}'},
        ))
          if (!const {'url', 'jurisdiction_id'}.contains(ask.name)) ask,
      ];

      return FormSheet(
        title: strings('legal.lawSearch.one.takeUp'),
        body: strings('legal.lawSearch.one.takeUpBody'),
        action: strings('legal.lawSearch.one.takeUp'),
        held: {
          'name': ?_seen['name'],
          'name_ar': ?_seen['name_ar'],
          'kind': ?mapOf(_seen['kind'])['code'],
          'original_language': ?_seen['original_language'],
          if (mapOf(_seen['authority'])['id'] case final of?) 'authority_id': '$of',
        },
        asks: asks,
        send: (answers) async {
          final body = filledIn([for (final ask in asks(answers)) ask.name], answers);
          final of = body['authority_id'];
          await _api.decide(_id, 'take-up', {
            ...body,
            if (of != null) 'authority_id': int.parse('$of'),
          });

          return strings('legal.lawSearch.one.takenUp');
        },
      );
    },
  );

  Widget _days(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String w(String key) => strings('legal.lawSearch.one.$key');
    final doubt = mapOrNull(_seen['effective_doubt']);
    final quote = _seen['effective_quote'];

    Widget day(String label, Object? on, {String? without}) => Fact(
      w(label),
      on is String ? isolated(formatsOf(context).date(on)) : without ?? w('notSaid'),
      quiet: on is! String,
    );

    return Panel(
      title: w('days'),
      rows: [
        PanelRow(
          children: [
            day('published', _seen['published_on']),
            day('modified', _seen['modified_on']),
            day(
              'effective',
              _seen['effective_on'],
              without: doubt == null ? null : w('notSettled'),
            ),
            if (doubt != null) ProseText(saidOf(strings, doubt) ?? '', style: small),
            Fact(
              w('read'),
              _seen['read_at'] is String
                  ? isolated(formatsOf(context).dateTime(_seen['read_at'] as String))
                  : w('notRead'),
              quiet: _seen['read_at'] == null,
            ),
            if (mapOrNull(_seen['not_read']) case final why?)
              ProseText(saidOf(strings, why) ?? '', style: small),
          ],
        ),
        if (quote is String && quote.isNotEmpty)
          PanelRow(
            children: [
              ProseText(w(_seen['effective_on'] == null ? 'quotedDoubt' : 'quoted'), style: small),
              QuoteText(quote),
            ],
          ),
      ],
    );
  }

  /// How it begins, and the way to all of it: a law can run to hundreds of pages.
  Widget _words(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    String w(String key) => strings('legal.lawSearch.one.$key');
    final words = '${_seen['words'] ?? ''}'.trim();

    return Panel(
      title: w('words'),
      rows: [
        PanelRow(
          children: [
            if (words.isEmpty)
              ProseText(w('noWords'), style: text.bodyMedium)
            else ...[
              Text(
                words,
                maxLines: 8,
                overflow: TextOverflow.ellipsis,
                textDirection: directionOf(words),
                style: text.bodyMedium,
              ),
              LinkLine(
                strings('legal.source.read'),
                () => openPage<void>(
                  context,
                  TextScreen(
                    title: nameOf(strings, _seen) ?? '${_seen['title'] ?? ''}',
                    // What stands over the words is that they are only observed, and that they are cut.
                    load: () async => {
                      'words': words,
                      'note': [
                        if (_isObserved) ?saidOf(strings, _seen['standing']),
                        if (_seen['words_are_cut'] == true) w('cut'),
                      ].join(' '),
                    },
                  ),
                ),
              ),
            ],
          ],
        ),
      ],
    );
  }

  Widget _how(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final formats = formatsOf(context);
    String w(String key, [Map<String, Object?>? args]) => strings('legal.lawSearch.one.$key', args);
    final versions = rowsOf(_seen['versions']).length;
    final page = _seen['page_id'];
    final toPage = page == null
        ? null
        : legalLink(
            context,
            '/strategy/sources/pages/$page',
            auth: desk.auth,
            filters: desk.filters,
          );

    return Panel(
      title: w('how'),
      note: _isEvidence ? null : _decided(context),
      rows: [
        PanelRow(
          children: [
            for (final (label, value) in [
              (strings('legal.source.place'), nameOf(strings, _seen['jurisdiction'])),
              (strings('legal.source.authority'), nameOf(strings, _seen['authority'])),
              (w('publisher'), saidOf(strings, _seen['publisher_known_by'])),
              (strings('legal.place.subject'), saidOf(strings, _seen['topic_name'])),
              (w('came'), saidOf(strings, _seen['how'])),
              (w('foundAt'), isolated(formats.dateTime(_seen['found_at'] as String?))),
              (
                w('next'),
                _seen['next_look_at'] is String
                    ? isolated(formats.date(_seen['next_look_at'] as String))
                    : null,
              ),
              (
                strings('legal.source.language'),
                _seen['original_language'] == null
                    ? null
                    : languageName(strings, _seen['original_language']),
              ),
              (
                w('versionsLabel'),
                versions == 0
                    ? w('notRead')
                    : strings.plural('legal.lawSearch.one.versions', versions),
              ),
            ])
              if (value != null) Fact(label, value),
            if (_seen['original_language'] != null && _seen['language_was_said'] != true)
              ProseText(w('languageGuessed'), style: small),
          ],
        ),
        PanelRow(
          children: [
            // An address is held to be copied, and runs from left to right in either language.
            Directionality(
              textDirection: TextDirection.ltr,
              child: SelectableText('${_seen['url'] ?? ''}', style: small),
            ),
            for (final walk in rowsOf(_seen['walks']))
              LinkLine(
                w('walk', {'when': isolated(formats.dateTime(walk['asked_at'] as String?))}),
                () => openPage<void>(
                  context,
                  JurisdictionScreen(
                    auth: desk.auth,
                    filters: desk.filters,
                    id: idOf(walk['jurisdiction_id']),
                    walk: idOf(walk['id']),
                  ),
                ),
              ),
            if (toPage != null) LinkLine(w('toPage'), toPage),
          ],
        ),
      ],
    );
  }
}

/// Over a change in a source that nobody has accepted: why nothing can be taken from it yet.
class OnlyObserved extends StatelessWidget {
  const OnlyObserved(this.desk, this.source, {super.key});

  final Desk desk;
  final Json source;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return NoteBox(
      title: strings('legal.lawSearch.found.states.observed'),
      lines: [strings('legal.lawSearch.found.changeWaits')],
      action: LinkLine(strings('legal.lawSearch.found.openSource'), () async {
        await openPage<void>(context, SourceScreen(desk: desk, id: idOf(source['id'])));
        if (context.mounted) await RecordPage.of(context).again();
      }),
    );
  }
}
