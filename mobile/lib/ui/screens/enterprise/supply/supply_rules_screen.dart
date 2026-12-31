/// What stores hold, how the bills of a consignment are shared out and what suppliers are measured by: what waits, what
/// holds and what held. Below it the counts that differ from the books, and what somebody found.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/supply_rules_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/choosing.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.supply.$key', args);

String _title(Strings strings, Object? word) => switch (mapOf(word)['title']) {
  final String name => name,
  final said => saidBy(strings, said) ?? '',
};

String _valueOf(Object? word) => '${mapOf(word)['value']}';

class SupplyRulesScreen extends StatefulWidget {
  const SupplyRulesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<SupplyRulesScreen> createState() => _SupplyRulesScreenState();
}

class _SupplyRulesScreenState extends State<SupplyRulesScreen> {
  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.supply_rules',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final supply = SupplyRulesRepository(subject.desk);
      Widget? opens(String view, String word) {
        final open = enterpriseLink(
          context,
          '/enterprise/supply?view=supply.$view&entity=${subject.companies.single['id']}',
          auth: widget.auth,
          filters: widget.filters,
        );

        return open == null
            ? null
            : Align(
                alignment: AlignmentDirectional.centerStart,
                child: TextButton(onPressed: open, child: Text(_say(strings, word))),
              );
      }

      return [
        ProseText(_say(strings, 'subtitle')),
        AsyncSection<Json>(
          key: ValueKey('rules ${subject.desk}'),
          rows: 5,
          load: supply.all,
          builder: (context, told) {
            final rules = rowsOf(told['data']);
            final meta = mapOf(told['meta']);
            final acts = meta['may_say'] == true ? _Acts(strings, supply, meta) : null;

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (acts != null)
                  ActBar(
                    first: rowsOf(meta['stores']).isEmpty ? acts.bill() : acts.store(),
                    others: [
                      if (rowsOf(meta['stores']).isNotEmpty) acts.bill(),
                      acts.shares(),
                      acts.score(),
                    ],
                  ),
                if (rules.isEmpty)
                  ProseText('${_say(strings, 'none')} ${_say(strings, 'noneMeans')}'),
                for (final group in const ['proposed', 'holds', 'over'])
                  if ([
                        for (final one in rules)
                          if (group == 'over'
                              ? !const {'proposed', 'holds'}.contains(_valueOf(one['state']))
                              : _valueOf(one['state']) == group)
                            one,
                      ]
                      case final its when its.isNotEmpty)
                    RowsCard(
                      title: group == 'over'
                          ? _say(strings, 'endedOnes')
                          : _title(strings, its.first['state']),
                      rows: [for (final one in its) _rule(context, one, acts)],
                    ),
                ?opens('landed', 'openLanded'),
              ],
            );
          },
        ),
        if (widget.auth.user?.can('inventory.view') ?? false)
          AsyncSection<Json>(
            key: ValueKey('differences ${subject.desk}'),
            rows: 3,
            load: supply.differences,
            builder: (context, told) {
              final all = rowsOf(told['data']);
              final meta = mapOf(told['meta']);

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  ProseText(switch (meta['compared']) {
                    _ when all.isNotEmpty => _say(strings, 'differencesSay'),
                    final int n when n > 0 => _say(strings, 'agrees', {'n': n}),
                    _ => _say(strings, 'noneCompared'),
                  }),
                  if (all.isNotEmpty)
                    RowsCard(
                      title: _say(strings, 'differences'),
                      rows: [for (final one in all) _difference(context, one, supply, meta)],
                    ),
                  ?opens('stores', 'openStores'),
                ],
              );
            },
          ),
      ];
    },
  );

  static String _count(BuildContext context, Object? value) =>
      isolated(formatsOf(context).count(num.tryParse('$value')));

  static Widget _rule(BuildContext context, Json rule, _Acts? acts) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    String day(Object? value) => isolated(formatsOf(context).date('$value'));
    final state = _valueOf(rule['state']);
    final isDividing = rule['bill'] != null;
    final isStore = rule['store'] != null;
    final shares = rowsOf(rule['shares']);
    final says = rowsOf(rule['says']);

    return RowTile(
      title: isStore
          ? _title(strings, rule['store'])
          : _title(strings, isDividing ? rule['bill'] : rule['kind']),
      chips: [
        StateChip(
          _title(strings, rule['state']),
          const {'holds': Signal.positive, 'proposed': Signal.warning}[state] ?? Signal.none,
        ),
      ],
      lines: [
        if (isDividing)
          [
            rule['consignment'] == null
                ? t('everyConsignment')
                : t('consignment', {'name': isolated('${rule['consignment']}')}),
            t('sharedBy', {'what': _title(strings, rule['by'])}),
          ].join(' · '),
        if (shares.isNotEmpty)
          [
            for (final one in shares)
              t('is', {'what': isolated('${one['article']}'), 'n': isolated('${one['part']}%')}),
          ].join(' · '),
        if (says.isNotEmpty)
          [
            for (final one in says)
              t('is', {'what': _title(strings, one), 'n': _count(context, one['is'])}),
          ].join(' · '),
        '${rule['why']}',
        t(isStore ? 'saidBy' : 'proposedBy', {
          'name': isolated('${rule['proposed_by']}'),
          'day': day(rule['proposed_at']),
        }),
        if (rule['decided_by'] != null && !isStore)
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

  static Widget _difference(
    BuildContext context,
    Json one,
    SupplyRulesRepository supply,
    Json meta,
  ) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => _say(strings, key, args);
    String day(Object? value) => isolated(formatsOf(context).date('$value'));
    final look = one['look'] == null ? null : mapOf(one['look']);

    return RowTile(
      title: '${one['name']}',
      chips: [
        StateChip(
          t(look == null ? 'nobodyLooked' : 'looked'),
          look == null ? Signal.warning : Signal.none,
        ),
      ],
      lines: [
        t('counted', {'n': _count(context, one['counted']), 'day': day(one['counted_on'])}),
        t('booked', {'n': _count(context, one['in_books'])}),
        t('apart', {'n': _count(context, one['more'])}),
        if (look != null) ...[
          t('lookedBy', {
            'what': _title(strings, look['found']),
            'name': isolated('${look['by']}'),
            'day': day(look['at']),
          }),
          '${look['note']}',
        ],
      ],
      children: [
        if (look == null && meta['may_look'] == true)
          ActBar(
            others: [
              askAct(
                t('look.act'),
                title: t('look.title', {'name': isolated('${one['name']}')}),
                body: t('look.means'),
                action: t('keep'),
                asks: () async =>
                    (_) => [
                      FormAsk.choice(
                        'found',
                        t('look.found'),
                        _choices(strings, meta['found']),
                        required: true,
                      ),
                      noteAsk('note', t('look.note')),
                    ],
                send: (answers) => supply.look({
                  'article': one['article'],
                  'counted': one['counted'],
                  'in_books': one['in_books'],
                  'found': answers['found'],
                  'note': '${answers['note'] ?? ''}'.trim(),
                }),
                done: t('kept'),
              ),
            ],
            firm: false,
          ),
      ],
    );
  }
}

List<(String, String, String?)> _choices(Strings strings, Object? list, {String? without}) => [
  for (final one in rowsOf(list))
    if (one['value'] != without) ('${one['value']}', _title(strings, one), null),
];

class _Acts {
  const _Acts(this.strings, this.supply, this.meta);

  final Strings strings;
  final SupplyRulesRepository supply;
  final Json meta;

  String _t(String key) => _say(strings, key);

  static String _typed(Json answers, String key) => '${answers[key] ?? ''}'.trim();

  FormAsk _why() => noteAsk('why', _t('why'), hint: _t('whyHint'));

  FormAsk _bill() =>
      FormAsk.choice('bill', _t('bill.bill'), _choices(strings, meta['bills']), required: true);

  PageAct store() => askAct(
    _t('store.act'),
    title: _t('store.title'),
    body: _t('store.means'),
    action: _t('keep'),
    asks: () async =>
        (_) => [
          FormAsk.choice(
            'store',
            _t('store.store'),
            _choices(strings, meta['stores']),
            required: true,
          ),
          for (final one in rowsOf(meta['of_a_store']))
            FormAsk.words(
              '${one['value']}',
              _title(strings, one),
              number: true,
              hint: one['value'] == 'cost_a_month' ? '${meta['currency']}' : null,
            ),
          _why(),
        ],
    send: (answers) => supply.say({
      'kind': 'store',
      'store': _typed(answers, 'store'),
      for (final one in rowsOf(meta['of_a_store']))
        if (_typed(answers, '${one['value']}').isNotEmpty)
          '${one['value']}': _typed(answers, '${one['value']}'),
      'why': _typed(answers, 'why'),
    }),
    done: _t('kept'),
  );

  PageAct bill() => askAct(
    _t('bill.act'),
    title: _t('bill.title'),
    body: _t('bill.means'),
    action: _t('propose'),
    asks: () async =>
        (_) => [
          _bill(),
          // Shares belong to one consignment and have a form of their own.
          FormAsk.choice(
            'by',
            _t('bill.by'),
            _choices(strings, meta['drivers'], without: 'share'),
            required: true,
          ),
          _why(),
        ],
    send: (answers) => supply.say({
      'kind': 'dividing',
      'bill': _typed(answers, 'bill'),
      'by': _typed(answers, 'by'),
      'why': _typed(answers, 'why'),
    }),
    done: _t('asked'),
  );

  /// The articles come with the consignment, so their boxes open once it is chosen.
  PageAct shares() {
    final found = <String, List<Json>>{};
    List<Json> articles(Json answers) => switch (answers['consignment']) {
      final Choice one => found[one.$1] ?? const [],
      _ => const [],
    };

    return askAct(
      _t('shares.act'),
      title: _t('shares.title'),
      body: '${_t('shares.means')} ${_t('shares.shareMeans')}',
      action: _t('propose'),
      asks: () async =>
          (answers) => [
            _bill(),
            pickAsk(
              'consignment',
              _t('shares.consignment'),
              hint: _t('shares.hint'),
              required: true,
              search: (words) async => [
                for (final one in await supply.consignments(words))
                  () {
                    found['${one['value']}'] = rowsOf(one['articles']);
                    return ('${one['value']}', '${one['title']}', null);
                  }(),
              ],
            ),
            for (final one in articles(answers))
              FormAsk.words(
                'share ${one['value']}',
                '${one['title']}',
                number: true,
                required: true,
                hint: '%',
              ),
            _why(),
          ],
      send: (answers) => supply.say({
        'kind': 'dividing',
        'bill': _typed(answers, 'bill'),
        'consignment': (answers['consignment'] as Choice).$1,
        'by': 'share',
        'shares': {
          for (final one in articles(answers))
            '${one['value']}': _typed(answers, 'share ${one['value']}'),
        },
        'why': _typed(answers, 'why'),
      }),
      done: _t('asked'),
    );
  }

  PageAct score() => askAct(
    _t('score.act'),
    title: _t('score.title'),
    body: _t('score.means'),
    action: _t('propose'),
    held: {
      for (final MapEntry(:key, :value) in mapOf(meta['usual_weights']).entries) key: '$value',
    },
    asks: () async =>
        (_) => [
          for (final one in rowsOf(meta['parts']))
            FormAsk.words('${one['value']}', _title(strings, one), number: true, required: true),
          _why(),
        ],
    send: (answers) => supply.say({
      'kind': 'score',
      'weights': {
        for (final one in rowsOf(meta['parts']))
          '${one['value']}': _typed(answers, '${one['value']}'),
      },
      'why': _typed(answers, 'why'),
    }),
    done: _t('asked'),
  );

  PageAct end(Json rule) => askAct(
    _t('end.act'),
    title: _t('end.title'),
    record: _title(strings, rule['store'] ?? rule['bill'] ?? rule['kind']),
    body: _t('end.means'),
    danger: true,
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => supply.end(rule['id'] as Object),
    done: _t('end.done'),
  );
}
