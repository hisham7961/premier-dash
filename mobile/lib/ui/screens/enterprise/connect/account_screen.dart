/// One account of a provider: how it does with the one next step, what is read of it, its readings, the rows that were
/// not taken in, its right and its limits, and what was changed with who did it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/metrics.dart' show Notice;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'account_acts.dart';
import 'connect_parts.dart';
import 'reading_parts.dart';
import 'storage_of_account.dart';
import 'words_nobody_knows.dart';

class AccountScreen extends StatefulWidget {
  const AccountScreen(this.id, {super.key, required this.auth, required this.filters, this.part});

  final int id;
  final AuthController auth;
  final FiltersController filters;

  /// The part of it a link leads to.
  final String? part;

  @override
  State<AccountScreen> createState() => _AccountScreenState();
}

class _AccountScreenState extends State<AccountScreen> {
  static const _parts = ['reading', 'runs', 'refused', 'right', 'changes'];

  /// What leads on where it stands, by the step the server names.
  static const _leads = {
    'renew_the_right': ['renew', 'rotate'],
    'widen_the_right': ['allow_rights', 'rotate', 'renew'],
    'resume': ['resume'],
    'set_budget': ['set_budget'],
    'look_into_the_account': ['find_sources'],
  };
  static const _partOf = {'look_at_the_run': 'runs', 'look_at_what_was_refused': 'refused'};

  /// These stand with the right, and the last two only at the way there.
  static const _onItsPart = {
    'renew',
    'rotate',
    'take_back_secret',
    'allow_rights',
    'set_budget',
    'move_version',
    'back_version',
  };
  static const _onTheWay = {'activate', 'test', 'find_sources'};

  late String _part = _parts.contains(widget.part) ? widget.part! : _parts.first;
  Json? _seen;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.account',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}${widget.id}'),
          rows: 10,
          load: () => of.account(widget.id),
          builder: (context, now) => _told(
            context,
            now,
            AccountActs(
              Strings.of(context),
              of,
              now,
              tried: (seen) => setState(() => _seen = seen),
            ),
            companiesOpen(subject),
            StorageOfAccount(desk: subject.desk, account: widget.id, life: mapOf(now['life'])),
          ),
        ),
      ];
    },
  );

  VoidCallback? _open(String to) =>
      enterpriseLink(context, to, auth: widget.auth, filters: widget.filters);

  Widget _told(
    BuildContext context,
    Json now,
    AccountActs its,
    List<Json> companies,
    Widget storages,
  ) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final colors = PremierColors.of(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'account.$key', args);
    final (account, health) = (its.account, mapOf(now['health']));
    final about = {'account': '${widget.id}'};
    final acts = its.all;
    final next = codeOf(health['next']);
    final lead = (_leads[next] ?? const []).where(acts.containsKey).firstOrNull;
    final isBeginning = const {
      'draft',
      'validated',
      'authorised',
      'tested',
    }.contains(account['state']);
    final heading = [
      for (final MapEntry(:key, :value) in acts.entries)
        if (!_onItsPart.contains(key) && key != lead && !(isBeginning && _onTheWay.contains(key)))
          value,
    ];
    final soon = rowsOf(account['secrets']).where((one) => one['ends_soon'] == true).firstOrNull;
    final renew = acts['rotate'] ?? acts['renew'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: isolated('${account['name']}'),
          note: namedOf(strings, account['provider']),
          head: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: healthChip(strings, health['state']),
            ),
            if (health['why'] != null)
              ProseText(told(strings, health['why']))
            else if (wordOf(strings, account, 'state_why') case final why?)
              ProseText(why),
            if (health['next'] != null)
              ProseText(
                '${t('next')}: ${told(strings, health['next'])}',
                style: const TextStyle(fontWeight: FontWeight.w500),
              ),
            if (isBeginning)
              _go(t('goOn'), _open('/enterprise/integrations/accounts/${widget.id}/connect'))
            else if (lead != null)
              ActBar(first: acts[lead])
            else if (_partOf[next] case final part? when part != _part)
              _go(t('parts.$part'), () => setState(() => _part = part))
            else if (next == 'let_go_on')
              _go(centerSay(strings, 'pages.stops'), _open('/enterprise/settings/stops'))
            else if (next == 'turn_on')
              _go(strings('enterprise.base.pages.settings'), _open('/enterprise/settings')),
            ..._facts(strings, mapOf(health['evidence'])),
          ],
          foot: [if (heading.isNotEmpty) ActBar(others: heading)],
        ),
        if (soon != null && !its.isOver && codeOf(health['why']) != 'right_ends_soon') ...[
          Notice(
            tone: colors.warning,
            icon: Signs.clock,
            title: centerSay(strings, 'right.endsOn', {
              'day': isolated(formats.date('${soon['until']}')),
            }),
            body: centerSay(strings, 'right.soon'),
          ),
          if (renew != null && _part != 'right') ActBar(others: [renew]),
        ],
        if (its.isOver && its.life['at_the_provider'] != null)
          Notice(
            tone: colors.info,
            icon: Signs.info,
            title: t('leaveThere'),
            body: told(strings, its.life['at_the_provider']),
          ),
        if (rowsOf(its.life['storages']).isNotEmpty) storages,
        if (_seen case final seen?) SeenPage(mapOf(seen['page'])),
        ChoiceField(
          label: t('partsLabel'),
          value: _part,
          required: true,
          choices: [for (final part in _parts) (part, t('parts.$part'), null)],
          onChanged: (part) => setState(() => _part = part ?? _parts.first),
        ),
        ...switch (_part) {
          'runs' => [RunsOf(about, of: its.of)],
          'refused' => [RefusedOf(about, of: its.of)],
          'right' => _right(context, its, health, acts),
          'changes' => [
            RowsCard(
              title: t('parts.changes'),
              rows: [
                for (final one in rowsOf(account['changes']))
                  RowTile(
                    title: wordOf(strings, one, 'label') ?? '',
                    lines: [
                      formats.facts([
                        if (one['by'] != null) isolated('${one['by']}'),
                        isolated(formats.dateTime('${one['at']}')),
                      ]),
                    ],
                  ),
              ],
            ),
          ],
          _ => [
            // What a source says that nobody described is told to whoever keeps the connection.
            if (!isBeginning && (widget.auth.user?.can('enterprise.connect') ?? false))
              WordsNobodyKnows(account, of: its.of),
            for (final source in its.given) StreamsOf(source, of: its.of),
            SourcesFound(rowsOf(account['sources']), of: its.of, companies: companies),
          ],
        },
      ],
    );
  }

  Widget _go(String label, VoidCallback? open) => open == null
      ? const SizedBox.shrink()
      : Align(
          alignment: AlignmentDirectional.centerStart,
          child: FilledButton(onPressed: open, child: Text(label)),
        );

  List<Widget> _facts(Strings strings, Json its) {
    final formats = formatsOf(context);
    String t(String key) => centerSay(strings, 'account.$key');
    String? at(String key) => its[key] == null ? null : isolated(formats.dateTime('${its[key]}'));

    return [
      FactRow(t('answered'), value: at('answered_at') ?? t('never')),
      // Whether what belongs to other companies was read, is not known here.
      if (its['is_elsewhere'] != true || its['whole_at'] != null)
        FactRow(t('whole'), value: at('whole_at') ?? t('never')),
      if (its['right_ends_at'] != null)
        FactRow(t('rightEnds'), value: isolated(formats.date('${its['right_ends_at']}'))),
      if (at('failing_since') case final since?) FactRow(t('failing'), value: since),
      if (at('resting_until') case final until?) FactRow(t('resting'), value: until),
    ];
  }

  List<Widget> _right(
    BuildContext context,
    AccountActs its,
    Json health,
    Map<String, PageAct> acts,
  ) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'right.$key', args);
    String day(Object? at) => isolated(formats.date('$at'));
    String money(Json one) => isolated(
      '${formats.money(Decimal.tryParse('${one['amount']}'), decimals: decimalsOf([one['amount']]))} ${one['currency'] ?? ''}',
    );
    ActBar? of(List<String> keys, {bool leads = false}) {
      final its = [for (final key in keys) ?acts[key]];

      return its.isEmpty
          ? null
          : leads
          ? ActBar(first: its.first, others: its.sublist(1))
          : ActBar(others: its);
    }

    final life = its.life;
    final secrets = [
      for (final one in rowsOf(its.account['secrets']))
        if (one['is_there'] == true) one,
    ];
    final evidence = mapOf(health['evidence']);
    final budget = mapOf(life['budget']);
    final version = mapOf(life['version']);
    final month = mapOrNull(budget['this_month']);
    final beyond = listOf(life['rights_beyond']);
    final rights = its.connector == null
        ? const <Json>[]
        : rowsOf(mapOf(its.connector!['connect'])['secrets']);

    return [
      RowsCard(
        title: t('title'),
        head: [
          if (beyond.isNotEmpty) ...[
            Notice(
              tone: PremierColors.of(context).warning,
              icon: Signs.warning,
              title: t('beyond'),
              body: '${t('beyondSays')} ${isolated(beyond.join(', '))}',
            ),
            ?of(['allow_rights']),
          ],
          if (its.hasConsent && !its.isOver)
            ProseText(
              centerSay(strings, 'phone.consent', {
                'provider': namedOf(strings, its.account['provider']),
              }),
            ),
        ],
        rows: [
          for (final one in secrets)
            RowTile(
              title: namedOf(
                strings,
                one['name'] == null
                    ? rights.where((it) => it['key'] == one['key']).firstOrNull ??
                          {'name': '${one['key']}'}
                    : one,
              ),
              chips: [
                if (one['is_over'] == true || one['ends_soon'] == true)
                  StateChip(
                    t(one['is_over'] == true ? 'endedOn' : 'endsOn', {'day': day(one['until'])}),
                    one['is_over'] == true ? Signal.danger : Signal.warning,
                  ),
              ],
              lines: [
                one['by'] == null
                    ? t('sinceNobody', {'day': day(one['since'])})
                    : t('since', {'name': isolated('${one['by']}'), 'day': day(one['since'])}),
                if (one['until'] == null)
                  t('noEnd')
                else if (one['is_over'] != true && one['ends_soon'] != true)
                  t('endsOn', {'day': day(one['until'])}),
                if (listOf(one['scopes']).isNotEmpty)
                  '${t('reach')}: ${isolated(listOf(one['scopes']).join(', '))}',
              ],
            ),
        ],
        foot: [
          ?of(['renew', 'rotate', 'take_back_secret'], leads: acts.containsKey('renew')),
        ],
        empty: t('none'),
      ),
      RowsCard(
        title: t('limits'),
        head: [
          FactRow(
            t('today'),
            value: evidence['a_day'] == null
                ? t('noLimit')
                : t('ofADay', {
                    'n': formats.count(idOf(evidence['asked_today'])),
                    'all': formats.count(idOf(evidence['a_day'])),
                  }),
          ),
          if (budget['costs'] == true) ...[
            FactRow(t('costs'), value: wordOf(strings, budget, 'says')),
            FactRow(
              t('may'),
              value: budget['in_force'] == null ? t('noBudget') : money(mapOf(budget['in_force'])),
            ),
            if (budget['waits'] != null)
              ProseText(t('waitsFor', {'amount': money(mapOf(budget['waits']))})),
            if (month != null)
              FactRow(
                t('spent'),
                value: t('spentSays', {
                  'amount': money({...month, 'amount': month['spent']}),
                  'n': formats.count(idOf(month['questions'])),
                }),
              ),
          ] else
            FactRow(t('costs'), value: centerSay(strings, 'catalogue.noCost')),
        ],
        foot: [
          ?of(['set_budget']),
        ],
      ),
      RowsCard(
        title: t('version'),
        head: [
          ProseText(
            version['runs_on'] == null
                ? centerSay(strings, 'unknown')
                : t('versionIs', {'n': version['runs_on']}),
          ),
          if (version['newer'] != null) ProseText(t('newer', {'n': version['newer']})),
          if (life['connector_retired'] case final Map gone)
            ProseText(wordOf(strings, gone, 'why') ?? ''),
        ],
        foot: [
          ?of(['move_version', 'back_version']),
          if (listOf(life['may']).contains('take_diagnosis'))
            ProseText(centerSay(strings, 'phone.diagnosis')),
        ],
      ),
      RowsCard(
        title: t('proof'),
        rows: [
          for (final one in rowsOf(life['proofs']))
            RowTile(
              title: t('proofBy', {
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
              lines: [
                t('versionIs', {'n': one['version']}),
                if (one['kind'] == 'sandbox_verified') t('proofTrial'),
              ],
            ),
        ],
        empty: t('proofNone'),
      ),
    ];
  }
}
