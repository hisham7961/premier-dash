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

import '../../core/money.dart';
import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/records.dart';
import '../../models/sources.dart' show plainNumber;
import '../../models/targets.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../kit/panes.dart';
import '../kit/signs.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import '../kit/sheet.dart' show openBareSheet;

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
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: Text(strings('targets.title'))),
      body: AsyncView<TargetsAnswer>(
        key: _view,
        load: widget.auth.targets.list,
        builder: (context, answer, state) => RefreshIndicator(
          onRefresh: () async => _view.currentState?.refresh(),
          child: ListView(
            padding: pageRoom(context, below: 96),
            children: [
              if (answer.noteIn(strings.locale.languageCode) case final note?)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Text(
                    note,
                    textDirection: directionOf(note),
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(color: PremierColors.of(context).muted),
                  ),
                ),
              if (answer.targets.isEmpty)
                StateBlock(
                  state: LoadState.empty,
                  title: strings('targets.empty'),
                  body: _canManage ? strings('targets.emptyBody') : null,
                )
              else
                for (final target in answer.targets)
                  _TargetCard(
                    target: target,
                    canManage: _canManage,
                    onEdit: () => _edit(answer, target),
                    onDelete: () => _remove(target),
                  ),
            ],
          ),
        ),
      ),
      floatingActionButton: !_canManage
          ? null
          : _Fab(
              label: strings('targets.setTarget'),
              onPressed: () {
                final answer = _view.currentState?.value;
                if (answer != null) _create(answer);
              },
            ),
    );
  }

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

    final saved = await openBareSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => _TargetSheet(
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
    final saved = await openBareSheet<bool>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => _TargetSheet(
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

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(strings('targets.deleteAsk')),
        content: Text(
          strings('targets.deleteBody', {
            'metric': strings.or('targets.metric.${target.metric}', target.metric),
          }),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: Text(strings('app.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            style: TextButton.styleFrom(foregroundColor: PremierColors.of(context).negative),
            child: Text(strings('app.delete')),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) return;

    try {
      await widget.auth.targets.remove(target.id);
      if (!mounted) return;
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(strings('targets.deleted'))));
      _view.currentState?.refresh();
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(strings('targets.failed')),
          backgroundColor: PremierColors.of(context).negative,
        ),
      );
    }
  }
}

/// One target: who it is for, what it measures, when it runs, and how much.
///
/// The amount is the largest thing on the card because the amount is what the card is
/// about. Everything else is the sentence that makes the amount mean something.
class _TargetCard extends StatelessWidget {
  const _TargetCard({
    required this.target,
    required this.canManage,
    required this.onEdit,
    required this.onDelete,
  });

  final Target target;
  final bool canManage;
  final VoidCallback onEdit;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final colors = PremierColors.of(context);

    final scope = target.company ?? '—';
    final within = target.within;

    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(14, 12, 14, 8),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // The scope, then the amount beneath it. Beside a long company name a
            // three-decimal figure had no room left at larger text sizes, and the
            // figure is the thing the reader came for: it gets its own line.
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        scope,
                        textAlign: readersEdge(context),
                        textDirection: directionOf(scope),
                        style: Theme.of(context).textTheme.titleMedium,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                      ),
                      if (within != null)
                        Text(
                          // Which kind of narrowing it is, so "Delta" is not mistaken for a
                          // salesperson when it is a brand.
                          //
                          // The label is the reader's own language, so the line takes the
                          // screen's direction and only the name is isolated. Giving the
                          // line the *name's* direction instead put the colon of an Arabic
                          // label at the wrong end the moment a brand was spelt in Latin.
                          strings('targets.within.${target.scope}', {'name': isolated(within)}),
                          style: Theme.of(context).textTheme.bodySmall
                              ?.copyWith(fontSize: TypeStep.zero, color: colors.subtle),
                        ),
                    ],
                  ),
                ),
                const SizedBox(height: 4),
                MoneyText(
                  target.amount,
                  currency: target.currency,
                  decimals: moneyDecimals([target.currencyDecimals]),
                  style: Theme.of(context).textTheme.titleLarge?.copyWith(fontSize: TypeStep.four),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                // What the target is measured in and over what period are facts about it, not news: they
                // were two coloured chips on every row, which said nothing and left no colour free to say
                // whether the target was being met.
                Text(
                  strings.or('targets.metric.${target.metric}', target.metric),
                  style: Theme.of(context).textTheme.bodyMedium,
                ),
                Text(
                  strings.or('targets.${target.periodType}', target.periodType),
                  style: Theme.of(context).textTheme.bodyMedium
                      ?.copyWith(color: PremierColors.of(context).muted),
                ),
                Text(
                  // Both ends isolated, and the line laid out the way the screen runs. The
                  // month names are already in the reader's language, so forcing the line
                  // left to right threw the year of the second date against the first one.
                  '${isolated(formats.dateShort(target.periodStart.toIso8601String()))}'
                  ' – '
                  '${isolated(formats.date(target.periodEnd.toIso8601String()))}',
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(fontSize: TypeStep.zero, color: colors.muted),
                ),
              ],
            ),
            if (target.note case final note? when note.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 8),
                child: Text(
                  note,
                  textDirection: directionOf(note),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ),
            if (canManage)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Row(
                  children: [
                    TextButton(onPressed: onEdit, child: Text(strings('app.edit'))),
                    TextButton(
                      onPressed: onDelete,
                      style: TextButton.styleFrom(
                        foregroundColor: PremierColors.of(context).negative,
                      ),
                      child: Text(strings('app.delete')),
                    ),
                  ],
                ),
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

  bool _busy = false;
  String? _failure;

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
    final picked = await showDatePicker(
      context: context,
      initialDate: _start,
      firstDate: DateTime.utc(2015),
      lastDate: DateTime.utc(DateTime.now().year + 5, 12, 31),
    );

    if (picked != null && mounted) setState(() => _start = picked);
  }

  Future<void> _save() async {
    final strings = Strings.of(context);
    final amount = plainNumber(_amount.text);

    // Checked here as well as on the server, so the obvious mistake is caught without a
    // round trip. The server's own rules still decide: this is a courtesy, not the rule.
    final parsed = double.tryParse(amount);
    if (parsed == null || parsed <= 0) {
      setState(() => _failure = strings('targets.amountInvalid'));
      return;
    }

    setState(() {
      _busy = true;
      _failure = null;
    });

    try {
      await widget.onSubmit(
        companyId: _companyId,
        metric: _metric,
        periodType: _periodType,
        periodStart: _start.toIso8601String().substring(0, 10),
        amount: amount,
        currency: _currency,
        note: _note.text.trim(),
      );

      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (error) {
      // The server's own sentence, not a generic one. "A target is already set for this
      // company, metric and period" tells the reader what to do next; "Save failed" does not.
      if (mounted) {
        setState(() {
          _busy = false;
          _failure = error.message;
        });
      }
    } catch (_) {
      if (mounted) {
        setState(() {
          _busy = false;
          _failure = strings('targets.failed');
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);

    return Padding(
      padding: EdgeInsets.fromLTRB(16, 0, 16, MediaQuery.of(context).viewInsets.bottom + 16),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              strings(_editing ? 'targets.editTarget' : 'targets.setTarget'),
              style: Theme.of(context).textTheme.titleMedium,
            ),
            const SizedBox(height: 4),
            Text(
              // Said before the form is filled in rather than after it is refused.
              strings(_editing ? 'targets.editNote' : 'targets.createNote'),
              style: Theme.of(context).textTheme.bodySmall
                  ?.copyWith(color: PremierColors.of(context).muted),
            ),
            const SizedBox(height: 14),

            // The metric, the period and the company are a target's identity. On an edit they
            // are shown as the answer gave them, not as fields, because the server will not
            // change them and a field that cannot change anything is a lie.
            if (_editing) ...[
              _Readback(label: strings('targets.company'), value: widget.editing!.company ?? '—'),
              _Readback(
                label: strings('targets.metric'),
                value: strings.or(
                  'targets.metric.${widget.editing!.metric}',
                  widget.editing!.metric,
                ),
              ),
              _Readback(
                label: strings('targets.period'),
                value: formats.facts([
                  strings.or('targets.${widget.editing!.periodType}', widget.editing!.periodType),
                  '${isolated(formats.dateShort(widget.editing!.periodStart.toIso8601String()))}'
                      ' – '
                      '${isolated(formats.date(widget.editing!.periodEnd.toIso8601String()))}',
                ]),
              ),
            ] else ...[
              if (widget.companies.length > 1)
                _Labelled(
                  label: strings('targets.company'),
                  child: DropdownButtonFormField<int>(
                    initialValue: _companyId,
                    isExpanded: true,
                    items: [
                      for (final company in widget.companies)
                        DropdownMenuItem(
                          value: company.id,
                          child: Text(company.displayName, overflow: TextOverflow.ellipsis),
                        ),
                    ],
                    onChanged: (value) => setState(() => _companyId = value ?? _companyId),
                  ),
                ),
              _Labelled(
                label: strings('targets.metric'),
                child: DropdownButtonFormField<String>(
                  initialValue: _metric,
                  isExpanded: true,
                  items: [
                    for (final metric in widget.metrics)
                      DropdownMenuItem(
                        value: metric,
                        child: Text(
                          strings.or('targets.metric.$metric', metric),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                  ],
                  onChanged: (value) => setState(() => _metric = value ?? _metric),
                ),
              ),
              _Labelled(
                label: strings('targets.period'),
                child: DropdownButtonFormField<String>(
                  initialValue: _periodType,
                  isExpanded: true,
                  items: [
                    for (final period in widget.periodTypes)
                      DropdownMenuItem(
                        value: period,
                        child: Text(strings.or('targets.$period', period)),
                      ),
                  ],
                  onChanged: (value) => setState(() => _periodType = value ?? _periodType),
                ),
              ),
              _Labelled(
                label: strings('targets.startsIn'),
                child: OutlinedButton(
                  onPressed: _pickStart,
                  child: Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: Text(formats.date(_start.toIso8601String())),
                  ),
                ),
              ),
            ],

            _Labelled(
              label: strings('targets.amount'),
              child: TextField(
                controller: _amount,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                textDirection: TextDirection.ltr,
                style: const TextStyle(fontFeatures: [FontFeature.tabularFigures()]),
                decoration: const InputDecoration(isDense: true),
              ),
            ),
            _Labelled(
              label: strings('targets.currency'),
              child: DropdownButtonFormField<String>(
                initialValue: widget.currencies.contains(_currency) ? _currency : null,
                isExpanded: true,
                items: [
                  for (final code in widget.currencies)
                    DropdownMenuItem(
                      value: code,
                      child: Text(code, textDirection: TextDirection.ltr),
                    ),
                ],
                onChanged: (value) => setState(() => _currency = value ?? _currency),
              ),
            ),
            _Labelled(
              label: strings('targets.note'),
              child: TextField(
                controller: _note,
                maxLength: 500,
                decoration: const InputDecoration(isDense: true, counterText: ''),
              ),
            ),

            if (_failure case final failure?)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: Text(
                  failure,
                  textDirection: directionOf(failure),
                  style: Theme.of(context).textTheme.bodySmall
                      ?.copyWith(color: PremierColors.of(context).negative),
                ),
              ),

            Row(
              children: [
                TextButton(
                  onPressed: _busy ? null : () => Navigator.of(context).pop(false),
                  child: Text(strings('app.cancel')),
                ),
                const Spacer(),
                FilledButton(
                  // Full-width by theme, so inside a Row it needs a size of its own or it
                  // asks for infinite width and lays out nothing at all.
                  style: FilledButton.styleFrom(minimumSize: const Size(96, 50)),
                  onPressed: _busy ? null : _save,
                  child: Text(strings('app.save')),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

/// A field's label above its control, at the size the rest of the app uses for one.
class _Labelled extends StatelessWidget {
  const _Labelled({required this.label, required this.child});

  final String label;
  final Widget child;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    // One thing to a screen reader: a field above which its name stands has none of its own.
    child: MergeSemantics(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: Theme.of(context).textTheme.bodySmall?.copyWith(
              fontSize: TypeStep.zero,
              fontWeight: FontWeight.w500,
              color: PremierColors.of(context).muted,
            ),
          ),
          const SizedBox(height: 4),
          child,
        ],
      ),
    ),
  );
}

/// A value the form is showing but cannot change.
class _Readback extends StatelessWidget {
  const _Readback({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(bottom: 10),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SizedBox(
          width: 108,
          child: Text(
            label,
            style: Theme.of(context).textTheme.bodySmall?.copyWith(
              fontSize: TypeStep.zero,
              fontWeight: FontWeight.w500,
              color: PremierColors.of(context).muted,
            ),
          ),
        ),
        Expanded(child: Text(value, style: Theme.of(context).textTheme.bodyMedium)),
      ],
    ),
  );
}

/// A labelled action in the thumb's reach, sized so a long Arabic label still fits.
class _Fab extends StatelessWidget {
  const _Fab({required this.label, required this.onPressed});

  final String label;
  final VoidCallback onPressed;

  @override
  Widget build(BuildContext context) => FloatingActionButton.extended(
    onPressed: onPressed,
    icon: const Icon(Signs.add, size: 20),
    label: Text(label),
  );
}
