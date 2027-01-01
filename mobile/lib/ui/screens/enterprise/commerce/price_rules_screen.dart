/// The least an article is sold for, and why a store has another price: what holds, what waits for a second
/// person, and what held.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/price_rules_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart';
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show amountAsk;
import '../../strategy/parts/asked_acts.dart';
import '../builder/builder_parts.dart' show approvalsLink;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../keep/keep_parts.dart' show listed;
import '../links/match_parts.dart' show saidBy;
import '../views/figures.dart' show figureSaid;
import 'stores_of_rules.dart';

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.commerce.$key', args);

String _title(Strings strings, Object? word) => switch (mapOf(word)['title']) {
  final String name => name,
  final said => saidBy(strings, said) ?? '',
};

class PriceRulesScreen extends StatelessWidget {
  const PriceRulesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.price_rules',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final prices = PriceRulesRepository(subject.desk);
      final audit = enterpriseLink(
        context,
        '/enterprise/commerce?view=commerce.audit&entity=${subject.companies.single['id']}',
        auth: auth,
        filters: filters,
      );

      final approvals = approvalsLink(
        context,
        subject.companies.single['id'],
        auth: auth,
        filters: filters,
      );

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 6,
          panel: true,
          load: prices.all,
          builder: (context, told) => _Prices(
            rowsOf(told['data']),
            acts: mapOf(told['meta'])['may_propose'] == true
                ? _Acts(strings, prices, mapOf(told['meta']))
                : null,
            approvals: approvals,
            audit: audit,
          ),
        ),
      ];
    },
  );
}

/// What holds, store by store, with what waits gripping into it; then the least prices and the shares a price may
/// differ by, each with what says one more of them.
class _Prices extends StatefulWidget {
  const _Prices(this.rules, {required this.acts, required this.approvals, required this.audit});

  final List<Json> rules;

  /// Null for a reader who may only read them.
  final _Acts? acts;
  final VoidCallback? approvals;
  final VoidCallback? audit;

  @override
  State<_Prices> createState() => _PricesState();
}

class _PricesState extends State<_Prices> {
  /// The most the server answers with, newest first.
  static const _most = 200;

  /// The store the rows are narrowed to, by its number, and nothing for the rules of every store.
  String? _store;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    final _Prices(:rules, :acts, :audit) = widget;
    final waits = [
      for (final one in rules)
        if (standingOf(one) == 'proposed') one,
    ];
    final ends = _endsNext(rules);
    final shown = [
      for (final one in rules)
        if (_store == null || storeOf(one) == _store) one,
    ];
    final over = [
      for (final one in shown)
        if (standingOf(one) == 'over') one,
    ];

    if (rules.isEmpty) {
      return LeadWords(
        t('none'),
        name: t('rules'),
        below: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ProseText(t('noneMeans')),
            if (acts != null)
              ActBar(first: acts.propose('floor'), others: [acts.propose('differs')], isStep: true),
            if (audit != null)
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: WordLink.on(t('openAudit'), onPressed: audit),
              ),
          ],
        ),
      );
    }

    return Sides.led([
      if ((waits.isNotEmpty || ends != null) && Gripping.isFor(context))
        Gripping(
          above: (grip) => _lead(context, grip, waits.isEmpty ? null : ends),
          below: (grip) =>
              waits.isEmpty ? _ending(context, ends!, grip) : _waiting(context, waits, grip),
        )
      else
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            _lead(context, null, waits.isEmpty ? null : ends),
            if (waits.isNotEmpty)
              _waiting(context, waits, null)
            else if (ends != null)
              _ending(context, ends, null),
          ],
        ),
      if (_store != null)
        ScopeLine([
          ScopePick(
            label: t('store'),
            value: _nameOf(_store!) ?? t('everyStore'),
            onTap: () => setState(() => _store = null),
            onClear: () => setState(() => _store = null),
          ),
        ]),
      for (final (kind, name) in const [('floor', 'leastPrices'), ('differs', 'mayDifferBy')])
        if ([
              for (final one in shown)
                if (standingOf(one) != 'over' && (one['percent'] == null) == (kind == 'floor')) one,
            ]
            case final its when its.isNotEmpty || acts != null)
          RowPanel(
            title: t(name),
            foot: acts == null ? null : ActBar(others: [acts.propose(kind)]),
            children: [
              if (its.isEmpty) Blank(title: t('noneHere'), room: Room.row),
              for (final one in its) _rule(context, one),
            ],
          ),
      if (over.isNotEmpty)
        Tile(
          child: FoldRow(
            name: t('endedOnes'),
            figureText: '${over.length}',
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final one in over) _rule(context, one)],
            ),
          ),
        ),
      if (audit != null || rules.length >= _most)
        RowPanel(
          foot: rules.length >= _most
              ? Text(t('atMost', {'n': _most}), style: context.type.bodySmall)
              : null,
          children: [if (audit != null) EntryRow(name: t('openAudit'), goesOn: true, onTap: audit)],
        ),
    ]);
  }

  String? _nameOf(String store) => [
    for (final one in widget.rules)
      if (storeOf(one) == store) mapOf(one['store'])['name'] as String?,
  ].firstOrNull;

  /// The one that holds and ends first from today on. Null where none says a day.
  static Json? _endsNext(List<Json> rules) {
    final today = DateTime.now().toIso8601String().substring(0, 10);

    return ([
      for (final one in rules)
        if (standingOf(one) == 'holds' && '${one['until'] ?? ''}'.compareTo(today) >= 0) one,
    ]..sort((a, b) => '${a['until']}'.compareTo('${b['until']}'))).firstOrNull;
  }

  Widget _lead(BuildContext context, Cuts? grip, Json? ends) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    final holds = widget.rules.where((one) => standingOf(one) == 'holds').length;

    return Tile(
      title: t('inForce'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text('$holds', style: FigureSize.lead.style(context)),
            if (widget.rules.every((one) => standingOf(one) == 'over'))
              ProseText(t('noneMeans'), style: context.type.bodyMedium)
            else
              StoresOfRules(
                widget.rules,
                chosen: _store,
                onChoose: (store) => setState(() => _store = _store == store ? null : store),
              ),
            AboveGrip(
              grip,
              child: ends == null
                  ? null
                  : ProseText(
                      '${t('endsNext')}: ${isolated(dayIn(strings, ends['until']) ?? '')}',
                      style: context.type.bodyMedium,
                    ),
            ),
          ],
        ),
      ),
    );
  }

  /// The one that was proposed first, with what a second person has to know of it.
  Widget _waiting(BuildContext context, List<Json> waits, Cuts? grip) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    final first = waits.last;
    final way = waits.any((one) => one['approval_id'] != null) ? widget.approvals : null;

    return _oneRule(
      context,
      first,
      title: t('waiting'),
      rank: way == null ? Rank.usual : Rank.signal,
      grip: grip,
      rest: [
        ProseText(isolated('${first['why']}')),
        Builder(
          builder: (context) => Text(
            t('proposedBy', {
              'name': isolated('${first['proposed_by']}'),
              'day': isolated(dayIn(strings, first['proposed_at']) ?? ''),
            }),
            style: context.type.bodySmall,
          ),
        ),
        if (way != null)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: Act(strings('legal.shared.openApprovals'), kind: ActKind.main, onPressed: way),
          ),
        if (waits.length > 1)
          Text(strings.plural('enterprise.commerce.moreWait', waits.length - 1)),
      ],
    );
  }

  Widget _ending(BuildContext context, Json one, Cuts? grip) {
    final strings = Strings.of(context);

    return _oneRule(
      context,
      one,
      title: _say(strings, 'endsNext'),
      rank: Rank.usual,
      grip: grip,
      day: dayIn(strings, one['until']),
    );
  }

  /// A rule as a sentence: what it says, and where it holds.
  static Widget _oneRule(
    BuildContext context,
    Json one, {
    required String title,
    required Rank rank,
    required Cuts? grip,
    String? day,
    List<Widget> rest = const [],
  }) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);

    return Tile(
      rank: rank,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(title)),
            if (day != null) Text(day, style: FigureSize.high.words(context)),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Text(
                  one['percent'] == null
                      ? '${t('notBelow')} ${isolated(figureSaid(strings, Metric.from(one['amount'])))}'
                      : t('upTo', {'percent': isolated('${one['percent']}')}),
                  style: (day == null ? FigureSize.high : FigureSize.head).words(context),
                ),
                ProseText(
                  listed(strings, [
                    isolated('${mapOf(one['article'])['name'] ?? t('everyArticle')}'),
                    isolated('${mapOf(one['store'])['name'] ?? t('everyStore')}'),
                  ]),
                ),
              ],
            ),
            ...rest,
          ],
        ),
      ),
    );
  }

  Widget _rule(BuildContext context, Json rule) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    String day(Object? value) => isolated(dayIn(strings, value) ?? '');
    final standing = standingOf(rule);
    final acts = widget.acts;

    return FoldRow(
      name: '${mapOf(rule['article'])['name'] ?? t('everyArticle')}',
      about: listed(strings, [
        isolated('${mapOf(rule['store'])['name'] ?? t('everyStore')}'),
        if (rule['until'] != null) t('untilDay', {'day': day(rule['until'])}),
      ]),
      state: standing == 'holds'
          ? null
          : NewsMark(
              _title(strings, rule['state']),
              news: standing == 'proposed' ? News.watch : News.calm,
            ),
      figure: rule['percent'] == null ? Figure(Metric.from(rule['amount'])) : null,
      figureText: rule['percent'] == null
          ? null
          : t('upTo', {'percent': isolated('${rule['percent']}')}),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          ProseText(isolated('${rule['why']}')),
          Pairs([(t('reason'), _title(strings, rule['reason']))]),
          ProseText(
            listed(strings, [
              if (rule['version'] case final int version when version > 1)
                t('version', {'n': '$version'}),
              t('proposedBy', {
                'name': isolated('${rule['proposed_by']}'),
                'day': day(rule['proposed_at']),
              }),
              if (rule['decided_by'] != null)
                t('decidedBy', {
                  'name': isolated('${rule['decided_by']}'),
                  'day': day(rule['decided_at']),
                }),
            ]),
            style: context.type.bodySmall,
          ),
          if (acts != null && standing == 'holds') ActBar(others: [acts.end(rule)]),
        ],
      ),
    );
  }
}

class _Acts {
  const _Acts(this.strings, this.prices, this.meta);

  final Strings strings;
  final PriceRulesRepository prices;
  final Json meta;

  String _t(String key) => _say(strings, key);

  List<(String, String, String?)> _choices(String key) => [
    for (final one in rowsOf(meta[key])) ('${one['value']}', _title(strings, one), null),
  ];

  PageAct propose(String kind) => askAct(
    _t('${kind}Title'),
    body: _t('${kind}Means'),
    action: _t('propose'),
    mayWait: const {'store', 'until'},
    asks: () async =>
        (_) => [
          pickAsk(
            'article',
            _t('article'),
            hint: _t('articleHint'),
            required: kind == 'floor',
            search: (words) async => [
              for (final one in await prices.articles(words))
                ('${one['value']}', '${one['title']}', null),
            ],
          ),
          if (kind == 'floor')
            amountAsk(
              strings,
              'amount',
              _t('amount'),
              required: true,
              currency: '${meta['currency'] ?? 'KWD'}',
            )
          else
            FormAsk.words('percent', _t('percent'), number: true, required: true),
          FormAsk.choice('reason', _t('reason'), _choices('reasons'), required: true),
          noteAsk('why', _t('why'), hint: _t('whyHint')),
          FormAsk.choice('store', _t('store'), _choices('stores'), hint: _t('everyStore')),
          FormAsk.day('until', _t('until'), hint: _t('untilHint')),
        ],
    send: (answers) {
      final article = answers['article'];
      String typed(String key) => '${answers[key] ?? ''}'.trim();

      return prices.propose({
        'kind': kind,
        if (article is Choice) 'article': int.parse(article.$1),
        if (typed('store').isNotEmpty) 'store': int.parse(typed('store')),
        if (kind == 'floor') ...{
          'currency': '${meta['currency'] ?? 'KWD'}',
          for (final MapEntry(:key, :value) in mapOf(answers['amount']).entries) key: ?value,
        } else
          'percent': typed('percent'),
        'reason': typed('reason'),
        if (typed('until').isNotEmpty) 'until': typed('until'),
        'why': typed('why'),
      });
    },
    done: _t('asked'),
  );

  PageAct end(Json rule) => askAct(
    _t('end'),
    title: _t('endTitle'),
    record: together(strings, [
      '${mapOf(rule['article'])['name'] ?? _t('everyArticle')}',
      '${mapOf(rule['store'])['name'] ?? _t('everyStore')}',
      _title(strings, rule['kind']),
    ]),
    body: _t('endMeans'),
    danger: true,
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => prices.end(rule['id'] as Object),
    done: _t('ended'),
  );
}
