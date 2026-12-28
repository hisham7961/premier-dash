/// What the company hangs on: what the center found and asks about, what a person says of each thing, and what
/// could take over.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/keep_repository.dart';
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
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import 'keep_parts.dart';

const _weights = {'critical': Signal.danger, 'important': Signal.warning};

class HangsOnScreen extends StatelessWidget {
  const HangsOnScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.things_we_need',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final keep = KeepRepository(subject.desk);

      return [
        ProseText(keepSay(Strings.of(context), 'hangsOnSays')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 7,
          load: keep.things,
          builder: (context, told) =>
              _Things(told, keep: keep, open: (link) => _opens(context, link)),
        ),
      ];
    },
  );

  VoidCallback? _opens(BuildContext context, String? link) =>
      enterpriseLink(context, link, auth: auth, filters: filters) ??
      legalLink(context, link, auth: auth, filters: filters);
}

class _Things extends StatelessWidget {
  const _Things(this.told, {required this.keep, required this.open});

  final Json told;
  final KeepRepository keep;
  final VoidCallback? Function(String? link) open;

  List<Json> get _all => rowsOf(mapOf(told['data'])['things']);
  List<Json> get _ties => rowsOf(mapOf(told['data'])['ties']);
  List<Json> get _standing => [
    for (final one in _all)
      if (one['state'] == 'stands') one,
  ];
  bool get _mayKeep => mapOf(told['meta'])['may_keep'] == true;
  bool get _mayRisk => mapOf(told['meta'])['may_open_a_risk'] == true;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    String name(Object? id) =>
        isolated(saidBy(strings, _all.where((one) => one['id'] == id).firstOrNull?['name']) ?? '');
    final asked = [
      for (final one in _all)
        if (one['state'] == 'proposed') one,
    ];
    final askedTies = [
      for (final one in _ties)
        if (one['state'] == 'proposed') one,
    ];
    final ids = {for (final one in _standing) one['id']};
    final between = [
      for (final one in askedTies)
        if (ids.contains(one['thing']) && ids.contains(one['on'])) one,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (_mayKeep)
          ActBar(
            first: _add(strings),
            others: [pressAct(t('look'), send: keep.look, done: t('looked'))],
          ),
        if (asked.isNotEmpty || between.isNotEmpty)
          RowsCard(
            title: t('found'),
            note: t('foundSays'),
            rows: [
              for (final one in asked)
                RowTile(
                  title: isolated(saidBy(strings, one['name']) ?? ''),
                  lines: [saidBy(strings, one['kind_title'])],
                  children: [
                    if (_mayKeep) _yesOrNo(strings, things: [one]),
                  ],
                ),
              for (final one in between)
                RowTile(
                  title: t('tieLine', {'thing': name(one['thing']), 'on': name(one['on'])}),
                  children: [
                    if (_mayKeep) _yesOrNo(strings, ties: [one]),
                  ],
                ),
            ],
            foot: [
              if (_mayKeep)
                ActBar(
                  others: [
                    pressAct(
                      t('confirmAll'),
                      send: () => keep.decide(isYes: true, things: asked, ties: askedTies),
                      done: t('confirmed'),
                    ),
                  ],
                ),
            ],
          ),
        RowsCard(
          title: t('standing'),
          note: t('standingSays'),
          empty: t('nothing'),
          rows: [for (final one in _standing) _thing(strings, one, name)],
        ),
      ],
    );
  }

  Widget _thing(Strings strings, Json one, String Function(Object? id) name) {
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    List<Json> its(String how) => [
      for (final tie in _ties)
        if (tie['thing'] == one['id'] && tie['how'] == how && tie['state'] == 'stands') tie,
    ];
    final hangs = rowsOf(one['hangs']);
    final share = mapOrNull(one['share']);
    final risk = open(one['risk'] as String?);
    final plan = open(one['plan'] == null ? null : '/enterprise/excellence/plans/${one['plan']}');

    return RowTile(
      title: isolated(saidBy(strings, one['name']) ?? ''),
      chips: [
        if (one['weight'] != null)
          StateChip(
            saidBy(strings, one['weight_title']) ?? '',
            _weights[one['weight']] ?? Signal.none,
          ),
      ],
      lines: [
        saidBy(strings, one['kind_title']),
        if (its('needs') case final needs when needs.isNotEmpty)
          t('needs', {'what': listed(strings, needs.map((tie) => name(tie['on'])))}),
        if (hangs.isNotEmpty)
          t('hangs', {
            'what': listed(
              strings,
              hangs.map((each) => isolated(saidBy(strings, each['name']) ?? '')),
            ),
          }),
        for (final tie in its('instead'))
          t('instead', {'what': name(tie['on']), 'how': saidBy(strings, tie['readiness_title'])}),
        if (one['bears_minutes'] != null) t('bears', {'span': span(strings, one['bears_minutes'])}),
        if (one['note'] != null) isolated('${one['note']}'),
      ],
      children: [
        if (share != null)
          FactRow(
            saidBy(strings, one['share_of_title']) ?? t('share'),
            child: MetricText(Metric.from(share)),
          ),
        for (final weak in rowsOf(one['weak'])) ProseText(saidBy(strings, weak['says']) ?? ''),
        if (risk != null)
          LinkLine(t('openRisk'), risk)
        else if (one['has_risk'] == true)
          ProseText(t('hasRisk')),
        if (plan != null) LinkLine(t('openPlan'), plan),
        if (_mayKeep)
          ActBar(
            firm: false,
            others: [
              if (one['plan'] == null)
                PlanForm(strings, keep).begin(_choices(strings), thing: idOf(one['id'])),
              _change(strings, one),
              if (_standing.length > 1) _tie(strings, one),
              if (_mayRisk && one['has_risk'] != true) _risk(strings, one),
              if (one['plan'] == null)
                pressAct(
                  t('drop'),
                  send: () => keep.decide(isYes: false, things: [one]),
                  done: t('dropped'),
                ),
            ],
          ),
      ],
    );
  }

  Widget _yesOrNo(Strings strings, {List<Json> things = const [], List<Json> ties = const []}) =>
      ActBar(
        firm: false,
        first: pressAct(
          keepSay(strings, 'confirm'),
          send: () => keep.decide(isYes: true, things: things, ties: ties),
          done: keepSay(strings, 'confirmed'),
        ),
        others: [
          pressAct(
            keepSay(strings, 'drop'),
            send: () => keep.decide(isYes: false, things: things, ties: ties),
            done: keepSay(strings, 'dropped'),
          ),
        ],
      );

  List<(String, String, String?)> _choices(Strings strings, {Object? but}) => [
    for (final one in _standing)
      if (one['id'] != but) ('${one['id']}', saidBy(strings, one['name']) ?? '', null),
  ];

  static List<(String, String, String?)> _of(Strings strings, String group, List<String> keys) => [
    for (final key in keys) (key, keepSay(strings, '$group.$key'), null),
  ];

  static List<FormAsk> _about(Strings strings, Json answers) {
    String t(String key) => keepSay(strings, key);

    return [
      FormAsk.choice(
        'weight',
        t('weight'),
        _of(strings, 'weights', const ['critical', 'important', 'helpful']),
      ),
      FormAsk.words('bears_minutes', t('bearsField'), hint: t('bearsHint'), number: true),
      FormAsk.words('share', t('share'), hint: t('shareHint'), number: true),
      if ('${answers['share'] ?? ''}'.trim().isNotEmpty)
        FormAsk.choice(
          'share_of',
          t('shareOf'),
          _of(strings, 'sharesOf', const ['sales', 'payments', 'parcels', 'purchases', 'work']),
          required: true,
        ),
      noteAsk('note', t('note'), required: false),
    ];
  }

  PageAct _add(Strings strings) {
    String t(String key) => keepSay(strings, key);

    return askAct(
      t('add'),
      title: t('addTitle'),
      body: t('addMeans'),
      asks: () async =>
          (answers) => [
            FormAsk.choice(
              'kind',
              t('kind'),
              _of(strings, 'kinds', const [
                'process',
                'service',
                'supplier',
                'payer',
                'carrier',
                'store',
                'cloud',
                'app',
                'connection',
                'role',
              ]),
              required: true,
            ),
            FormAsk.words('name', t('name'), required: true),
            ..._about(strings, answers),
          ],
      send: (answers) => keep.add(saidIn(answers)),
      done: t('kept'),
    );
  }

  PageAct _change(Strings strings, Json one) {
    final share = mapOf(one['share']);
    final held = <String, dynamic>{
      for (final key in ['weight', 'share_of', 'note'])
        if (one[key] != null) key: one[key],
      if (one['bears_minutes'] != null) 'bears_minutes': '${one['bears_minutes']}',
      if (share['state'] == 'estimated') 'share': '${share['value']}',
    };

    return askAct(
      keepSay(strings, 'change'),
      title: keepSay(strings, 'changeTitle', {
        'what': isolated(saidBy(strings, one['name']) ?? ''),
      }),
      body: keepSay(strings, 'changeMeans'),
      action: keepSay(strings, 'keep'),
      held: held,
      asks: () async =>
          (answers) => _about(strings, answers),
      send: (answers) => keep.change(one, saidIn(answers, held: held)),
      done: keepSay(strings, 'kept'),
    );
  }

  PageAct _tie(Strings strings, Json one) {
    String t(String key) => keepSay(strings, key);

    return askAct(
      t('tie'),
      title: keepSay(strings, 'tieTitle', {'what': isolated(saidBy(strings, one['name']) ?? '')}),
      body: t('tieMeans'),
      action: t('tieDo'),
      held: const {'how': 'needs'},
      asks: () async =>
          (answers) => [
            FormAsk.choice(
              'how',
              t('how'),
              _of(strings, 'hows', const ['needs', 'instead']),
              required: true,
            ),
            FormAsk.choice('on', t('on'), _choices(strings, but: one['id']), required: true),
            if (answers['how'] == 'instead')
              FormAsk.choice(
                'readiness',
                t('readiness'),
                _of(strings, 'readinesses', const ['named', 'set_up', 'tried']),
                required: true,
              ),
            FormAsk.words('because', t('because')),
          ],
      send: (answers) => keep.tie(one, saidIn(answers)),
      done: t('kept'),
    );
  }

  PageAct _risk(Strings strings, Json one) {
    String t(String key) => keepSay(strings, key);

    return askAct(
      t('risk'),
      title: keepSay(strings, 'riskTitle', {'what': isolated(saidBy(strings, one['name']) ?? '')}),
      body: t('riskMeans'),
      action: t('riskDo'),
      asks: () async =>
          (_) => [
            FormAsk.choice(
              'severity',
              t('severity'),
              _of(strings, 'severities', const ['low', 'medium', 'high', 'critical']),
              required: true,
            ),
            FormAsk.choice(
              'likelihood',
              t('likelihood'),
              _of(strings, 'likelihoods', const [
                'rare',
                'unlikely',
                'possible',
                'likely',
                'almost_certain',
              ]),
              required: true,
            ),
          ],
      send: (answers) => keep.risk(one, saidIn(answers)),
      done: t('riskOpened'),
    );
  }
}
