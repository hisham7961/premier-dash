/// The way from a name to an account that is read, one step after the other. It can be left anywhere, and stands where
/// it stood; at every step it is said what is done, what that proves and what it does not.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'account_acts.dart';
import 'connect_parts.dart';
import 'reading_parts.dart';

class ConnectScreen extends StatefulWidget {
  const ConnectScreen(this.id, {super.key, required this.auth, required this.filters});

  final int id;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<ConnectScreen> createState() => _ConnectScreenState();
}

class _ConnectScreenState extends State<ConnectScreen> {
  /// The page the account was tried with, until it is left.
  Json? _seen;

  static const _look = {'now': Signal.info, 'waits': Signal.warning};

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.connect',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}${widget.id}'),
          rows: 10,
          load: () => of.account(widget.id),
          builder: (context, now) => _steps(
            context,
            AccountActs(
              Strings.of(context),
              of,
              now,
              tried: (seen) => setState(() => _seen = seen),
            ),
            companiesOpen(subject),
          ),
        ),
      ];
    },
  );

  Widget _steps(BuildContext context, AccountActs acts, List<Json> companies) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final connector = acts.connector;
    final steps = rowsOf(acts.life['steps']);
    String t(String key) => centerSay(strings, 'steps.$key');
    String titleOf(Json one) =>
        '${formats.count(steps.indexOf(one) + 1)}. ${told(strings, one['title'])}';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: isolated('${acts.account['name']}'),
          note: connector == null ? null : namedOf(strings, connector),
          head: [ProseText(t('leave'))],
        ),
        if (connector != null)
          for (final (isOpen, group) in _grouped(steps))
            if (isOpen)
              _step(context, titleOf(group.single), group.single, acts, connector, companies)
            else
              RowsCard(
                title: t('${group.first['state']}'),
                rows: [
                  for (final one in group)
                    RowTile(
                      title: titleOf(one),
                      quiet: one['state'] == 'later',
                      lines: [told(strings, one['says'])],
                      acts: [if (one['state'] == 'done') ?_again(strings, acts, connector, one)],
                    ),
                ],
              ),
        // The page it was tried with stays to be looked at and confirmed after the step was done.
        if (_seen != null) ..._tried(strings, acts, _seen!),
      ],
    );
  }

  /// What was done and what comes later are lines one after the other; what is asked for now stands on its own.
  static List<(bool, List<Json>)> _grouped(List<Json> steps) {
    final groups = <(bool, List<Json>)>[];
    for (final one in steps) {
      final isOpen = one['state'] == 'now' || one['state'] == 'waits';
      if (isOpen || groups.isEmpty || groups.last.$2.last['state'] != one['state']) {
        groups.add((isOpen, [one]));
      } else {
        groups.last.$2.add(one);
      }
    }

    return groups;
  }

  /// One that was done can be opened again and corrected. Whose a source is and what is read of it are changed where
  /// the account stands.
  PageAct? _again(Strings strings, AccountActs acts, Json connector, Json one) {
    final again = centerSay(strings, 'account.act.change');

    return switch (one['key']) {
      'described' => acts.describe(again),
      'right' when _isTyped(connector) => acts.give(again),
      'looked' => acts.look(centerSay(strings, 'steps.lookAgain')),
      'tried' => acts.test,
      'whose' || 'chosen' => PageAct.taking(again, (_) async => _account()?.call()),
      _ => null,
    };
  }

  VoidCallback? _account() => enterpriseLink(
    context,
    '/enterprise/integrations/accounts/${widget.id}',
    auth: widget.auth,
    filters: widget.filters,
  );

  static bool _isTyped(Json connector) => rowsOf(mapOf(connector['connect'])['secrets']).isNotEmpty;

  Widget _step(
    BuildContext context,
    String title,
    Json one,
    AccountActs acts,
    Json connector,
    List<Json> companies,
  ) {
    final strings = Strings.of(context);
    final state = '${one['state']}';
    String t(String key, [Map<String, Object?>? args]) => centerSay(strings, 'steps.$key', args);
    final reach = [
      for (final secret in rowsOf(acts.account['secrets'])) ...listOf(secret['scopes']),
    ];
    final consents = acts.hasConsent && (_isWhole(acts.account) || !_isTyped(connector));

    final (List<Widget> says, PageAct? act) = switch (one['key']) {
      'described' => (const [], acts.describe(t('save'))),
      'server' => (
        [ProseText(t('serverWaits')), _link(t('servers'), '/enterprise/integrations/hosts')],
        null,
      ),
      'right' => (
        [
          WhatItAsks(connector),
          if (consents)
            ProseText(
              centerSay(strings, 'phone.consent', {'provider': namedOf(strings, connector)}),
            ),
        ],
        consents ? null : acts.give(t('right')),
      ),
      'looked' => (const [], acts.look(t('look'))),
      'whose' => (
        [
          if (reach.isNotEmpty)
            ProseText('${t('reach')}: ${isolated(reach.join(', '))}')
          else if (mapOf(connector['connect'])['reach_can_be_told'] != true)
            ProseText(t('reachNot')),
        ],
        null,
      ),
      'tried' => (const [], acts.test),
      'on' => (const [], acts.activate),
      _ => (const [], null),
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: title,
          head: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StateChip(t(state), _look[state] ?? Signal.none),
            ),
            ProseText(told(strings, one['says'])),
            ...says,
          ],
          foot: [if (act != null) ActBar(first: act)],
        ),
        if (one['key'] == 'whose')
          SourcesFound(rowsOf(acts.account['sources']), of: acts.of, companies: companies),
        if (one['key'] == 'chosen')
          for (final source in acts.given) StreamsOf(source, of: acts.of, isOnTheWay: true),
      ],
    );
  }

  static bool _isWhole(Json account) =>
      rowsOf(account['secrets'])
          .every((one) => one['is_optional'] == true || one['is_there'] == true);

  List<Widget> _tried(Strings strings, AccountActs acts, Json seen) {
    PageAct confirm(String key, {required bool isTrial}) => sureAct(
      centerSay(strings, 'steps.$key'),
      about: seen['change'],
      send: () async {
        await acts.of.prove(acts.account, seen['change'], isTrial: isTrial);
        if (mounted) setState(() => _seen = {...seen, 'is_confirmed': true});
      },
      done: centerSay(strings, 'steps.provenDone'),
    );
    final page = mapOf(seen['page']);

    return [
      SeenPage(page),
      if (seen['is_confirmed'] != true && idOf(page['taken']) > 0)
        ActBar(others: [confirm('rightPage', isTrial: false), confirm('trialPage', isTrial: true)]),
    ];
  }

  Widget _link(String label, String to) => Align(
    alignment: AlignmentDirectional.centerStart,
    child: TextButton(
      onPressed: enterpriseLink(context, to, auth: widget.auth, filters: widget.filters),
      child: Text(label),
    ),
  );
}
