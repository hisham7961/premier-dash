/// What waits for somebody to look at it: what the sources told otherwise than usual, along its days, and the records that contradict each other. The first of
/// them is answered where it stands.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/trust_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/choice_menu.dart' show showChoiceSheet;
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart' show Acts, FormAsk, formatsOf;
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'changes.dart';
import 'trust_words.dart';

class QuestionsScreen extends StatefulWidget {
  const QuestionsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `state` and `dataset`, as a link named them.
  final Map<String, String> start;

  @override
  State<QuestionsScreen> createState() => _QuestionsScreenState();
}

class _QuestionsScreenState extends State<QuestionsScreen> with Acts, ToldOfOne {
  late bool _isSettled = widget.start['state'] == 'settled';
  List<Json> _datasets = const [];

  /// The contradictions as they were told without a choice among them. What stands first is known only once they are.
  Json? _conflicts;
  var _known = Completer<void>();

  /// What changed as it was told last, and its further pages, read on demand.
  Json? _told;

  /// The changes did not come: what stood beside them stands by itself then.
  bool _isUntold = false;
  final _more = <Json>[];
  var _page = 1;

  void _choose(bool isSettled) => setState(() {
    _isSettled = isSettled;
    _forget();
  });

  void _forget() {
    _conflicts = _told = null;
    _isUntold = false;
    _known = Completer<void>();
    _more.clear();
    _page = 1;
  }

  @override
  void letGo() {
    _datasets = const [];
    _forget();
  }

  /// Each list keeps what it holds where it comes to stand beside the other one.
  final _keys = <String, GlobalKey>{};

  GlobalKey _keyOf(String asked) => _keys.putIfAbsent(asked, GlobalKey.new);

  Future<Json> _contradictions(
    TrustRepository trust,
    Map<String, String> narrowed,
    int page,
  ) async {
    final known = _known;
    try {
      final answer = await trust.conflicts({...narrowed, if (_isSettled) 'state': 'settled'}, page);
      // Not where another company, or those that were settled, was chosen meanwhile.
      if (mounted && identical(known, _known)) {
        setState(() {
          _datasets = rowsOf(mapOf(answer['meta'])['datasets']);
          if (narrowed.isEmpty && page == 1) _conflicts = answer;
        });
      }

      return answer;
    } finally {
      if (!known.isCompleted) known.complete();
    }
  }

  Future<Json> _drifts(TrustRepository trust) async {
    final known = _known;
    final Json told;
    try {
      told = await trust.drifts(isSettled: _isSettled);
    } catch (_) {
      if (mounted && identical(known, _known)) setState(() => _isUntold = _told == null);
      rethrow;
    }
    await known.future;
    if (mounted && identical(known, _known)) {
      setState(() {
        _told = told;
        _isUntold = false;
        _more.clear();
        _page = 1;
      });
    }

    return told;
  }

  Future<void> _readOn(TrustRepository trust) => act(() async {
    final first = _told;
    final told = await trust.drifts(isSettled: _isSettled, page: _page + 1);
    if (!mounted || !identical(first, _told)) return;
    setState(() {
      _page += 1;
      _more.addAll(rowsOf(told['data']));
    });
  });

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.questions',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      nowOf(subject.desk);
      final strings = Strings.of(context);
      final trust = TrustRepository(subject.desk);
      String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);
      VoidCallback? opens(Json one) => enterpriseLink(
        context,
        '/enterprise/questions/conflicts/${one['id']}?entity=${subject.companies.single['id']}',
        auth: widget.auth,
        filters: widget.filters,
      );
      final conflict = _isSettled
          ? null
          : rowsOf(_conflicts?['data']).where((one) => one['state'] == 'open').firstOrNull;

      // In a wide window what is to be answered first and the other contradictions are one column beside the changes, and the
      // register of all changes has the whole width under both.
      final told = _told;
      final hand =
          told != null &&
              _foundIn(told).isNotEmpty &&
              MediaQuery.sizeOf(context).width >= Sides.window
          ? _inHand(trust, told, conflict, opens)
          : null;
      final pieces = <Widget>[
        AsyncSection<Json>(
          key: _keyOf('${subject.desk}drifts$_isSettled'),
          rows: 6,
          panel: true,
          called: t('drifts'),
          load: () => _drifts(trust),
          builder: (context, told) => hand == null
              ? _changes(trust, told, _inHand(trust, told, conflict, opens))
              : _lead(told, null),
        ),
        if (hand != null) Aside(hand(null)),
        CenterList(
          key: _keyOf('${subject.desk}conflicts$_isSettled'),
          title: '',
          called: t('conflicts'),
          start: widget.start,
          isLed: true,
          isNarrowed: _isSettled,
          firstStep: (_) => null,
          filters: [
            if (_datasets.length > 1 || widget.start['dataset'] != null)
              FormAsk.choice('dataset', t('what'), [
                for (final one in _datasets)
                  ('${one['key']}', wordsOf(strings, one['title']), null),
              ]),
          ],
          ask: (narrowed, page) => _contradictions(trust, narrowed, page),
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'noConflicts'),
          leads: (context, rows, about) {
            final rest = [
              for (final one in rows)
                // The one in hand stands over them, where the changes came that it stands beside.
                if (_isUntold || one['id'] != conflict?['id']) one,
            ];
            if (rest.isEmpty && about.filters.isEmpty) return const SizedBox.shrink();

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (_datasets.length > 1 || idOf(about.meta['last_page'] ?? 1) > 1)
                  about.line(above: rows.length - rest.length),
                RowPanel(
                  title: t('conflicts'),
                  children: [
                    for (final one in rest)
                      EntryRow(
                        name: conflictName(strings, one),
                        about: [
                          conflictAbout(context, one),
                          wordsOf(strings, one['weight']),
                          if (_isSettled) wordsOf(strings, one['state_title']),
                        ].join('\n'),
                        goesOn: true,
                        onTap: opens(one),
                      ),
                  ],
                ),
              ],
            );
          },
          row: (_) => const SizedBox.shrink(),
        ),
      ];

      return [
        if (hand == null)
          ...pieces
        else
          Sides([for (final one in pieces) one is CenterList ? Aside(one) : one]),
        if (told != null)
          _bySource(context, trust, told)
        // What was settled can still be asked for.
        else if (_isUntold)
          Tile(
            child: Align(alignment: AlignmentDirectional.centerStart, child: _which(context)),
          ),
      ];
    },
  );

  /// What waits, or what was settled: of the changes and of the contradictions alike.
  Widget _which(BuildContext context) {
    final strings = Strings.of(context);
    String said(bool isSettled) => trustSay(strings, isSettled ? 'settled' : 'waiting');

    return ScopePick(
      label: trustSay(strings, 'state'),
      value: said(_isSettled),
      onTap: () async {
        final chosen = await showChoiceSheet<bool>(
          context,
          title: trustSay(strings, 'state'),
          value: _isSettled,
          choices: [
            for (final one in const [false, true]) (one, said(one), null),
          ],
        );
        if (chosen != null && chosen != _isSettled) _choose(chosen);
      },
    );
  }

  List<Json> _foundIn(Json told) => [...rowsOf(told['data']), ..._more];

  Widget _lead(Json told, Cuts? grip) {
    final found = _foundIn(told);
    final many = mapOf(_conflicts?['meta'])['total'];

    return ChangesLead(
      ToldBy.all(found),
      total: _totalOf(told, found),
      conflicts: many is int ? many : null,
      isSettled: _isSettled,
      grip: grip,
    );
  }

  static int _totalOf(Json told, List<Json> found) => switch (mapOf(told['meta'])['total']) {
    final int total => total,
    _ => found.length,
  };

  /// What is to be answered first: a contradiction, else the first change this reader may look at.
  Widget Function(Cuts? grip)? _inHand(
    TrustRepository trust,
    Json told,
    Json? conflict,
    VoidCallback? Function(Json one) opens,
  ) {
    final mayDecide = mapOf(told['meta'])['may_decide'] == true;
    if (conflict != null) {
      return (grip) =>
          _ConflictInHand(conflict, mayDecide: mayDecide, open: opens(conflict), grip: grip);
    }
    final first = _isSettled
        ? null
        : _foundIn(told).where((one) => one['may_look'] == true).firstOrNull;

    return first == null
        ? null
        : (grip) => ChangeInHand(first, trust: trust, mayDecide: mayDecide, grip: grip);
  }

  Widget _changes(TrustRepository trust, Json told, Widget Function(Cuts? grip)? hand) {
    String t(String key) => trustSay(Strings.of(context), key);

    if (_foundIn(told).isEmpty) {
      return hand?.call(null) ??
          Blank(
            // Where the contradictions did not come, only the changes are known to be none.
            title: t(
              _isSettled
                  ? 'noneFits'
                  : _conflicts == null
                  ? 'noDrifts'
                  : 'nothingWaits',
            ),
            body: _isSettled || mapOf(_conflicts?['meta'])['total'] != 0
                ? null
                : '${t('noConflicts')} ${t('noDrifts')}',
            act: _isSettled ? null : Act(t('seeSettled'), onPressed: () => _choose(true)),
          );
    }
    if (hand == null) return _lead(told, null);

    return Gripping.isFor(context)
        ? Gripping(above: (grip) => _lead(told, grip), below: hand)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [_lead(told, null), hand(null)],
          );
  }

  /// All of them by their source, under what is to be answered first.
  Widget _bySource(BuildContext context, TrustRepository trust, Json told) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);
    final meta = mapOf(told['meta']);
    final found = _foundIn(told);
    final total = _totalOf(told, found);
    if (_isClear(found)) return const SizedBox.shrink();

    return SourceChanges(
      ToldBy.all(found),
      trust: trust,
      mayDecide: meta['may_decide'] == true,
      beside: _which(context),
      isWhole: found.length >= total,
      none: t(_isSettled ? 'noneFits' : 'noDrifts'),
      foot: found.length >= total
          ? null
          : busy || refused != null
          ? MoreRows(
              isReading: busy,
              says: busy ? null : refusals.join('\n'),
              onAgain: () => _readOn(trust),
            )
          : Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink(
                t('andMore', {'n': '${total - found.length}'}),
                onPressed: () => _readOn(trust),
              ),
            ),
    );
  }

  /// Neither kind has anything, and nothing is chosen that could hide it.
  bool _isClear(List<Json> found) =>
      !_isSettled && found.isEmpty && mapOf(_conflicts?['meta'])['total'] == 0;
}

/// The contradiction to answer first: which record, who says it, which figures it holds up, and the way to both sides of
/// it, where the answer is given.
class _ConflictInHand extends StatelessWidget {
  const _ConflictInHand(this.conflict, {required this.mayDecide, required this.open, this.grip});

  final Json conflict;
  final bool mayDecide;
  final VoidCallback? open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: mayDecide ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(trustSay(strings, 'lookFirst'))),
            ProseText(conflictName(strings, conflict), style: FigureSize.head.words(context)),
            ProseText(conflictAbout(context, conflict), style: context.type.bodyMedium),
            ProseText(wordsOf(strings, conflict['weight']), style: context.type.bodyMedium),
            if (open != null)
              Act(
                trustSay(strings, mayDecide ? 'answerIt' : 'openIt'),
                kind: mayDecide ? ActKind.main : ActKind.usual,
                onPressed: open,
              ),
          ],
        ),
      ),
    );
  }
}

/// Of what a contradiction is and its number there.
String conflictName(Strings strings, Json one) => trustSay(strings, 'of', {
  'what': wordsOf(strings, one['dataset_title']),
  'key': isolated('${one['key']}'),
});

/// What kind of contradiction, between whom, and of which day.
String conflictAbout(BuildContext context, Json one) {
  final strings = Strings.of(context);
  final other = one['other_source'];

  return [
    wordsOf(strings, one['kind_title']),
    together(strings, [
      other == null || other == one['source']
          ? trustSay(strings, 'within', {'one': isolated('${one['source']}')})
          : trustSay(strings, 'between', {
              'one': isolated('${one['source']}'),
              'other': isolated('$other'),
            }),
      if (one['day'] != null) isolated(formatsOf(context).dayInList('${one['day']}')),
    ]),
  ].join('\n');
}
