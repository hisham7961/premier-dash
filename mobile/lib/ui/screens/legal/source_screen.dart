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
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'audit_pieces.dart' show Following;
import 'change_screen.dart';
import 'duty_pieces.dart';
import 'found_source.dart';
import 'law_drawings.dart';
import 'law_pieces.dart';
import 'paper_pieces.dart';
import 'place_parts.dart';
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

  String _w(String key, [Map<String, Object?>? args]) => strings('legal.source.$key', args);
  String _day(Object? value) => isolated(formatsOf(context).date(value as String?));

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
    title: name,
    rows: 6,
    panel: true,
    load: () => LawSearchRepository(desk.auth.api).seen(id),
    builder: (context, found) => FoundSource(
      desk: desk,
      found: found,
      place: mapOrNull(source['jurisdiction']),
      about: together(strings, [saidOf(strings, worded['kind']), placeOfSource(strings, source)]),
      done: _done,
    ),
  );

  List<Widget> get parts => [
    if (_isEvidence) ...[
      _found(),
    ] else ...[
      if (Gripping.isFor(context))
        Gripping(
          above: _reading,
          below: (grip) => _isWaiting ? _changed(grip) : _step(grip) ?? _texts(grip),
        )
      else ...[
        _reading(),
        if (_isWaiting) _changed() else ?_step(),
      ],
      if (_isWaiting || _open != null || !Gripping.isFor(context)) _texts(),
      ?_care(),
    ],
    Tile(
      padding: const EdgeInsets.symmetric(vertical: Space.two),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (!_isWaiting) _changesBefore(),
          _Copies(key: ValueKey((answer, 'copies')), desk: desk, source: source, done: _brought),
          if (!_isEvidence) _About(this),
          if (!desk.fromOutside)
            PartOfPlace(
              name: _w('looks'),
              child: _inset([_Looks(key: ObjectKey(answer), desk: desk, id: id)]),
            ),
        ],
      ),
    ),
    if (!_isEvidence && _wasFound) _found(),
  ];

  static Widget _inset(List<Widget> rows) => Padding(
    padding: EdgeInsets.fromLTRB(Tile.room.left, 0, Tile.room.right, Space.four),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: rows,
    ),
  );

  // ─── Whether it was read in time ───

  Widget _reading([Cuts? grip]) {
    final last = source['last_succeeded_at'];
    final tried = source['last_checked_at'];
    final days = source['staleness_days'];

    return Tile(
      title: isolated(name),
      about: together(strings, [saidOf(strings, worded['kind']), placeOfSource(strings, source)]),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          Widget said(String label, String value, [String? note]) => MergeSemantics(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(label, style: context.type.bodySmall),
                Text(value, style: context.type.titleSmall),
                if (note != null) Text(note, style: context.type.bodySmall),
              ],
            ),
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Text(saidOf(strings, worded['health']) ?? '', style: FigureSize.high.style(context)),
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.one),
                child: ReadingLane(source, high: 26),
              ),
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.four,
                children: [
                  Expanded(
                    child: said(
                      _w('lastRead'),
                      last is String ? isolated(formatsOf(context).dateTime(last)) : _w('never'),
                      // Somebody tried again since, and it could not be read.
                      tried is String && tried != last
                          ? _w('triedOn', {'date': isolated(formatsOf(context).dateTime(tried))})
                          : null,
                    ),
                  ),
                  Flexible(
                    child: said(
                      _w('often'),
                      days is num
                          ? strings.plural('legal.source.everyDays', days.toInt())
                          : _w('everyUnset'),
                    ),
                  ),
                ],
              ),
              FractionallySizedBox(
                widthFactor: grip == null ? 1 : 0.46,
                alignment: AlignmentDirectional.centerStart,
                child: ConstrainedBox(
                  constraints: BoxConstraints(minHeight: grip == null ? 0 : Space.seven),
                  child: ProseText(
                    saidOf(strings, source['health']) ?? '',
                    style: context.type.bodySmall,
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  // ─── What changed in it ───

  bool get _isWaiting => waitingIn([source]) > 0;

  /// The changed texts that wait, with the way to read them; those that were settled lie behind one line.
  Widget _changed([Cuts? grip]) => Tile(
    rank: desk.keepsSources || desk.decidesOnTexts ? Rank.signal : Rank.usual,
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
              child: Headline(strings.plural('legal.source.changesWaiting', waitingIn([source]))),
            ),
          ),
          AsyncSection<Json>(
            key: ValueKey((answer, 'changes')),
            rows: 3,
            load: () => desk.law.changes(state: 'all', source: id),
            builder: (context, found) {
              final rows = rowsOf(found['data']);
              final settled = [
                for (final row in rows)
                  if (mapOf(row['state'])['code'] != 'open') row,
              ];

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.four,
                children: [
                  for (final row in rows)
                    if (!settled.contains(row))
                      ChangeInFull(row, ofOne: true, onRead: () => _readChange(row)),
                  if (settled.isNotEmpty)
                    FoldRow(
                      name: strings('legal.change.earlier.decided'),
                      within: (context) => Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          for (final row in settled)
                            ChangeRow(row, ofOne: true, onTap: () => _readChange(row)),
                        ],
                      ),
                    ),
                ],
              );
            },
          ),
        ],
      ),
    ),
  );

  void _readChange(Json change) => _go(ChangeScreen(desk: desk, id: idOf(change['id'])));

  /// Where nothing waits: what was found in it earlier, and nothing where nothing was.
  Widget _changesBefore() => AsyncSection<Json>(
    key: ValueKey((answer, 'changes')),
    title: _w('itsChanges'),
    load: () => desk.law.changes(state: 'all', source: id),
    builder: (context, found) {
      final rows = rowsOf(found['data']);
      if (rows.isEmpty) return const SizedBox.shrink();

      return PartOfPlace(
        name: _w('itsChanges'),
        stands: formatsOf(context).list([for (final row in rows) _day(row['detected_at'])]),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final row in rows) ChangeRow(row, ofOne: true, onTap: () => _readChange(row)),
          ],
        ),
      );
    },
  );

  // ─── The texts on record ───

  /// One that was accepted is never edited. A later text is recorded beside it and replaces it.
  Widget _texts([Cuts? grip]) {
    final texts = rowsOf(source['versions']);

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Semantics(header: true, child: Headline(_w('texts')))),
          if (texts.isEmpty) ProseText(_w('textsNone')),
          for (final (at, text) in texts.indexed) _textRow(text, isFirst: at == 0),
          if (desk.keepsSources)
            ActRow([RecordAct.asking(_w('recordText'), () => _recordSheet(texts))], done: _done),
        ],
      ),
    );
  }

  /// The latest stands open, and so does one that waits for somebody.
  Widget _textRow(Json text, {required bool isFirst}) {
    final said = mapOf(text['worded']);
    final request = mapOrNull(text['request']);
    final label = '${text['version_label']}';
    final isOpen = const {'draft', 'pending_review'}.contains(text['status']);
    final comparison = mapOrNull(text['comparison']);

    return FoldRow(
      name: isolated(label),
      isOpen: isFirst || isOpen,
      about: together(strings, [
        if (text['article_section'] case final String article) isolated(article),
        daysCovered(strings, text['effective_from'], text['effective_to']),
      ]).ifAny,
      // That it was accepted is what a text on record is.
      state: text['status'] == 'accepted'
          ? null
          : NewsMark(
              saidOf(strings, said['status']) ?? '',
              news: switch (text['status']) {
                'rejected' => News.critical,
                _ when isOpen => News.watch,
                _ => News.calm,
              },
            ),
      within: (context) {
        final small = context.type.bodySmall;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            ProseText(
              together(strings, [
                if (text['status'] == 'accepted') saidOf(strings, said['status']),
                howChecked(strings, text),
              ]),
              style: small,
            ),
            if (text['published_on'] case final String day) LabelledDay(_w('publishedOn'), day),
            if (comparison?['note'] case final String differs)
              Text(isolated(differs), style: context.type.bodyMedium),
            if (comparison?['compared_with_url'] case final String url)
              // An address is held to be copied, and runs from left to right in either language.
              Directionality(
                textDirection: TextDirection.ltr,
                child: SelectableText(url, style: small),
              ),
            if (picturesIn(strings, text) case final missing?) ProseText(missing, style: small),
            if (text['original_text'] == null)
              if (text['evidence_reference'] case final String where)
                Text(isolated(where), style: small),
            if (request != null)
              ProseText(
                _w('requestOpen', {
                  'name': named(request['asked_by']),
                  'date': _day(request['asked_at']),
                }),
                style: small,
              ),
            ActRow(_actsOn(text, label), done: _done),
          ],
        );
      },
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
      if (words is String || beside.isNotEmpty)
        RecordAct(_w('read'), () async {
          await openPage<void>(
            context,
            TextScreen(
              title: label,
              facts: [
                isolated(nameOf(strings, source) ?? ''),
                daysCovered(strings, text['effective_from'], text['effective_to']),
                howChecked(strings, text),
              ],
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
      mayWait: textMayWait,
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
  /// three separate permissions, and three separate acts.
  late final List<_Decision> _decisions = [_standing(), ?_network(), _reader()];

  /// The first of them that nobody has settled and this reader can.
  late final _Decision? _open = const {'proposed', 'accepted'}.contains(source['review_state'])
      ? _decisions.where((one) => !one.isSettled && one.acts.isNotEmpty).firstOrNull
      : null;

  /// A reading somebody asked for is over within a minute or two, so the page is asked again until it is.
  Widget _following(Widget child) => Following(
    going: _asked['is_under_way'] == true,
    again: (context) => RecordPage.of(context).again(),
    child: child,
  );

  /// What has to be decided before a change in it would be noticed.
  Widget? _step([Cuts? grip]) => switch (_open) {
    null => null,
    final next => Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Semantics(header: true, child: Headline(next.label))),
            ProseText(next.value, style: context.type.titleLarge),
            if (next.note case final note?) ProseText(isolated(note)),
            ActRow([next.acts.first.leading, ...next.acts.skip(1)], done: _done),
          ],
        ),
      ),
    ),
  };

  Widget? _care() {
    final next = _isWaiting ? null : _open;
    final rest = [
      for (final one in _decisions)
        if (one != next) one,
    ];
    if (rest.isEmpty) return null;

    return _following(
      RowPanel(
        title: _w('care'),
        children: [
          for (final one in rest)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.two),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(one.label, style: context.type.bodySmall),
                  ProseText(one.value, style: context.type.titleSmall),
                  if (one.note case final note?)
                    ProseText(isolated(note), style: context.type.bodyMedium),
                  if (one.acts.isNotEmpty) ActRow(one.acts, done: _done),
                ],
              ),
            ),
        ],
      ),
    );
  }

  /// What may be decided next, by how it stands.
  static const _next = {
    'proposed': ['accepted', 'rejected'],
    'accepted': ['retired'],
    'rejected': ['accepted'],
    'retired': ['accepted'],
  };

  _Decision _standing() => (
    label: _w('standing'),
    value: saidOf(strings, worded['review_state']) ?? '',
    isSettled: source['review_state'] != 'proposed',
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

  /// Its last reading is too old or never came, so reading it now is what it waits for.
  bool get _isBehind => const {'overdue', 'out_of_reach', 'never_read'}.contains(healthOf(source));

  _Decision? _network() {
    final host = source['fetch_host'];
    if (host == null) return null;

    final allowed = source['fetch_allowed'] == true;
    final locked = mapOf(source['access'])['code'] == 'credentials';
    final act = _w(allowed ? 'stop' : 'allow');

    final acts = [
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
    ];

    return (
      label: _w('network'),
      // What this reader could not open is no step of theirs.
      isSettled:
          allowed && !(_isBehind && acts.firstOrNull?.label == _w('readNow')) ||
          locked ||
          source['is_citable'] != true ||
          !desk.opensTheNetwork,
      value: locked
          ? saidOf(strings, source['access']) ?? ''
          : allowed
          ? _w('networkAllowed', {'host': named(host)})
          : _w('networkClosed'),
      note: _onReading(allowed: allowed),
      acts: acts,
    );
  }

  _Decision _reader() {
    final reader = mapOf(source['reader']);

    return (
      label: _w('reader'),
      isSettled: reader['name'] != null,
      note: null,
      value: reader['name'] == null ? _w('nobody') : named(reader['name']),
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

/// One thing people decide about a source: the question, how it stands, and what may be done about it.
typedef _Decision = ({
  String label,
  String value,
  String? note,
  bool isSettled,
  List<RecordAct> acts,
});

/// What it is, and putting that right.
class _About extends StatelessWidget {
  const _About(this.page);

  final _Source page;

  Json get source => page.source;
  Strings get strings => page.strings;
  String _w(String key, [Map<String, Object?>? args]) => page._w(key, args);

  @override
  Widget build(BuildContext context) {
    final authority = nameOf(strings, source['authority']);
    final language = languageName(strings, source['original_language']);
    final weight = saidOf(strings, page.worded['trust_tier']) ?? '';
    final copies = _w(source['text_is_permitted'] == true ? 'copyAllowed' : 'fingerprintOnly');

    return PartOfPlace(
      name: _w('about'),
      stands: together(strings, [if (authority != null) isolated(authority), language, weight]),
      child: _Source._inset([
        if (authority != null) Fact(_w('authority'), isolated(authority)),
        if (source['document_identifier'] case final String number)
          Fact(_w('document'), isolated(number)),
        Fact(_w('language'), language),
        Fact(_w('weight'), weight),
        Fact(
          _w('copies'),
          copies,
          note: switch (source['terms_note']) {
            final String terms => isolated(terms),
            _ => null,
          },
        ),
        if (source['url'] case final String url) ...[
          Text(_w('address'), style: context.type.bodyMedium),
          // An address is held to be copied, and runs from left to right in either language.
          Directionality(
            textDirection: TextDirection.ltr,
            child: SelectableText(url, style: context.type.bodyLarge),
          ),
        ],
        if (page.desk.keepsSources)
          ActRow([RecordAct.asking(_w('correct'), _correctSheet)], done: page._done),
      ]),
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
        mayWait: sourceMayWait,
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

        final bring = bringText(widget.desk, strings, widget.source);
        final said = !permitted
            ? strings('legal.source.copyNotAllowed')
            : rows.isEmpty
            ? strings('legal.source.copiesNone')
            : null;
        // With nothing in it and nothing to do it is one line that says so.
        if (rows.isEmpty && bring == null) {
          return Padding(
            padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
            child: EntryRow(name: strings('legal.source.copiesIn'), about: said),
          );
        }

        return PartOfPlace(
          name: strings('legal.source.copiesIn'),
          stands:
              said ?? isolated(formatsOf(context).dateTime(rows.first['obtained_at'] as String?)),
          // Nobody could read it, so its text is waited for; or a copy is not to be taken as it stands.
          isOpen:
              healthOf(widget.source) == 'out_of_reach' ||
              rows.any((row) => row['is_intact'] != true || row['addresses_an_assistant'] == true),
          child: _Source._inset([
            if (!permitted && rows.isNotEmpty) ProseText(said ?? '', style: context.type.bodySmall),
            for (final row in cut ? rows.take(_first) : rows) _row(context, strings, row),
            if (cut)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: LinkText(
                  strings('legal.source.copiesAll', {'n': formatsOf(context).count(rows.length)}),
                  onTap: () => setState(() => _all = true),
                ),
              ),
            if (bring != null) ActRow([bring], done: widget.done),
          ]),
        );
      },
    );
  }

  Widget _row(BuildContext context, Strings strings, Json row) {
    final when = formatsOf(context).dateTime(row['obtained_at'] as String?);
    final canBeRead = mapOf(row['state'])['code'] == 'read' && row['is_intact'] == true;

    return EntryRow(
      name: isolated(when),
      about: together(strings, [
        saidOf(strings, row['from']),
        if (row['original_name'] case final String file) isolated(file),
        if (!canBeRead)
          row['is_intact'] == true
              ? saidOf(strings, row['state'])
              : strings('legal.source.altered'),
      ]),
      state: row['addresses_an_assistant'] == true
          ? NewsMark(strings('legal.source.aimedShort'), news: News.watch)
          : null,
      goesOn: canBeRead,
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
              EntryRow(
                name: isolated(formatsOf(context).dateTime(row['checked_at'] as String?)),
                about: saidOf(strings, row['said']) ?? '',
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
