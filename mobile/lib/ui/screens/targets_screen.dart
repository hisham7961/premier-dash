/// Targets — المستهدفات.
///
/// The one screen in this app that writes a business figure. It writes to Premier's own
/// database, never to Odoo, and the server says so in the answer; the sentence at the top is
/// the server's own, shown rather than paraphrased.
///
/// A target's metric and its period are what it *is*. The server refuses to change either,
/// because rewriting them would restate a goal someone has been watching all month, so the
/// edit sheet offers the amount, the currency and the note and nothing else. That is the
/// same shape the web form has, deliberately: the brief forbids a reduced mobile companion,
/// and it equally forbids a mobile form that can do something the web one cannot.
///
/// Progress against a target is not drawn here. It is on the dashboard, measured by the one
/// engine, and a second reading of it on this screen would be a second answer to "how am I
/// doing" — which is exactly what section 8 forbids.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../core/money.dart' show moneyDecimals;
import '../../l10n/strings.dart';
import '../../models/metric.dart';
import '../../models/records.dart';
import '../../models/sources.dart' show plainNumber;
import '../../models/targets.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/choice_menu.dart' show showChoiceSheet;
import '../widgets/primitives.dart' show ProseText, ScreenTitle, isolated;
import '../widgets/states.dart';

class TargetsScreen extends StatefulWidget {
  const TargetsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<TargetsScreen> createState() => _TargetsScreenState();
}

class _TargetsScreenState extends State<TargetsScreen> {
  final _view = GlobalKey<AsyncViewState<TargetsAnswer>>();

  bool get _canManage => widget.auth.user?.can('targets.manage') ?? false;

  @override
  Widget build(BuildContext context) => CenterLight(
    HouseCenter.overview,
    child: Scaffold(
      appBar: HeadBar(title: ScreenTitle(Strings.of(context)('targets.title'))),
      body: AsyncView<TargetsAnswer>(
        key: _view,
        skeleton: const PageShape(),
        load: widget.auth.targets.list,
        builder: (context, answer, state) => _page(context, answer),
      ),
    ),
  );

  /// The targets of each period together, for what they share is said once: the periods that run now first and the one
  /// that ends soonest before the others, then those that have not begun, and those that are over last.
  Widget _page(BuildContext context, TargetsAnswer answer) {
    final strings = Strings.of(context);
    final groups = <(String, DateTime, DateTime), List<Target>>{};
    for (final one in answer.targets) {
      (groups[(one.periodType, one.periodStart, one.periodEnd)] ??= []).add(one);
    }
    final now = Formats.toBusiness(DateTime.now());
    final today = DateTime.utc(now.year, now.month, now.day);
    bool isOver(DateTime end) => DateTime.utc(end.year, end.month, end.day).isBefore(today);
    bool isAhead(DateTime start) => DateTime.utc(start.year, start.month, start.day).isAfter(today);
    int place((String, DateTime, DateTime) of) => isOver(of.$3)
        ? 2
        : isAhead(of.$2)
        ? 1
        : 0;
    final order = [...groups.keys]
      ..sort((a, b) {
        final by = place(a).compareTo(place(b));
        if (by != 0) return by;
        final ends = place(a) == 2 ? b.$3.compareTo(a.$3) : a.$3.compareTo(b.$3);

        return ends != 0 ? ends : b.$2.compareTo(a.$2);
      });
    final standing = [
      for (final one in order)
        if (place(one) < 2) one,
    ];
    final over = [
      for (final one in order)
        if (place(one) == 2) one,
    ];
    _Period period((String, DateTime, DateTime) of, {bool leads = false}) => _Period(
      targets: groups[of]!,
      today: today,
      leads: leads,
      isAhead: isAhead(of.$2),
      isOver: isOver(of.$3),
      onOpen: (target) => _open(answer, target),
    );

    return PageBody(
      hasSides: true,
      cautions: [
        if (answer.noteIn(strings.locale.languageCode) case final note?)
          Caution(title: note, news: News.calm, sign: Signs.info),
      ],
      doings: [
        if (_canManage) Doing(strings('targets.setTarget'), Signs.add, () => _create(answer)),
      ],
      pieces: [
        if (answer.targets.isEmpty)
          Tile(
            child: Blank(
              title: strings('targets.empty'),
              body: _canManage ? strings('targets.emptyBody') : null,
              sign: Signs.flag,
            ),
          )
        else
          Sides([
            for (final (at, one) in standing.indexed)
              if (at == 0) period(one, leads: true) else Aside(period(one)),
            for (final one in over) Aside(period(one)),
          ]),
      ],
    );
  }

  /// One target in full, and what this reader may do with it.
  void _open(TargetsAnswer answer, Target target) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    openSheet<void>(
      context,
      title: strings.or('targets.metric.${target.metric}', target.metric),
      about: _ofPeriod(strings, formats, target),
      fits: true,
      builder: (sheet) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          Figure(_amountOf(target), size: FigureSize.lead),
          Pairs([
            (strings('targets.company'), target.company ?? '—'),
            if (target.within case final within?)
              (_kindOf(strings, target.scope), isolated(within)),
            if (target.note case final note? when note.isNotEmpty) (strings('targets.note'), note),
          ]),
          if (_canManage)
            Row(
              spacing: Space.two,
              children: [
                Expanded(
                  child: Act(
                    strings('app.edit'),
                    kind: ActKind.bone,
                    sign: Signs.pencil,
                    isWide: true,
                    onPressed: () {
                      Navigator.of(sheet).pop();
                      _edit(answer, target);
                    },
                  ),
                ),
                Expanded(
                  child: Act(
                    strings('app.delete'),
                    sign: Signs.trash,
                    harms: true,
                    isWide: true,
                    onPressed: () {
                      Navigator.of(sheet).pop();
                      _remove(target);
                    },
                  ),
                ),
              ],
            ),
        ],
      ),
    );
  }

  /// What the narrowing is, out of the words that name it with its value: "Brand", "Salesperson".
  static String _kindOf(Strings strings, String scope) =>
      strings('targets.within.$scope', {'name': ''}).replaceAll(':', '').trim();

  /// The codes the form may offer.
  ///
  /// The server's own list first — it is read from the table the save validates against, so
  /// it cannot offer a code the save would refuse. Where the server is older than that field
  /// the companies in scope stand in, which is what the web did before, and the currency the
  /// reader has chosen for their figures is always included so the obvious choice is there.
  List<String> _currencyChoices(TargetsAnswer answer) {
    if (answer.currencies.isNotEmpty) return answer.currencies;

    final codes = <String>{
      ?widget.filters.currency,
      for (final company in widget.auth.user?.companies ?? const <Company>[]) ?company.currency,
      for (final target in answer.targets) target.currency,
    }..removeWhere((code) => code.isEmpty);

    return codes.toList()..sort();
  }

  Future<void> _create(TargetsAnswer answer) async {
    final companies = widget.auth.user?.companies ?? const <Company>[];
    if (companies.isEmpty) return;

    final saved = await openPage<bool>(
      context,
      _TargetSheet(
        companies: companies,
        metrics: answer.metrics,
        periodTypes: answer.periodTypes,
        currencies: _currencyChoices(answer),
        initialCurrency: widget.filters.currency,
        onSubmit:
            ({
              required companyId,
              required metric,
              required periodType,
              required periodStart,
              required amount,
              required currency,
              required note,
            }) => widget.auth.targets.create(
              companyId: companyId,
              metric: metric,
              periodType: periodType,
              periodStart: periodStart,
              amount: amount,
              currency: currency,
              note: note,
            ),
      ),
    );

    if ((saved ?? false) && mounted) _view.currentState?.refresh();
  }

  Future<void> _edit(TargetsAnswer answer, Target target) async {
    final saved = await openPage<bool>(
      context,
      _TargetSheet(
        editing: target,
        companies: widget.auth.user?.companies ?? const <Company>[],
        metrics: answer.metrics,
        periodTypes: answer.periodTypes,
        currencies: _currencyChoices(answer),
        initialCurrency: target.currency,
        onSubmit:
            ({
              required companyId,
              required metric,
              required periodType,
              required periodStart,
              required amount,
              required currency,
              required note,
            }) async {
              await widget.auth.targets.update(
                target.id,
                amount: amount,
                currency: currency,
                note: note,
              );
              return target.id;
            },
      ),
    );

    if ((saved ?? false) && mounted) _view.currentState?.refresh();
  }

  /// Deleting asks first. There is no endpoint that returns a deleted target, so the only
  /// way back from a mis-tap is to type the whole thing again from memory.
  Future<void> _remove(Target target) async {
    final strings = Strings.of(context);

    final isSure = await askSure(
      context,
      title: strings('targets.deleteAsk'),
      body: strings('targets.deleteBody', {
        'metric': strings.or('targets.metric.${target.metric}', target.metric),
      }),
      act: strings('app.delete'),
      sign: Signs.trash,
    );
    if (!isSure || !mounted) return;

    try {
      await widget.auth.targets.remove(target.id);
      if (!mounted) return;
      toast(context, strings('targets.deleted'));
      _view.currentState?.refresh();
    } catch (_) {
      if (mounted) toast(context, strings('targets.failed'));
    }
  }
}

Metric _amountOf(Target target) => Metric(
  state: MetricState.ok,
  raw: target.amount,
  currency: target.currency,
  decimals: moneyDecimals([target.currencyDecimals]),
);

/// Both ends isolated, and the line laid out the way the screen runs: the month names are already in the reader's
/// language, so forcing the line left to right threw the year of the second date against the first one.
String _ofPeriod(Strings strings, Formats formats, Target target) => formats.facts([
  strings.or('targets.${target.periodType}', target.periodType),
  '${isolated(formats.dateShort(target.periodStart.toIso8601String()))}'
      ' – '
      '${isolated(formats.date(target.periodEnd.toIso8601String()))}',
]);

/// What was promised for one period: how far the period has gone, and each promise with its amount.
///
/// How near a target is, is not said here. It is on the dashboard, measured by the one engine, and a second reading of
/// it would be a second answer to the same question.
class _Period extends StatelessWidget {
  const _Period({
    required this.targets,
    required this.today,
    required this.leads,
    required this.isAhead,
    required this.isOver,
    required this.onOpen,
  });

  final List<Target> targets;
  final DateTime today;
  final bool leads;
  final bool isAhead;
  final bool isOver;

  final ValueChanged<Target> onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final one = targets.first;
    DateTime day(DateTime of) => DateTime.utc(of.year, of.month, of.day);
    final all = day(one.periodEnd).difference(day(one.periodStart)).inDays + 1;
    final left = day(one.periodEnd).difference(today).inDays;
    final runs = !isAhead && !isOver;
    // Whose they are, once: over the rows where they are all of one company and none of them is named by it.
    final isOfOne = {for (final target in targets) target.companyId}.length == 1;
    final name = switch (one.periodType) {
      'month' => formats.bucket(one.periodStart.toIso8601String(), 'month'),
      'year' => '${one.periodStart.year}',
      _ =>
        '${isolated(formats.monthName(one.periodStart.month))} – '
            '${isolated(formats.bucket(one.periodEnd.toIso8601String(), 'month'))}',
    };

    return Tile(
      rank: leads ? Rank.lead : Rank.usual,
      title: name,
      about: formats.facts([
        strings.or('targets.${one.periodType}', one.periodType),
        if (isOfOne && targets.every((target) => target.within != null)) one.company,
        if (runs) left == 0 ? strings('targets.endsToday') : strings.plural('stock.daysLeft', left),
        if (isOver) strings('targets.over'),
        if (isAhead) strings('targets.ahead'),
      ]),
      matter: (hues) => hues.violet,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            // A dot for each day: the days gone, and those still to come as rings. A year is too many to be told apart.
            if (runs && all <= CountDots.most)
              CountDots(
                [('', all - left, (hues) => hues.violet), ('', left, (hues) => hues.violet)],
                unsure: const {1},
                says: left == 0
                    ? strings('targets.endsToday')
                    : strings.plural('stock.daysLeft', left),
              ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final target in targets)
                  EntryRow(
                    // Which kind of narrowing it is, so that "Delta" is not mistaken for a salesperson when it is a
                    // brand.
                    name: target.within == null
                        ? target.company ?? '—'
                        : strings('targets.within.${target.scope}', {
                            'name': isolated(target.within!),
                          }),
                    about: formats.facts([
                      strings.or('targets.metric.${target.metric}', target.metric),
                      if (!isOfOne && target.within != null) target.company,
                    ]),
                    beneath: target.note == null || target.note!.isEmpty
                        ? null
                        : ProseText(target.note!, style: context.type.bodySmall),
                    figure: Figure(_amountOf(target)),
                    goesOn: true,
                    onTap: () => onOpen(target),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// What a submitted form sends. Named so the sheet does not have to know whether it is
/// creating or editing — the screen decides that by which callback it passes in.
typedef _Submit = Future<int> Function({
  required int companyId,
  required String metric,
  required String periodType,
  required String periodStart,
  required String amount,
  required String currency,
  required String? note,
});

class _TargetSheet extends StatefulWidget {
  const _TargetSheet({
    required this.companies,
    required this.metrics,
    required this.periodTypes,
    required this.currencies,
    required this.onSubmit,
    this.editing,
    this.initialCurrency,
  });

  final List<Company> companies;
  final List<String> metrics;
  final List<String> periodTypes;
  final List<String> currencies;
  final _Submit onSubmit;
  final Target? editing;
  final String? initialCurrency;

  @override
  State<_TargetSheet> createState() => _TargetSheetState();
}

class _TargetSheetState extends State<_TargetSheet> {
  late int _companyId;
  late String _metric;
  late String _periodType;
  late DateTime _start;
  late String _currency;

  final _amount = TextEditingController();
  final _note = TextEditingController();

  bool get _editing => widget.editing != null;

  @override
  void initState() {
    super.initState();

    final editing = widget.editing;

    _companyId = editing?.companyId ?? widget.companies.first.id;
    _metric = editing?.metric ?? _first(widget.metrics, 'net_invoiced_sales');
    _periodType = editing?.periodType ?? _first(widget.periodTypes, 'month');
    _start = editing?.periodStart ?? Formats.toBusiness(DateTime.now());
    _currency = editing?.currency ?? widget.initialCurrency ?? _first(widget.currencies, 'KWD');

    _amount.text = editing?.amount ?? '';
    _note.text = editing?.note ?? '';
  }

  String _first(List<String> options, String preferred) =>
      options.contains(preferred) ? preferred : (options.firstOrNull ?? preferred);

  @override
  void dispose() {
    _amount.dispose();
    _note.dispose();
    super.dispose();
  }

  Future<void> _pickStart() async {
    final picked = await pickDay(
      context,
      title: Strings.of(context)('targets.startsIn'),
      act: Strings.of(context)('targets.startsInTake'),
      opensOn: _start,
      first: DateTime.utc(2015),
      last: DateTime.utc(DateTime.now().year + 5, 12, 31),
    );

    if (picked != null && mounted) setState(() => _start = picked);
  }

  /// Null where it was kept. The server's own sentence where it was not: "A target is already set for this company,
  /// metric and period" tells the reader what to do next.
  Future<String?> _save() async {
    final failed = Strings.of(context)('targets.failed');
    try {
      await widget.onSubmit(
        companyId: _companyId,
        metric: _metric,
        periodType: _periodType,
        periodStart: _start.toIso8601String().substring(0, 10),
        amount: plainNumber(_amount.text),
        currency: _currency,
        note: _note.text.trim(),
      );

      return null;
    } on ApiException catch (error) {
      return error.message;
    } catch (_) {
      return failed;
    }
  }

  Future<void> _pickCurrency() async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: Strings.of(context)('targets.currency'),
      value: _currency,
      choices: [for (final code in widget.currencies) (code, code, null)],
    );
    if (chosen != null && mounted) setState(() => _currency = chosen);
  }

  String get _company => widget.companies
      .firstWhere((one) => one.id == _companyId, orElse: () => widget.companies.first)
      .displayName;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final editing = widget.editing;

    return StepForm(
      title: strings(_editing ? 'targets.editTarget' : 'targets.setTarget'),
      sends: strings('app.save'),
      isChanged:
          _amount.text != (editing?.amount ?? '') ||
          _note.text != (editing?.note ?? '') ||
          editing != null && _currency != editing.currency,
      onSend: _save,
      // The metric, the period and the company are a target's identity. On an edit they are read back and are no
      // fields, because the server will not change them and a field that cannot change anything is a lie.
      head: editing == null
          ? null
          : Tile(
              child: Pairs([
                (strings('targets.company'), editing.company ?? '—'),
                (
                  strings('targets.metric'),
                  strings.or('targets.metric.${editing.metric}', editing.metric),
                ),
                (strings('targets.period'), _ofPeriod(strings, formats, editing)),
              ]),
            ),
      steps: [
        if (!_editing) ...[
          FormStep(
            strings('targets.metric'),
            // Said before the form is filled in rather than after it is refused.
            about: strings('targets.createNote'),
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                Choices<String>(
                  choices: [
                    for (final one in widget.metrics)
                      (one, strings.or('targets.metric.$one', one), null),
                  ],
                  chosen: _metric,
                  onChoose: (value) => setState(() => _metric = value),
                ),
                if (widget.companies.length > 1)
                  NamedField(
                    strings('targets.company'),
                    child: Choices<int>(
                      choices: [
                        for (final one in widget.companies) (one.id, one.displayName, null),
                      ],
                      chosen: _companyId,
                      onChoose: (value) => setState(() => _companyId = value),
                    ),
                  ),
              ],
            ),
            said: () => [
              (strings('targets.metric'), strings.or('targets.metric.$_metric', _metric)),
              if (widget.companies.length > 1) (strings('targets.company'), _company),
            ],
          ),
          FormStep(
            strings('targets.period'),
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                Segments<String>(
                  isWide: true,
                  choices: [
                    for (final one in widget.periodTypes) (one, strings.or('targets.$one', one)),
                  ],
                  chosen: _periodType,
                  onChoose: (value) => setState(() => _periodType = value),
                ),
                NamedPick(
                  label: strings('targets.startsIn'),
                  value: formats.date(_start.toIso8601String()),
                  onTap: _pickStart,
                ),
              ],
            ),
            said: () => [
              (strings('targets.period'), strings.or('targets.$_periodType', _periodType)),
              (strings('targets.startsIn'), formats.date(_start.toIso8601String())),
            ],
          ),
        ],
        FormStep(
          strings('targets.amount'),
          about: _editing ? strings('targets.editNote') : null,
          // Checked here as well as on the server, so the obvious mistake is caught without a round trip. The server's
          // own rules still decide.
          wrong: () => (double.tryParse(plainNumber(_amount.text)) ?? 0) > 0
              ? null
              : strings('targets.amountInvalid'),
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Semantics(
                label: strings('targets.amount'),
                child: TextField(
                  controller: _amount,
                  onChanged: (_) => setState(() {}),
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  textDirection: TextDirection.ltr,
                  style: context.type.headlineSmall?.copyWith(fontFeatures: tabular),
                ),
              ),
              NamedPick(label: strings('targets.currency'), value: _currency, onTap: _pickCurrency),
              NamedField(
                strings('targets.note'),
                isAsked: false,
                child: TextField(
                  controller: _note,
                  onChanged: (_) => setState(() {}),
                  maxLength: 500,
                  minLines: 2,
                  maxLines: 5,
                  buildCounter: roomLeft,
                ),
              ),
            ],
          ),
          said: _editing
              ? null
              : () => [
                  (strings('targets.amount'), '\u2066${_amount.text} $_currency\u2069'),
                  if (_note.text.trim().isNotEmpty) (strings('targets.note'), _note.text.trim()),
                ],
        ),
      ],
    );
  }
}
