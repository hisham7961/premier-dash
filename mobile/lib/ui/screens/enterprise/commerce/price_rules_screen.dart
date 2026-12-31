/// The least an article is sold for, and why a store has another price: what holds, what waits for a second
/// person, and what held.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/price_rules_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show amountAsk;
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;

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
    regions: (context, subject) {
      final strings = Strings.of(context);
      final prices = PriceRulesRepository(subject.desk);
      final audit = enterpriseLink(
        context,
        '/enterprise/commerce?view=commerce.audit&entity=${subject.companies.single['id']}',
        auth: auth,
        filters: filters,
      );

      return [
        ProseText(_say(strings, 'subtitle')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 5,
          load: prices.all,
          builder: (context, told) {
            final rules = rowsOf(told['data']);
            final meta = mapOf(told['meta']);
            final acts = meta['may_propose'] == true ? _Acts(strings, prices, meta) : null;
            String state(Json one) => '${mapOf(one['state'])['value']}';

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (acts != null)
                  ActBar(first: acts.propose('floor'), others: [acts.propose('differs')]),
                if (rules.isEmpty)
                  ProseText('${_say(strings, 'none')} ${_say(strings, 'noneMeans')}'),
                for (final group in const ['proposed', 'holds', 'over'])
                  if ([
                        for (final one in rules)
                          if (group == 'over'
                              ? !const {'proposed', 'holds'}.contains(state(one))
                              : state(one) == group)
                            one,
                      ]
                      case final its when its.isNotEmpty)
                    RowsCard(
                      title: group == 'over'
                          ? _say(strings, 'endedOnes')
                          : _title(strings, its.first['state']),
                      rows: [for (final one in its) _rule(context, one, acts)],
                    ),
                if (audit != null)
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: TextButton(onPressed: audit, child: Text(_say(strings, 'openAudit'))),
                  ),
              ],
            );
          },
        ),
      ];
    },
  );

  static Widget _rule(BuildContext context, Json rule, _Acts? acts) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    String day(Object? value) => isolated(formatsOf(context).date('$value'));
    final state = '${mapOf(rule['state'])['value']}';

    return RowTile(
      title: '${mapOf(rule['article'])['name'] ?? t('everyArticle')}',
      figure: rule['amount'] == null ? null : MetricText(Metric.from(rule['amount'])),
      chips: [
        StateChip(
          _title(strings, rule['state']),
          const {'holds': Signal.positive, 'proposed': Signal.warning}[state] ?? Signal.none,
        ),
      ],
      lines: [
        [
          _title(strings, rule['kind']),
          '${mapOf(rule['store'])['name'] ?? t('everyStore')}',
          _title(strings, rule['reason']),
        ].join(' · '),
        if (rule['percent'] != null) t('upTo', {'percent': isolated('${rule['percent']}')}),
        '${rule['why']}',
        if (rule['until'] != null) t('untilDay', {'day': day(rule['until'])}),
        t('proposedBy', {
          'name': isolated('${rule['proposed_by']}'),
          'day': day(rule['proposed_at']),
        }),
        if (rule['decided_by'] != null)
          t('decidedBy', {
            'name': isolated('${rule['decided_by']}'),
            'day': day(rule['decided_at']),
          }),
      ],
      quiet: !const {'holds', 'proposed'}.contains(state),
      children: [
        if (acts != null && state == 'holds') ActBar(others: [acts.end(rule)], firm: false),
      ],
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
    _t(kind),
    title: _t('${kind}Title'),
    body: _t('${kind}Means'),
    action: _t('propose'),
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
          FormAsk.choice('store', _t('store'), _choices('stores'), hint: _t('everyStore')),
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
          FormAsk.day('until', _t('until'), hint: _t('untilHint')),
          noteAsk('why', _t('why'), hint: _t('whyHint')),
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
