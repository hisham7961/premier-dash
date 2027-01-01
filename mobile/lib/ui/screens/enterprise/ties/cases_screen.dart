/// Where two sides of the money do not agree, the largest differences first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/money_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'cases_over_days.dart';
import 'money_parts.dart';

class CasesScreen extends StatefulWidget {
  const CasesScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `kind`, `state`, `currency` and `sort`, as a link named them.
  final Map<String, String> start;

  @override
  State<CasesScreen> createState() => _CasesScreenState();
}

class _CasesScreenState extends State<CasesScreen> with ToldOfOne {
  Json _meta = const {};

  /// The first page of every case, for the piece that leads: what the list is narrowed to changes only the list.
  List<Json> _rows = const [];
  bool _isNarrowed = false;
  String? _state;

  @override
  void letGo() {
    _meta = const {};
    _rows = const [];
    _isNarrowed = false;
    _state = null;
  }

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.cases',
    auth: widget.auth,
    filters: widget.filters,
    hasSides: true,
    regions: (context, subject) {
      nowOf(subject.desk);
      final strings = Strings.of(context);
      final money = MoneyRepository(subject.desk);
      final entity = subject.companies.single['id'];
      String t(String key) => moneySay(strings, key);
      VoidCallback? opens(String path) => enterpriseLink(
        context,
        '$path?entity=$entity',
        auth: widget.auth,
        filters: widget.filters,
      );
      final mayDecide = widget.auth.user?.can('enterprise.reconcile') ?? false;
      final waiting = _rows.where((one) => one['waits_for_a_second'] == true);
      final first = waiting.firstOrNull ?? _rows.firstOrNull;
      final usual = _usualOf(_rows);
      final hasLead = rowsOf(_meta['open']).isNotEmpty;

      return [
        // The list stands at the side from its first moment, so that the lead its answer brings does not have it asked again.
        Sides([
          if (hasLead)
            if (first != null && Gripping.isFor(context))
              Gripping(
                above: (grip) => _missing(context, grip, usual),
                below: (grip) => _first(
                  context,
                  first,
                  grip,
                  isMine: mayDecide,
                  onOpen: opens('/enterprise/cases/${first['id']}'),
                ),
              )
            else
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  _missing(context, null, usual),
                  if (first != null)
                    _first(
                      context,
                      first,
                      null,
                      isMine: mayDecide,
                      onOpen: opens('/enterprise/cases/${first['id']}'),
                    ),
                ],
              ),
          Aside(
            key: const ValueKey('cases'),
            CenterList(
              // The register is the page: its name stands in the bar above and is not said twice.
              title: '',
              counted: (context, total) => strings.plural('enterprise.ties.counted', total),
              // Looking again is an act on this register, so it stands on the register's own line rather than
              // in a bar of its own above everything the page says.
              act: mayDecide
                  ? ActBar(
                      others: [pressAct(t('look'), send: money.look, done: t('looking'))],
                    )
                  : null,
              start: widget.start,
              filters: [
                FormAsk.choice('kind', t('kind'), [
                  for (final one in rowsOf(_meta['kinds']))
                    if (one['count'] != 0 || one['key'] == widget.start['kind'])
                      ('${one['key']}', titleIn(strings, one), null),
                  if (widget.start['kind'] case final named? when _meta.isEmpty) (named, '…', null),
                ]),
                FormAsk.choice('state', t('state'), [
                  for (final one in rowsOf(_meta['states']))
                    ('${one['key']}', titleIn(strings, one), null),
                  if (widget.start['state'] case final named? when _meta.isEmpty)
                    (named, '…', null),
                ]),
                FormAsk.choice('sort', t('sort'), [
                  for (final one in const ['amount', 'age', 'moved']) (one, t('sorts.$one'), null),
                ]),
              ],
              ask: (narrowed, page) async {
                final answer = await money.cases(narrowed, page);
                if (isStillOf(subject.desk)) {
                  setState(() {
                    _meta = mapOf(answer['meta']);
                    _isNarrowed = narrowed.keys.any((key) => key != 'sort');
                    _state = narrowed['state'];
                    if (!_isNarrowed && page == 1) _rows = rowsOf(answer['data']);
                  });
                }

                return answer;
              },
              none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'noCases'),
              // With nothing open there is nothing to narrow: what was closed is one press away, each kind by its name.
              firstStep: (_) => Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  if (mayDecide)
                    ActBar(
                      others: [pressAct(t('look'), send: money.look, done: t('looking'))],
                    ),
                  for (final one in rowsOf(_meta['states']))
                    if (const ['settled', 'accepted'].contains(one['key']))
                      if (enterpriseLink(
                            context,
                            '/enterprise/cases?entity=$entity&state=${one['key']}',
                            auth: widget.auth,
                            filters: widget.filters,
                          )
                          case final go?)
                        WordLink.on('${t('state')}: ${titleIn(strings, one)}', onPressed: go),
                ],
              ),
              // What holds for every row of the register, and what the page is for, stand over the rows and
              // open on a press: they were a paragraph above the figures a reader came to read.
              notes: (answer) => [
                if (_isNarrowed || rowsOf(answer['data']).isNotEmpty) ...[
                  t('subtitle'),
                  t('order'),
                ],
              ],
              row: (one) => hasLead && !_isNarrowed && one['id'] == first?['id']
                  ? const SizedBox.shrink()
                  : CaseTile(
                      one,
                      usual: usual,
                      chosen: _state,
                      onTap: opens('/enterprise/cases/${one['id']}'),
                    ),
            ),
          ),
          // Where the register leads on. A row that opens a page is a row, not a button in a line of its own.
          Aside(
            RowPanel(
              children: [
                for (final (path, words) in [
                  ('/enterprise/money', t('follow')),
                  ('/enterprise/cases/tolerances', t('pages.tolerances')),
                ])
                  if (opens(path) case final go?) EntryRow(name: words, onTap: go, goesOn: true),
              ],
            ),
          ),
        ]),
      ];
    },
  );

  /// The reason more than half of the cases have, which is said once over them.
  static Object? _usualOf(List<Json> rows) {
    final counts = <Object?, int>{};
    for (final one in rows) {
      counts.update(mapOf(one['reason'])['key'], (n) => n + 1, ifAbsent: () => 1);
    }
    for (final MapEntry(:key, value: n) in counts.entries) {
      if (key != null && n > 2 && n * 2 > rows.length) return key;
    }

    return null;
  }

  /// What is open in the currency most of the cases are in, over the cases of the first page, and the other currencies
  /// beside it.
  Widget _missing(BuildContext context, Cuts? grip, Object? usual) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => moneySay(strings, key, args);
    final open = [...rowsOf(_meta['open'])]
      ..sort((a, b) => idOf(b['count']).compareTo(idOf(a['count'])));
    final lead = open.first;
    final currency = mapOf(lead['amount'])['currency'];
    final explained = _meta['explained'];
    final said = usual == null
        ? null
        : titleIn(
            strings,
            _rows.map((one) => mapOf(one['reason'])).firstWhere((one) => one['key'] == usual),
          );

    return Tile(
      title: strings.plural('enterprise.ties.openCases', idOf(lead['count'])),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Figure(Metric.from(lead['amount']), size: FigureSize.lead),
            CasesOverDays([
              for (final one in _rows)
                if (mapOf(one['difference'])['currency'] == currency) one,
            ]),
            if (said != null)
              ProseText(t('usualState', {'state': said}), style: context.type.bodySmall),
            AboveGrip(
              grip,
              child: Text(
                [
                  for (final one in open.skip(1))
                    '${strings.plural('enterprise.ties.openCases', idOf(one['count']))}: ${amountSaid(strings, one['amount']).replaceAll(' ', '\u00A0')}',
                  if (explained is int && explained > 0)
                    '${t('onItsWay')}: ${isolated('$explained')}',
                ].join('\n'),
                style: context.type.bodySmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  /// The case to begin with: the one that waits for a second person, or the first of the list.
  Widget _first(
    BuildContext context,
    Json one,
    Cuts? grip, {
    required bool isMine,
    required VoidCallback? onOpen,
  }) {
    final strings = Strings.of(context);
    String t(String key) => moneySay(strings, key);
    final about = mapOf(one['about']);

    return Tile(
      rank: isMine && onOpen != null ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Text(caseName(context, about), style: context.type.titleMedium),
            ),
            Figure(Metric.from(one['difference']), size: FigureSize.head),
            Text(
              [
                titleIn(strings, one['reason']),
                together(strings, [
                  titleIn(strings, one['kind']),
                  if (about['place'] != null) isolated('${about['place']}'),
                  strings.plural('enterprise.ties.days', idOf(one['days'])),
                ]),
                ...sidesSaid(strings, one),
                if (one['waits_for_a_second'] == true) t('waitsForOther'),
              ].where((line) => line.isNotEmpty).join('\n'),
            ),
            if (onOpen != null)
              Act(
                t('openCase'),
                kind: isMine ? ActKind.main : ActKind.usual,
                isWide: true,
                onPressed: onOpen,
              ),
          ],
        ),
      ),
    );
  }
}
