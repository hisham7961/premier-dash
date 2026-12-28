/// Who is believed for each kind of fact and since when, what a change would do to a month, and what is expected.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/trust_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/choosing.dart' show severalAsk;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import 'trust_words.dart';

class AuthorityScreen extends StatelessWidget {
  const AuthorityScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.authority',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final trust = TrustRepository(subject.desk);

      return [
        ProseText(trustSay(strings, 'authoritySays')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}authorities'),
          rows: 6,
          load: trust.authorities,
          builder: (context, told) => _Facts(rowsOf(told['data']), trust: trust),
        ),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}targets'),
          rows: 2,
          load: trust.targets,
          builder: (context, told) => _Targets(told, trust: trust),
        ),
      ];
    },
  );
}

const _signals = {'stands': Signal.positive, 'proposed': Signal.warning};

String _who(Strings strings, List<Json> origins) => origins.isEmpty
    ? trustSay(strings, 'nobody')
    : origins
          .map((one) => isolated(wordsOf(strings, one['title'])))
          .join(strings.locale.languageCode == 'ar' ? '، ' : ', ');

String? _days(Strings strings, Json one) => switch ((one['from'], one['to'])) {
  (null, _) => null,
  (final from, null) => trustSay(strings, 'fromOn', {'from': dayIn(strings, from)}),
  (final from, final to) => trustSay(strings, 'fromTo', {
    'from': dayIn(strings, from),
    'to': dayIn(strings, to),
  }),
};

class _Facts extends StatefulWidget {
  const _Facts(this.facts, {required this.trust});

  final List<Json> facts;
  final TrustRepository trust;

  @override
  State<_Facts> createState() => _FactsState();
}

class _FactsState extends State<_Facts> {
  /// What is about to be asked for, and what it would change.
  (Json asked, Json compared)? _looked;

  PageAct _change(Strings strings, Json fact) {
    String t(String key) => trustSay(strings, key);

    return askAct(
      t('change'),
      title: t('changeTitle'),
      body: t('changeMeans'),
      action: t('showChange'),
      asks: () async =>
          (_) => [
            severalAsk('origins', t('sources'), [
              for (final one in rowsOf(fact['choices']))
                ('${one['value']}', wordsOf(strings, one['title']), null),
            ]),
            FormAsk.day('from', t('from'), required: true),
            FormAsk.day('to', t('to'), hint: t('toHint')),
            FormAsk.words('month', t('month'), hint: t('monthHint')),
          ],
      send: (answers) async {
        final asked = {
          'origins': <Object>[],
          for (final MapEntry(:key, :value) in answers.entries)
            if (value != null && value != '') key: value,
          'fact': fact['fact'],
        };
        final compared = await widget.trust.preview(asked);
        if (mounted) setState(() => _looked = (asked, compared));
      },
      done: t('wouldChange'),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final fact in widget.facts) ...[
          RowsCard(
            title: wordsOf(strings, fact['title']),
            head: [
              if (fact['is_told'] != true)
                ProseText(t('notTold'))
              else ...[
                ProseText(_who(strings, rowsOf(mapOf(fact['now'])['origins']))),
                if (mapOrNull(fact['now']) case final now?)
                  StateChip(
                    wordsOf(strings, now['standing']),
                    now['is_approved'] == true ? Signal.positive : Signal.none,
                  ),
                if (mapOrNull(fact['now']) case final now? when now['is_approved'] == true)
                  if (_days(strings, now) case final days?) ProseText(days),
              ],
            ],
            rows: [
              for (final one in rowsOf(fact['history']))
                RowTile(
                  title: one['is_usual'] == true
                      ? t('theUsual')
                      : _who(strings, rowsOf(one['origins'])),
                  chips: [
                    StateChip(
                      wordsOf(strings, one['state_title']),
                      _signals[one['state']] ?? Signal.none,
                    ),
                  ],
                  lines: [
                    _days(strings, one),
                    if (one['proposed_by'] != null)
                      t('proposedBy', {'name': isolated('${one['proposed_by']}')}),
                    if (one['decided_by'] != null)
                      t('decidedBy', {'name': isolated('${one['decided_by']}')}),
                    if (one['because'] != null) isolated('${one['because']}'),
                  ],
                ),
            ],
            foot: [
              if (fact['may_propose'] == true && fact['is_told'] == true)
                ActBar(others: [_change(strings, fact)]),
            ],
          ),
          if (_looked case (final asked, final compared) when asked['fact'] == fact['fact'])
            RowsCard(
              title: t('wouldChange'),
              note: t('inMonth', {'month': isolated('${compared['month']}')}),
              head: [BeforeAfter(compared)],
              foot: [
                ActBar(
                  first: askAct(
                    t('askApproval'),
                    title: t('askTitle'),
                    body: t('askMeans'),
                    asks: () async =>
                        (_) => [noteAsk('because', t('because'))],
                    send: (answers) =>
                        widget.trust.propose({...asked, 'because': answers['because']}),
                    done: t('asked'),
                    after: () => setState(() => _looked = null),
                  ),
                ),
              ],
            ),
        ],
      ],
    );
  }
}

class _Targets extends StatelessWidget {
  const _Targets(this.told, {required this.trust});

  final Json told;
  final TrustRepository trust;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);
    final meta = mapOf(told['meta']);
    final datasets = rowsOf(meta['datasets']);

    return RowsCard(
      title: t('targets'),
      note: t('targetsSay'),
      empty: t('noTargets'),
      rows: [
        for (final one in rowsOf(told['data']))
          RowTile(
            title: wordsOf(strings, one['title']),
            chips: [
              StateChip(
                wordsOf(strings, one['state_title']),
                _signals[one['state']] ?? Signal.none,
              ),
            ],
            lines: [
              if (one['whole_from'] != null)
                t('wholeLine', {
                  'day': dayIn(strings, one['whole_from']),
                  'percent': _short(one['whole_percent'] ?? '100'),
                }),
              if (one['fresh_minutes'] != null)
                strings.plural('enterprise.trust.freshLine', idOf(one['fresh_minutes'])),
              if (one['tolerance_percent'] != null)
                t('toleranceLine', {'percent': _short(one['tolerance_percent'])}),
              if (one['because'] != null) isolated('${one['because']}'),
            ],
          ),
      ],
      foot: [
        if (meta['may_propose'] == true && datasets.isNotEmpty)
          ActBar(
            others: [
              askAct(
                t('expect'),
                title: t('expect'),
                body: t('askMeans'),
                action: t('askApproval'),
                asks: () async =>
                    (_) => [
                      FormAsk.choice('dataset', t('dataset'), [
                        for (final one in datasets)
                          ('${one['value']}', wordsOf(strings, one['title']), null),
                      ], required: true),
                      FormAsk.day('whole_from', t('wholeFrom')),
                      FormAsk.words('whole_percent', t('wholePercent'), number: true),
                      FormAsk.words('fresh_minutes', t('freshMinutes'), number: true),
                      FormAsk.words('tolerance_percent', t('tolerance'), number: true),
                      noteAsk('because', t('because')),
                    ],
                send: (answers) => trust.expect({
                  for (final MapEntry(:key, :value) in answers.entries)
                    if (value != null && value != '') key: value,
                }),
                done: t('asked'),
              ),
            ],
          ),
      ],
    );
  }
}

/// `95.00` as it is written: `95`.
String _short(Object? percent) =>
    '$percent'.contains('.') ? '$percent'.replaceFirst(RegExp(r'\.?0+$'), '') : '$percent';
