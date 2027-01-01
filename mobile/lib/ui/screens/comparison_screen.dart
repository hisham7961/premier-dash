/// The same figure asked of one Odoo account and of what is kept here, side by side.
///
/// Neither is adjusted to meet the other: each side stands as it was reported, and nothing in Odoo is
/// written to make a comparison pass. "Nothing compared" is said in those words, because an empty list
/// under a green mark would read as agreement.
///
/// It is always one account that is compared, with its own server. So the page opens on the account of
/// the company its reader was looking at, names it, and asks for that account's companies: several
/// together only where the reader may see several together.
///
/// The page opens on the answer: how many comparisons disagree, and the two sides as two streams into one ring, which is whole
/// where they agree, coral where they do not, and hatched until somebody has compared. Each figure is a row with its
/// months as marks, those that differ first.
library;

import 'dart:async';
import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/money.dart';
import '../../data/account_sync_repository.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/records.dart' show Company;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/choice_menu.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'account_pieces.dart' show saidBoth;
import 'legal/act_sheet.dart';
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
      setState(
        () => _told = (
          account: mapOf(data['account']),
          run: mapOrNull(data['run']),
          hasRows: rowsOf(data['rows']).isNotEmpty,
        ),
      );
      if (mapOf(data['run'])['state'] == 'running') {
        _again = Timer(const Duration(seconds: 5), () => _page.currentState?.refresh());
      }
    }

    return answer;
  }

  void _choose({required int account, int? company}) => setState(() {
    _account = account;
    _company = company;
    // What can be done is about the account on the page: until the other one is read there is nothing to do.
    _told = null;
    refusals = const [];
  });

  Future<void> _start(Json account) async {
    final begun = await showSheet<Object?>(
      context,
      FormSheet(
        title: _w('run'),
        about: named(account['name']),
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

  /// What the last answer said, for the acts at the foot and the picks at the head, which stand outside of it.
  ({Json account, Json? run, bool hasRows})? _told;

  @override
  Widget build(BuildContext context) {
    final told = _told;
    final mayRun = widget.auth.user?.can('admin.run_sync') ?? false;
    final doings = [
      // Before the first comparison that act stands on the page itself.
      if (told != null && told.run != null && mayRun)
        Doing(_w('run'), Signs.sync, () => _start(told.account)),
      if (told != null && told.hasRows)
        Doing(
          _w('export'),
          Signs.download,
          busy ? null : () => _export(idOf(told.account['id']), told.run?['id']),
        ),
    ];

    return Scaffold(
      extendBody: true,
      appBar: HeadBar(title: ScreenTitle(_w('title'))),
      // While one is under way another is refused, so the act is there and is not the one of the page.
      bottomNavigationBar: doings.isEmpty
          ? null
          : ThumbBar(doings, isMain: mayRun && told?.run?['state'] != 'running'),
      body: Builder(
        builder: (context) => SectionedPage(
          key: _page,
          padding: pageRoom(context, below: Space.two, hasSides: true),
          child: AsyncSection<Json>(
            key: ValueKey((_account, _company)),
            load: _load,
            rows: 6,
            panel: true,
            builder: _answer,
          ),
        ),
      ),
    );
  }

  Widget _answer(BuildContext context, Json answer) {
    final data = mapOf(answer['data']);
    final account = mapOf(data['account']);
    final id = idOf(account['id']);
    final run = mapOrNull(data['run']);
    final rows = rowsOf(data['rows']);
    final (own, shown) = (_companiesOf(id), _shown(id));
    final mayRun = widget.auth.user?.can('admin.run_sync') ?? false;

    Widget lead(Cuts? grip) => run == null
        ? _never(account, mapOf(answer['meta']), grip)
        : _head(account, run, rows, mapOf(data['summary']), own: own, shown: shown, grip: grip);
    Widget? below(Cuts? grip) => run == null
        ? _first(account, grip, mayRun: mayRun)
        : rows.isEmpty
        ? null
        : _lines(rows, rowsOf(data['measures']), grip);
    final last = run == null ? null : _run(run, mayRun: mayRun);
    final picks = [
      if (_accounts.length > 1)
        ScopePick(
          label: Strings.of(context)('odoo.which'),
          value: _calledAccount(account),
          onTap: () => _pickAccount(id),
        ),
      if (shown.length < own.length)
        ScopePick(
          label: _w('column.company'),
          value: named(shown.first.name),
          onTap: () => _pickCompany(id, own, shown.first.id),
        ),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (picks.isNotEmpty) ScopeLine(picks),
        if (refusals.isNotEmpty) RefusalNote(refusals),
        if (MediaQuery.sizeOf(context).width >= Sides.window)
          Sides([lead(null), if (below(null) case final beside?) Aside(beside), ?last])
        else ...[
          if (below(null) == null)
            lead(null)
          else if (Gripping.isFor(context))
            Gripping(above: lead, below: (grip) => below(grip)!)
          else ...[
            lead(null),
            below(null)!,
          ],
          ?last,
        ],
      ],
    );
  }

  String _calledAccount(Json account) => account['is_active'] == false
      ? Strings.of(context)('odoo.switchedOff', {'name': named(account['name'])})
      : named(account['name']);

  Future<void> _pickAccount(int chosen) async {
    final id = await showChoiceSheet<int>(
      context,
      title: Strings.of(context)('odoo.which'),
      value: chosen,
      choices: [for (final one in _accounts) (idOf(one['id']), _calledAccount(one), null)],
    );
    if (id != null && id != chosen && mounted) _choose(account: id);
  }

  Future<void> _pickCompany(int account, List<_Company> own, int chosen) async {
    final id = await showChoiceSheet<int>(
      context,
      title: _w('column.company'),
      value: chosen,
      choices: [for (final one in own) (one.id, named(one.name), null)],
    );
    if (id != null && id != chosen && mounted) _choose(account: account, company: id);
  }

  // ─── Before anybody has compared ───

  Widget _never(Json account, Json meta, Cuts? grip) => LeadOfBooks(
    // Whose books these are stands in the choice over this where there are several.
    title: _accounts.length < 2 ? isolated('${account['name']}') : null,
    grip: grip,
    how: BooksAre.never,
    child: (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ProseText(_w('neverTitle'), style: context.type.headlineMedium),
        ProseText(
          inLanguage(Strings.of(context), meta['note'], meta['note_ar']) ?? '',
          style: context.type.bodySmall,
        ),
      ],
    ),
  );

  Widget _first(Json account, Cuts? grip, {required bool mayRun}) => Tile(
    rank: mayRun ? Rank.signal : Rank.usual,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(_w('first'))),
          ProseText(_w('subtitle'), style: context.type.bodyMedium),
          ProseText(_w(mayRun ? 'runSays' : 'needsPermission'), style: context.type.bodySmall),
          if (mayRun)
            Act(
              _w('run'),
              kind: ActKind.main,
              sign: Signs.sync,
              isWide: true,
              onPressed: () => _start(account),
            ),
        ],
      ),
    ),
  );

  // ─── The comparison as a whole ───

  Widget _head(
    Json account,
    Json run,
    List<Json> rows,
    Json summary, {
    required List<_Company> own,
    required List<_Company> shown,
    required Cuts? grip,
  }) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final differs = summary['differs'] as num? ?? 0;
    final (done, total) = (run['units_done'] as num? ?? 0, run['units_total'] as num? ?? 0);
    final companies = formats.list([for (final company in shown) named(company.name)]);
    // What neither agrees nor differs is news, by its word.
    final rest = [
      for (final status in const [
        'agrees',
        'source_unavailable',
        'access_restricted',
        'unverifiable',
        'not_attempted',
      ])
        if (summary[status] case final num count when count > 0)
          '${_w('status.$status')}: ${_n(count)}',
    ];

    return LeadOfBooks(
      title: _w(rows.isEmpty ? 'emptyTitle' : 'headline'),
      // Whose books: a second account looks exactly like the first without this line.
      about: [
        // It stands in the choice over this already where there are several.
        if (_accounts.length < 2) isolated('${account['name']}'),
        if (companies.isNotEmpty) companies,
      ].join(strings.isArabic ? '، ' : ', '),
      grip: grip,
      how: rows.isEmpty
          ? BooksAre.never
          : differs > 0
          ? BooksAre.apart
          : (summary['agrees'] as num? ?? 0) > 0
          ? BooksAre.one
          : BooksAre.never,
      child: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Wrap(
            spacing: Space.three,
            children: [
              if (account['is_demo'] == true) NewsMark(strings('odoo.demo'), news: News.watch),
              if (account['is_active'] == false) NewsMark(strings('odoo.disabled')),
              // That it came to its end is the usual.
              if (run['state'] != 'complete')
                NewsMark(
                  strings.or('reconciliation.state.${run['state']}', '${run['state']}'),
                  news: switch (run['state']) {
                    'failed' => News.critical,
                    'stopped' => News.watch,
                    _ => News.calm,
                  },
                ),
            ],
          ),
          if (rows.isEmpty)
            ProseText(
              own.isEmpty
                  ? _w('emptyNoCompany')
                  : run['state'] == 'running'
                  ? _w('emptySoFar')
                  : _w('emptyBody', {'companies': companies}),
              style: context.type.bodyMedium,
            )
          else
            Wrap(
              spacing: Space.three,
              crossAxisAlignment: WrapCrossAlignment.end,
              children: [
                Digits(Decimal.tryParse(differs), style: FigureSize.lead.style(context)),
                Padding(
                  padding: const EdgeInsets.only(bottom: Space.two),
                  child: Text(
                    _w('ofComparisons', {'n': _n(rows.length)}),
                    style: context.type.titleSmall,
                  ),
                ),
              ],
            ),
          if (rest.isNotEmpty)
            ProseText(rest.join(strings.isArabic ? '، ' : ', '), style: context.type.bodySmall),
          // Why it ended before it was through.
          if (inLanguage(strings, run['note'], run['note_ar']) case final why?)
            ProseText(why, style: context.type.bodyMedium),
          if (run['state'] == 'running') ...[
            Bullet(value: done.toDouble(), of: math.max(1, total.toDouble())),
            ProseText(
              _w('progress', {'done': _n(done), 'total': _n(total)}),
              style: context.type.bodySmall,
            ),
          ],
        ],
      ),
    );
  }

  /// When it ran and over which days: asked for once in a while, so it is one line that opens.
  Widget _run(Json run, {required bool mayRun}) {
    final formats = formatsOf(context);
    final window = formats.range(run['from'] as String?, run['to'] as String?);
    final ended = run['finished_at'];

    return RowPanel(
      children: [
        FoldRow(
          name: _w('thisRun'),
          about: ended == null ? window : isolated(formats.dateTime('$ended')),
          isAboutKept: false,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Pairs([
                if (window != null) (_w('window'), window),
                if (ended != null) (_w('finished'), isolated(formats.dateTime('$ended'))),
                (_w('sourceReads'), _n(run['source_reads'])),
              ]),
              ProseText(_w('subtitle'), style: context.type.bodySmall),
              if (!mayRun) ProseText(_w('needsPermission'), style: context.type.bodySmall),
            ],
          ),
        ),
      ],
    );
  }

  // ─── What was compared ───

  /// One line for each figure of each company, and its months behind it. Two companies are two lines,
  /// because the larger of two differences in two currencies is no figure at all.
  Widget _lines(List<Json> rows, List<Json> measures, Cuts? grip) {
    final lines = <String, _Line>{};
    for (final row in rows) {
      (lines['${row['measure']}:${row['company_id']}'] ??= _Line(row)).add(row);
    }
    final several = {for (final row in rows) row['company_id']}.length > 1;
    final sorted = [
      ...lines.values.where((line) => line.differs > 0),
      ...lines.values.where((line) => line.differs == 0),
    ];

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(grip, child: Headline(_w('compared'))),
            for (final (index, line) in sorted.indexed)
              _measure(
                line,
                measures.where((one) => one['key'] == line.first['measure']).firstOrNull ??
                    const {},
                several: several,
                // The one a reader came for.
                open: index == 0 && line.differs > 0,
              ),
            if (sorted.first.differs > 0) ...[
              const SizedBox(height: Space.three),
              ProseText(_w('differBody'), style: context.type.bodySmall),
            ],
          ],
        ),
      ),
    );
  }

  Widget _measure(_Line line, Json measure, {required bool several, required bool open}) {
    final strings = Strings.of(context);
    final money = measure['unit'] != 'quantity';
    final withheld = mapOrNull(line.first['withheld_because']);
    final others = line.rows.length - line.agrees - line.differs;
    final worst = withheld == null ? line.worst : null;
    final says = [
      if (line.differs > 0) strings.plural('reconciliation.differIn', line.differs),
      if (line.agrees > 0) strings.plural('reconciliation.agreeIn', line.agrees),
      if (others > 0) strings.plural('reconciliation.notCompared', others),
    ];
    final comma = strings.isArabic ? '، ' : ', ';
    // What is said of every one of its periods is said once.
    final notes = {for (final row in line.rows) _noteOf(row)};
    final shared = notes.length == 1 && line.rows.length > 1 ? notes.single : null;

    return FoldRow(
      key: ValueKey('${line.first['measure']}:${line.first['company_id']}'),
      isOpen: open,
      name:
          inLanguage(strings, measure['label'], measure['label_ar']) ?? '${line.first['measure']}',
      about: [if (several) named(line.first['company_name']), says.join(comma)].join(comma),
      figure: worst == null ? null : _figure(worst, 'difference', money: money, signed: true),
      under: worst == null ? null : _w('column.worst'),
      beneath: _Months(line.rows),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (withheld != null)
            ProseText(
              _w('withheld', {'why': saidBoth(strings, withheld)}),
              style: context.type.bodySmall,
            ),
          if (shared != null && shared.isNotEmpty) ProseText(shared, style: context.type.bodySmall),
          ShortList([
            for (final row in [
              ...line.rows.where((row) => row['status'] == 'differs'),
              ...line.rows.where((row) => row['status'] != 'differs'),
            ])
              _period(
                context,
                row,
                money: money,
                isTold: withheld == null,
                note: shared == null ? _noteOf(row) : '',
              ),
          ], first: 4),
        ],
      ),
    );
  }

  /// An older row was written before the reasons were kept in both languages.
  String _noteOf(Json row) => switch (saidBoth(Strings.of(context), row['note_said'])) {
    '' => '${row['note'] ?? ''}',
    final words => words,
  };

  /// One period. That both sides agree has no word, and where they say the very same it is one figure.
  Widget _period(
    BuildContext context,
    Json row, {
    required bool money,
    required bool isTold,
    required String note,
  }) {
    final differs = row['status'] == 'differs';
    final agrees = row['status'] == 'agrees';
    final (odoo, mirror) = (row['odoo_value'], row['mirror_value']);
    final isOne = agrees && odoo != null && odoo == mirror;

    return EntryRow(
      name: isolated(formatsOf(context).date(row['period_start'] as String?)),
      about: note.isEmpty ? null : note,
      // Two figures that stand apart and agree all the same say so, and so does a month whose figures are not told.
      state: isOne && isTold
          ? null
          : NewsMark(
              Strings.of(context).or('reconciliation.status.${row['status']}', '${row['status']}'),
              news: switch (row['status']) {
                'differs' || 'access_restricted' => News.critical,
                'source_unavailable' => News.watch,
                'agrees' => News.good,
                _ => News.calm,
              },
            ),
      figure: !isTold
          ? null
          : differs
          ? _figure(row, 'difference', money: money, signed: true)
          : isOne
          ? _figure(row, 'mirror_value', money: money)
          : null,
      under: isTold && differs ? _w('column.difference') : null,
      beneath: !isTold || isOne || (odoo == null && mirror == null)
          ? null
          : Column(
              children: [
                for (final (field, value) in [('odoo', odoo), ('mirror', mirror)])
                  if (value != null)
                    NameAndFigure(
                      least: 0,
                      way: Directionality.of(context),
                      children: [
                        Text(_w('column.$field'), style: context.type.bodySmall),
                        _figure(row, '${field}_value', money: money),
                      ],
                    ),
              ],
            ),
    );
  }

  /// One side as it was reported. A quantity is no money: it takes no currency, and only the decimals
  /// it has.
  Widget _figure(Json row, String field, {required bool money, bool signed = false}) => Digits(
    Decimal.tryParse(row[field]),
    currency: money ? row['currency'] as String? : null,
    decimals: money ? moneyDecimals([row['currency_decimals']]) : _placesOf(row[field]),
    signed: signed,
  );

  static int _placesOf(Object? quantity) =>
      RegExp(r'\.\d*[1-9]').hasMatch('${quantity ?? ''}') ? 3 : 0;
}

/// How the two sides stand to each other.
enum BooksAre { never, one, apart }

/// The black piece: what is known, over the two sides as they run into one ring.
class LeadOfBooks extends StatelessWidget {
  const LeadOfBooks({
    super.key,
    this.title,
    this.about,
    required this.how,
    required this.grip,
    required this.child,
  });

  final String? title;
  final String? about;
  final BooksAre how;
  final Cuts? grip;
  final WidgetBuilder child;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      title: title,
      about: about,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            child(context),
            const SizedBox(height: Space.three),
            SizedBox(
              height: 128,
              child: Row(
                spacing: Space.three,
                children: [
                  Column(
                    mainAxisAlignment: MainAxisAlignment.spaceAround,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      for (final side in const ['odoo', 'mirror'])
                        Text(
                          strings('reconciliation.column.$side'),
                          style: context.type.titleSmall,
                        ),
                    ],
                  ),
                  Expanded(
                    child: ExcludeSemantics(
                      child: CustomPaint(
                        size: Size.infinite,
                        painter: _Books(
                          how,
                          one: context.hues.sky.hue,
                          other: context.hues.teal.hue,
                          wrong: context.hues.coral.hue,
                          quiet: context.shades.text3,
                          ink: context.shades.text,
                          isRight: Directionality.of(context) == TextDirection.rtl,
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            AboveGrip(grip),
          ],
        ),
      ),
    );
  }
}

class _Books extends CustomPainter {
  const _Books(
    this.how, {
    required this.one,
    required this.other,
    required this.wrong,
    required this.quiet,
    required this.ink,
    required this.isRight,
  });

  final BooksAre how;
  final Color one;
  final Color other;
  final Color wrong;
  final Color quiet;
  final Color ink;
  final bool isRight;

  static const double _round = 36;

  @override
  void paint(Canvas canvas, Size size) {
    final middle = size.height / 2;
    double at(double x) => isRight ? size.width - x : x;
    final end = size.width - _round * 2 - 12;
    final ring = Offset(at(size.width - _round - 6), middle);

    for (final (colour, from, to) in [
      (one, size.height / 4, middle - 13),
      (other, size.height * 3 / 4, middle + 13),
    ]) {
      final line = Paint()
        ..color = colour
        ..style = PaintingStyle.stroke
        ..strokeCap = StrokeCap.round
        ..strokeWidth = 2.5;
      for (var thread = -2; thread <= 2; thread++) {
        final way = Path()
          ..moveTo(at(2), from + thread * 6)
          ..cubicTo(
            at(end * 0.5),
            from + thread * 6,
            at(end * 0.5),
            to + thread * 4,
            at(end),
            to + thread * 4,
          );
        if (how != BooksAre.never) {
          canvas.drawPath(way, line);
          continue;
        }
        // In dots for as long as nobody has asked.
        final beads = Paint()..color = colour;
        for (final piece in way.computeMetrics()) {
          for (var far = 0.0; far < piece.length; far += 9) {
            canvas.drawCircle(piece.getTangentForOffset(far)!.position, 1.4, beads);
          }
        }
      }
    }

    final round = Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..color = how == BooksAre.apart ? wrong : other
      ..strokeWidth = 8;
    if (how == BooksAre.never) {
      hatch(
        canvas,
        RRect.fromRectAndRadius(
          Rect.fromCircle(center: ring, radius: _round),
          const Radius.circular(_round),
        ),
        color: quiet,
      );

      return;
    }
    canvas.drawCircle(ring, _round, round);

    final sign = Paint()
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeJoin = StrokeJoin.round
      ..color = ink
      ..strokeWidth = 5;
    final path = Path();
    if (how == BooksAre.one) {
      path
        ..moveTo(ring.dx - 14, ring.dy)
        ..lineTo(ring.dx - 4, ring.dy + 10)
        ..lineTo(ring.dx + 15, ring.dy - 11);
    } else {
      path
        ..moveTo(ring.dx - 13, ring.dy - 7)
        ..lineTo(ring.dx + 13, ring.dy - 7)
        ..moveTo(ring.dx - 13, ring.dy + 7)
        ..lineTo(ring.dx + 13, ring.dy + 7)
        ..moveTo(ring.dx + 8, ring.dy - 17)
        ..lineTo(ring.dx - 8, ring.dy + 17);
    }
    canvas.drawPath(path, sign);
  }

  @override
  bool shouldRepaint(_Books old) =>
      how != old.how || isRight != old.isRight || quiet != old.quiet || ink != old.ink;
}

/// The periods of one figure as marks, the earliest at the left in both languages: teal where both sides agree, coral and
/// higher where they differ, hatched where nobody could compare. The row over it says the same in words.
class _Months extends StatelessWidget {
  const _Months(this.rows);

  final List<Json> rows;

  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: CustomPaint(
      size: const Size.fromHeight(18),
      painter: _MonthMarks(
        [
          for (final row in [
            ...rows,
          ]..sort((a, b) => '${a['period_start']}'.compareTo('${b['period_start']}')))
            '${row['status']}',
        ],
        agrees: context.hues.teal.hue,
        differs: context.hues.coral.hue,
        unknown: context.shades.text3,
      ),
    ),
  );
}

class _MonthMarks extends CustomPainter {
  const _MonthMarks(
    this.states, {
    required this.agrees,
    required this.differs,
    required this.unknown,
  });

  final List<String> states;
  final Color agrees;
  final Color differs;
  final Color unknown;

  @override
  void paint(Canvas canvas, Size size) {
    final step = size.width / states.length;
    for (final (at, state) in states.indexed) {
      final high = state == 'differs' ? size.height : size.height * 0.55;
      final mark = RRect.fromRectAndRadius(
        Rect.fromLTWH(at * step, size.height - high, math.max(1.5, step - 3), high),
        const Radius.circular(Corner.pill),
      );
      switch (state) {
        case 'agrees':
          canvas.drawRRect(mark, Paint()..color = agrees);
        case 'differs':
          canvas.drawRRect(mark, Paint()..color = differs);
        default:
          hatch(canvas, mark, color: unknown, step: 5);
      }
    }
  }

  @override
  bool shouldRepaint(_MonthMarks old) =>
      '$states' != '${old.states}' || agrees != old.agrees || unknown != old.unknown;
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
