/// One place the law is read from: whether it was read in time, what has changed in it, what was
/// recorded from it, and what people have decided about it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/law_search_repository.dart';
import '../../../data/legal_choices.dart';
import '../../../data/places_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show Following;
import 'change_screen.dart';
import 'duty_pieces.dart';
import 'found_source.dart';
import 'paper_pieces.dart';
import 'source_pieces.dart';

class SourceScreen extends StatelessWidget {
  const SourceScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<bool>(
      title: strings('legal.source.source'),
      load: () => desk.law.source(id),
      words: () async => true,
      open: (id) => SourceScreen(desk: desk, id: id),
      notFound: (title: strings('legal.source.notHere'), body: strings('legal.source.notHereBody')),
      regions: (context, answer, _) => _Source(context, desk, answer).parts,
    );
  }
}

/// The parts of the page. Everything that is not the source itself is asked for by its own part and
/// again after every act, because an act can change any of them.
class _Source {
  _Source(this.context, this.desk, this.answer)
    : strings = Strings.of(context),
      source = mapOf(answer['data']),
      meta = mapOf(answer['meta']);

  final BuildContext context;
  final Desk desk;

  /// The whole answer: a new one after every act.
  final Json answer;
  final Json source;
  final Json meta;
  final Strings strings;

  int get id => idOf(source['id']);
  Json get worded => mapOf(source['worded']);
  String get name => nameOf(strings, source) ?? '';

  TextTheme get _text => Theme.of(context).textTheme;
  PremierColors get _colors => PremierColors.of(context);

  String _w(String key, [Map<String, Object?>? args]) => strings('legal.source.$key', args);
  String _day(Object? value) => isolated(formatsOf(context).date(value as String?));
  Widget _quiet(String words) => ProseText(words, style: _text.bodySmall);

  /// Says what was done where the act has words for it, and reads the page again.
  Future<void> _done(Object answer) {
    if (answer is String) sayDone(context, answer);

    return RecordPage.of(context).again();
  }

  Future<void> _go(Widget page) async {
    await openPage<void>(context, page);
    if (context.mounted) await RecordPage.of(context).again();
  }

  /// It was found by itself, and nobody entered it. None of that is told to somebody from outside.
  bool get _wasFound => source['found_by_itself'] == true && !desk.fromOutside;

  /// Nobody has taken it up. It is evidence that something is published there, so its page has none of
  /// what belongs to a source of the law: no reading of it, no text on record and no review.
  bool get _isEvidence =>
      _wasFound && const {'observed', 'rejected'}.contains(source['review_state']);

  Widget _found() => AsyncSection<Json>(
    key: ValueKey((answer, 'found')),
    rows: 6,
    panel: true,
    load: () => LawSearchRepository(desk.auth.api).seen(id),
    builder: (context, found) => FoundSource(
      desk: desk,
      found: found,
      place: mapOrNull(source['jurisdiction']),
      done: _done,
    ),
  );

  List<Widget> get parts => [
    RecordHead(
      title: name,
      lines: [
        together(strings, [saidOf(strings, worded['kind']), placeOfSource(strings, source)]),
      ],
    ),
    if (_isEvidence) _found(),
    Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (!_isEvidence) _reading(),
        OptionalPart(
          key: ValueKey((answer, 'changes')),
          title: _w('itsChanges'),
          load: () => desk.law.changes(state: 'all', source: id),
          rows: (context, found) => [
            for (final change in rowsOf(found['data']))
              ChangeRow(
                change,
                ofOne: true,
                onTap: () => _go(ChangeScreen(desk: desk, id: idOf(change['id']))),
              ),
          ],
        ),
      ],
    ),
    if (!_isEvidence) _texts(),
    _Copies(key: ValueKey((answer, 'copies')), desk: desk, source: source, done: _brought),
    if (!_isEvidence) ...[_care(), _About(this), if (_wasFound) _found()],
    if (!desk.fromOutside)
      FoldedParts([
        (
          title: _w('looks'),
          said: null,
          children: [_Looks(key: ObjectKey(answer), desk: desk, id: id)],
        ),
      ]),
  ];

  // ─── Whether it was read in time ───

  Widget _reading() {
    final waiting = waitingIn([source]);
    final last = source['last_checked_at'];
    final days = source['staleness_days'];

    return Panel(
      title: _w('reading'),
      rows: [
        PanelRow(
          children: [
            Text(
              saidOf(strings, worded['health']) ?? '',
              style: _text.headlineSmall?.copyWith(color: healthTone(context, healthOf(source))),
            ),
            ProseText(saidOf(strings, source['health']) ?? '', style: _text.bodyLarge),
            if (waiting > 0)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: StatusChip(
                  strings.plural('legal.source.changesWaiting', waiting),
                  tone: _colors.warning,
                ),
              ),
          ],
        ),
        PanelRow(
          children: [
            Fact(
              _w('lastRead'),
              last is String ? isolated(formatsOf(context).dateTime(last)) : _w('never'),
              quiet: last == null,
            ),
            Fact(
              _w('often'),
              days is num
                  ? strings.plural('legal.source.everyDays', days.toInt())
                  : _w('everyUnset'),
              quiet: days == null,
            ),
          ],
        ),
      ],
    );
  }

  // ─── The texts on record ───

  /// One that was accepted is never edited. A later text is recorded beside it and replaces it.
  Widget _texts() {
    final texts = rowsOf(source['versions']);

    return Panel(
      title: _w('texts'),
      note: texts.isEmpty ? _w('textsNone') : null,
      rows: [for (final text in texts) _textRow(text)],
      foot: desk.keepsSources
          ? ActRow([RecordAct.asking(_w('recordText'), () => _recordSheet(texts))], done: _done)
          : null,
    );
  }

  Widget _textRow(Json text) {
    final said = mapOf(text['worded']);
    final request = mapOrNull(text['request']);
    final label = '${text['version_label']}';
    final from = text['effective_from'];

    return PanelRow(
      children: [
        FigureRow(
          start: Text(isolated(label), style: _text.titleMedium),
          end: StatusChip(
            saidOf(strings, said['status']) ?? '',
            tone: switch (text['status']) {
              'draft' || 'pending_review' => _colors.info,
              'accepted' => _colors.positive,
              'rejected' => _colors.negative,
              _ => null,
            },
          ),
        ),
        if (text['article_section'] case final String article)
          Text(isolated(article), style: _text.bodySmall),
        if (from is String && text['effective_to'] == null)
          LabelledDay(_w('from'), from)
        else
          ProseText(daysCovered(strings, from, text['effective_to']), style: _text.bodyMedium),
        if (text['published_on'] case final String day) LabelledDay(_w('publishedOn'), day),
        _quiet(howChecked(strings, text)),
        if (mapOrNull(text['comparison']) case final comparison?) ...[
          if (comparison['note'] case final String differs)
            Text(isolated(differs), style: _text.bodyMedium),
          if (comparison['compared_with_url'] case final String url)
            // An address is held to be copied, and runs from left to right in either language.
            Directionality(
              textDirection: TextDirection.ltr,
              child: SelectableText(url, style: _text.bodySmall),
            ),
        ],
        if (picturesIn(strings, text) case final missing?) _quiet(missing),
        if (text['original_text'] == null)
          if (text['evidence_reference'] case final String where)
            Text(isolated(where), style: _text.bodySmall),
        if (request != null)
          _quiet(
            _w('requestOpen', {
              'name': named(request['asked_by']),
              'date': _day(request['asked_at']),
            }),
          ),
        ActRow(_actsOn(text, label), done: _done),
      ],
    );
  }

  List<RecordAct> _actsOn(Json text, String label) {
    final words = text['original_text'];
    final beside = besideTheWords(strings, text);
    final name = {'name': named(label)};

    RecordAct decide(
      String act,
      String says,
      List<FormAsk> asks, {
      required String title,
      String? body,
      bool quiet = false,
      bool danger = false,
    }) => RecordAct.asking(
      says,
      () => FormSheet(
        title: title,
        body: body,
        action: says,
        danger: danger,
        asks: (_) => asks,
        send: (answers) => desk.law
            .decideText(
              id,
              idOf(text['id']),
              act,
              filledIn([for (final ask in asks) ask.name], answers),
            )
            .then((_) => true),
      ),
      quiet: quiet,
    );

    final note = FormAsk.words('note', _w('note'), lines: 3);

    return [
      // A text that was refused or taken back is used for nothing, so nobody has to compare it.
      if (desk.keepsSources && !const {'rejected', 'withdrawn'}.contains(text['status']))
        RecordAct.asking(
          _w('compare'),
          () => _compareSheet(text, name),
          quiet: text['is_verified'] == true,
        ),
      if (desk.decidesOnTexts)
        ...switch (text['status']) {
          'draft' || 'pending_review' => [
            decide(
              'accept',
              _w('accept'),
              [
                FormAsk.words(
                  'qualification',
                  _w('qualification'),
                  hint: _w('qualificationHint'),
                  required: true,
                ),
                note,
              ],
              title: _w('acceptOf', name),
              body: _w('acceptBody'),
            ),
            decide('reject', _w('reject'), [note], title: _w('rejectOf', name), quiet: true),
          ],
          'accepted' => [
            decide(
              'withdraw',
              _w('withdraw'),
              [FormAsk.words('reason', _w('why'), required: true, lines: 3)],
              title: _w('withdrawOf', name),
              body: _w('withdrawBody'),
              quiet: true,
              danger: true,
            ),
          ],
          _ => const [],
        },
      if (words is String || beside.isNotEmpty)
        RecordAct(_w('read'), () async {
          await openPage<void>(
            context,
            TextScreen(
              title: label,
              parts: beside,
              load: () async => {
                'words': words,
                'picture_pages': text['picture_pages'],
                if (text['confidence'] case final sure?)
                  'note': _w('readBySoSure', {'sure': isolated('${sureness(sure)}%')}),
              },
            ),
          );

          return null;
        }, quiet: true),
    ];
  }

  /// How a text came out beside the original. It puts nothing in force, and no rule enters into
  /// force before somebody has said it.
  FormSheet _compareSheet(Json text, Map<String, String> name) {
    List<FormAsk> asks(Json answers) =>
        comparisonAsks(strings, answers, authoritative: source['is_authoritative'] == true);

    return FormSheet(
      title: _w('compareOf', name),
      body: _w('compareBody'),
      action: _w('keepComparison'),
      asks: asks,
      send: (answers) => desk.law
          .compare(
            id,
            idOf(text['id']),
            filledIn([for (final ask in asks(answers)) ask.name], answers),
          )
          .then((_) => _w('comparisonKept')),
    );
  }

  FormSheet _recordSheet(List<Json> texts) {
    List<FormAsk> asks(Json answers) => textAsks(
      strings,
      answers,
      mayCopy: source['text_is_permitted'] == true,
      authoritative: source['is_authoritative'] == true,
      states: meta['verification_states'],
      kinds: meta['version_kinds'],
      earlier: [
        for (final text in texts)
          if (text['status'] == 'accepted') text,
      ],
    );

    return FormSheet(
      title: _w('recordText'),
      action: _w('recordText'),
      held: {
        'change_kind': firstCode(meta['version_kinds']),
        'verification_state': firstCode(meta['verification_states']),
      },
      asks: asks,
      send: (answers) =>
          desk.law.recordText(id, textBody(asks(answers), answers)).then((_) => _w('recorded')),
    );
  }

  Future<void> _brought(Object answer) async {
    await afterBringing(context, desk, answer);
    if (context.mounted) await RecordPage.of(context).again();
  }

  // ─── What people have decided about it ───

  /// Whether it may be quoted, whether this platform may read it, and who is told when it changes:
  /// three separate permissions, and three separate acts. A reading somebody asked for is over within
  /// a minute or two, so the page is asked again until it is.
  Widget _care() => Following(
    going: _asked['is_under_way'] == true,
    again: (context) => RecordPage.of(context).again(),
    child: Panel(title: _w('care'), rows: [_standing(), ?_network(), _reader()]),
  );

  Widget _decided(String label, String value, {String? note, List<RecordAct> acts = const []}) =>
      PanelRow(
        children: [
          Text(label, style: _text.bodySmall),
          ProseText(value, style: _text.bodyLarge),
          if (note != null) ProseText(isolated(note), style: _text.bodyMedium),
          ActRow(acts, done: _done),
        ],
      );

  /// What may be decided next, by how it stands.
  static const _next = {
    'proposed': ['accepted', 'rejected'],
    'accepted': ['retired'],
    'rejected': ['accepted'],
    'retired': ['accepted'],
  };

  Widget _standing() => _decided(
    _w('standing'),
    saidOf(strings, worded['review_state']) ?? '',
    note: source['review_note'] as String?,
    acts: [
      if (desk.decidesOnTexts)
        for (final (index, state) in (_next[source['review_state']] ?? const <String>[]).indexed)
          RecordAct.asking(
            _w('review.$state'),
            () => FormSheet(
              title: _w('review.$state'),
              action: _w('review.$state'),
              asks: (_) => [FormAsk.words('note', _w('note'), lines: 3)],
              send: (answers) => desk.law
                  .review(id, {
                    'review_state': state,
                    ...filledIn(const ['note'], answers),
                  })
                  .then((_) => true),
            ),
            quiet: index > 0 || state == 'retired',
          ),
    ],
  );

  /// Whether it can be read now, and a reading somebody asked for that is still to come.
  Json get _asked => mapOf(source['reading']);

  /// What the server itself still lacks, or how it stands with a reading somebody asked for.
  String? _onReading({required bool allowed}) {
    final why = mapOrNull(_asked['why_not']);
    if (allowed && why != null) return saidOf(strings, why);

    final asked = mapOrNull(_asked['asked']);
    if (asked == null) return null;

    return [
      saidOf(strings, asked) ?? '',
      if (asked['by'] != null)
        _w('readAskedBy', {
          'name': named(asked['by']),
          'when': isolated(formatsOf(context).dateTime(asked['at'] as String?)),
        }),
    ].join(' ');
  }

  Widget? _network() {
    final host = source['fetch_host'];
    if (host == null) return null;

    final allowed = source['fetch_allowed'] == true;
    final locked = mapOf(source['access'])['code'] == 'credentials';
    final act = _w(allowed ? 'stop' : 'allow');

    return _decided(
      _w('network'),
      locked
          ? saidOf(strings, source['access']) ?? ''
          : allowed
          ? _w('networkAllowed', {'host': named(host)})
          : _w('networkClosed'),
      note: _onReading(allowed: allowed),
      acts: [
        if (desk.keepsSources && _asked['why_not'] == null && _asked['is_under_way'] != true)
          RecordAct(_w('readNow'), () => desk.law.readNow(id).then((_) => true)),
        // What would be refused is not offered: a source nobody accepted, a service without
        // credentials.
        if (desk.opensTheNetwork && !locked && (allowed || source['is_citable'] == true))
          RecordAct.asking(
            act,
            () => FormSheet(
              title: act,
              body: allowed ? _w('stopBody') : _w('allowBody', {'host': named(host)}),
              action: act,
              send: (_) => desk.law.allowReading(id, allowed: !allowed).then((_) => true),
            ),
            quiet: allowed,
          ),
      ],
    );
  }

  Widget _reader() {
    final reader = mapOf(source['reader']);

    return _decided(
      _w('reader'),
      reader['name'] == null ? _w('nobody') : named(reader['name']),
      acts: [
        if (desk.keepsSources)
          RecordAct.asking(
            _w('nameReader'),
            // Whoever is told of a change decides what becomes of it, so only they can be named.
            () => LoadedSheet<List<Json>>(
              load: () => LegalChoices(desk.auth.api).holders('source_review'),
              builder: (_, people) => FormSheet(
                title: _w('nameReader'),
                body: _w('nameReaderBody'),
                action: strings('app.save'),
                held: {'person': reader['id'] == null ? null : '${reader['id']}'},
                asks: (_) => [FormAsk.choice('person', _w('person'), peopleChoices(people))],
                send: (answers) =>
                    desk.law.nameReader(id, int.tryParse('${answers['person']}')).then((_) => true),
              ),
            ),
          ),
      ],
    );
  }
}

/// What it is, and putting that right.
class _About extends StatelessWidget {
  const _About(this.page);

  final _Source page;

  Json get source => page.source;
  Strings get strings => page.strings;
  String _w(String key, [Map<String, Object?>? args]) => page._w(key, args);

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    final authority = nameOf(strings, source['authority']);

    return Panel(
      title: _w('about'),
      rows: [
        PanelRow(
          children: [
            if (authority != null) Fact(_w('authority'), isolated(authority)),
            if (source['document_identifier'] case final String number)
              Fact(_w('document'), isolated(number)),
            Fact(_w('language'), languageName(strings, source['original_language'])),
            Fact(_w('weight'), saidOf(strings, page.worded['trust_tier']) ?? ''),
            Fact(
              _w('copies'),
              _w(source['text_is_permitted'] == true ? 'copyAllowed' : 'fingerprintOnly'),
              note: switch (source['terms_note']) {
                final String terms => isolated(terms),
                _ => null,
              },
            ),
            if (source['url'] case final String url) ...[
              const SizedBox(height: 2),
              Text(_w('address'), style: theme.bodyMedium),
              // An address is held to be copied, and runs from left to right in either language.
              Directionality(
                textDirection: TextDirection.ltr,
                child: SelectableText(url, style: theme.bodyLarge),
              ),
            ],
          ],
        ),
      ],
      foot: page.desk.keepsSources
          ? ActRow([RecordAct.asking(_w('correct'), _correctSheet)], done: page._done)
          : null,
    );
  }

  /// The places a source can speak for, and their authorities, are asked for only when somebody
  /// opens the form.
  Widget _correctSheet() => LoadedSheet<(Json, List<Json>)>(
    load: () => (page.desk.law.places(), PlacesRepository(page.desk.auth.api).authorities()).wait,
    builder: (context, known) {
      final places = [for (final row in rowsOf(known.$1['data'])) mapOf(row['jurisdiction'])];
      List<FormAsk> asks(Json answers) =>
          sourceAsks(strings, mapOf(page.meta['worded']), places, known.$2, answers);
      final held = {
        ...source,
        'jurisdiction_id': mapOf(source['jurisdiction'])['id']?.toString(),
        'authority_id': mapOf(source['authority'])['id']?.toString(),
      };

      return FormSheet(
        title: _w('correctOf', {'name': named(page.name)}),
        action: strings('app.save'),
        held: held,
        asks: asks,
        settle: settleSource,
        // A new address is a new place to read, so the permission to read the old one is gone, and
        // the server says so.
        send: (answers) async =>
            await page.desk.law.correct(
              page.id,
              sourceBody(filledIn(asks(answers).map((ask) => ask.name), answers, held), places),
            ) ??
            strings('app.saved'),
      );
    },
  );
}

/// Every copy of its text that came in, however it came. A copy puts nothing in force: it is what a
/// text on record is compared with.
class _Copies extends StatefulWidget {
  const _Copies({super.key, required this.desk, required this.source, required this.done});

  final Desk desk;
  final Json source;
  final Future<void> Function(Object answer) done;

  @override
  State<_Copies> createState() => _CopiesState();
}

class _CopiesState extends State<_Copies> {
  static const _first = 5;
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final permitted = widget.source['text_is_permitted'] == true;

    return AsyncSection<Json>(
      rows: 2,
      load: () => widget.desk.law.copies(idOf(widget.source['id'])),
      builder: (context, answer) {
        final rows = rowsOf(answer['data']);
        final cut = !_all && rows.length > _first + 1;

        return Panel(
          title: strings('legal.source.copiesIn'),
          note: !permitted
              ? strings('legal.source.copyNotAllowed')
              : rows.isEmpty
              ? strings('legal.source.copiesNone')
              : null,
          rows: [
            for (final row in cut ? rows.take(_first) : rows) _row(context, strings, row),
            if (cut)
              UnderRow(
                child: LinkText(
                  strings('legal.source.copiesAll', {'n': formatsOf(context).count(rows.length)}),
                  onTap: () => setState(() => _all = true),
                ),
              ),
          ],
          foot: switch (bringText(widget.desk, strings, widget.source)) {
            final bring? => ActRow([bring], done: widget.done),
            null => null,
          },
        );
      },
    );
  }

  Widget _row(BuildContext context, Strings strings, Json row) {
    final theme = Theme.of(context);
    final when = formatsOf(context).dateTime(row['obtained_at'] as String?);
    final canBeRead = mapOf(row['state'])['code'] == 'read' && row['is_intact'] == true;

    return PanelRow(
      onTap: canBeRead
          ? () => openPage<void>(
              context,
              TextScreen(
                title: nameOf(strings, widget.source) ?? '',
                when: when,
                load: () => widget.desk.law.copy(idOf(widget.source['id']), idOf(row['id'])),
              ),
            )
          : null,
      children: [
        Text(isolated(when), style: theme.textTheme.titleMedium),
        ProseText(saidOf(strings, row['from']) ?? '', style: theme.textTheme.bodyMedium),
        if (row['original_name'] case final String file)
          Text(isolated(file), style: theme.textTheme.bodySmall),
        if (!canBeRead)
          ProseText(
            row['is_intact'] == true
                ? saidOf(strings, row['state']) ?? ''
                : strings('legal.source.altered'),
            style: theme.textTheme.bodySmall,
          ),
        if (row['addresses_an_assistant'] == true)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StatusChip(
              strings('legal.source.aimedShort'),
              tone: PremierColors.of(context).warning,
            ),
          ),
      ],
    );
  }
}

/// Every time it was read or could not be, the latest first.
class _Looks extends StatefulWidget {
  const _Looks({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  State<_Looks> createState() => _LooksState();
}

class _LooksState extends State<_Looks> {
  static const _first = 5;
  bool _all = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return AsyncSection<Json>(
      rows: 2,
      load: () => widget.desk.law.looks(widget.id),
      builder: (context, answer) {
        final rows = rowsOf(answer['data']);
        if (rows.isEmpty) return ProseText(strings('legal.source.looksNone'));
        final cut = !_all && rows.length > _first + 1;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final row in cut ? rows.take(_first) : rows)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 6),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 2,
                  children: [
                    Text(
                      isolated(formatsOf(context).dateTime(row['checked_at'] as String?)),
                      style: theme.textTheme.bodySmall,
                    ),
                    ProseText(
                      saidOf(strings, row['said']) ?? '',
                      style: theme.textTheme.bodyMedium,
                    ),
                  ],
                ),
              ),
            if (cut)
              LinkText(
                strings('legal.source.looksAll', {'n': formatsOf(context).count(rows.length)}),
                onTap: () => setState(() => _all = true),
              ),
          ],
        );
      },
    );
  }
}
