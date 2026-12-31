/// With what an account is read: its right and how far through it is, what it may ask and cost, the version of its connector
/// with what proved it. The right that ends first leads.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import 'account_acts.dart';
import 'connect_parts.dart';

/// Those that are there, the one that ends first before the others.
List<Json> rightsOf(Json account) => [
  for (final one in rowsOf(account['secrets']))
    if (one['is_there'] == true) one,
]..sort((one, other) => '${one['until'] ?? '9'}'.compareTo('${other['until'] ?? '9'}'));

/// Until when one holds, in words.
String untilOf(Strings strings, Formats formats, Json? one) {
  String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'right.$key', args);
  if (one == null) return t('none');
  if (one['until'] == null) return t('noEnd');

  return t(one['is_over'] == true ? 'endedOn' : 'endsOn', {
    'day': isolated(formats.date('${one['until']}')),
  });
}

/// Since when, and by whom.
String sinceOf(Strings strings, Formats formats, Json one) {
  final day = isolated(formats.date('${one['since']}'));

  return one['by'] == null
      ? centerSay(strings, 'right.sinceNobody', {'day': day})
      : centerSay(strings, 'right.since', {'name': isolated('${one['by']}'), 'day': day});
}

class RightOfAccount extends StatelessWidget {
  const RightOfAccount(this.its, {super.key, required this.health});

  final AccountActs its;
  final Json health;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final acts = its.all;
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'right.$key', args);
    String money(Json one) => isolated(
      '${formats.money(Decimal.tryParse('${one['amount']}'), decimals: decimalsOf([one['amount']]))} ${one['currency'] ?? ''}',
    );
    List<PageAct> of(List<String> keys) => [for (final key in keys) ?acts[key]];
    Widget? ways(List<String> keys) => of(keys).isEmpty ? null : Ways(of(keys));

    final life = its.life;
    final secrets = rightsOf(its.account);
    final evidence = mapOf(health['evidence']);
    final budget = mapOf(life['budget']);
    final version = mapOf(life['version']);
    final month = mapOrNull(budget['this_month']);
    final beyond = listOf(life['rights_beyond']);
    final described = its.connector == null
        ? const <Json>[]
        : rowsOf(mapOf(its.connector!['connect'])['secrets']);
    String nameOf(Json one) => namedOf(
      strings,
      one['name'] == null
          ? described.where((it) => it['key'] == one['key']).firstOrNull ??
                {'name': '${one['key']}'}
          : one,
    );
    String? reach(Json one) => listOf(one['scopes']).isEmpty
        ? null
        : '${t('reach')}: ${isolated(listOf(one['scopes']).join(', '))}';
    final first = secrets.firstOrNull;
    final renews = of(['renew', 'rotate', 'take_back_secret']);
    final (used, all) = (
      evidence['asked_today'] == null ? 0 : idOf(evidence['asked_today']),
      evidence['a_day'] == null ? 0 : idOf(evidence['a_day']),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Tile(
          rank: Rank.lead,
          title: isolated('${its.account['name']}'),
          about: first == null ? t('title') : nameOf(first),
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                Text(untilOf(strings, formats, first), style: FigureSize.head.words(context)),
                if (first?['until'] != null) _Term(first!),
                if (first != null) ...[
                  ProseText(sinceOf(strings, formats, first)),
                  if (first['ends_soon'] == true && first['is_over'] != true) ProseText(t('soon')),
                  if (reach(first) case final reach?)
                    ProseText(reach, style: context.type.bodySmall),
                ],
                if (its.hasConsent && !its.isOver)
                  ProseText(
                    centerSay(strings, 'phone.consent', {
                      'provider': namedOf(strings, its.account['provider']),
                    }),
                  ),
                if (renews.isNotEmpty)
                  ActBar(
                    first: acts.containsKey('renew') ? renews.first : null,
                    others: acts.containsKey('renew') ? renews.sublist(1) : renews,
                  ),
              ],
            ),
          ),
        ),
        if (beyond.isNotEmpty)
          Tile(
            rank: acts.containsKey('allow_rights') ? Rank.signal : Rank.usual,
            title: t('beyond'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                ProseText('${t('beyondSays')} ${isolated(beyond.join(', '))}'),
                if (acts['allow_rights'] case final allow?) ActBar(first: allow),
              ],
            ),
          ),
        if (secrets.length > 1)
          RowPanel(
            title: t('title'),
            children: [
              for (final one in secrets.skip(1))
                EntryRow(
                  name: nameOf(one),
                  about: [
                    untilOf(strings, formats, one),
                    sinceOf(strings, formats, one),
                    ?reach(one),
                  ].join('\n'),
                  state: one['is_over'] == true
                      ? NewsMark(untilOf(strings, formats, one), news: News.critical)
                      : null,
                ),
            ],
          ),
        Tile(
          title: t('limits'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (all > 0) _Filled(used / all),
              Pairs([
                (
                  t('today'),
                  evidence['a_day'] == null
                      ? t('noLimit')
                      : t('ofADay', {'n': formats.count(used), 'all': formats.count(all)}),
                ),
                (
                  t('costs'),
                  budget['costs'] == true
                      ? wordOf(strings, budget, 'says') ?? ''
                      : centerSay(strings, 'catalogue.noCost'),
                ),
                if (budget['costs'] == true) ...[
                  (
                    t('may'),
                    budget['in_force'] == null ? t('noBudget') : money(mapOf(budget['in_force'])),
                  ),
                  if (month != null)
                    (
                      t('spent'),
                      t('spentSays', {
                        'amount': money({...month, 'amount': month['spent']}),
                        'n': formats.count(idOf(month['questions'])),
                      }),
                    ),
                ],
              ]),
              if (budget['costs'] == true && budget['waits'] != null)
                ProseText(t('waitsFor', {'amount': money(mapOf(budget['waits']))})),
              ?ways(['set_budget']),
            ],
          ),
        ),
        RowPanel(
          title: t('version'),
          about: [
            version['runs_on'] == null
                ? centerSay(strings, 'unknown')
                : t('versionIs', {'n': version['runs_on']}),
            if (version['newer'] != null) t('newer', {'n': version['newer']}),
            if (life['connector_retired'] case final Map gone) wordOf(strings, gone, 'why') ?? '',
            if (rowsOf(life['proofs']).isEmpty) t('proofNone') else t('proof'),
          ].join('\n'),
          foot:
              of(['move_version', 'back_version']).isEmpty &&
                  !listOf(life['may']).contains('take_diagnosis')
              ? null
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    ?ways(['move_version', 'back_version']),
                    if (listOf(life['may']).contains('take_diagnosis'))
                      ProseText(
                        centerSay(strings, 'phone.diagnosis'),
                        style: context.type.bodySmall,
                      ),
                  ],
                ),
          children: [
            for (final one in rowsOf(life['proofs']))
              EntryRow(
                name: t('proofBy', {
                  'dataset': namedOf(
                    strings,
                    rowsOf(its.connector?['datasets'])
                            .where((it) => it['key'] == one['dataset'])
                            .firstOrNull ??
                        {'name': '${one['dataset']}'},
                  ),
                  'name': isolated('${one['by'] ?? ''}'),
                  'at': isolated(formats.dateTime('${one['at']}')),
                }),
                about: [
                  t('versionIs', {'n': one['version']}),
                  if (one['kind'] == 'sandbox_verified') t('proofTrial'),
                ].join('\n'),
              ),
          ],
        ),
      ],
    );
  }
}

/// How far through its term a right is: what is behind it filled, from left to right as days run. The words say the days.
class _Term extends StatelessWidget {
  const _Term(this.one);

  final Json one;

  @override
  Widget build(BuildContext context) {
    final (since, until) = (
      DateTime.tryParse('${one['since']}'),
      DateTime.tryParse('${one['until']}'),
    );
    if (since == null || until == null || !until.isAfter(since)) return const SizedBox.shrink();
    final gone = DateTime.now().difference(since).inMinutes / until.difference(since).inMinutes;

    return _Filled(
      one['is_over'] == true ? 1 : gone,
      presses: one['is_over'] == true || one['ends_soon'] == true,
    );
  }
}

class _Filled extends StatelessWidget {
  const _Filled(this.part, {this.presses = false});

  final double part;
  final bool presses;

  @override
  Widget build(BuildContext context) {
    final filled = (part.clamp(0, 1) * 1000).round();

    return ExcludeSemantics(
      child: SizedBox(
        height: Space.three,
        child: Row(
          textDirection: TextDirection.ltr,
          spacing: 2,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (filled > 0)
              Expanded(
                flex: filled,
                child: DecoratedBox(
                  decoration: bead(
                    context,
                    presses ? context.hues.coral.hue : context.hues.teal.hue,
                    corner: 4,
                  ),
                ),
              ),
            if (filled < 1000)
              Expanded(
                flex: 1000 - filled,
                child: DecoratedBox(decoration: bead(context, null, corner: 4)),
              ),
          ],
        ),
      ),
    );
  }
}
