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

import '../../core/money.dart' show Decimal;
import '../../data/account_sync_repository.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/odoo_admin.dart';
import '../../models/papers.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'account_pieces.dart';
import 'comparison_screen.dart';
import 'invoice_lines.dart';
import 'legal/act_sheet.dart';
import 'odoo_accounts_screen.dart';
import 'settings_pieces.dart' show Lamp, Lamps;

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
      child: AsyncSection<Json>(
        key: ValueKey(_account),
        load: _load,
        rows: 6,
        panel: true,
        builder: _answer,
      ),
    ),
  );

  Widget _answer(BuildContext context, Json answer) {
    final data = mapOf(answer['data']);
    final account = mapOf(data['connection']);
    final id = idOf(account['id']);
    final accounts = rowsOf(data['accounts']);
    final first = mapOf(data['first_reading']);
    final steps = rowsOf(data['steps']);
    final running = mapOrNull(data['active_run']);
    final last = mapOrNull(data['last_run']);

    Widget lead(Cuts? grip) => _onTime(data, steps, id, grip, reading: running != null);
    Widget stand(Cuts? grip) => _standing(data, account, id, grip);

    // What is under way or wrong stands before the list, and what is looked up once a month behind it.
    final news = [
      if (running != null) _run(running, now: true),
      ?_first(first),
      ?_failing(steps, besides: {for (final one in rowsOf(first['missing'])) one['dataset']}),
    ];
    final rest = [
      if (running == null && last != null) _run(last, now: false),
      InvoiceLines(auth: widget.auth, account: id),
      RowPanel(
        children: [
          EntryRow(
            lead: const SignMark(Signs.scale),
            name: Strings.of(context)('reconciliation.title'),
            about: Strings.of(context)('reconciliation.subtitle'),
            goesOn: true,
            onTap: () =>
                openPage<void>(context, ComparisonScreen(auth: widget.auth, accountId: id)),
          ),
        ],
      ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (accounts.length > 1) AccountChoice(accounts: accounts, chosen: id, onChosen: _choose),
        if (MediaQuery.sizeOf(context).width >= Sides.window)
          Sides([
            lead(null),
            Aside(stand(null)),
            ...news,
            if (steps.isNotEmpty) _sets(steps),
            for (final one in rest) Aside(one),
          ])
        else ...[
          if (Gripping.isFor(context))
            Gripping(above: lead, below: stand)
          else ...[
            lead(null),
            stand(null),
          ],
          ...news,
          if (steps.isNotEmpty) _sets(steps),
          ...rest,
        ],
      ],
    );
  }

  /// How many data sets came within their time, one lamp for each of them, and the press that fetches what Odoo
  /// changed since.
  Widget _onTime(Json data, List<Json> steps, int id, Cuts? grip, {required bool reading}) {
    final formats = formatsOf(context);
    int of(String state) => steps.where((step) => step['state'] == state).length;
    final mayRead = widget.auth.user?.can('admin.run_sync') ?? false;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: _w('sets'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (steps.isNotEmpty) ...[
              MergeSemantics(
                child: Wrap(
                  spacing: Space.three,
                  crossAxisAlignment: WrapCrossAlignment.end,
                  children: [
                    Digits(Decimal.tryParse(of('fresh')), style: FigureSize.lead.style(context)),
                    Padding(
                      padding: const EdgeInsets.only(bottom: Space.two),
                      child: Text(
                        _w('onTimeOf', {'n': isolated(formats.count(steps.length))}),
                        style: context.type.titleSmall,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: Space.three),
              Lamps(
                [
                  for (final step in steps)
                    switch (step['state']) {
                      'fresh' => Lamp.lit,
                      'stale' => Lamp.half,
                      'failing' => Lamp.refused,
                      _ => Lamp.out,
                    },
                ],
                hue: (hues) => hues.teal,
                half: (hues) => hues.amber,
              ),
              const SizedBox(height: Space.three),
            ],
            Text(switch (data['last_successful_sync_at']) {
              null => _w('neverSync'),
              final then => '${_w('lastSync')}: ${_at(then)}',
            }, style: context.type.bodySmall),
            if (mayRead) ...[
              const SizedBox(height: Space.four),
              Act(
                _w('readNow'),
                // Refused while a step stands in the way, and one is under way already: it is there, and not what comes next.
                kind: data['blocking'] == null && !reading ? ActKind.main : ActKind.usual,
                sign: Signs.sync,
                isWide: true,
                isUnderWay: busy || reading,
                onPressed: busy || reading ? null : () => _readNow(id),
              ),
              if (refusals.isNotEmpty) ...[
                const SizedBox(height: Space.three),
                RefusalNote(refusals),
              ],
            ],
            const SizedBox(height: Space.three),
            AboveGrip(
              grip,
              child: mayRead
                  ? Text(_w('readNowHint'), style: context.type.bodySmall)
                  : const SizedBox.shrink(),
            ),
          ],
        ),
      ),
    );
  }

  /// How the account stands. Nothing is read until the step in the way is done, by hand or on schedule: it goes before
  /// everything else that is known of it.
  Widget _standing(Json data, Json account, int id, Cuts? grip) {
    final strings = Strings.of(context);
    final blocking = mapOrNull(data['blocking']);
    final health = OdooAccountHealth.from(mapOf(account['health']));
    final state = account['health_state'] as String? ?? 'unknown';
    final isOff = account['is_active'] == false;
    final isDemo = account['is_demo'] == true;
    final days = (account['api_key_days_remaining'] as num?)?.toInt();
    final met = saidBoth(strings, health.title);
    final leads = blocking != null
        ? strings('odoo.diagnosis.blocked')
        : met.isNotEmpty
        ? met
        : isOff
        ? strings('odoo.disabled')
        : strings.or('odoo.states.$state', state);

    return Tile(
      grip: grip,
      block: (hues) => blocking != null || state == 'failing' || (days != null && days < 0)
          ? hues.coral
          : isOff
          ? hues.mute
          : state == 'degraded' || isDemo
          ? hues.amber
          : state == 'healthy'
          ? hues.teal
          : hues.aqua,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  NameText(named(account['name']), style: context.type.titleSmall),
                  Text(leads, style: FigureSize.head.words(context)),
                ],
              ),
            ),
            if (isDemo) Text(strings('odoo.demo'), style: context.type.titleSmall),
            if (isOff && leads != strings('odoo.disabled'))
              Text(strings('odoo.disabled'), style: context.type.titleSmall),
            if (blocking != null) ...[
              Text(
                '${strings('odoo.diagnosis.nextStep')}: ${saidBoth(strings, blocking['step_title'])}',
                style: context.type.titleSmall,
              ),
              Text(saidBoth(strings, blocking['reason_text']), style: context.type.bodyMedium),
              Text(_w('setupOnTheWeb'), style: context.type.bodySmall),
            ],
            AccountHealthNote(health, isTitleSaid: blocking == null, leads: leads),
            if (days != null)
              Text(
                '${strings('odoo.key')}: ${days < 0 ? strings('odoo.keyExpired') : strings.plural('odoo.keyDays', days)}',
                style: context.type.bodySmall,
              ),
            if (blocking != null && mayManageAccounts(widget.auth.user))
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: Act(
                  _w('openAccount'),
                  sign: Signs.link,
                  isWide: true,
                  onPressed: () => openPage<void>(
                    context,
                    OdooAccountsScreen(auth: widget.auth, requestedAccountId: id),
                  ),
                ),
              ),
          ],
        ),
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

    return RowPanel(
      title: _w('first.title'),
      about: switch (first['state']) {
        'not_begun' => _w('first.notBegun'),
        'under_way' => _w('first.underWay', {
          'arrived': isolated(formats.count(arrived)),
          'datasets': isolated(formats.count(datasets)),
        }),
        _ => strings.plural('accountSync.first.endedWithout', missing.length, {
          'date': isolated(formats.date(first['ended_at'] as String?)),
        }),
      },
      children: [
        if (underWay)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: InHue(
              (hues) => hues.teal,
              child: Bullet(value: arrived.toDouble(), of: datasets == 0 ? 1 : datasets.toDouble()),
            ),
          ),
        for (final cause in _causes(missing.where((one) => !comes(one)), why: 'reason'))
          _Cause(cause, chip: _w('first.${cause.state}'), danger: cause.state != 'on_its_way'),
        if (underWay && toCome.isNotEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: Text(
              _w('first.toCome', {'names': formats.list(toCome)}),
              style: context.type.bodySmall,
            ),
          ),
        if (alerts.isNotEmpty)
          FoldRow(
            lead: const SignMark(Signs.bell),
            name: _w('first.waiting'),
            figureText: formats.count(alerts.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(formats.list(alerts), style: context.type.bodyMedium),
                Text(
                  _w(first['state'] == 'ended' ? 'first.waitingWithout' : 'first.waitingWhy'),
                  style: context.type.bodySmall,
                ),
              ],
            ),
          ),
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
        : RowPanel(
            title: _w('failing'),
            children: [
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
    final formats = formatsOf(context);
    final total = (run['steps_total'] as num?)?.toInt() ?? 0;
    final failed = (run['steps_failed'] as num?)?.toInt() ?? 0;
    final done = (run['steps_done'] as num?)?.toInt() ?? 0;
    final succeeded = (run['steps_succeeded'] as num?)?.toInt() ?? done;
    // It never began: nothing was tried, so its counts are a measure of nothing.
    final blocked = run['blocked_by_step'] != null;
    String number(num n) => isolated(formats.count(n));

    return RowPanel(
      children: [
        FoldRow(
          isOpen: now,
          lead: const SignMark(Signs.history),
          name: _w(now ? 'run.now' : 'run.last'),
          about: (run['finished_at'] ?? run['started_at']) == null
              ? null
              : _at(run['finished_at'] ?? run['started_at']),
          state: NewsMark(
            strings.or('accountSync.runState.${run['status']}', '${run['status']}'),
            news: switch (run['status']) {
              'succeeded' => News.good,
              'partial' => News.watch,
              'failed' || 'abandoned' => News.critical,
              _ => News.calm,
            },
            isQuiet: run['status'] == 'succeeded',
          ),
          // Out of those that succeeded: one that failed was dealt with, and nothing came of it.
          beneath: blocked || total == 0
              ? null
              : InHue(
                  (hues) => failed > 0 ? hues.amber : hues.teal,
                  child: Bullet(value: succeeded.toDouble(), of: total.toDouble()),
                ),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              Text(
                strings.or('accountSync.mode.${run['mode']}', '${run['mode']}'),
                style: context.type.titleSmall,
              ),
              if (blocked)
                Text(saidBoth(strings, run['blocked_reason_text']), style: context.type.bodyMedium)
              else ...[
                Text(
                  formats.facts([
                    _w('run.steps', {'done': number(done), 'total': number(total)}),
                    if (failed > 0) _w('run.failed', {'n': number(failed)}),
                  ]),
                  style: context.type.bodyMedium,
                ),
                if (saidBoth(strings, run['current_step_name']) case final name
                    when now && name.isNotEmpty)
                  Text('${_w('run.current')}: $name', style: context.type.bodyMedium),
              ],
            ],
          ),
        ),
      ],
    );
  }

  // ─── The data sets ───

  static const _states = ['failing', 'never_synced', 'stale', 'fresh'];

  /// The data sets by how they stand, what wants attention first. A state is said once over its rows, and so is the
  /// moment all of them came; a row says its own only where it differs.
  Widget _sets(List<Json> steps) {
    final strings = Strings.of(context);
    final groups = [
      for (final state in _states)
        (
          state,
          [
            for (final step in steps)
              if (step['state'] == state) step,
          ],
        ),
    ];

    return RowPanel(
      title: _w('byState'),
      children: [
        for (final (state, rows) in groups)
          if (rows.isNotEmpty)
            () {
              final moments = {for (final one in rows) '${one['last_success_at'] ?? ''}'};
              final together = moments.length == 1 && moments.first.isNotEmpty
                  ? _w('lastSuccess', {'when': _at(moments.first)})
                  : null;

              return FoldRow(
                key: ValueKey(state),
                isOpen: state == 'failing',
                lead: SignMark(
                  switch (state) {
                    'failing' => Signs.alert,
                    'stale' => Signs.hourglass,
                    'fresh' => Signs.check,
                    _ => Signs.help,
                  },
                  hue: switch (state) {
                    'failing' => (hues) => hues.coral,
                    'stale' => (hues) => hues.amber,
                    'fresh' => (hues) => hues.teal,
                    _ => null,
                  },
                ),
                name: _w('state.$state'),
                about: together,
                figure: Digits(Decimal.tryParse(rows.length)),
                within: (context) => ShortList([
                  for (final one in rows)
                    EntryRow(
                      name: saidBoth(strings, one['name']),
                      about: together != null || one['last_success_at'] == null
                          ? null
                          : _w('lastSuccess', {'when': _at(one['last_success_at'])}),
                    ),
                ], first: 8),
              );
            }(),
      ],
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

    return EntryRow(
      name: what.isEmpty ? names : what,
      about: [
        saidBoth(strings, cause.why['fix']),
        if (what.isNotEmpty) names,
      ].where((line) => line.isNotEmpty).join('\n'),
      state: NewsMark(chip, news: danger ? News.critical : News.watch),
    );
  }
}
