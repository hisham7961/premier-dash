import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/strategy/budget_repository.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/said.dart' show shareOf;
import 'spend_words.dart';

/// The budgets: those that wait for an answer first, those that hold, and the earlier ones folded away.
class BudgetsPart extends StatelessWidget {
  const BudgetsPart(this.now, {super.key, required this.repository});

  final Json now;
  final BudgetRepository repository;

  Json get _budgets => mapOf(now['budgets']);
  List<Json> get _standing => [...rowsOf(_budgets['waiting']), ...rowsOf(_budgets['in_force'])];

  bool get isNotEmpty => _standing.isNotEmpty;

  @override
  Widget build(BuildContext context) {
    final mayManage = mapOf(now['may'])['manage'] == true;
    final sources = rowsOf(mapOf(now['choices'])['sources']);
    final earlier = rowsOf(_budgets['earlier']);

    return RowsCard(
      title: told(context, 'budgets.title'),
      empty: told(context, 'budgets.none'),
      rows: [
        for (final one in _standing)
          _Budget(one, sources: sources, repository: repository, mayManage: mayManage),
      ],
      foot: [
        if (earlier.isNotEmpty)
          Folded(
            title: told(context, 'budgets.earlier'),
            bare: true,
            children: [for (final one in earlier) _Budget(one, sources: sources)],
          ),
        if (mayManage)
          ProseText(told(context, 'phone.onTheWeb'), style: Theme.of(context).textTheme.bodySmall),
      ],
    );
  }
}

class _Budget extends StatelessWidget {
  const _Budget(this.one, {required this.sources, this.repository, this.mayManage = false});

  final Json one;
  final List<Json> sources;

  /// Null where it is only read.
  final BudgetRepository? repository;
  final bool mayManage;

  String _name(BuildContext context) {
    final work = one['module'] == null
        ? told(context, 'budgets.all')
        : nameHere(context, one['module']);

    return one['watchlist_id'] == null
        ? work
        : told(context, 'budgets.ofOneList', {
            'work': work,
            'list': one['watchlist'] == null
                ? told(context, 'budgets.watchlist')
                : isolated(nameHere(context, one['watchlist'])),
          });
  }

  List<String> _lines(BuildContext context) {
    final formats = formatsOf(context);
    String window(String key) => told(context, 'windows.$key');
    String source(Object? key) =>
        isolated(switch (sources.where((source) => source['key'] == key).firstOrNull) {
          final found? => nameHere(context, found),
          null => '$key',
        });
    final (priority, age, paid) = (
      shareOf(one['priority']) ?? 5,
      shareOf(one['max_age_seconds']),
      listOf(one['paid_sources']),
    );

    return [
      if (one['currency'] != 'USD' && one['month_usd'] != null)
        told(context, 'budgets.inUsd', {
          'amount': amount(context, one['month_usd'], 'USD'),
          'date': formats.date(one['rate_on'] as String?),
        }),
      if (one['left'] != null)
        told(context, 'budgets.left', {'amount': amountOf(context, mapOf(one['left']))}),
      for (final key in const ['day', 'run'])
        if (one['${key}_money'] != null)
          '${amount(context, one['${key}_money'], one['currency'])} ${window(key)}',
      for (final MapEntry(key: unit, value: windows) in mapOf(one['limits']).entries)
        for (final MapEntry(:key, :value) in mapOf(windows).entries)
          told(context, 'budgets.limit', {
            'unit': told(context, unit == 'tokens' ? 'budgets.tokens' : 'units.$unit'),
            'most': amountIn(context, unit, value),
            'window': window(key),
          }),
      if (paid.isNotEmpty)
        told(context, 'budgets.paid', {
          'sources': formats.list([for (final key in paid) source(key)]),
        }),
      if (one['provider'] != null)
        told(context, 'budgets.onlyFor', {'source': source(one['provider'])}),
      if (priority != 5) told(context, 'priorities.${priority < 5 ? 2 : 8}'),
      if (age != null)
        told(context, 'budgets.maxAge', {'count': countOf(context, (age / 86400).round())}),
      if (shareOf(one['from_hour']) case final from?)
        told(context, 'budgets.hours', {
          'from': '$from'.padLeft(2, '0'),
          'to': '${one['until_hour'] ?? 24}'.padLeft(2, '0'),
        }),
      if (one['until'] case final String day)
        told(context, 'budgets.until', {'date': formats.date(day)}),
      told(context, 'whenUsedUp.${one['when_used_up']}'),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final quiet = Theme.of(context).textTheme.bodySmall;
    final formats = formatsOf(context);
    final acts = _acts(context);

    return RowTile(
      title: _name(context),
      chips: [
        StateChip(told(context, 'budgets.states.${one['state']}'), switch (one['state']) {
          'waiting' => Signal.warning,
          'in_force' => Signal.positive,
          _ => Signal.none,
        }),
      ],
      children: [
        ProseText(
          one['month_money'] == null
              ? told(context, 'budgets.noMoney')
              : told(context, 'budgets.month', {
                  'amount': amount(context, one['month_money'], one['currency']),
                }),
          style: Theme.of(context).textTheme.titleSmall,
        ),
        for (final line in _lines(context)) ProseText(line, style: quiet),
        if (one['because'] case final String because) QuoteText(because),
        for (final (who, on, words) in const [
          ('asked_by', 'asked_at', 'budgets.askedBy'),
          ('decided_by', 'decided_at', 'budgets.decidedBy'),
        ])
          if (one[who] case final String name)
            ProseText(
              told(context, words, {
                'name': isolated(name),
                'date': formats.date(one[on] as String?),
              }),
              style: quiet,
            ),
        if (acts.isNotEmpty)
          ActBar(
            firm: mapOf(one['approval'])['may_answer'] == true,
            first: acts.first,
            others: acts.sublist(1),
          ),
      ],
    );
  }

  List<PageAct> _acts(BuildContext context) {
    if (repository == null) return const [];
    final approval = mapOf(one['approval']);

    return [
      if (approval['may_answer'] == true) ...[
        _act(context, 'approve', withNote: true),
        _act(context, 'refuse', withNote: true, danger: true),
      ],
      if (approval['may_take_back'] == true) _act(context, 'withdraw', words: 'takeBack'),
      if (one['state'] == 'in_force' && mayManage) _act(context, 'end', danger: true),
    ];
  }

  /// Nothing is answered without what is answered standing above it.
  PageAct _act(
    BuildContext context,
    String how, {
    String? words,
    bool withNote = false,
    bool danger = false,
  }) {
    String say(String what) => told(context, 'budgets.${words ?? how}$what');

    return PageAct.asking(say(''), (page) async {
      final done = await showSheet<bool>(
        page,
        FormSheet(
          title: say('Title'),
          body: say('Body'),
          action: say(''),
          danger: danger,
          head: [_Budget(one, sources: sources)],
          asks: (_) => [
            if (withNote) FormAsk.words('note', told(context, 'budgets.note'), lines: 3),
          ],
          send: (answers) async {
            final note = '${answers['note'] ?? ''}'.trim();
            try {
              await repository!.answer(one, how, note: note.isEmpty ? null : note);
            } on ApiException catch (cause) {
              // Somebody was quicker, or it moved. The page is read again behind the reason.
              if (const {404, 409, 422}.contains(cause.status) && page.mounted) {
                SectionedPage.refresh(page).ignore();
              }
              rethrow;
            }

            return true;
          },
        ),
      );
      if (done == true && page.mounted) await settledOn(page, told(page, 'budgets.done'));
    });
  }
}
