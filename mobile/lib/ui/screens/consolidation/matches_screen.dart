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
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart';
import '../legal/compliance_pieces.dart' show FactRow, StateChip;
import '../legal/market_pieces.dart' show openAndReturn;
import '../legal/paper_pieces.dart' show LinkText, PanelRow, ReachBar, RecordAct, RecordHead;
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
    if (words case final String said) sayDone(context, said);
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
  RecordAct _verifying(Json match) {
    final (id, seen) = (idOf(match['id']), match['digest']);
    if (match['needs_note'] != true) {
      return RecordAct(_word('verify'), () => _decide(id, 'verified', seen: seen));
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
    primary: true,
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
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Semantics(
            liveRegion: true,
            child: ProseText(
              strings.plural('consolidation.matches.ticked', chosen.length),
              style: Theme.of(context).textTheme.titleMedium,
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
      rows: 3,
      regions: (context, answer) => [
        LinkText(
          _word('showAll'),
          onTap: () => openAndReturn(context, GroupMatchesScreen(desk: desk)),
        ),
        if (_left.isNotEmpty) RefusalNote(_left),
        Card(clipBehavior: Clip.antiAlias, child: _pair(desk, answer, alone: true)),
      ],
    ),
  ];

  List<Widget> _all(GroupDesk desk) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return [
      RecordHead(title: desk.nameIn(strings), lines: [_word('subtitle')]),
      if (desk.prepares) GroupActs([_finding], fill: true, done: _found),
      ChoiceMenu<String>(
        label: _word('state'),
        value: _state,
        choices: [
          for (final state in _lists)
            (
              state,
              switch (state == _contacts ? _waiting : _counts[state]) {
                final many? => _word('counted', {
                  'what': _word('states.$state'),
                  'n': isolated(formats.count(countOf(many))),
                }),
                null => _word('states.$state'),
              },
            ),
        ],
        onChanged: (state) => _show(state ?? _state),
      ),
      if (_state != _contacts)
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
      if (_left.isNotEmpty) RefusalNote(_left),
      if (_state == _alone)
        LoneDocuments(
          key: ValueKey(_span),
          desk,
          span: _span,
          company: _narrowed['company_id'],
          onPaired: () => _show('candidate'),
        )
      else if (_state == _contacts)
        GroupContacts(desk, load: _askContacts)
      else
        AsyncSection<Json>(
          key: ValueKey('$_state $_narrowed'),
          load: () => _ask(1),
          rows: 4,
          builder: (context, answer) => PagedCard(
            title: _word('states.$_state'),
            head: [?_choosing(desk)],
            first: answer,
            page: _ask,
            row: (match) => _pair(desk, match),
            empty: _word('none.$_state'),
          ),
        ),
    ];
  }

  /// The way into choosing several, everything on the page at once, and the way out again.
  Widget? _choosing(GroupDesk desk) {
    // One with a document that is not here any more cannot be verified, and is decided on its own.
    final whole = {
      for (final match in _shown)
        if (match['digest'] != null) idOf(match['id']),
    };
    if (!desk.prepares || _state != 'candidate' || whole.length < 2) return null;
    final strings = Strings.of(context);

    return Wrap(
      spacing: 8,
      children: [
        if (_chosen == null)
          TextButton(
            onPressed: () => setState(() => _chosen = const {}),
            child: Text(_word('choose')),
          )
        else ...[
          TextButton(
            onPressed: () => setState(() => _chosen = whole),
            child: Text(_word('chooseAll')),
          ),
          TextButton(
            onPressed: () => setState(() => _chosen = null),
            child: Text(strings('app.cancel')),
          ),
        ],
      ],
    );
  }

  Widget _pair(GroupDesk desk, Json match, {bool alone = false}) {
    final (id, chosen) = (idOf(match['id']), _chosen);
    final state = codeOf(match['state']);
    final pair = _Pair(desk, match, says: alone, opens: chosen == null);
    if (chosen != null) {
      final sold = mapOrNull(match['sold']);

      return CheckboxListTile(
        controlAffinity: ListTileControlAffinity.leading,
        contentPadding: const EdgeInsetsDirectional.only(start: 4),
        value: chosen.contains(id),
        enabled: match['digest'] != null,
        checkboxSemanticLabel: _word('chooseOne', {
          'name': sold == null ? '' : documentName(Strings.of(context), sold),
        }),
        onChanged: (on) => setState(
          () => _chosen = {
            for (final one in chosen)
              if (one != id) one,
            if (on ?? false) id,
          },
        ),
        title: pair,
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        pair,
        if (desk.prepares)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
            child: GroupActs([
              if (match['digest'] != null && match['counts'] != true) _verifying(match),
              if (state == 'candidate')
                _refusing([id], quiet: true)
              else
                RecordAct(_word('undo'), () => _decide(id, 'candidate'), quiet: true),
            ], done: _done),
          ),
      ],
    );
  }
}

/// One dealing: both documents, what is left between them, and why they were put together.
class _Pair extends StatelessWidget {
  const _Pair(this.desk, this.match, {required this.says, required this.opens});

  final GroupDesk desk;
  final Json match;

  /// Its state is not said by the list it stands in.
  final bool says;
  final bool opens;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    String word(String key, [Map<String, Object?>? args]) =>
        strings('consolidation.matches.$key', args);

    return PanelRow(
      children: [
        if (says)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StateChip(said(strings, match['state']), matchSignal(match['state'])),
          ),
        for (final side in const ['sold', 'bought'])
          DocumentLines(desk, mapOrNull(match[side]), label: word(side), opens: opens),
        if (match['difference'] case final difference?)
          AmountRow(word('difference'), Metric.from(difference), signed: true)
        else
          FactRow(word('difference'), value: word('noDifference'), quiet: true),
        ProseText(said(strings, match['basis']), style: small),
        for (final remark in rowsOf(match['remarks']))
          ProseText(
            said(strings, remark),
            style: isOpen(remark, match)
                ? small?.copyWith(
                    color: PremierColors.of(context).warning,
                    fontWeight: FontWeight.w600,
                  )
                : small,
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
