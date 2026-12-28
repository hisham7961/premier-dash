/// How the reading of one Odoo account goes: what keeps it from starting, how far its first complete
/// reading has come, what fails and why, which alerts wait for it, and whether its invoice lines can
/// be counted from.
///
/// It speaks of one account at a time. Each is read with its own key and on its own schedule, so there
/// is no such thing as how all of them are doing together. What Odoo changed since the last reading can
/// be fetched from here. Reading everything again, how often an account is read, and its setup stay on
/// the web.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../data/account_sync_repository.dart';
import '../../l10n/strings.dart';
import '../../models/compliance.dart' show Signal;
import '../../models/json.dart';
import '../../models/odoo_admin.dart';
import '../../models/papers.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'account_pieces.dart';
import 'comparison_screen.dart';
import 'invoice_lines.dart';
import 'legal/act_sheet.dart';
import 'legal/compliance_pieces.dart'
    show FactRow, FirstFew, LinkLine, RowTile, RowsCard, StateChip;
import 'odoo_accounts_screen.dart';

class AccountSyncScreen extends StatefulWidget {
  const AccountSyncScreen({super.key, required this.auth, this.accountId});

  final AuthController auth;

  /// The account an alert or a page was about. Null leaves the choice to the server, which names it.
  final int? accountId;

  @override
  State<AccountSyncScreen> createState() => _AccountSyncScreenState();
}

class _AccountSyncScreenState extends State<AccountSyncScreen> with Acts {
  final _page = GlobalKey<SectionedPageState>();
  late int? _account = widget.accountId;
  Timer? _again;

  AccountSyncRepository get _api => AccountSyncRepository(widget.auth.api);

  String _w(String key, [Json? args]) => Strings.of(context)('accountSync.$key', args);

  String _at(Object? moment) => isolated(formatsOf(context).dateTime('$moment'));

  @override
  void dispose() {
    _again?.cancel();
    super.dispose();
  }

  /// A reading takes minutes. The page asks again while one is under way, and stops with it.
  Future<Json> _load() async {
    final answer = await _api.status(_account);

    _again?.cancel();
    if (mounted && mapOf(answer['data'])['active_run'] != null) {
      _again = Timer(const Duration(seconds: 5), () => _page.currentState?.refresh());
    }

    return answer;
  }

  void _choose(int account) => setState(() {
    _account = account;
    refusals = const [];
  });

  Future<void> _readNow(int account) async {
    final begun = await act(() => _api.readNow(account));
    if (!mounted) return;

    if (begun) sayDone(context, _w('queued'));
    // A refusal too: what stands in the way is on the page, with the step that comes next.
    await _page.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('nav.synchronisation'))),
    body: SectionedPage(
      key: _page,
      child: AsyncSection<Json>(key: ValueKey(_account), load: _load, rows: 6, builder: _answer),
    ),
  );

  Widget _answer(BuildContext context, Json answer) {
    final data = mapOf(answer['data']);
    final account = mapOf(data['connection']);
    final accounts = rowsOf(data['accounts']);
    final blocking = mapOrNull(data['blocking']);
    final first = mapOf(data['first_reading']);
    final steps = rowsOf(data['steps']);
    final running = mapOrNull(data['active_run']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (accounts.length > 1)
          AccountChoice(accounts: accounts, chosen: idOf(account['id']), onChosen: _choose),
        if (blocking != null) _blocked(blocking, idOf(account['id'])),
        _about(account, data, reading: running != null),
        ?_first(first),
        ?_failing(steps, besides: {for (final one in rowsOf(first['missing'])) one['dataset']}),
        if (running ?? mapOrNull(data['last_run']) case final run?) _run(run, now: running != null),
        InvoiceLines(auth: widget.auth, account: idOf(account['id'])),
        if (steps.isNotEmpty) _sets(steps),
        SectionCard(
          padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
          child: LinkLine(
            Strings.of(context)('reconciliation.title'),
            () => openPage<void>(
              context,
              ComparisonScreen(auth: widget.auth, accountId: idOf(account['id'])),
            ),
            below: Text(
              Strings.of(context)('reconciliation.subtitle'),
              style: Theme.of(context).textTheme.bodySmall,
            ),
          ),
        ),
      ],
    );
  }

  /// Nothing is read until this is done, by hand or on schedule, and the rest follows from it.
  Widget _blocked(Json blocking, int account) {
    final strings = Strings.of(context);

    return NoteBox(
      tone: Urgency.warning,
      title: strings('odoo.diagnosis.blocked'),
      lines: [
        saidBoth(strings, blocking['reason_text']),
        '${strings('odoo.diagnosis.nextStep')}: ${saidBoth(strings, blocking['step_title'])}',
        _w('setupOnTheWeb'),
      ],
      action: mayManageAccounts(widget.auth.user)
          ? LinkLine(
              _w('openAccount'),
              () => openPage<void>(
                context,
                OdooAccountsScreen(auth: widget.auth, requestedAccountId: account),
              ),
            )
          : null,
    );
  }

  // ─── The account ───

  Widget _about(Json account, Json data, {required bool reading}) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final days = (account['api_key_days_remaining'] as num?)?.toInt();
    final id = idOf(account['id']);

    return SectionCard(
      title: isolated('${account['name']}'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              AccountHealthChip(account['health_state'] as String?),
              if (account['is_demo'] == true)
                StatusChip(strings('odoo.demo'), tone: colors.warning),
              if (account['is_active'] == false) StatusChip(strings('odoo.disabled')),
            ],
          ),
          const SizedBox(height: 10),
          AccountHealthNote(OdooAccountHealth.from(mapOf(account['health']))),
          const SizedBox(height: 4),
          FactRow(
            _w('lastSync'),
            value: switch (data['last_successful_sync_at']) {
              null => _w('neverSync'),
              final then => _at(then),
            },
            quiet: data['last_successful_sync_at'] == null,
          ),
          if (days != null)
            FactRow(
              strings('odoo.key'),
              value: days < 0 ? strings('odoo.keyExpired') : strings.plural('odoo.keyDays', days),
            ),
          if (widget.auth.user?.can('admin.run_sync') ?? false) ...[
            const SizedBox(height: 8),
            OutlinedButton(
              onPressed: busy || reading ? null : () => _readNow(id),
              child: Text(_w('readNow'), textAlign: TextAlign.center),
            ),
            const SizedBox(height: 4),
            Text(_w('readNowHint'), style: Theme.of(context).textTheme.bodySmall),
            if (refusals.isNotEmpty) ...[const SizedBox(height: 10), RefusalNote(refusals)],
          ],
        ],
      ),
    );
  }

  // ─── The first complete reading ───

  /// How far it has come, what of it does not arrive and why, and which alerts wait for it. An alert
  /// that is held back says nothing by itself, so a quiet list would read as a quiet business.
  Widget? _first(Json first) {
    final missing = rowsOf(first['missing']);
    if (first.isEmpty || (first['state'] == 'ended' && missing.isEmpty)) return null;

    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final text = Theme.of(context).textTheme;
    final underWay = first['state'] == 'under_way';
    final (arrived, datasets) = (first['arrived'] as num? ?? 0, first['datasets'] as num? ?? 0);
    // What does not come by waiting for it, and what failed at least once and may still come.
    bool comes(Json one) => one['state'] == 'on_its_way' && one['failures'] == 0;
    final toCome = [
      for (final one in missing)
        if (comes(one)) saidBoth(strings, one['name']),
    ];
    final alerts = [
      for (final alert in rowsOf(first['waiting_alerts'])) nameOf(strings, alert) ?? '',
    ];

    return RowsCard(
      title: _w('first.title'),
      note: switch (first['state']) {
        'not_begun' => _w('first.notBegun'),
        'under_way' => _w('first.underWay', {
          'arrived': isolated(formats.count(arrived)),
          'datasets': isolated(formats.count(datasets)),
        }),
        _ => strings.plural('accountSync.first.endedWithout', missing.length, {
          'date': isolated(formats.date(first['ended_at'] as String?)),
        }),
      },
      head: [
        if (underWay) ProgressBar(percent: datasets == 0 ? 0 : arrived * 100 / datasets, height: 6),
        if (underWay && toCome.isNotEmpty)
          ProseText(_w('first.toCome', {'names': formats.list(toCome)}), style: text.bodySmall),
      ],
      rows: [
        for (final cause in _causes(missing.where((one) => !comes(one)), why: 'reason'))
          _Cause(cause, chip: _w('first.${cause.state}'), danger: cause.state != 'on_its_way'),
      ],
      foot: [
        if (alerts.isNotEmpty) ...[
          Text(_w('first.waiting'), style: text.titleSmall),
          ProseText(formats.list(alerts), style: text.bodyMedium),
          ProseText(
            _w(first['state'] == 'ended' ? 'first.waitingWithout' : 'first.waitingWhy'),
            style: text.bodySmall,
          ),
        ],
      ],
    );
  }

  // ─── What fails ───

  /// Data sets that came once and fail now. One that never came is said with the first reading.
  Widget? _failing(List<Json> steps, {required Set<Object?> besides}) {
    final causes = _causes([
      for (final step in steps)
        if (step['consecutive_failures'] != 0 &&
            step['last_failure'] != null &&
            !besides.contains(step['step_key']))
          step,
    ], why: 'last_failure');

    return causes.isEmpty
        ? null
        : RowsCard(
            title: _w('failing'),
            rows: [
              for (final cause in causes)
                _Cause(
                  cause,
                  chip: _w(cause.why['permanent'] == true ? 'permanent' : 'transient'),
                  danger: cause.why['permanent'] == true,
                ),
            ],
          );
  }

  // ─── A run ───

  Widget _run(Json run, {required bool now}) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final formats = formatsOf(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final total = (run['steps_total'] as num?)?.toInt() ?? 0;
    final failed = (run['steps_failed'] as num?)?.toInt() ?? 0;
    final done = (run['steps_done'] as num?)?.toInt() ?? 0;
    final succeeded = (run['steps_succeeded'] as num?)?.toInt() ?? done;
    // It never began: nothing was tried, so its counts are a measure of nothing.
    final blocked = run['blocked_by_step'] != null;
    String number(num n) => isolated(formats.count(n));

    return SectionCard(
      title: _w(now ? 'run.now' : 'run.last'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              StatusChip(strings.or('accountSync.mode.${run['mode']}', '${run['mode']}')),
              StateChip(
                strings.or('accountSync.runState.${run['status']}', '${run['status']}'),
                switch (run['status']) {
                  'succeeded' => Signal.positive,
                  'running' => Signal.info,
                  'partial' => Signal.warning,
                  'failed' || 'abandoned' => Signal.danger,
                  _ => Signal.none,
                },
              ),
            ],
          ),
          if (blocked)
            ProseText(saidBoth(strings, run['blocked_reason_text']), style: small)
          else ...[
            if (total > 0)
              ProgressBar(
                // Out of those that succeeded: one that failed was dealt with, and nothing came of it.
                percent: succeeded * 100 / total,
                tone: failed > 0 ? colors.warning : null,
                height: 6,
              ),
            ProseText(
              formats.facts([
                _w('run.steps', {'done': number(done), 'total': number(total)}),
                if (failed > 0) _w('run.failed', {'n': number(failed)}),
              ]),
              style: small,
            ),
            if (saidBoth(strings, run['current_step_name']) case final name
                when now && name.isNotEmpty)
              ProseText('${_w('run.current')}: $name', style: small),
          ],
          if ((run['finished_at'] ?? run['started_at']) case final then?)
            Text(_at(then), style: small?.copyWith(color: colors.muted)),
        ],
      ),
    );
  }

  // ─── The data sets ───

  static const _states = ['failing', 'never_synced', 'stale', 'fresh'];

  Widget _sets(List<Json> steps) {
    final strings = Strings.of(context);
    // What wants attention first, and those that came as they should behind it.
    final sorted = [
      for (final state in _states)
        for (final step in steps)
          if (step['state'] == state) step,
    ];
    final late = sorted.where((step) => step['state'] != 'fresh').length;

    return FirstFew(
      count: sorted.length,
      most: late.clamp(4, 12),
      builder: (context, shown, more) => RowsCard(
        title: _w('sets'),
        rows: [
          for (final step in sorted.take(shown))
            RowTile(
              title: saidBoth(strings, step['name']),
              figure: StateChip(_w('state.${step['state']}'), switch (step['state']) {
                'failing' => Signal.danger,
                'stale' => Signal.warning,
                'fresh' => Signal.positive,
                _ => Signal.none,
              }),
              lines: [
                if (step['last_success_at'] case final then?)
                  _w('lastSuccess', {'when': _at(then)}),
              ],
            ),
        ],
        foot: more,
      ),
    );
  }
}

/// One thing data sets fail on, and all of those that fail on it.
typedef _OneCause = ({Json why, String state, List<Json> sets});

/// [rows] gathered under what they fail on: thirty on one cause is one thing to do. [why] is where a
/// row says it.
List<_OneCause> _causes(Iterable<Json> rows, {required String why}) {
  final causes = <String, _OneCause>{};

  for (final row in rows) {
    final said = mapOf(row[why]);
    final state = '${row['state']}';
    (causes['$state ${said['category']}'] ??= (why: said, state: state, sets: [])).sets.add(row);
  }

  return causes.values.toList();
}

class _Cause extends StatelessWidget {
  const _Cause(this.cause, {required this.chip, required this.danger});

  final _OneCause cause;
  final String chip;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final names = formatsOf(context)
        .list([for (final one in cause.sets) saidBoth(strings, one['name'])]);
    final what = saidBoth(strings, cause.why['title']);

    return RowTile(
      title: what.isEmpty ? names : what,
      chips: [StateChip(chip, danger ? Signal.danger : Signal.warning)],
      lines: [saidBoth(strings, cause.why['fix']), if (what.isNotEmpty) names],
    );
  }
}
