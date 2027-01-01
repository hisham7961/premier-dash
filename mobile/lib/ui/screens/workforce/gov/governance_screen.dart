/// What the AI employees of an office may do: the levels of autonomy with who works at each, what none of them
/// ever does, the rules that narrow it, and permissions lent for a time.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/gov_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/office_time.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show pickAsk, picked;
import '../../legal/paper_pieces.dart' show FoldedParts;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/led_list.dart' show LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/faced_row.dart' show usualOf;
import '../parts/moments.dart';
import '../parts/said_mark.dart';
import '../parts/who.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'gov_words.dart';
import 'governance_parts.dart';

const _classes = ['public', 'internal', 'confidential', 'restricted'];

class GovernanceScreen extends StatelessWidget {
  const GovernanceScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.governance',
    hasSides: true,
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

    final rules = rowsOf(now['policies']);
    final (usual, by) = (
      usualOf([for (final one in rules) _Policy.reach(strings, one)]),
      usualOf([for (final one in rules) _Policy.setBy(context, one)]),
    );
    Widget waits(Cuts? grip) => Tile(
      block: (hues) => hues.amber,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            BesideGrip(grip, child: Headline(t('policies'))),
            if (rules.isEmpty) Text(t('policiesNone'), style: context.type.bodyMedium),
            for (final one in rules)
              _Policy(one, onEnd: _end(context, gov, one), usual: usual, usualBy: by),
            Text(
              [
                if ([?usual, ?by] case final said when said.isNotEmpty)
                  '${strings('workforce.ops.list.mostAre')} ${said.join(strings.isArabic ? '، ' : ', ')}.',
                t('policiesNote'),
              ].join(' '),
              style: context.type.bodySmall,
            ),
            if (may.contains('set_policy')) ActBar(first: _setPolicy(context, gov)),
          ],
        ),
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        LedPair(
          isBeside: true,
          above: (grip) => LevelsToStandOn(now, tap: tap, grip: grip),
          below: waits,
        ),
        Tile(
          block: lent.isEmpty ? null : (hues) => hues.orchid,
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                Headline(t('grants')),
                if (lent.isEmpty) Text(t('grantsNone'), style: context.type.bodyMedium),
                for (final one in lent) GrantRow(one, gov: gov, tap: tap),
                Text(t('grantsNote'), style: context.type.bodySmall),
                if (may.contains('ask_grant')) ActBar(first: _askGrant(context, gov), firm: false),
              ],
            ),
          ),
        ),
        Tile(
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                Headline(govSay(strings, 'levels.never')),
                Wrap(
                  spacing: Space.four,
                  runSpacing: Space.one,
                  children: [
                    for (final one in rowsOf(now['never']))
                      Text(nameIn(strings, one) ?? '', style: context.type.titleSmall),
                  ],
                ),
                Text(govSay(strings, 'levels.neverNote'), style: context.type.bodySmall),
              ],
            ),
          ),
        ),
        if (ended.isNotEmpty || before.isNotEmpty)
          FoldedParts([
            if (ended.isNotEmpty)
              (
                title: t('policiesBefore'),
                said: null,
                children: [
                  for (final one in ended)
                    Padding(
                      padding: const EdgeInsets.only(bottom: Space.four),
                      child: _Policy(one),
                    ),
                ],
              ),
            if (before.isNotEmpty)
              (
                title: t('grantsBefore'),
                said: null,
                children: [
                  for (final one in before)
                    Padding(
                      padding: const EdgeInsets.only(bottom: Space.four),
                      child: GrantRow(one, gov: gov, tap: tap),
                    ),
                ],
              ),
          ]),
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
      // Whom and what it is for holds for everything unless it is said.
      mayWait: const {'department', 'brand', 'activity', 'data'},
      waitsUnder: strings('workforce.phone.gov.rulePart'),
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
      mayWait: const {'acts', 'fields'},
      waitsUnder: strings('workforce.phone.gov.grantPart'),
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

/// One rule: what it is about, what holds, for whom, why and by whom.
class _Policy extends StatelessWidget {
  const _Policy(this.policy, {this.onEnd, this.usual, this.usualBy});

  final Json policy;
  final PageAct? onEnd;

  /// What most of the rules reach, and who set them, said once under them.
  final String? usual;
  final String? usualBy;

  static String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
      govSay(strings, 'policy.$key', args);

  static String _signed(BuildContext context, String key, Object? by, Object? at) {
    final strings = Strings.of(context);

    return _t(strings, key, {
      'name': by == null ? _t(strings, 'nobody') : signedBy(strings, by),
      'day': dayOf(context, at),
    });
  }

  static String reach(Strings strings, Json policy) => policy['department'] == null
      ? _t(strings, 'everywhere')
      : _t(strings, 'department', {'name': isolated(nameIn(strings, policy['department']) ?? '')});

  static String setBy(BuildContext context, Json policy) =>
      _signed(context, 'setBy', policy['set_by'], policy['set_at']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (where, by) = (reach(strings, policy), setBy(context, policy));

    return RuleRow(
      act: nameIn(strings, policy['act']) ?? '',
      rule: nameIn(strings, policy['rule']) ?? '',
      isForbidden: mapOf(policy['rule'])['key'] == 'forbid',
      because: [policy['because'], policy['ended_because']],
      onEnd: onEnd,
      lines: [
        if (where != usual) where,
        if (policy['brand'] case final brand?)
          switch (nameIn(strings, brand)) {
            final name? when name.isNotEmpty => _t(strings, 'brand', {'name': isolated(name)}),
            _ => _t(strings, 'aBrand'),
          },
        if (policy['activity'] case final activity?)
          _t(strings, 'activity', {'name': nameIn(strings, activity) ?? ''}),
        if (policy['data'] case final data?)
          _t(strings, 'data', {
            'data':
                nameIn(strings, data) ??
                strings.or('workforce.gov.classes.$data', isolated('$data')),
          }),
        if (by != usualBy) by,
        if (policy['ended_at'] case final at?) _signed(context, 'endedBy', policy['ended_by'], at),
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

    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    // Days of the calendar, by the clock of the office.
    final ends = DateTime.tryParse('${grant['ends_at']}');
    DateTime day(DateTime at) => DateUtils.dateOnly(OfficeTime.of(context).there(at));
    final left = ends == null ? null : day(ends).difference(day(DateTime.now())).inDays;
    final open = tap('/workforce/employees/${mapOf(grant['employee'])['id']}');
    Widget way(String link, String words) => switch (tap(link)) {
      final press? => Align(
        alignment: AlignmentDirectional.centerStart,
        child: WordLink.on(words, onPressed: press),
      ),
      null => const SizedBox.shrink(),
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        WhoLine(mapOf(grant['employee']), size: 44, onTap: open),
        Text(namesIn(context, grant['permissions']), style: context.type.titleMedium),
        Because(grant['purpose']),
        if (stands) ...[
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.one),
            child: TimeLeft(from: grant['given_at'], until: grant['ends_at']),
          ),
          if (state == 'in_force' && left != null && left >= 0)
            Text(
              left == 0
                  ? t('lastDay')
                  : strings.plural('workforce.gov.grant.left', left, {'n': countOf(context, left)}),
              style: context.type.titleSmall,
            ),
        ],
        if (state != 'in_force' || left == null || left < 0) markOf(strings, 'grant', state),
        if (grant['ends_at'] case final at?)
          Text(t(stands ? 'until' : 'wasUntil', {'when': momentOf(context, at)}), style: quiet),
        FoldRow(
          name: t('details'),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              for (final key in const ['because', 'ended_because']) Because(grant[key]),
              for (final line in [
                rowsOf(grant['acts']).isEmpty
                    ? t('anyAct')
                    : t('acts', {'acts': namesIn(context, grant['acts'])}),
                if (rowsOf(grant['fields']).isNotEmpty)
                  t('fields', {'fields': namesIn(context, grant['fields'])}),
                signed(
                  grant['asked_by_itself'] == true ? 'askedItself' : 'askedBy',
                  grant['asked_by'],
                  grant['asked_at'],
                ),
                if (grant['given_at'] case final at?) signed('givenBy', grant['given_by'], at),
                if (grant['ended_at'] case final at?) signed('endedBy', grant['ended_by'], at),
              ])
                Text(line, style: context.type.bodySmall),
              if (grant['order_id'] case final order?) way('/workforce/work/$order', t('toWork')),
            ],
          ),
        ),
        if (grant['approval_id'] case final approval? when state == 'asked')
          way('/workforce/approvals/$approval', t('toApproval')),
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
