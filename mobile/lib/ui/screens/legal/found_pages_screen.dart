/// The pages of public bodies that were found by themselves, apart from the sources on record.
///
/// Each says that it is only observed, and nothing is decided from a line of this list: whoever takes one
/// up or sets it aside opens it first: the one that waits leads to its page, and is not answered here. A place the center
/// is narrowed to narrows this list as well.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/law_search_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice, Figure;
import '../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'form_asks.dart' show today;
import 'law_search_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'searched_list.dart';
import 'source_screen.dart';
import 'work_rows.dart' show WorkTurn;

/// Whoever decided on one, and when.
String foundBy(BuildContext context, String key, Object? by, Object? at) {
  final strings = Strings.of(context);

  return strings('legal.lawSearch.one.$key', {
    'name': by == null ? strings('legal.source.somebody') : named(by),
    'when': isolated(formatsOf(context).dateTime(at as String?)),
  });
}

class FoundPagesScreen extends StatefulWidget {
  const FoundPagesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<FoundPagesScreen> createState() => _FoundPagesScreenState();
}

class _FoundPagesScreenState extends State<FoundPagesScreen> {
  static const _states = ['observed', 'taken_up', 'set_aside'];

  String _state = _states.first;
  String? _topic;

  Desk get _desk => Desk(auth: widget.auth, filters: widget.filters, entity: const {});

  /// Those that nobody has said anything about yet: what this page opens on, and all that can wait in it.
  bool get _isObserved => _state == _states.first;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final api = LawSearchRepository(widget.auth.api);

    return LegalPage(
      module: LegalModule.sources,
      title: strings('legal.lawSearch.found.title'),
      auth: widget.auth,
      filters: widget.filters,
      follows: const {ViewPart.place},
      hasSides: true,
      regions: (context, subject) => [
        // None of it is among what an engagement opens, whatever led somebody here.
        if (_desk.fromOutside)
          StateBlock(state: LoadState.empty, title: strings('legal.source.notHere'))
        else ...[
          // Over the answer and not in it: another state can be asked for while one is on its way, and where it failed.
          Semantics(
            container: true,
            label: strings('legal.lawSearch.found.stateLabel'),
            child: Segments<String>(
              isWide: true,
              choices: [
                for (final state in _states)
                  (state, strings('legal.lawSearch.found.states.$state')),
              ],
              chosen: _state,
              onChoose: (state) => setState(() => _state = state),
            ),
          ),
          AsyncSection<Json>(
            // An answer to what was asked before is dropped with the part that asked for it.
            key: ValueKey((_state, _topic, '${subject.view}')),
            rows: 6,
            panel: true,
            load: () => api.found(state: _state, topic: _topic, view: subject.view),
            builder: (context, answer) => _Found(
              answer: answer,
              state: _state,
              topic: _topic,
              isNarrowed: _topic != null || subject.view.isNotEmpty,
              desk: _desk,
              page: (page) =>
                  api.found(state: _state, topic: _topic, view: subject.view, page: page),
              onTopic: (topic) => setState(() => _topic = topic),
              toLooking: _isObserved
                  ? () => openPage<void>(
                      context,
                      LawSearchScreen(auth: widget.auth, filters: widget.filters),
                    )
                  : null,
            ),
          ),
        ],
      ],
    );
  }
}

/// What was found and became of it as was asked: how many, the days their texts name, the one that is looked at now, and
/// the others.
class _Found extends StatefulWidget {
  const _Found({
    required this.answer,
    required this.state,
    required this.topic,
    required this.isNarrowed,
    required this.desk,
    required this.page,
    required this.onTopic,
    required this.toLooking,
  });

  final Json answer;
  final String state;
  final String? topic;
  final bool isNarrowed;
  final Desk desk;
  final Future<Json> Function(int page) page;
  final ValueChanged<String?> onTopic;

  /// Where they are looked for, for a list that would be filled from there.
  final VoidCallback? toLooking;

  @override
  State<_Found> createState() => _FoundState();
}

class _FoundState extends State<_Found> {
  /// The most lanes of days that are read at a glance.
  static const _lanes = 3;

  int _at = 0;

  Json get _meta => mapOf(widget.answer['meta']);
  List<Json> get _rows => rowsOf(widget.answer['data']);
  int get _total => (_meta['total'] as num?)?.toInt() ?? _rows.length;
  bool get _waits => widget.state == 'observed';

  /// All of them are here, so what they agree on may be said of all.
  bool get _isAll => _total == _rows.length;

  String _w(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('legal.lawSearch.found.$key', args);

  Future<void> _open(Json one) async {
    await openPage<void>(context, SourceScreen(desk: widget.desk, id: idOf(one['id'])));
    if (mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final rows = _rows;
    return Sides([
      ...gripped(
        context,
        above: (grip) => _lead(context, grip),
        below: rows.isEmpty
            ? null
            : _waits
            ? (grip) => _turn(context, grip)
            : (grip) => _others(context, grip),
      ),
      if (_waits && _hasOthers) Aside(_others(context, null)),
    ]);
  }

  /// Whether there are rows beneath what leads. What a found page may be used for stands at their foot, or with what leads.
  bool get _hasOthers => _rows.isNotEmpty && (!_waits || _total > 1);

  /// How many there are, and the day each of their texts says it takes effect. Where none names a day, one dot for each.
  Widget _lead(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final now = today();
    final dated = [
      if (widget.state != 'set_aside')
        for (final one in _rows)
          if (one['effective_on'] case final String day) (one, day),
    ]..sort((a, b) => a.$2.compareTo(b.$2));
    // What is still to come before what holds already: that is what hurries.
    final near = [
      ...dated.where((one) => one.$2.compareTo(now) >= 0),
      ...dated.reversed.where((one) => one.$2.compareTo(now) < 0),
    ].take(_lanes).toList();

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (_total == 0) ...[
              ProseText(
                _w(switch ((widget.isNarrowed, widget.state)) {
                  (true, _) => 'noneNarrowed',
                  (_, 'taken_up') => 'noneTakenUp',
                  (_, 'set_aside') => 'noneSetAside',
                  _ => 'noneYet',
                }),
                style: context.type.titleLarge,
              ),
              if (widget.toLooking case final open?) LeadsOn(_w('toLooking'), open),
            ] else ...[
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  LeadCount(_total),
                  if (_waits) SmallWords([strings('legal.source.nobodySaid')]),
                ],
              ),
              if (near.isNotEmpty) ...[
                InHue(
                  (hues) => hues.amber,
                  child: DaysAround(
                    [
                      for (final (one, day) in near)
                        DayOf(
                          calledFound(strings, one),
                          daysBetween(now, day),
                          says: howFar(strings, daysBetween(now, day)),
                          about:
                              '${strings('legal.lawSearch.one.effective')} ${isolated(formats.date(day))}',
                          onOpen: () => _open(one),
                        ),
                    ],
                    says: strings('legal.lawSearch.one.effective'),
                    today: strings('legal.when.today'),
                  ),
                ),
                // A day beyond the first pages could be nearer than these.
                if (!_isAll)
                  SmallWords([
                    strings('legal.inbox.firstOnly', {
                      'shown': formatsOf(context).count(_rows.length),
                      'total': formatsOf(context).count(_total),
                    }),
                  ]),
              ] else
                CountDots([
                  (
                    _w('states.${widget.state}'),
                    _total,
                    (hues) => switch (widget.state) {
                      'taken_up' => hues.teal,
                      'set_aside' => hues.mute,
                      _ => hues.sky,
                    },
                  ),
                ], says: _w('states.${widget.state}')),
            ],
            if (!_hasOthers) SmallWords([_w('note')]),
            AboveGrip(grip, child: _subject(context)),
          ],
        ),
      ),
    );
  }

  /// The subject all of it is narrowed to.
  Widget _subject(BuildContext context) {
    final strings = Strings.of(context);
    final subjects = [
      ('', _w('anySubject'), null),
      for (final one in rowsOf(_meta['subjects']))
        ('${one['code']}', saidOf(strings, one) ?? '${one['code']}', null),
    ];
    final chosen = subjects.where((one) => one.$1 == widget.topic).firstOrNull;

    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: ScopePick(
        label: strings('legal.place.subject'),
        value: chosen?.$2 ?? widget.topic ?? subjects.first.$2,
        onClear: widget.topic == null ? null : () => widget.onTopic(null),
        onTap: () async {
          final topic = await showChoiceSheet<String>(
            context,
            title: strings('legal.place.subject'),
            value: widget.topic ?? '',
            choices: subjects,
          );
          if (topic != null && mounted) widget.onTopic(topic == '' ? null : topic);
        },
      ),
    );
  }

  /// The one nobody has said anything about that stands there now: what it is, the sentence its day was read from, and the
  /// way to it. It is decided on its own page, where its words are.
  Widget _turn(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final rows = _rows;

    return WorkTurn(
      grip: grip,
      rank: _meta['may_decide'] == true ? Rank.signal : Rank.usual,
      keys: [for (final one in rows) one['id'] as Object],
      isCounted: _isAll,
      title: (at) => _foundOn(rows[at]),
      onTurn: (at) => setState(() => _at = at),
      builder: (context, at) {
        final one = rows[at];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            InkWell(
              onTap: () => _open(one),
              child: MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.25,
                child: Text(
                  calledFound(strings, one),
                  textDirection: directionOf(calledFound(strings, one)),
                  textAlign: readersEdge(context),
                  style: context.type.headlineSmall,
                ),
              ),
            ),
            Text(_whereOf(strings, one), style: context.type.titleSmall),
            if (one['effective_quote'] case final String quote when quote.isNotEmpty)
              QuoteText(quote),
            ?_news(strings, one),
          ],
        );
      },
      act: (at) => [
        RecordAct(_w('openSource'), () async {
          await _open(rows[at]);
          return null;
        }),
      ],
      foot: (context, at) => _address(context, rows[at], how: true),
    );
  }

  String _foundOn(Json one) =>
      _w('foundOn', {'date': isolated(formatsOf(context).date(one['found_at'] as String?))});

  String _whereOf(Strings strings, Json one) => together(strings, [
    nameOf(strings, one['jurisdiction']),
    nameOf(strings, one['authority']),
    amidLine(saidOf(strings, one['topic_name']) ?? ''),
  ]);

  /// That it could not be read, or that something in it changed since.
  Widget? _news(Strings strings, Json one) {
    final open = (one['open_changes'] as num?)?.toInt() ?? 0;
    final why = mapOrNull(one['not_read']);
    if (open == 0 && why == null) return null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (why != null) NewsMark(_w('notRead', {'why': saidOf(strings, why)}), news: News.watch),
        if (open > 0)
          NewsMark(strings.plural('legal.lawSearch.found.changesWaiting', open), news: News.watch),
      ],
    );
  }

  /// An address runs from left to right in either language.
  Widget _address(BuildContext context, Json one, {bool how = false}) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      if (how) Text(saidOf(Strings.of(context), one['how']) ?? '', style: context.type.bodySmall),
      Text(
        '${one['url'] ?? ''}',
        textDirection: TextDirection.ltr,
        textAlign: readersEdge(context),
        style: context.type.bodySmall,
      ),
    ],
  );

  Widget _others(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final rows = _rows;
    // Where all of them are of one place and subject it is said once, over them.
    final places = {for (final one in rows) _whereOf(strings, one)};
    final shared = _isAll && places.length == 1 ? places.first : null;
    final now = _waits ? rows[_at.clamp(0, rows.length - 1)]['id'] : null;

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Semantics(
                header: true,
                child: Headline(shared ?? _w('states.${widget.state}')),
              ),
            ),
            PagedRows(
              first: widget.answer,
              page: widget.page,
              row: (one) => _row(context, one, isPlaced: shared != null),
              together: (rows) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final one in rows)
                    if (one['id'] != now) _row(context, one, isPlaced: shared != null),
                ],
              ),
            ),
            SmallWords([_w('note')]),
          ],
        ),
      ),
    );
  }

  /// What it is called, where it is from and what became of it, the reason it was set aside, and its address.
  Widget _row(BuildContext context, Json one, {required bool isPlaced}) {
    final strings = Strings.of(context);
    final aside = mapOrNull(one['set_aside']);

    return EntryRow(
      name: calledFound(strings, one),
      about: [
        if (!isPlaced) _whereOf(strings, one),
        together(strings, [_foundOn(one), amidLine(saidOf(strings, one['how']))]),
        if (one['taken_up_at'] case final at?)
          foundBy(context, 'takenUpBy', one['taken_up_by'], at),
        if (aside != null) foundBy(context, 'setAsideBy', aside['by'], aside['at']),
      ].where((line) => line.isNotEmpty).join('\n'),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          if (aside?['why'] case final String why) QuoteText(why),
          ?_news(strings, one),
          _address(context, one),
        ],
      ),
      goesOn: true,
      onTap: () => _open(one),
    );
  }
}

/// What a found page is called. One with no title of its own goes by its site, and not by an address
/// that stands beneath it already.
String calledFound(Strings strings, Json one) {
  final name = nameOf(strings, one) ?? '${one['title'] ?? one['url'] ?? ''}';
  if (!RegExp('^https?://', caseSensitive: false).hasMatch(name)) return name;

  return Uri.tryParse('${one['url'] ?? name}')?.host ?? name;
}
