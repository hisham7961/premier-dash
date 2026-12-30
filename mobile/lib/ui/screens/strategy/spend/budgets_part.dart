import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/strategy/budget_repository.dart';
import '../../../kit/kit.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show ActBar, PageAct, settledOn;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/said.dart' show shareOf;
import '../office/brief_points.dart' show LargeSentence;
import 'pauses_part.dart';
import 'spend_words.dart';

/// Every budget but the one that is asked about over it: those that wait, those that hold, and the earlier ones folded away.
class BudgetsPart extends StatelessWidget {
  const BudgetsPart(this.now, {super.key, required this.repository, this.isFirstSaid = false});

  final Json now;
  final BudgetRepository repository;

  /// The first that waits stands over the page already.
  final bool isFirstSaid;

  @override
  Widget build(BuildContext context) {
    final budgets = mapOf(now['budgets']);
    final mayManage = mapOf(now['may'])['manage'] == true;
    final sources = rowsOf(mapOf(now['choices'])['sources']);
    final earlier = rowsOf(budgets['earlier']);
    final waiting = rowsOf(budgets['waiting']);
    final standing = [...waiting.skip(isFirstSaid ? 1 : 0), ...rowsOf(budgets['in_force'])];
    final pauses = mapOf(now['pauses']);

    return RowPanel(
      title: told(context, 'budgets.title'),
      foot: mayManage && !PausesPart.isAny(pauses)
          ? ActBar(
              firm: false,
              first: pauseAct(
                told(context, 'still.pause'),
                title: told(context, 'still.pauseTitle'),
                send: (what, because) => repository.pause(what, because: because),
              ),
            )
          : null,
      children: [
        if (standing.isEmpty && waiting.isEmpty) ProseText(told(context, 'budgets.none')),
        for (final one in standing) _row(context, one, sources, mayManage: mayManage),
        if (earlier.isNotEmpty)
          FoldRow(
            name: told(context, 'budgets.earlier'),
            figureText: countOf(context, earlier.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final one in earlier) _row(context, one, sources, mayManage: false)],
            ),
          ),
        if (mayManage)
          Text(
            told(context, 'phone.onTheWeb'),
            style: context.type.bodySmall?.copyWith(color: context.shades.text2),
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Json one, List<Json> sources, {required bool mayManage}) {
    final budget = _Budget(one, sources: sources, repository: repository, mayManage: mayManage);
    final gone = shareOf(one['fraction'])?.toDouble();
    final acts = budget._acts(context);

    return FoldRow(
      key: ValueKey('budget-${one['id']}'),
      name: budget._name(context),
      // Those that hold are the usual ones, and say what is left instead.
      about: one['state'] == 'in_force'
          ? (one['left'] == null
                ? told(context, 'budgets.states.in_force')
                : told(context, 'budgets.left', {'amount': amountOf(context, mapOf(one['left']))}))
          : told(context, 'budgets.states.${one['state']}'),
      figure: SaidFigure(budget._month(context)),
      // One that waits for the reader is read without a press.
      isOpen: mapOf(one['approval'])['may_answer'] == true,
      beneath: gone == null
          ? null
          : Bullet(
              value: (1 - gone).clamp(0, 1),
              of: 1,
              high: Space.two,
              color: context.hues.azure.hue,
            ),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          budget,
          if (acts.isNotEmpty)
            ActBar(
              firm: false,
              isEven: acts.length > 1,
              first: acts.first,
              others: acts.sublist(1),
            ),
        ],
      ),
    );
  }
}

/// The budget that waits, with every term of it, over the yes and the no. On lime only for whoever may answer.
class WaitingBudget extends StatelessWidget {
  const WaitingBudget(
    this.one, {
    super.key,
    required this.now,
    required this.repository,
    this.grip,
  });

  final Json one;
  final Json now;
  final BudgetRepository repository;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final budget = _Budget(
      one,
      sources: rowsOf(mapOf(now['choices'])['sources']),
      repository: repository,
      mayManage: mapOf(now['may'])['manage'] == true,
    );

    return Tile(
      rank: mapOf(one['approval'])['may_answer'] == true ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) {
          final acts = budget._acts(context);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              BesideGrip(
                grip,
                child: Text(
                  told(context, 'budgets.states.${one['state']}'),
                  style: context.type.titleMedium,
                ),
              ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(budget._name(context), style: context.type.titleMedium),
                  LargeSentence(budget._month(context), style: context.type.headlineSmall),
                ],
              ),
              budget,
              if (acts.isNotEmpty)
                ActBar(isEven: acts.length > 1, first: acts.first, others: acts.sublist(1)),
            ],
          );
        },
      ),
    );
  }
}

/// The terms of one budget, in the words of whoever asked for it and who answered.
class _Budget extends StatelessWidget {
  const _Budget(
    this.one, {
    required this.sources,
    this.repository,
    this.mayManage = false,
    this.isNamed = false,
  });

  final Json one;
  final List<Json> sources;

  /// Null where it is only read.
  final BudgetRepository? repository;
  final bool mayManage;

  /// It stands by itself, with no row or piece that says what it is of.
  final bool isNamed;

  String _month(BuildContext context) => one['month_money'] == null
      ? told(context, 'budgets.noMoney')
      : told(context, 'budgets.month', {
          'amount': amount(context, one['month_money'], one['currency']),
        });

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
    final formats = formatsOf(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (isNamed) ...[
          Text(_name(context), style: context.type.titleMedium),
          Text(_month(context), style: context.type.titleSmall),
        ],
        if (one['because'] case final String because) QuoteText(because),
        for (final line in _lines(context)) ProseText(line),
        for (final (who, on, words) in const [
          ('asked_by', 'asked_at', 'budgets.askedBy'),
          ('decided_by', 'decided_at', 'budgets.decidedBy'),
        ])
          if (one[who] case final String name)
            Text(
              told(context, words, {
                'name': isolated(name),
                'date': formats.date(one[on] as String?),
              }),
              style: context.type.bodySmall,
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
          head: [_Budget(one, sources: sources, isNamed: true)],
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
