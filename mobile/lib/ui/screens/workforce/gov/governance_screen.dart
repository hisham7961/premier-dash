/// What the AI employees of an office may do: the levels of autonomy with who works at each, what none of them
/// ever does, the rules that narrow it, and permissions lent for a time.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/gov_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show pickAsk, picked;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../../strategy/parts/words.dart' show countOf;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/moments.dart';
import '../parts/said_mark.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'gov_words.dart';

const _classes = ['public', 'internal', 'confidential', 'restricted'];

class GovernanceScreen extends StatelessWidget {
  const GovernanceScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.governance',
    auth: auth,
    filters: filters,
    regions: (context, office) {
      final gov = GovRepository(office.desk);

      return [
        AsyncSection<Json>(
          rows: 8,
          panel: true,
          load: gov.governance,
          builder: (context, now) => _governed(context, office, gov, now),
        ),
      ];
    },
  );

  Widget _governed(BuildContext context, OfficeSubject office, GovRepository gov, Json now) {
    final strings = Strings.of(context);
    String t(String key) => govSay(strings, 'governance.$key');
    VoidCallback? tap(String link) =>
        workforceLink(context, '$link?office=${office.desk.office}', auth: auth, filters: filters);
    final may = listOfActs(now);
    bool stands(Json grant) =>
        const {'asked', 'in_force'}.contains(mapOf(grant['state'])['key'] ?? grant['state']);
    final grants = rowsOf(now['grants']);
    final (lent, before) = (
      [
        for (final one in grants)
          if (stands(one)) one,
      ],
      [
        for (final one in grants)
          if (!stands(one)) one,
      ],
    );
    final ended = rowsOf(now['policies_before']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _Levels(now, tap: tap),
        RowsCard(
          title: t('policies'),
          note: t('policiesNote'),
          empty: t('policiesNone'),
          most: 6,
          rows: [
            for (final one in rowsOf(now['policies'])) _Policy(one, onEnd: _end(context, gov, one)),
          ],
          foot: [
            if (may.contains('set_policy')) ActBar(first: _setPolicy(context, gov), firm: false),
          ],
        ),
        RowsCard(
          title: t('grants'),
          note: t('grantsNote'),
          empty: t('grantsNone'),
          most: 6,
          rows: [for (final one in lent) GrantRow(one, gov: gov, tap: tap)],
          foot: [
            if (may.contains('ask_grant')) ActBar(first: _askGrant(context, gov), firm: false),
          ],
        ),
        if (ended.isNotEmpty || before.isNotEmpty)
          Card(
            clipBehavior: Clip.antiAlias,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (ended.isNotEmpty)
                  Folded(
                    title: t('policiesBefore'),
                    flush: true,
                    children: [for (final one in ended) _Policy(one)],
                  ),
                if (before.isNotEmpty)
                  Folded(
                    title: t('grantsBefore'),
                    flush: true,
                    children: [for (final one in before) GrantRow(one, gov: gov, tap: tap)],
                  ),
              ],
            ),
          ),
      ],
    );
  }

  PageAct? _end(BuildContext context, GovRepository gov, Json policy) {
    if (!listOfActs(policy).contains('end')) return null;
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'acts.$key', args);

    return askAct(
      govSay(strings, 'policy.end'),
      title: t('endTitle', {'act': isolated(nameIn(strings, policy['act']) ?? '')}),
      body: t('endBody'),
      action: t('end'),
      danger: true,
      asks: () async =>
          (_) => [noteAsk('why', t('because'), hint: t('kept'))],
      send: (answers) => gov.endPolicy(idOf(policy['id']), '${answers['why']}'.trim()),
      done: t('ended'),
    );
  }

  PageAct _setPolicy(BuildContext context, GovRepository gov) {
    final strings = Strings.of(context);
    String t(String key) => govSay(strings, 'acts.$key');

    return askAct(
      govSay(strings, 'governance.setPolicy'),
      title: t('policyTitle'),
      body: t('policyBody'),
      action: t('policyAct'),
      asks: () async {
        final choices = await gov.choices();
        List<(String, String, String?)> named(Object? many) => [
          for (final one in rowsOf(many))
            ('${one['key'] ?? one['id']}', nameIn(strings, one) ?? '', null),
        ];

        return (answers) => [
          FormAsk.choice('act', t('act'), named(choices['acts']), required: true),
          FormAsk.choice('rule', t('rule'), [
            for (final one in named(choices['rules']))
              // What costs money can only be forbidden here; its amounts are the budgets.
              if (answers['act'] != 'spend' || one.$1 == 'forbid') one,
          ], required: true),
          FormAsk.choice(
            'department',
            t('department'),
            named(choices['departments']),
            hint: t('departmentHint'),
          ),
          if (rowsOf(choices['brands']).isNotEmpty)
            FormAsk.choice('brand', t('brand'), named(choices['brands']), hint: t('brandHint')),
          FormAsk.choice(
            'activity',
            t('activity'),
            named(choices['activities']),
            hint: t('activityHint'),
          ),
          FormAsk.choice('data', t('data'), [
            for (final one in _classes) (one, govSay(strings, 'classes.$one'), null),
          ], hint: t('dataHint')),
          noteAsk('because', t('because'), hint: t('kept')),
        ];
      },
      send: (answers) => gov.setPolicy({
        'act': answers['act'],
        'rule': answers['rule'],
        'department': int.tryParse('${answers['department'] ?? ''}'),
        'brand': int.tryParse('${answers['brand'] ?? ''}'),
        'activity': '${answers['activity'] ?? ''}'.isEmpty ? null : answers['activity'],
        'data': '${answers['data'] ?? ''}'.isEmpty ? null : answers['data'],
        'because': '${answers['because']}'.trim(),
      }),
      done: t('policySaid'),
    );
  }

  PageAct _askGrant(BuildContext context, GovRepository gov) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'acts.$key', args);

    return askAct(
      govSay(strings, 'governance.askGrant'),
      title: t('grantTitle'),
      body: t('grantBody'),
      action: t('grantAct'),
      asks: () async {
        final choices = await gov.choices();

        return (answers) {
          final work = [
            for (final one in rowsOf(choices['work']))
              if ('${one['employee']}' == '${answers['employee']}')
                ('${one['id']}', isolated('${one['title']}'), null as String?),
          ];

          return [
            FormAsk.choice('employee', t('employee'), [
              for (final one in rowsOf(choices['employees']))
                (
                  '${one['id']}',
                  isolated(nameIn(strings, one) ?? ''),
                  inLanguage(strings, one['title'], one['title_ar']),
                ),
            ], required: true),
            pickAsk('permissions', t('permissions'), [
              for (final one in rowsOf(choices['permissions']))
                ('${one['key']}', nameIn(strings, one) ?? '', null),
            ], required: true),
            pickAsk('acts', t('onlyFor'), [
              for (final one in rowsOf(choices['acts']))
                if (one['key'] != 'spend') ('${one['key']}', nameIn(strings, one) ?? '', null),
            ], hint: t('onlyForHint')),
            pickAsk('fields', t('fields'), [
              for (final one in rowsOf(choices['fields']))
                ('${one['key']}', nameIn(strings, one) ?? '', null),
            ], hint: t('fieldsHint')),
            if (work.isNotEmpty) FormAsk.choice('order', t('order'), work, hint: t('orderHint')),
            noteAsk('purpose', t('purpose')),
            noteAsk('because', t('because'), hint: t('kept')),
            FormAsk.words(
              'days',
              t('days'),
              hint: t('daysHint', {'n': countOf(context, choices['most_days'])}),
              required: true,
              number: true,
            ),
          ];
        };
      },
      send: (answers) => gov.askGrant(int.parse('${answers['employee']}'), {
        'permissions': picked(answers['permissions']),
        if (picked(answers['acts']) case final acts when acts.isNotEmpty) 'acts': acts,
        if (picked(answers['fields']) case final fields when fields.isNotEmpty) 'fields': fields,
        'purpose': '${answers['purpose']}'.trim(),
        'because': '${answers['because']}'.trim(),
        'days': int.tryParse('${answers['days']}'.trim()),
        'order': ?int.tryParse('${answers['order'] ?? ''}'),
      }),
      done: t('grantSaid'),
    );
  }
}

/// The levels, each with the acts it adds, and what no employee does at any of them.
class _Levels extends StatelessWidget {
  const _Levels(this.now, {required this.tap});

  final Json now;
  final VoidCallback? Function(String link) tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'levels.$key', args);
    final acts = rowsOf(now['acts']);
    final onlyAsked = [
      for (final act in acts)
        if (act['by_itself_from'] == null) act,
    ];

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 4,
              children: [
                Semantics(
                  header: true,
                  child: Text(t('title'), style: Theme.of(context).textTheme.titleMedium),
                ),
                QuietLine(t('note')),
              ],
            ),
          ),
          for (final one in rowsOf(now['levels']))
            Folded(
              title: '${isolated('${one['level']}')}. ${nameIn(strings, one) ?? ''}',
              subtitle: ProseText(
                inLanguage(strings, one['says'], one['says_ar']) ?? '',
                style: Theme.of(context).textTheme.bodySmall,
              ),
              children: [
                for (final (label, key) in const [('asked', 'from'), ('itself', 'by_itself_from')])
                  if ([
                        for (final act in acts)
                          if (act[key] == one['level']) act,
                      ]
                      case final many when many.isNotEmpty)
                    FactRow(t(label), value: namesIn(context, many)),
                const SizedBox(height: 6),
                Text(t('who'), style: Theme.of(context).textTheme.bodySmall),
                if (rowsOf(one['employees']).isEmpty) ProseText(t('nobody')),
                for (final who in rowsOf(one['employees']))
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: WhoLine(who, size: 32, onTap: tap('/workforce/employees/${who['id']}')),
                  ),
              ],
            ),
          if (onlyAsked.isNotEmpty)
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 6, 16, 10),
              child: QuietLine(t('onlyAsked', {'acts': namesIn(context, onlyAsked)})),
            ),
          Folded(
            title: t('never'),
            subtitle: ProseText(t('neverNote'), style: Theme.of(context).textTheme.bodySmall),
            children: [
              for (final one in rowsOf(now['never']))
                Padding(
                  padding: const EdgeInsets.only(bottom: 4),
                  child: ProseText(nameIn(strings, one) ?? ''),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

/// One rule: what it is about, what holds, for whom, why and by whom.
class _Policy extends StatelessWidget {
  const _Policy(this.policy, {this.onEnd});

  final Json policy;
  final PageAct? onEnd;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'policy.$key', args);
    String signed(String key, Object? by, Object? at) => t(key, {
      'name': by == null ? t('nobody') : signedBy(strings, by),
      'day': dayOf(context, at),
    });

    return RowTile(
      title: '${nameIn(strings, policy['act']) ?? ''}: ${nameIn(strings, policy['rule']) ?? ''}',
      lines: [
        policy['department'] == null
            ? t('everywhere')
            : t('department', {'name': isolated(nameIn(strings, policy['department']) ?? '')}),
        if (policy['brand'] case final brand?)
          switch (nameIn(strings, brand)) {
            final name? when name.isNotEmpty => t('brand', {'name': isolated(name)}),
            _ => t('aBrand'),
          },
        if (policy['activity'] case final activity?)
          t('activity', {'name': nameIn(strings, activity) ?? ''}),
        if (policy['data'] case final data?)
          t('data', {
            'data':
                nameIn(strings, data) ??
                strings.or('workforce.gov.classes.$data', isolated('$data')),
          }),
        signed('setBy', policy['set_by'], policy['set_at']),
        if (policy['ended_at'] case final at?) signed('endedBy', policy['ended_by'], at),
      ],
      children: [
        for (final key in const ['because', 'ended_because'])
          if (policy[key] case final String words when words.isNotEmpty) QuoteText(words),
        if (onEnd case final act?) ActBar(first: act, firm: false),
      ],
    );
  }
}

/// Permissions lent to an employee for a time: which, what for, until when, and by whom.
class GrantRow extends StatelessWidget {
  const GrantRow(this.grant, {super.key, required this.gov, required this.tap});

  final Json grant;
  final GovRepository gov;
  final VoidCallback? Function(String link) tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'grant.$key', args);
    final state = mapOrNull(grant['state'])?['key'] ?? grant['state'];
    final stands = const {'asked', 'in_force'}.contains(state);
    String signed(String key, Object? by, Object? at) => t(key, {
      'name': by == null ? t('platform') : signedBy(strings, by),
      'when': momentOf(context, at),
    });
    final acts = _acts(context, state);

    return RowTile(
      title: isolated(nameIn(strings, grant['employee']) ?? ''),
      chips: [markOf(strings, 'grant', state)],
      lines: [
        namesIn(context, grant['permissions']),
        rowsOf(grant['acts']).isEmpty
            ? t('anyAct')
            : t('acts', {'acts': namesIn(context, grant['acts'])}),
        if (rowsOf(grant['fields']).isNotEmpty)
          t('fields', {'fields': namesIn(context, grant['fields'])}),
        if (grant['ends_at'] case final at?)
          t(stands ? 'until' : 'wasUntil', {'when': momentOf(context, at)}),
        signed(
          grant['asked_by_itself'] == true ? 'askedItself' : 'askedBy',
          grant['asked_by'],
          grant['asked_at'],
        ),
        if (grant['given_at'] case final at?) signed('givenBy', grant['given_by'], at),
        if (grant['ended_at'] case final at?) signed('endedBy', grant['ended_by'], at),
      ],
      children: [
        for (final key in const ['purpose', 'because', 'ended_because'])
          if (grant[key] case final String words when words.isNotEmpty) QuoteText(words),
        if (grant['order_id'] case final order?)
          if (tap('/workforce/work/$order') case final open?) LinkLine(t('toWork'), open),
        if (grant['approval_id'] case final approval? when state == 'asked')
          if (tap('/workforce/approvals/$approval') case final open?)
            LinkLine(t('toApproval'), open),
        if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.sublist(1), firm: false),
      ],
    );
  }

  List<PageAct> _acts(BuildContext context, Object? state) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'acts.$key', args);
    PageAct act(String what, String done, {required bool isInForce}) => askAct(
      govSay(strings, 'grant.$what'),
      title: t('${what}Title', {'name': isolated(nameIn(strings, grant['employee']) ?? '')}),
      body: t('${what}Body'),
      action: t(what),
      danger: isInForce,
      asks: () async =>
          (_) => [noteAsk('why', t('because'), hint: t('kept'))],
      send: (answers) =>
          gov.endGrant(idOf(grant['id']), '${answers['why']}'.trim(), isInForce: isInForce),
      done: t(done),
    );
    final may = listOfActs(grant);

    return [
      if (may.contains('withdraw')) act('withdraw', 'withdrawn', isInForce: false),
      if (may.contains('take_back')) act('takeBack', 'takenBack', isInForce: true),
    ];
  }
}
