/// The same figure asked of one Odoo account and of what is kept here, side by side.
///
/// Neither is adjusted to meet the other: each side stands as it was reported, and nothing in Odoo is
/// written to make a comparison pass. "Nothing compared" is said in those words, because an empty list
/// under a green mark would read as agreement.
///
/// It is always one account that is compared, with its own server. So the page opens on the account of
/// the company its reader was looking at, names it, and asks for that account's companies: several
/// together only where the reader may see several together.
library;

import 'dart:async';
import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../data/account_sync_repository.dart';
import '../../l10n/strings.dart';
import '../../models/compliance.dart' show Signal;
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/records.dart' show Company;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../widgets/choice_menu.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'account_pieces.dart';
import 'legal/act_sheet.dart';
import 'legal/compliance_pieces.dart' show FactRow, Folded, RowsCard, RowTile, StateChip;
import 'legal/paper_pieces.dart' show shareDownload;

typedef _Company = ({int id, String name});

class ComparisonScreen extends StatefulWidget {
  const ComparisonScreen({super.key, required this.auth, this.accountId});

  final AuthController auth;

  /// The account the page this was opened from is about. Null: the one of the company in view.
  final int? accountId;

  @override
  State<ComparisonScreen> createState() => _ComparisonScreenState();
}

class _ComparisonScreenState extends State<ComparisonScreen> with Acts {
  final _page = GlobalKey<SectionedPageState>();
  late int? _account = widget.accountId ?? _inView();

  /// The one company shown to a reader who may not see several together.
  int? _company;

  /// The accounts this reader may choose between, as the server last named them.
  List<Json> _accounts = const [];
  Timer? _again;

  AccountSyncRepository get _api => AccountSyncRepository(widget.auth.api);

  List<Company> get _granted => widget.auth.user?.companies ?? const [];

  String _w(String key, [Json? args]) => Strings.of(context)('reconciliation.$key', args);

  String _n(Object? count) => isolated(formatsOf(context).count(count as num? ?? 0));

  @override
  void dispose() {
    _again?.cancel();
    super.dispose();
  }

  int? _inView() {
    final chosen = widget.auth.api.readCompanies().toSet();

    return _granted.where((company) => chosen.contains(company.id)).firstOrNull?.connectionId;
  }

  /// The companies of an account this reader may see: as the server names them and, before it has
  /// answered, as the session knows them.
  List<_Company> _companiesOf(int? account) {
    final named = _accounts.where((one) => one['id'] == account).firstOrNull;

    return named == null
        ? [
            for (final company in _granted)
              if (company.connectionId == account) (id: company.id, name: company.displayName),
          ]
        : [
            for (final company in rowsOf(named['companies']))
              (id: idOf(company['id']), name: '${company['name']}'),
          ];
  }

  List<_Company> _shown(int? account) {
    final own = _companiesOf(account);
    if (own.length < 2 || (widget.auth.user?.can('reports.view_combined') ?? false)) return own;

    final inView = widget.auth.api.readCompanies().toSet();

    return [
      own.where((company) => company.id == _company).firstOrNull ??
          own.where((company) => inView.contains(company.id)).firstOrNull ??
          own.first,
    ];
  }

  List<int> _asked(int? account) => [for (final company in _shown(account)) company.id];

  /// A comparison takes minutes. The page asks again while one is under way, and stops with it.
  Future<Json> _load() async {
    final answer = await _api.comparison(_account, _asked(_account));
    final data = mapOf(answer['data']);

    _again?.cancel();
    if (mounted) {
      _accounts = rowsOf(data['accounts']);
      if (mapOf(data['run'])['state'] == 'running') {
        _again = Timer(const Duration(seconds: 5), () => _page.currentState?.refresh());
      }
    }

    return answer;
  }

  void _choose({required int account, int? company}) => setState(() {
    _account = account;
    _company = company;
    refusals = const [];
  });

  Future<void> _start(Json account) async {
    final begun = await showSheet<Object?>(
      context,
      FormSheet(
        title: _w('run'),
        body: _w('runConfirm', {'name': named(account['name'])}),
        action: _w('run'),
        // Another one is running, the account is being read, or its setup is not done: said there.
        send: (_) => _api.compare(idOf(account['id'])),
      ),
    );
    if (begun == null || !mounted) return;

    sayDone(context, _w('queued'));
    await _page.currentState?.refresh();
  }

  Future<void> _export(int account, Object? run) => act(
    () => shareDownload(
      context,
      widget.auth,
      AccountSyncRepository.comparisonFile(account, _asked(account), run),
      'reconciliation-$account-$run.csv',
    ),
  );

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(_w('title'))),
    body: SectionedPage(
      key: _page,
      child: AsyncSection<Json>(
        key: ValueKey((_account, _company)),
        load: _load,
        rows: 6,
        builder: _answer,
      ),
    ),
  );

  Widget _answer(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final account = mapOf(data['account']);
    final id = idOf(account['id']);
    final run = mapOrNull(data['run']);
    final rows = rowsOf(data['rows']);
    final (own, shown) = (_companiesOf(id), _shown(id));
    final differing = rows.where((row) => row['status'] == 'differs').length;
    final mayRun = widget.auth.user?.can('admin.run_sync') ?? false;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText(_w('subtitle'), style: Theme.of(context).textTheme.bodySmall),
        if (_accounts.length > 1)
          AccountChoice(
            accounts: _accounts,
            chosen: id,
            onChosen: (account) => _choose(account: account),
          ),
        if (shown.length < own.length)
          ChoiceMenu<int>(
            label: _w('column.company'),
            value: shown.first.id,
            choices: [for (final company in own) (company.id, named(company.name))],
            onChanged: (company) => _choose(account: id, company: company),
          ),
        if (run == null)
          _never(account, mapOf(answer['meta']), mayRun: mayRun)
        else
          _head(account, run, rows, mapOf(data['summary']), shown),
        if (differing > 0)
          NoteBox(
            tone: Urgency.warning,
            title: _w('differTitle', {'n': _n(differing)}),
            lines: [_w('differBody')],
          ),
        if (mayRun || rows.isNotEmpty)
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              if (mayRun) OutlinedButton(onPressed: () => _start(account), child: Text(_w('run'))),
              if (rows.isNotEmpty)
                OutlinedButton(
                  onPressed: busy ? null : () => _export(id, run?['id']),
                  child: Text(_w('export')),
                ),
            ],
          ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
        if (run != null && rows.isEmpty)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 20),
            child: StateBlock(
              state: LoadState.empty,
              title: _w('emptyTitle'),
              body: own.isEmpty
                  ? _w('emptyNoCompany')
                  : run['state'] == 'running'
                  ? _w('emptySoFar')
                  : _w('emptyBody', {
                      'companies': formatsOf(context)
                          .list([for (final company in shown) named(company.name)]),
                    }),
            ),
          ),
        if (rows.isNotEmpty) _lines(rows, rowsOf(data['measures']), strings),
      ],
    );
  }

  Widget _never(Json account, Json meta, {required bool mayRun}) => SectionCard(
    title: isolated('${account['name']}'),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        Text(_w('neverTitle'), style: Theme.of(context).textTheme.titleMedium),
        ProseText(
          inLanguage(Strings.of(context), meta['note'], meta['note_ar']) ?? '',
          style: Theme.of(context).textTheme.bodyMedium,
        ),
        if (!mayRun) ProseText(_w('needsPermission'), style: Theme.of(context).textTheme.bodySmall),
      ],
    ),
  );

  // ─── The comparison as a whole ───

  static const _tones = {
    'differs': Signal.danger,
    'agrees': Signal.positive,
    'source_unavailable': Signal.warning,
    'access_restricted': Signal.danger,
    'unverifiable': Signal.none,
    'not_attempted': Signal.none,
  };

  Widget _head(Json account, Json run, List<Json> rows, Json summary, List<_Company> shown) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final text = Theme.of(context).textTheme;
    final formats = formatsOf(context);
    final (done, total) = (run['units_done'] as num? ?? 0, run['units_total'] as num? ?? 0);

    return SectionCard(
      // Whose books: a second account looks exactly like the first without this line.
      title: isolated('${account['name']}'),
      subtitle: shown.isEmpty
          ? null
          : formats.list([for (final company in shown) named(company.name)]),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Wrap(
            spacing: 8,
            runSpacing: 6,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              if (account['is_demo'] == true)
                StatusChip(strings('odoo.demo'), tone: colors.warning),
              if (account['is_active'] == false) StatusChip(strings('odoo.disabled')),
              StateChip(
                strings.or('reconciliation.state.${run['state']}', '${run['state']}'),
                switch (run['state']) {
                  'running' => Signal.info,
                  'complete' => Signal.positive,
                  'failed' => Signal.danger,
                  'stopped' => Signal.warning,
                  _ => Signal.none,
                },
              ),
              if (formats.range(run['from'] as String?, run['to'] as String?) case final window?)
                Text(window, style: text.bodySmall),
            ],
          ),
          // Why it ended before it was through.
          if (inLanguage(strings, run['note'], run['note_ar']) case final why?) ...[
            const SizedBox(height: 8),
            ProseText(why, style: text.bodyMedium),
          ],
          const SizedBox(height: 12),
          Text(_w('headline'), style: text.bodySmall),
          Text(
            formats.count(summary['differs'] as num? ?? 0),
            style: text.headlineMedium?.copyWith(
              fontFeatures: const [FontFeature.tabularFigures()],
            ),
          ),
          ProseText(_w('ofComparisons', {'n': _n(rows.length)}), style: text.bodySmall),
          const SizedBox(height: 10),
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              for (final MapEntry(key: status, value: tone) in _tones.entries)
                if (summary[status] case final num count when count > 0)
                  StateChip('${_w('status.$status')}: ${_n(count)}', tone),
            ],
          ),
          if (run['state'] == 'running') ...[
            const SizedBox(height: 12),
            ProgressBar(percent: total == 0 ? 0 : done * 100 / total, height: 6),
            const SizedBox(height: 4),
            ProseText(
              _w('progress', {'done': _n(done), 'total': _n(total)}),
              style: text.bodySmall,
            ),
          ],
          const SizedBox(height: 8),
          FactRow(_w('sourceReads'), value: _n(run['source_reads'])),
          if (run['finished_at'] case final then?)
            FactRow(_w('finished'), value: isolated(formats.dateTime('$then'))),
        ],
      ),
    );
  }

  // ─── What was compared ───

  /// One line for each figure of each company, and its months behind it. Two companies are two lines,
  /// because the larger of two differences in two currencies is no figure at all.
  Widget _lines(List<Json> rows, List<Json> measures, Strings strings) {
    final lines = <String, _Line>{};
    for (final row in rows) {
      (lines['${row['measure']}:${row['company_id']}'] ??= _Line(row)).add(row);
    }
    final several = {for (final row in rows) row['company_id']}.length > 1;
    final sorted = [
      ...lines.values.where((line) => line.differs > 0),
      ...lines.values.where((line) => line.differs == 0),
    ];

    return RowsCard(
      title: _w('compared'),
      rows: [
        for (final (index, line) in sorted.indexed)
          _measure(
            line,
            measures.where((one) => one['key'] == line.first['measure']).firstOrNull ?? const {},
            several: several,
            // The one a reader came for.
            open: index == 0 && line.differs > 0,
          ),
      ],
    );
  }

  Widget _measure(_Line line, Json measure, {required bool several, required bool open}) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final money = measure['unit'] != 'quantity';
    final withheld = mapOrNull(line.first['withheld_because']);
    final others = line.rows.length - line.agrees - line.differs;

    return Folded(
      key: ValueKey('${line.first['measure']}:${line.first['company_id']}'),
      flush: true,
      open: open,
      title:
          inLanguage(strings, measure['label'], measure['label_ar']) ?? '${line.first['measure']}',
      subtitle: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          if (several) Text(named(line.first['company_name']), style: text.bodySmall),
          Wrap(
            spacing: 8,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              if (line.differs > 0)
                StateChip('${_w('status.differs')}: ${_n(line.differs)}', Signal.danger),
              if (line.agrees > 0)
                StateChip('${_w('status.agrees')}: ${_n(line.agrees)}', Signal.positive),
              if (others > 0)
                StateChip(strings.plural('reconciliation.notCompared', others), Signal.none),
            ],
          ),
          if (line.worst case final worst? when withheld == null)
            FigureRow(
              start: Text(_w('column.worst'), style: text.bodySmall),
              end: _figure(worst, 'difference', money: money, signed: true),
            ),
        ],
      ),
      children: [
        if (withheld != null)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
            child: ProseText(
              _w('withheld', {'why': saidBoth(strings, withheld)}),
              style: text.bodySmall,
            ),
          ),
        for (final (at, row) in line.rows.indexed) ...[
          if (at == 0) const Divider(),
          RowTile(
            title: isolated(formatsOf(context).date(row['period_start'] as String?)),
            figure: StateChip(
              strings.or('reconciliation.status.${row['status']}', '${row['status']}'),
              _tones[row['status']] ?? Signal.none,
            ),
            // An older row was written before the reasons were kept in both languages.
            lines: [
              switch (saidBoth(strings, row['note_said'])) {
                '' => row['note'] as String?,
                final words => words,
              },
            ],
            children: [
              if (withheld == null) ...[
                if (row['odoo_value'] != null)
                  FactRow(_w('column.odoo'), child: _figure(row, 'odoo_value', money: money)),
                if (row['mirror_value'] != null)
                  FactRow(_w('column.mirror'), child: _figure(row, 'mirror_value', money: money)),
                if (row['status'] == 'differs')
                  FactRow(
                    _w('column.difference'),
                    child: _figure(row, 'difference', money: money, signed: true),
                  ),
              ],
            ],
          ),
        ],
      ],
    );
  }

  /// One side as it was reported. A quantity is no money: it takes no currency, and only the decimals
  /// it has.
  Widget _figure(Json row, String field, {required bool money, bool signed = false}) => MoneyText(
    row[field],
    currency: money ? row['currency'] as String? : null,
    decimals: money ? moneyDecimals([row['currency_decimals']]) : _placesOf(row[field]),
    signed: signed,
    style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
  );

  static int _placesOf(Object? quantity) =>
      RegExp(r'\.\d*[1-9]').hasMatch('${quantity ?? ''}') ? 3 : 0;
}

/// One figure of one company, over all the months it was compared for.
class _Line {
  _Line(this.first);

  /// What all of its rows share: the figure, the company, the currency, and why it is withheld.
  final Json first;
  final List<Json> rows = [];
  int agrees = 0;
  int differs = 0;

  /// The row that is furthest apart.
  Json? worst;

  void add(Json row) {
    rows.add(row);
    if (row['status'] == 'agrees') agrees += 1;
    if (row['status'] != 'differs') return;

    differs += 1;
    if (worst == null || _further(row['difference'], worst!['difference'])) worst = row;
  }

  /// Whether [a] is further from nought than [b], digit by digit: a difference is money, and money is
  /// no floating-point number.
  static bool _further(Object? a, Object? b) {
    final (one, two) = (Decimal.tryParse(a), Decimal.tryParse(b));
    if (one == null || two == null) return two == null && one != null;

    final scale = math.max(one.scale, two.scale);
    String digits(Decimal value) => value.roundTo(scale).digits.replaceFirst(RegExp('^0+'), '');
    final (left, right) = (digits(one), digits(two));

    return left.length == right.length ? left.compareTo(right) > 0 : left.length > right.length;
  }
}
