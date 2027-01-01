/// The work of an office: first what waits for the reader, then what goes on now, what is held up and why, what
/// comes next and what was done, or all of it as a list. What the law and the strategy ask for stands among it.
/// Nothing is moved here: work moves only by what happens.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/led_list.dart' show LedPair;
import '../memory/memory_words.dart' show anywhere;
import '../parts/foot.dart';
import '../workforce_page.dart';
import 'give_work.dart';
import 'work_board.dart';
import 'work_words.dart';

class WorkScreen extends StatefulWidget {
  const WorkScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `as` (`list`), `part`, `from`, `who`, `q` and `sort`, as a link named them.
  final Map<String, String> start;

  @override
  State<WorkScreen> createState() => _WorkScreenState();
}

class _WorkScreenState extends State<WorkScreen> {
  static const _names = ['part', 'from', 'who', 'q', 'sort'];

  final _foot = FootActs();
  late bool _isList = widget.start['as'] == 'list';

  /// What the list opens with: what a link named, or what was asked for on the board.
  late Map<String, String> _opensWith = {for (final name in _names) name: ?widget.start[name]};

  /// Whoever a link named, by name once a row of theirs is here.
  Json? _named;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  void _list(Map<String, String> narrowed) => setState(() {
    _isList = true;
    _opensWith = narrowed;
  });

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.work',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final strings = Strings.of(context);
      final work = OrdersRepository(office.desk);
      final tabs = CenterTabs(
        tabs: [
          for (final way in const ['board', 'list']) (way, workSay(strings, 'board.$way')),
        ],
        value: _isList ? 'list' : 'board',
        onChanged: (way) => setState(() {
          _isList = way == 'list';
          _opensWith = const {};
        }),
      );

      return [
        if (_isList) ...[
          tabs,
          _all(context, office, work),
        ] else
          AsyncSection<Json>(
            rows: 6,
            load: work.board,
            builder: (context, told) => _board(context, office, told, tabs),
          ),
      ];
    },
  );

  // ─── Giving ───

  Widget _withGiving(Json meta, Widget child) => SaysItsActs(
    _foot,
    acts: [
      if (listOf(meta['may']).contains('give'))
        PageAct.taking(
          workSay(Strings.of(context), 'give.open'),
          (page) => giveWork(page, auth: widget.auth, filters: widget.filters),
        ),
    ],
    child: child,
  );

  VoidCallback? _tap(BuildContext context, String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  // ─── The board ───

  /// The column whose rows stand beneath, once somebody chose one.
  String? _part;

  Widget _board(BuildContext context, OfficeSubject office, Json told, Widget tabs) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    final (data, meta) = (mapOf(told['data']), mapOf(told['meta']));
    final parts = {for (final one in rowsOf(data['parts'])) '${one['part']}': one};
    final yours = [
      for (final group in rowsOf(data['yours']))
        if (manyOf(group) > 0) group,
    ];
    final isEmpty = parts.values.every((one) => manyOf(one) == 0) && !office.isNarrowed;
    VoidCallback? tap(String? link) => _tap(context, link);
    final part = _part ?? partFirstRead(parts);
    final shown = parts[part] ?? const {};
    final mine = yours.where((one) => one['what'] == 'yours').firstOrNull;
    final first = WaitsForYou.firstOf(yours);
    final others = WaitsForYou.othersOf(yours);
    final asked = WaitsForYou.manyAsked(yours);
    final rest = [
      for (final row in rowsOf(shown['rows']))
        // What stands on lime is not said again under it.
        if (row['id'] != first?.$2['id'] || row['from'] != first?.$2['from']) row,
    ];

    Widget lead(Cuts? grip) => WorkColumns(
      parts,
      chosen: part,
      onChoose: (chosen) => setState(() => _part = chosen),
      foot: first == null && mine == null ? t('yours.none') : null,
      asOf: meta['as_of'],
      grip: grip,
    );

    return _withGiving(
      meta,
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          WhileUnderWay(isOn: manyOf(parts['now']) > 0),
          tabs,
          if (isEmpty && yours.isEmpty)
            Tile(
              rank: Rank.lead,
              child: Blank(title: t('board.nothing'), body: t('board.nothingSays')),
            )
          else ...[
            // What the reader has in hand themselves is no question to them: it stands with its rows further down.
            if (first == null)
              lead(null)
            else
              LedPair(
                isBeside: true,
                above: lead,
                below: (grip) => WaitsForYou(
                  yours,
                  tap: tap,
                  onMine: () => _list(const {'who': 'me'}),
                  grip: grip,
                ),
              ),
            Sides([
              if (rest.isNotEmpty || manyOf(shown) == 0)
                WorkLines(
                  rest,
                  tap: tap,
                  title: t('board.$part'),
                  none: manyOf(shown) == 0 ? t('board.none.$part') : null,
                  foot: manyOf(shown) > rowsOf(shown['rows']).length
                      ? Act(
                          t('board.all', {'n': countOf(context, manyOf(shown))}),
                          isWide: true,
                          onPressed: () => _list({'part': part}),
                        )
                      : null,
                ),
              if (others.isNotEmpty)
                Aside(
                  WorkLines(
                    others,
                    tap: tap,
                    title: workPhone(strings, 'board.alsoYours'),
                    // The board brings the first of each kind. The page of what waits for the reader has them all.
                    foot: switch (tap('/workforce/my-work')) {
                      final all? when asked > others.length + 1 => Act(
                        strings.plural('workforce.work.yours.all', asked),
                        isWide: true,
                        onPressed: all,
                      ),
                      _ => null,
                    },
                  ),
                ),
              if (mine != null)
                Aside(
                  WorkLines(
                    rowsOf(mine['rows']),
                    tap: tap,
                    title: inLanguage(strings, mine['label'], mine['label_ar']),
                    foot: manyOf(mine) > rowsOf(mine['rows']).length
                        ? Act(
                            strings.plural('workforce.work.yours.all', manyOf(mine)),
                            isWide: true,
                            onPressed: () => _list(const {'who': 'me'}),
                          )
                        : null,
                  ),
                ),
            ]),
          ],
        ],
      ),
    );
  }

  // ─── The list ───

  Widget _all(BuildContext context, OfficeSubject office, OrdersRepository work) {
    final strings = Strings.of(context);
    String t(String key) => workSay(strings, key);
    final opensWith = office.stillFor(_opensWith);
    final who = opensWith['who'];
    final isOther = whomIn(who) != null;

    return CenterList(
      key: ValueKey('$opensWith'),
      title: '',
      search: t('list.find'),
      start: opensWith,
      isNarrowed: office.isNarrowed,
      filters: [
        FormAsk.choice('part', t('list.part'), [
          for (final part in boardParts) (part, t('board.$part'), null),
          ('all', t('list.all'), null),
        ]),
        FormAsk.choice('who', t('list.who'), [
          ('me', t('list.me'), null),
          ('nobody', t('list.nobody'), null),
          if (isOther)
            (
              who!,
              isolated(inLanguage(strings, _named?['name'], _named?['name_ar']) ?? t('list.oneOf')),
              null,
            ),
        ]),
        FormAsk.choice('from', t('list.from'), [
          for (final from in workFrom) (from, t('from.$from'), null),
        ]),
        FormAsk.choice('sort', t('list.sort'), [('newest', t('list.newest'), null)]),
      ],
      ask: (narrowed, page) async {
        final answer = await work.tasks({'part': 'open', ...narrowed}, page);
        final first = mapOrNull(rowsOf(answer['data']).firstOrNull?['who']);
        if (mounted && isOther && _named == null && first?['id'] == who) {
          setState(() => _named = first);
        }

        return answer;
      },
      none: (_, {required isNarrowed}) => t(isNarrowed ? 'list.none' : 'board.nothingSays'),
      row: (row) => WorkLine(row, tap: (link) => _tap(context, link)),
      leads: (context, rows, about) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          about.line(),
          WorkLines(rows, tap: (link) => _tap(context, link)),
        ],
      ),
    );
  }
}
