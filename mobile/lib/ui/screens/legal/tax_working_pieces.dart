/// One tax worked out, now or as it was kept: what it comes to over the way there, and the parts of it as a return is read,
/// each with its total at its head and its steps by their size.
///
/// Every figure is the server's. Nothing here adds, converts or rounds.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show percentText;
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show plainDecimal;
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../models/tax_working.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/figures.dart' show ExplainNotes;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show SmallWords;
import 'compliance_pieces.dart' show LeadWord;
import 'published_rates.dart' show rateInWords;

export '../../../models/tax_working.dart' show resultOf, workingKinds;

/// "Value added tax, 1 Jul 2026 to 30 Sep 2026", with the place abroad where it is about one.
String keptName(BuildContext context, Json kept) {
  final strings = Strings.of(context);
  final place = nameOf(strings, kept['place']);
  final said = {
    'what': strings('legal.taxWork.kind.${kept['kind']}'),
    'period': isolated(formatsOf(context).range('${kept['from']}', '${kept['to']}') ?? ''),
  };

  return place == null
      ? strings('legal.taxWork.working.keptTitle', said)
      : strings('legal.taxWork.working.keptTitleIn', {...said, 'place': isolated(place)});
}

String keptBy(BuildContext context, Json kept) => Strings.of(context)(
  'legal.taxWork.working.keptOn',
  {'on': isolated(formatsOf(context).date('${kept['kept_at']}')), 'name': named(kept['kept_by'])},
);

String _word(Strings strings, String key, [Json? args]) =>
    strings('legal.taxWork.working.$key', args);
String _nameOf(Strings strings, Json line) =>
    inLanguage(strings, line['label'], line['label_ar']) ?? '';
String? _placeOf(Strings strings, Json line) =>
    inLanguage(strings, line['place'], line['place_ar']);

/// How a line was reached, or why it has no figure, and then what it was read from.
List<String> _saidOf(Strings strings, Json line) {
  final records = mapOf(mapOf(line['working'])['records']);
  final read = counted(records['count']).count ?? 0;
  final unknown = counted(records['kind_not_said']).count ?? 0;
  final amount = mapOf(line['amount']);

  return [
    ?inLanguage(strings, line['how'], line['how_ar']) ??
        inLanguage(strings, amount['detail'], amount['detail_ar']),
    if (read > 0) strings.plural('legal.taxWork.working.records', read),
    if (unknown > 0) strings.plural('legal.tax.linesOfNoKind', unknown),
  ];
}

/// The figure of a working and its drawing: the steps to it, or so many of a hundred where one rate does it all. One that
/// is not known says so in its place, over the lines that are settled and those that hold it up.
class WorkingAnswer extends StatelessWidget {
  const WorkingAnswer(this.working, {super.key});

  final Json working;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final result = resultOf(working);
    final (:steps, :only) = wayOf(working);
    final rate = double.tryParse('${only?['rate']}');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        if (result.isAvailable)
          Figure(result, size: FigureSize.lead)
        else
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              LeadWord(strings('legal.taxLedger.each.notKnown')),
              SmallWords([
                result.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
              ]),
            ],
          ),
        if (steps.isNotEmpty)
          Falls(
            [
              for (final step in steps)
                Fall(
                  _nameOf(strings, step.line),
                  step.value,
                  hue: (hues) => step.isAdded ? hues.sky : hues.teal,
                ),
              // Owed, or to be had back. The signal is the act beside it.
              Fall(
                _word(strings, 'lead'),
                result.decimal,
                kind: FallKind.net,
                hue: (hues) => '${result.raw}'.startsWith('-') ? hues.azure : hues.coral,
              ),
            ],
            says: _word(strings, 'lead'),
            measure: Measure(currency: result.currency, decimals: _placesOf(result)),
          )
        else if (only != null && rate != null && rate > 0 && rate <= 100) ...[
          ShareDots(
            rate,
            says: '${_nameOf(strings, only)} ${percentText(only['rate'])}',
            isEstimate: result.isEstimate,
          ),
          EntryRow(
            name: _nameOf(strings, only),
            figure: Figure(baseOf(only)),
            under: percentText(only['rate']),
          ),
        ] else if (heldBy(working) case final held when held.isNotEmpty)
          _Held(held),
      ],
    );
  }

  static int _placesOf(Metric metric) {
    final point = '${metric.raw}'.indexOf('.');

    return point < 0 ? 0 : '${metric.raw}'.length - point - 1;
  }
}

/// Each line as wide as what it was charged on, whole where its tax is known and hatched where it is not. What holds the
/// total up stands under them by name.
class _Held extends StatelessWidget {
  const _Held(this.lines);

  final List<({Json line, bool isOpen, double size})> lines;

  /// So many are named under the drawing. All of them stand in their part, before the others.
  static const _named = 3;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final most = lines.map((one) => one.size).reduce(math.max);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ExcludeSemantics(
          child: Row(
            spacing: 2,
            children: [
              for (final one in lines)
                Expanded(
                  flex: math.max(20, (one.size / most * 1000).round()),
                  child: Bullet(
                    value: 1,
                    of: 1,
                    high: 28,
                    color: one.isOpen ? context.hues.amber.hue : context.hues.sky.hue,
                    isNotYet: one.isOpen,
                  ),
                ),
            ],
          ),
        ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final one in lines.where((one) => one.isOpen).take(_named))
              EntryRow(
                name: _nameOf(strings, one.line),
                figure: baseOf(one.line).isAvailable
                    ? Figure(baseOf(one.line), size: FigureSize.dense)
                    : null,
              ),
          ],
        ),
      ],
    );
  }
}

/// The parts of a working as pieces of a page. Parts that are a total alone stand together in one of them, where the return
/// has them.
List<Widget> workingParts(BuildContext context, Json working) {
  final strings = Strings.of(context);
  final pieces = <Widget>[];
  final totals = <WorkingPart>[];
  final most = partsOf(working)
      .expand((part) => part.steps)
      .map(sizeOf)
      .fold<double>(0, (a, b) => math.max(a, b));
  void close() {
    if (totals.isEmpty) return;
    pieces.add(RowPanel(children: [for (final part in totals) _TotalAlone(part)]));
    totals.clear();
  }

  for (final part in partsOf(working)) {
    if (part.steps.isEmpty && part.total != null) {
      totals.add(part);
    } else if (part.steps.isNotEmpty || part.noughts.isNotEmpty || part.memos.isNotEmpty) {
      close();
      pieces.add(_Part(part, most: most));
    }
  }
  close();

  final places = {
    for (final line in rowsOf(working['lines']))
      ?mapOf(mapOf(line['working'])['rounding'])['places'] as num?,
  };

  return [
    ...pieces,
    if (places.isNotEmpty)
      ExplainNotes([
        for (final one in places)
          _word(strings, 'rounded', {'n': isolated(formatsOf(context).count(one))}),
      ]),
  ];
}

/// A total with no step of its own that comes to anything. What it was read from opens under it.
class _TotalAlone extends StatelessWidget {
  const _TotalAlone(this.part);

  final WorkingPart part;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final total = part.total!;
    final said = [?_placeOf(strings, total), ..._saidOf(strings, total)].join(' ');
    final beside = [...part.noughts, ...part.memos];
    final about = said.isEmpty ? null : said;

    return beside.isEmpty
        ? EntryRow(name: _nameOf(strings, total), about: about, figure: Figure(amountOf(total)))
        : FoldRow(
            name: _nameOf(strings, total),
            about: about,
            figure: Figure(amountOf(total)),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final line in beside) _Line(line)],
            ),
          );
  }
}

class _Part extends StatelessWidget {
  const _Part(this.part, {required this.most});

  final WorkingPart part;

  /// The largest step of the whole working, which every bar is held against.
  final double most;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final total = part.total;
    final named = part.heading ?? total;
    final said = total == null ? const <String>[] : _saidOf(strings, total);
    // With one step the total is charged on what that step is, and it says it.
    final hasBase = total != null && part.steps.length > 1 && baseOf(total).isAvailable;

    return RowPanel(
      title: named == null ? null : _nameOf(strings, named),
      about: named == null ? null : _placeOf(strings, named),
      children: [
        if (total != null) ...[
          EntryRow(
            name: _nameOf(strings, total),
            about: said.isEmpty ? null : said.join(' '),
            figure: Figure(amountOf(total), size: FigureSize.head),
          ),
          if (hasBase)
            EntryRow(
              name: _word(strings, 'base'),
              figure: Figure(baseOf(total), size: FigureSize.dense),
            ),
        ],
        for (final step in part.steps) _Line(step, most: most),
        for (final memo in part.memos) _Line(memo),
        if (part.noughts.isNotEmpty)
          FoldRow(
            name: _word(strings, 'noughts'),
            figureText: formatsOf(context).count(part.noughts.length),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [for (final line in part.noughts) _Line(line)],
            ),
          ),
      ],
    );
  }
}

/// A line of a working: its name, the rate and what it comes to, with its size among the others. How it was reached opens
/// under it, with what it was charged on and the amounts that were converted.
class _Line extends StatelessWidget {
  const _Line(this.line, {this.most});

  final Json line;

  /// Null where the line stands beside the figures and is no part of them.
  final double? most;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final amount = amountOf(line);
    final base = baseOf(line);
    final said = _saidOf(strings, line);
    final converted = _conversions(context, line);
    final name = _nameOf(strings, line);
    final place = _placeOf(strings, line);
    final isStep = most != null;
    // A line of words alone, such as that these days are part of a tax year, is read where it stands.
    if (line['amount'] == null) return EntryRow(name: name, about: [?place, ...said].join(' '));

    final figure = Figure(amount, size: isStep ? FigureSize.row : FigureSize.dense);
    // What holds the total up says why at once, and has nothing more under it.
    final why = amount.isAvailable ? null : said.join(' ');
    final about = [?place, if (why != null && why.isNotEmpty) why].join(' ');
    if (!base.isAvailable && converted.isEmpty && (said.isEmpty || !amount.isAvailable)) {
      return EntryRow(
        name: name,
        about: about.isEmpty ? null : about,
        figure: figure,
        under: percentText(line['rate']),
      );
    }

    return FoldRow(
      name: name,
      about: about.isEmpty ? null : about,
      figure: figure,
      under: percentText(line['rate']),
      beneath: isStep && amount.isAvailable && most! > 0
          ? Bullet(
              value: sizeOf(line),
              of: most!,
              high: 6,
              color: line['is_taken_off'] == true ? context.hues.teal.hue : context.hues.sky.hue,
              isNotYet: amount.isEstimate,
            )
          : null,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (base.isAvailable)
            EntryRow(
              name: _word(strings, 'base'),
              figure: Figure(base, size: FigureSize.dense),
            ),
          if (amount.isAvailable) SmallWords(said),
          if (converted.isNotEmpty) ...[
            Text(_word(strings, 'conversions'), style: context.type.titleSmall),
            SmallWords(converted),
          ],
        ],
      ),
    );
  }
}

/// The versions of the rules a working rests on, each with the rules that were read. Folded, it names them; open, each
/// stands with its version, which never stands on a line alone.
class RulesBehind extends StatelessWidget {
  const RulesBehind(this.rules, {super.key});

  final List<Json> rules;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      children: [
        FoldRow(
          name: _word(strings, 'rules'),
          about: formatsOf(context).list([for (final pack in rules) named(titleOf(strings, pack))]),
          isAboutKept: false,
          figureText: formatsOf(context).count(rules.length),
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final pack in rules)
                EntryRow(
                  name: byItsNumber(
                    _word(strings, 'rule', {
                      'pack': named(titleOf(strings, pack)),
                      'version': named(pack['version']),
                    }),
                  ),
                  about: formatsOf(
                    context,
                  ).list([for (final rule in rowsOf(pack['rules'])) named(titleOf(strings, rule))]),
                ),
            ],
          ),
        ),
      ],
    );
  }
}

/// The amounts of a line that were in another currency, with the published rate each was taken at.
List<String> _conversions(BuildContext context, Json line) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final worked = mapOf(line['working']);
  final currency = mapOf(worked['currency'])['code'];
  final places = (mapOf(worked['rounding'])['places'] as num?)?.toInt() ?? 2;
  // Carried to six places, and said to as many of them as it needs.
  String amount(Object? value, Object? currency, int places) {
    final plain = '${plainDecimal(value)}';
    final written = plain.contains('.') ? plain.length - plain.indexOf('.') - 1 : 0;

    return figureRun(
      formats.decimal(Decimal.tryParse(plain), places: written > places ? written : places),
      currency: '$currency',
    );
  }

  return [
    for (final one in rowsOf(worked['amounts']))
      if (rowsOf(one['rates']) case final rates when rates.isNotEmpty)
        strings('legal.taxWork.working.converted', {
          'amount': amount(one['amount'], one['currency'], 2),
          'rate': [for (final rate in rates) rateInWords(strings, formats, rate)].join('; '),
          'result': amount(one['comes_to'], currency, places),
        }),
  ];
}
