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
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/look/look_words.dart' show WhileUnderWay;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../workforce_page.dart';
import 'give_work.dart';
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

  Widget _board(BuildContext context, OfficeSubject office, Json told, Widget tabs) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, key, args);
    final (data, meta) = (mapOf(told['data']), mapOf(told['meta']));
    final parts = {for (final one in rowsOf(data['parts'])) '${one['part']}': one};
    int many(Object? one) => (mapOf(one)['total'] as num? ?? 0).toInt();
    final yours = [
      for (final group in rowsOf(data['yours']))
        if (many(group) > 0) group,
    ];
    final isEmpty = parts.values.every((one) => many(one) == 0) && !office.isNarrowed;

    return _withGiving(
      meta,
      Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          WhileUnderWay(isOn: many(parts['now']) > 0),
          if (yours.isEmpty)
            SectionCard(title: t('yours.title'), child: ProseText(t('yours.none')))
          else
            for (final group in yours) _yours(context, group),
          tabs,
          if (isEmpty)
            StateBlock(
              state: LoadState.empty,
              title: t('board.nothing'),
              body: t('board.nothingSays'),
            )
          else ...[
            for (final part in boardParts)
              if (parts[part] case final one?)
                RowsCard(
                  title: '${t('board.$part')} ${countOf(context, many(one))}',
                  empty: t('board.none.$part'),
                  action: many(one) > rowsOf(one['rows']).length
                      ? (
                          t('board.all', {'n': countOf(context, many(one))}),
                          () => _list({'part': part}),
                        )
                      : null,
                  rows: [
                    for (final row in rowsOf(one['rows']))
                      WorkLine(row, tap: (link) => _tap(context, link)),
                  ],
                ),
            if (meta['as_of'] != null) SinceWhen(asOf: meta['as_of']),
          ],
        ],
      ),
    );
  }

  /// What waits for the reader in this office, by what is asked of them, with the way to do it.
  Widget _yours(BuildContext context, Json group) {
    final strings = Strings.of(context);
    final what = '${group['what']}';
    final total = (group['total'] as num).toInt();
    final rows = rowsOf(group['rows']);
    final isAsked = const {'asks_you', 'to_approve', 'to_review'}.contains(what);

    return RowsCard(
      title:
          '${inLanguage(strings, group['label'], group['label_ar']) ?? ''} ${countOf(context, total)}',
      rows: [
        for (final row in rows)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              WorkLine(row, tap: (link) => _tap(context, link)),
              if (isAsked)
                if (_tap(context, rowOfWork(strings, row)['to'] as String?) case final open?)
                  Padding(
                    padding: const EdgeInsetsDirectional.symmetric(horizontal: 16),
                    child: LinkLine(workSay(strings, 'yours.act.$what'), open),
                  ),
            ],
          ),
      ],
      foot: [
        if (what == 'yours' && total > rows.length)
          FootButton(
            strings.plural('workforce.work.yours.all', total),
            () => _list(const {'who': 'me'}),
          ),
      ],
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
      title: t('list.title'),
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
    );
  }
}
