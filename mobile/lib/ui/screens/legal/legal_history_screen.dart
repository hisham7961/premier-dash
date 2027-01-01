/// What happened to one legal entity, day by day, the latest first: what was asked, written, decided, filed
/// and put on file, each read from the record that holds it.
///
/// A line the reader may no longer read keeps its day and its kind and says so. Left out, it would
/// read as a day on which nothing happened.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/workspace_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/executive_reviews.dart' show countedOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart' show AsyncSection;
import 'act_sheet.dart';
import 'adviser_acts.dart' show dayIn;
import 'area_pieces.dart' show LeadPress, LeadsOn, SmallWords, gripped;
import 'compliance_dates.dart' show farOff;
import 'history_days.dart';
import 'legal_links.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show recorded;
import 'review_pieces.dart' show ConclusionWord;
import 'searched_list.dart' show PagedRows;

class LegalHistoryScreen extends StatelessWidget {
  const LegalHistoryScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.workspace,
    page: 'legal.legalHistory',
    title: Strings.of(context)('legal.workspace.tabs.history'),
    auth: auth,
    filters: filters,
    entity: true,
    hasSides: true,
    regions: (context, subject) {
      Future<Json> ask(Map<String, String> narrowed, [int page = 1]) => WorkspaceRepository(
        auth.api,
        subject.entityId,
      ).history(kinds: [?narrowed['kind']], from: narrowed['from'], to: narrowed['to'], page: page);

      return [
        AsyncSection<Json>(
          rows: 5,
          load: () => ask(const {}),
          builder: (context, answer) => _History(
            first: answer,
            ask: ask,
            open: (row) => legalLink(context, row['href'] as String?, auth: auth, filters: filters),
          ),
        ),
      ];
    },
  );
}

class _History extends StatefulWidget {
  const _History({required this.first, required this.ask, required this.open});

  final Json first;
  final Future<Json> Function(Map<String, String> narrowed, [int page]) ask;
  final VoidCallback? Function(Json row) open;

  @override
  State<_History> createState() => _HistoryState();
}

class _HistoryState extends State<_History> {
  Map<String, String> _narrowed = const {};

  /// The answer that stands: the black piece speaks of it until the next one is here.
  late Json _answer = widget.first;

  String _said(String key) => Strings.of(context)('legal.workspace.history.$key');

  @override
  void didUpdateWidget(_History oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (!identical(oldWidget.first, widget.first) && _narrowed.isEmpty) _answer = widget.first;
  }

  void _narrow(Map<String, String> to) => setState(() {
    _narrowed = {
      for (final MapEntry(key: name, :value) in to.entries)
        if (value.isNotEmpty) name: value,
    };
    if (_narrowed.isEmpty) _answer = widget.first;
  });

  Future<Json> _ask() async {
    final asked = _narrowed;
    final answer = await widget.ask(asked);
    if (mounted && identical(asked, _narrowed)) setState(() => _answer = answer);

    return answer;
  }

  List<Json> get _kinds => rowsOf(mapOf(_answer['meta'])['kinds']);

  Future<void> _more() async {
    final strings = Strings.of(context);
    final answers = await showSheet<Json>(
      context,
      FormSheet(
        title: strings('filters.title'),
        action: strings('filters.apply'),
        held: _narrowed,
        send: (answers) async => answers,
        asks: (answers) => [
          FormAsk.choice('kind', _said('show'), [
            for (final kind in _kinds)
              (
                '${kind['key']}',
                countedOf(
                  strings,
                  saidOf(strings, kind),
                  formatsOf(context).count(kind['count'] as num?),
                ),
                null,
              ),
          ]),
          FormAsk.day('from', _said('from')),
          FormAsk.day('to', _said('to'), from: dayIn(answers['from'])),
        ],
      ),
    );
    if (answers == null || !mounted) return;

    _narrow({
      for (final MapEntry(key: name, :value) in answers.entries)
        if (value != null) name: '$value',
    });
  }

  @override
  Widget build(BuildContext context) {
    if (rowsOf(widget.first['data']).isEmpty) {
      return Tile(
        child: Blank(title: _said('none'), body: _said('noneBody'), sign: Signs.clock),
      );
    }

    return LayoutBuilder(
      builder: (context, room) => room.maxWidth < Sides.from
          ? Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: gripped(context, above: _lead, below: _days),
            )
          : Sides([_lead(null), Aside(_days(null))]),
    );
  }

  /// How long ago the last thing happened, and what the history is made of: a dot a record, and each kind a press.
  Widget _lead(Cuts? grip) {
    final strings = Strings.of(context);
    final rows = rowsOf(_answer['data']);
    final last = dayIn(rows.firstOrNull?['on']);
    final kinds = [
      for (final kind in _kinds)
        if (idOf(kind['count'] ?? 0) > 0 || '${kind['key']}' == _narrowed['kind'])
          (
            key: '${kind['key']}',
            name: saidOf(strings, kind) ?? '',
            count: idOf(kind['count'] ?? 0),
          ),
    ];
    final chosen = _narrowed['kind'];
    final total = idOf(mapOf(_answer['meta'])['total'] ?? 0);
    HueStep Function(Spectrum) hue(String key) =>
        (hues) => chosen == null || chosen == key ? hueOfKind(key)(hues) : hues.mute;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(
              _said('last'),
              beside: RoundAct(Signs.tune, says: strings('filters.title'), onPressed: _more),
            ),
            ConclusionWord(switch (last) {
              final day? => atStart(
                farOff(
                  strings,
                  DateUtils.dateOnly(day).difference(DateUtils.dateOnly(DateTime.now())).inDays,
                ),
              ),
              null => _said(
                _narrowed['from'] == null && _narrowed['to'] == null ? 'none' : 'noneOfThese',
              ),
            }),
            if (kinds.length > 1)
              CountDots(
                [for (final one in kinds) (one.name, one.count, hue(one.key))],
                says: together(strings, [
                  for (final one in kinds)
                    countedOf(strings, one.name, formatsOf(context).count(one.count)),
                ]),
              ),
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                for (final one in kinds)
                  LeadPress(
                    one.name,
                    formatsOf(context).count(one.count),
                    hue: hueOfKind(one.key),
                    isChosen: chosen == one.key,
                    onTap: () => _narrow({..._narrowed, 'kind': chosen == one.key ? '' : one.key}),
                  ),
              ],
            ),
            if (_narrowed['from'] != null || _narrowed['to'] != null) _span(),
            AboveGrip(grip, child: SmallWords([if (total > 0) recorded(strings, total)])),
          ],
        ),
      ),
    );
  }

  /// The days it is narrowed to, each taken away where it stands.
  Widget _span() => Wrap(
    spacing: Space.two,
    runSpacing: Space.two,
    children: [
      for (final name in const ['from', 'to'])
        if (_narrowed[name] case final day?)
          ScopePick(
            label: _said(name),
            value: countedOf(
              Strings.of(context),
              _said(name),
              isolated(formatsOf(context).date(day)),
            ),
            onTap: _more,
            onClear: () => _narrow({..._narrowed, name: ''}),
          ),
    ],
  );

  Widget _days(Cuts? grip) => AsyncSection<Json>(
    key: ValueKey(_narrowed.toString()),
    initial: _narrowed.isEmpty ? widget.first : null,
    rows: 5,
    grip: grip,
    load: _ask,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final meta = mapOf(answer['meta']);

      return PagedRows(
        first: answer,
        page: (page) => widget.ask(_narrowed, page),
        line: (_) => const SizedBox.shrink(),
        row: (_) => const SizedBox.shrink(),
        together: (rows) => HistoryDays(rows, open: widget.open, grip: grip),
        empty: Tile(
          grip: grip,
          child: BesideGrip(
            grip,
            child: LeadsOn.more(strings('legal.frame.clearFilters'), () => _narrow(const {})),
          ),
        ),
        notes: (rows) => [
          if (idOf(meta['withheld'] ?? 0) case final kept when kept > 0)
            strings.plural('legal.workspace.history.withheld', kept),
          ?enteredHere(strings, rows),
          ?saidOf(strings, meta['consultations_are']),
          _said('body'),
          ?saidOf(strings, meta['statement']),
        ],
      );
    },
  );
}
