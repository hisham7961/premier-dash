/// What companies of the group sold to each other, both sides together.
///
/// A pair is proposed from what is recorded and says why. It is taken out of a report once somebody
/// has verified it, and what the two sides do not agree on stays in sight. Beside the pairs stand the
/// documents without one and the contacts nobody has settled.
///
/// Verifying sends back what was on the screen. Where that has changed since, nothing is verified and
/// the page shows what is there now.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/consolidation.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../kit/segments.dart' as kit show Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/market_pieces.dart' show openAndReturn;
import '../legal/paper_pieces.dart' show ReachBar, RecordAct;
import '../legal/searched_list.dart' show NarrowedBy;
import 'alone_documents.dart';
import 'group_contacts.dart';
import 'group_pieces.dart';

const _alone = 'alone';
const _contacts = 'contacts';
const _lists = ['candidate', 'verified', 'refused', _alone, _contacts];

class GroupMatchesScreen extends StatefulWidget {
  const GroupMatchesScreen({super.key, required this.desk, this.match, this.list});

  final GroupDesk desk;

  /// The one pair a report led to. Null for all of them.
  final int? match;

  /// The list it opens with, under the name the web's address has for it. Null for what waits to be
  /// checked.
  final String? list;

  @override
  State<GroupMatchesScreen> createState() => _GroupMatchesScreenState();
}

class _GroupMatchesScreenState extends State<GroupMatchesScreen> {
  final _page = GlobalKey<SectionedPageState>();

  late String _state = _lists.contains(widget.list) ? widget.list! : _lists.first;

  /// `company_id`, `from` and `to`, as far as somebody narrowed it.
  Map<String, String> _narrowed = const {};

  /// How many there are of each, as the last answer said.
  Json _counts = const {};

  /// How many contacts nobody has settled. Null until that is known.
  int? _waiting;

  /// The pairs on screen, page after page.
  List<Json> _shown = const [];

  /// Those chosen to be decided on together. Null while nobody chooses several.
  Set<int>? _chosen;

  /// Why some of several were left as they were.
  List<String> _left = const [];

  String _word(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('consolidation.matches.$key', args);

  Future<Json> _ask(int page) async {
    // Beside the pairs only their number is said, so whether it comes holds nothing up.
    if (_waiting == null) _askContacts().ignore();
    final (state, narrowed) = (_state, _narrowed);
    final answer = await widget.desk.repository.matches({
      ...narrowed,
      'state': state,
      'page': page,
    });
    // An answer that comes after somebody has gone on to another list is not about what they see.
    if (mounted && state == _state && identical(narrowed, _narrowed)) {
      setState(() {
        _counts = mapOf(mapOf(answer['meta'])['counts']);
        _shown = [if (page > 1) ..._shown, ...rowsOf(answer['data'])];
      });
    }

    return answer;
  }

  Future<Json> _askContacts() async {
    final answer = await widget.desk.repository.contacts();
    if (mounted) setState(() => _waiting = countOf(mapOf(answer['meta'])['open']));

    return answer;
  }

  void _show(String state) => setState(() {
    _state = state;
    _chosen = null;
    _left = const [];
  });

  void _narrow(Map<String, String> to) => setState(() {
    _narrowed = {
      for (final MapEntry(key: name, :value) in to.entries)
        if (value.isNotEmpty) name: value,
    };
    _chosen = null;
  });

  Future<void> _done(Object? words) async {
    if (words case final String said) toast(context, said);
    setState(() => _chosen = null);
    await _page.currentState?.refresh();
  }

  // ─── What a person decides ───

  Future<Object?> _decide(int match, String state, {Object? seen, String? note}) async {
    setState(() => _left = const []);

    try {
      await widget.desk.repository.decideOn(match, state, seen: seen, note: note);
    } on ApiException catch (cause) {
      // What the server would not take may have changed since it was shown.
      if (cause.status == 422) await _page.currentState?.refresh();
      rethrow;
    }

    return _word('is.$state');
  }

  /// Where a contact is not known for certain, whoever verifies the pair says why the two belong
  /// together.
  RecordAct _verifying(Json match, {bool leads = false}) {
    final (id, seen) = (idOf(match['id']), match['digest']);
    if (match['needs_note'] != true) {
      return RecordAct(_word('verify'), () => _decide(id, 'verified', seen: seen), primary: leads);
    }

    final strings = Strings.of(context);

    return RecordAct.asking(
      _word('verify'),
      () => FormSheet(
        title: _word('verifyTitle'),
        body: [
          for (final remark in rowsOf(match['remarks']))
            if (isOpen(remark, match)) said(strings, remark),
        ].join(' '),
        action: _word('verify'),
        asks: (_) => [FormAsk.words('note', _word('whyInside'), lines: 3, required: true)],
        send: (answers) => _decide(id, 'verified', seen: seen, note: '${answers['note']}'.trim()),
      ),
    );
  }

  /// The same said of several. One that cannot be is left as it was, and why is said by the pair it
  /// is about. Answers with how many were done.
  Future<int> _decideAll(Iterable<int> matches, String state, {Json? seen, String? note}) async {
    final strings = Strings.of(context);
    final names = {
      for (final match in _shown)
        if (mapOrNull(match['sold']) case final sold?) match['id']: documentName(strings, sold),
    };
    final answer = await widget.desk.repository.decideOnAll(
      [...matches],
      state,
      seen: seen,
      note: note,
    );

    if (mounted) {
      setState(
        () => _left = [
          for (final one in rowsOf(answer['left']))
            '${names[one['id']] ?? _word('onePair')}: '
                '${[for (final reason in rowsOf(one['reasons'])) said(strings, reason)].join(' ')}',
        ],
      );
    }

    return listOf(answer['done']).length;
  }

  RecordAct _refusing(Iterable<int> matches, {bool quiet = false}) => RecordAct.asking(
    _word('refuse'),
    () => FormSheet(
      title: Strings.of(context).plural('consolidation.matches.refuseTitle', matches.length),
      body: _word('refuseBody'),
      action: _word('refuse'),
      asks: (_) => [FormAsk.words('note', _word('note'), lines: 3)],
      send: (answers) async {
        final note = '${answers['note'] ?? ''}'.trim();
        final done = await _decideAll(matches, 'refused', note: note.isEmpty ? null : note);

        return done > 0 ? _word('is.refused') : true;
      },
    ),
    quiet: quiet,
  );

  // ─── Looking for them ───

  ({String from, String to}) get _span {
    final months = monthsThatAreOver();

    return (from: _narrowed['from'] ?? months.from, to: _narrowed['to'] ?? months.to);
  }

  List<FormAsk> _days({bool required = false}) => [
    FormAsk.day('from', _word('from'), required: required),
    FormAsk.day('to', _word('to'), required: required),
  ];

  RecordAct get _finding => RecordAct.asking(
    _word('find'),
    () => FormSheet(
      title: _word('findTitle'),
      body: _word('findBody'),
      action: _word('find'),
      held: {'from': _span.from, 'to': _span.to},
      asks: (_) => _days(required: true),
      send: (answers) =>
          widget.desk.repository.findMatches({'from': answers['from'], 'to': answers['to']}),
    ),
  );

  Future<void> _found(Object answer) async {
    final proposed = countOf(mapOf(answer)['proposed']);
    _show('candidate');
    await _done(
      proposed > 0
          ? Strings.of(context).plural('consolidation.matches.found', proposed)
          : _word('foundNone'),
    );
  }

  Future<void> _narrowIt(GroupDesk desk) async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _narrowed,
        asks: (_) => [
          FormAsk.choice('company_id', _word('company'), companyChoices(strings, desk.companies)),
          ..._days(),
        ],
        send: (answers) async => answers,
      ),
    );
    if (answers == null || !mounted) return;
    _narrow({for (final MapEntry(key: name, :value) in answers.entries) name: '${value ?? ''}'});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return GroupPage(
      desk: widget.desk,
      title: strings('consolidation.tabs.${GroupPart.matches.name}'),
      figures: true,
      page: _page,
      bar: switch (_chosen) {
        final chosen? when chosen.isNotEmpty => _bar(chosen),
        _ => null,
      },
      regions: (context, desk) => widget.match == null ? _all(desk) : _one(desk, widget.match!),
    );
  }

  Widget _bar(Set<int> chosen) {
    final strings = Strings.of(context);

    return ReachBar(
      hasSides: true,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Semantics(
            liveRegion: true,
            child: ProseText(
              strings.plural('consolidation.matches.ticked', chosen.length),
              style: context.type.titleMedium,
            ),
          ),
          GroupActs([
            RecordAct(_word('verify'), () async {
              final done = await _decideAll(
                chosen,
                'verified',
                seen: {
                  for (final match in _shown)
                    if (chosen.contains(idOf(match['id']))) '${match['id']}': match['digest'],
                },
              );

              return done > 0 ? strings.plural('consolidation.matches.verifiedMany', done) : true;
            }, primary: true),
            _refusing(chosen),
          ], done: _done),
        ],
      ),
    );
  }

  List<Widget> _one(GroupDesk desk, int match) => [
    GroupRecord(
      load: () => desk.repository.match(match),
      regions: (context, answer) => [
        if (_left.isNotEmpty) RefusalNote(_left),
        Tile(
          rank: Rank.lead,
          child: Builder(builder: (context) => _whole(desk, answer, says: true)),
        ),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Act(
            _word('showAll'),
            after: Signs.onward,
            onPressed: () => openAndReturn(context, GroupMatchesScreen(desk: desk)),
          ),
        ),
      ],
    ),
  ];

  /// The lists of the page, each with how many are in it. All five are in sight on the piece that leads, in two lines
  /// on a phone: in one line two of them lay beyond its edge, and nobody met the contacts that wait.
  Widget _states() => Wrap(
    spacing: Space.two,
    children: [
      for (final state in _lists)
        kit.Choice(
          // How many are to be checked is what the piece says over them.
          switch (state == _contacts ? _waiting : _counts[state]) {
            final many? when state != 'candidate' => _word('counted', {
              'what': _word('states.$state'),
              'n': isolated(formatsOf(context).count(countOf(many))),
            }),
            _ => _word('states.$state'),
          },
          isOn: state == _state,
          onChange: (_) => state == _state ? null : _show(state),
        ),
    ],
  );

  List<Widget> _all(GroupDesk desk) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return [
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          GroupLead(
            name: _counts['candidate'] == null
                ? _word('between')
                : strings.plural('consolidation.overview.matches', countOf(_counts['candidate'])),
            about: desk.nameIn(strings),
            under: [
              _states(),
              GroupActs([
                if (desk.prepares) _finding,
                if (_state != _contacts && _narrowed.isEmpty)
                  RecordAct(strings('filters.title'), () async {
                    await _narrowIt(desk);

                    return null;
                  }, quiet: true),
              ], done: _found),
              if (_state != _contacts && _narrowed.isNotEmpty)
                NarrowedBy(
                  said: {
                    for (final MapEntry(key: name, :value) in _narrowed.entries)
                      name: const {'from', 'to'}.contains(name)
                          ? '${_word(name)} ${isolated(formats.date(value))}'
                          : companyChoices(
                                  strings,
                                  desk.companies,
                                ).where((choice) => choice.$1 == value).firstOrNull?.$2 ??
                                _word('company'),
                  },
                  onMore: () => _narrowIt(desk),
                  onDrop: (name) => _narrow({..._narrowed, name: ''}),
                ),
            ],
          ),
          if (_left.isNotEmpty) RefusalNote(_left),
        ],
      ),
      if (_state == _alone)
        Aside(
          LoneDocuments(
            key: ValueKey(_span),
            desk,
            span: _span,
            company: _narrowed['company_id'],
            onPaired: () => _show('candidate'),
          ),
        )
      else if (_state == _contacts)
        Aside(GroupContacts(desk, load: _askContacts))
      else
        Aside(
          AsyncSection<Json>(
            key: ValueKey('$_state $_narrowed'),
            load: () => _ask(1),
            shape: Shape.rows(4),
            builder: (context, answer) => _pairs(desk, answer),
          ),
        ),
      // What a pair is and what verifying one does is read once: it stands after what is worked through every day.
      StateLine([
        Caution(
          title: strings('accountKinds.how'),
          body: _word('subtitle'),
          news: News.calm,
          sign: Signs.info,
        ),
      ]),
    ];
  }

  /// The first that waits is read whole and answered where it stands. The others are a line each, and open there.
  Widget _pairs(GroupDesk desk, Json answer) {
    final all = rowsOf(answer['data']);
    final isChoosing = _chosen != null;
    final first = isChoosing || _state != 'candidate' ? null : all.firstOrNull;
    final isAlone =
        first != null && all.length == 1 && countOf(mapOf(answer['meta'])['last_page']) < 2;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (first != null)
          Tile(
            rank: desk.prepares ? Rank.signal : Rank.usual,
            child: Builder(builder: (context) => _whole(desk, first, leads: desk.prepares)),
          ),
        if (!isAlone)
          PagedCard(
            title: _word('states.$_state'),
            head: [?_choosing(desk)],
            first: answer,
            page: _ask,
            row: (match) => first != null && match['id'] == first['id']
                ? const SizedBox.shrink()
                : isChoosing
                ? _toChoose(match)
                : _folded(desk, match, isOpen: all.length == 1),
            empty: _word('none.$_state'),
          ),
      ],
    );
  }

  /// The way into choosing several, everything on the page at once, and the way out again.
  Widget? _choosing(GroupDesk desk) {
    // One with a document that is not here any more cannot be verified, and is decided on its own.
    final whole = {
      for (final match in _shown)
        if (match['digest'] != null) idOf(match['id']),
    };
    if (!desk.prepares || _state != 'candidate' || whole.length < 2) return null;

    return Padding(
      padding: const EdgeInsets.only(bottom: Space.two),
      child: Wrap(
        spacing: Space.two,
        runSpacing: Space.two,
        children: [
          if (_chosen == null)
            Act(_word('choose'), onPressed: () => setState(() => _chosen = const {}))
          else ...[
            Act(_word('chooseAll'), onPressed: () => setState(() => _chosen = whole)),
            Act(
              Strings.of(context)('app.cancel'),
              kind: ActKind.plain,
              onPressed: () => setState(() => _chosen = null),
            ),
          ],
        ],
      ),
    );
  }

  /// Both documents of a dealing by their numbers, and the two companies with what it came to.
  (String, String) _named(Json match) {
    final strings = Strings.of(context);
    final (sold, bought) = (mapOrNull(match['sold']), mapOrNull(match['bought']));

    return (
      [
        for (final one in [sold, bought])
          one == null ? strings('consolidation.notYours') : documentName(strings, one),
      ].join('  ·  '),
      together(strings, [
        for (final one in [sold, bought])
          if (one != null) companyIn(strings, one['company']),
        if ((sold ?? bought)?['untaxed'] case final amount?) amountIn(strings, amount),
      ]),
    );
  }

  /// What has to be looked into before one is confirmed, and by how much the two are apart. A closed row says it too:
  /// whoever ticks several at once decides on each of them.
  List<String> _toLookInto(Json match, {bool withDifference = false}) {
    final strings = Strings.of(context);
    final difference = Metric.from(match['difference']);

    return [
      if (withDifference && match['difference'] != null && !(difference.decimal?.isZero ?? false))
        '${_word('difference')}: ${amountIn(strings, match['difference'])}',
      // Two papers in two currencies are no two that agree.
      if (match['difference'] == null) '${_word('difference')}: ${_word('noDifference')}',
      for (final remark in rowsOf(match['remarks']))
        if (isOpen(remark, match)) said(strings, remark),
    ];
  }

  Widget _toChoose(Json match) {
    final (id, chosen) = (idOf(match['id']), _chosen ?? const <int>{});
    final (name, about) = _named(match);

    return ChoiceRow(
      name,
      about: [about, ..._toLookInto(match, withDifference: true)].join('\n'),
      isOfSeveral: true,
      isChosen: chosen.contains(id),
      onTap: match['digest'] == null
          ? null
          : () => setState(
              () => _chosen = {
                for (final one in chosen)
                  if (one != id) one,
                if (!chosen.contains(id)) id,
              },
            ),
    );
  }

  Widget _folded(GroupDesk desk, Json match, {required bool isOpen}) {
    final (name, about) = _named(match);
    final difference = Metric.from(match['difference']);
    final isApart = match['difference'] != null && !(difference.decimal?.isZero ?? false);

    return FoldRow(
      key: ValueKey(match['id']),
      name: name,
      about: [about, ..._toLookInto(match)].join('\n'),
      figure: isApart
          ? Figure(difference, marked: false, signed: true, style: EntryRow.figureStyle(context))
          : null,
      under: isApart ? _word('difference') : null,
      isOpen: isOpen,
      within: (_) => _whole(desk, match),
    );
  }

  Widget _whole(GroupDesk desk, Json match, {bool says = false, bool leads = false}) {
    final id = idOf(match['id']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        _Pair(desk, match, says: says),
        if (desk.prepares)
          GroupActs([
            if (match['digest'] != null && match['counts'] != true) _verifying(match, leads: leads),
            if (codeOf(match['state']) == 'candidate')
              _refusing([id], quiet: true)
            else
              RecordAct(_word('undo'), () => _decide(id, 'candidate'), quiet: true),
          ], done: _done),
      ],
    );
  }
}

/// One dealing: both documents facing each other, what is left between them, and why they were put together.
class _Pair extends StatelessWidget {
  const _Pair(this.desk, this.match, {required this.says});

  final GroupDesk desk;
  final Json match;

  /// Its state is not said by the list it stands in.
  final bool says;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.matches.$key', args);
    final difference = mapOrNull(match['difference']);
    Widget side(String name) => DocumentLines(desk, mapOrNull(match[name]), label: word(name));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (says)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: NewsMark(
              said(strings, match['state']),
              news: newsOf(matchSignal(match['state'])),
            ),
          ),
        // Why they were put together, and what is left between them, is what is decided on: it stands before the two papers.
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            FigureRow(
              start: ProseText(said(strings, match['basis']), style: context.type.titleLarge),
              end: difference == null
                  ? Text(word('noDifference'), style: context.type.labelLarge)
                  : Figure(
                      Metric.from(difference),
                      signed: true,
                      marked: false,
                      style: context.type.titleLarge,
                    ),
            ),
            FigureRow(
              start: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  for (final remark in rowsOf(match['remarks']))
                    ProseText(
                      said(strings, remark),
                      style: isOpen(remark, match) ? context.type.labelLarge : small,
                    ),
                ],
              ),
              end: difference == null
                  ? const SizedBox.shrink()
                  : Text(word('difference'), style: small),
            ),
          ],
        ),
        LayoutBuilder(
          // Beside each other where each has the room of its amount.
          builder: (context, room) =>
              room.maxWidth / MediaQuery.textScalerOf(context).scale(1) < 290
              ? Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.four,
                  children: [side('sold'), side('bought')],
                )
              : Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: Space.four,
                  children: [
                    Expanded(child: side('sold')),
                    Expanded(child: side('bought')),
                  ],
                ),
        ),
        if (match['decided_by'] case final name?)
          ProseText(
            word('decidedBy', {
              'name': named(name),
              'on': isolated(formatsOf(context).date('${match['decided_at']}')),
            }),
            style: small,
          ),
        if (match['decision_note'] case final note?) ProseText(isolated('$note'), style: small),
      ],
    );
  }
}
