/// What is sold and in stock of a product, beside the files kept of it.
///
/// The figures are the reports' own, each as sure as the report says it is. What is said about them
/// is what is on file and what is not, and a sale is never called unlawful here. The rules are the
/// web's (`resources/js/lib/productTrade.js`).
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../widgets/figures.dart' show figureNotes;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';

/// A country as the register of places has it. One only the books know goes by the name it has
/// everywhere.
String soldTo(Strings strings, Object? country) {
  final place = mapOf(country);

  return (place['id'] == null ? countryName(strings, place['code']) : nameOf(strings, place)) ?? '';
}

/// `1,250 kg`, to the part of a unit it was counted to, and called an estimate where it is one. Where
/// the books name no unit, that is said.
String quantitySaid(Strings strings, Formats formats, Metric quantity) {
  if (!quantity.isAvailable) return strings('metric.unavailable');

  final units = listOf(quantity.meta['units']);

  return [
    isolated(formats.decimal(quantity.decimal, places: quantity.displayDecimals ?? 0)),
    if (units.length == 1) named(units.single),
    if (quantity.meta['units_unknown'] == true) '(${strings('metric.unitUnknown')})',
    if (quantity.isEstimate) '(${strings('metric.estimate')})',
  ].join(' ');
}

/// Whether more went out than came back. A quantity that cannot be given was sold all the same.
bool _wasSold(Json line) {
  final quantity = Metric.from(line['quantity']);
  final counted = quantity.decimal;

  return !quantity.isAvailable || counted == null || !(counted.isZero || counted.negative);
}

/// The countries a product is sold to where no file of it is in force.
List<Json> soldWithout(Object? lines) => [
  for (final line in rowsOf(lines))
    if (line['flag'] != null) line,
];

/// The same in one line, each country once, or null where there is nothing to say.
String? soldWithoutLine(Strings strings, Object? lines) {
  final places = {for (final line in soldWithout(lines)) soldTo(strings, line['country'])};

  return places.isEmpty
      ? null
      : strings('legal.products.trade.listed', {'countries': together(strings, places.toList())});
}

/// What is on file for a country it is sold to, in the words of the file where there is one.
String _onFileThere(Strings strings, Json line) {
  final file = mapOf(line['file']);
  String said(String key, [Map<String, Object?> args = const {}]) =>
      strings('legal.products.trade.$key', args);

  return switch (line['flag']) {
    'no_file' => said('noFile'),
    'only_in_part' => said('onlyInPart', {'market': nameOf(strings, file['market'])}),
    _ => inLanguage(strings, file['reason'], file['reason_ar']) ?? said('notInForce'),
  };
}

/// What the sales of a list or a page are, and what of them is not known or not shown.
List<String> salesNotes(Strings strings, Formats formats, Object? of) {
  if (of is! Map) return const [];

  final sales = mapOf(of);
  final unread = rowsOf(sales['unread']);
  String day(String name) => formats.date('${sales[name]}');

  return [
    if (sales['withheld'] == null)
      strings('legal.products.trade.period', {'from': day('from'), 'to': day('to')}),
    if (sales['read_from'] != null)
      strings('legal.products.trade.readFrom', {'on': day('read_from')}),
    ?saidOf(strings, sales['withheld']),
    if (unread.isNotEmpty)
      strings('legal.products.trade.unread', {
        'companies': together(strings, [for (final company in unread) named(company['name'])]),
      }),
  ];
}

/// The same for the page of one product: why a figure is missing or an estimate, and what stands
/// beside no file.
List<String> tradeNotes(Strings strings, Formats formats, Json product) {
  final trade = mapOrNull(product['trade']);
  if (trade == null) return const [];

  final files = rowsOf(product['files']);
  final nowhere = [
    for (final line in rowsOf(trade['countries']))
      if (line['country'] == null && _wasSold(line)) Metric.from(line['quantity']),
  ];
  final shown = [
    for (final file in files)
      for (final figure in [mapOf(file['trade'])['sold'], mapOf(file['trade'])['stock']])
        if (figure != null) (nameOf(strings, file['market']) ?? '', Metric.from(figure)),
  ];
  String said(String key, [Map<String, Object?> args = const {}]) =>
      strings('legal.products.trade.$key', args);

  return {
    ...salesNotes(strings, formats, trade['sales']),
    for (final quantity in nowhere)
      said('noCountry', {
        'what': quantity.isAvailable ? quantitySaid(strings, formats, quantity) : said('some'),
      }),
    if (files.any(
      (file) => mapOf(file['trade'])['sold'] != null && mapOf(file['trade'])['country'] != null,
    ))
      said('wholeCountry'),
    if (saidOf(strings, mapOf(trade['stock'])['withheld']) case final why?)
      why
    else if (files.isNotEmpty)
      said('stockIs'),
    for (final note in figureNotes(shown, strings, basis: true))
      note.all
          ? note.text
          : said('noteOf', {
              'of': together(strings, note.labels.toSet().toList()),
              'text': note.text,
            }),
  }.toList();
}

/// What stands beside one file in a list of them.
List<String> besideTheFile(Strings strings, Formats formats, Json file) {
  final trade = mapOf(file['trade']);

  return [
    for (final (label, figure) in [('sold', trade['sold']), ('stock', trade['stock'])])
      if (figure != null)
        '${strings('legal.products.trade.$label')}: ${quantitySaid(strings, formats, Metric.from(figure))}',
  ];
}

/// What stands on a file about its sales and its stock. What this reader is not shown is named with
/// its reason.
List<Widget> tradeFacts(BuildContext context, Json file) {
  final trade = mapOrNull(file['trade']);
  if (trade == null) return const [];

  final strings = Strings.of(context);
  final formats = formatsOf(context);
  final sales = mapOf(trade['sales']);
  final (sold, stock) = (mapOrNull(trade['sold']), mapOrNull(trade['stock']));
  final there = [
    for (final place in rowsOf(trade['warehouses']))
      if (place['quantity'] != null) place,
  ];
  String said(String key, [Map<String, Object?> args = const {}]) =>
      strings('legal.products.trade.$key', args);
  Iterable<String> because(Json figure) =>
      figureNotes([('', Metric.from(figure))], strings, basis: true).map((note) => note.text);

  return [
    if (sold == null)
      Fact(
        said('soldHere'),
        strings('legal.shared.withheld'),
        note: saidOf(strings, sales['withheld']),
        quiet: true,
      )
    else
      Fact(
        said('soldHere'),
        quantitySaid(strings, formats, Metric.from(sold)),
        note: _lines([
          if (trade['country'] != null)
            said('inAll', {'country': soldTo(strings, trade['country'])}),
          ...because(sold),
          if (sales['read_from'] != null)
            said('readFrom', {'on': formats.date('${sales['read_from']}')}),
        ]),
      ),
    if (stock == null)
      Fact(
        said('stock'),
        strings('legal.shared.withheld'),
        note: saidOf(strings, trade['stock_withheld']),
        quiet: true,
      )
    else
      Fact(
        said('stock'),
        quantitySaid(strings, formats, Metric.from(stock)),
        note: _lines([
          ...because(stock),
          there.isEmpty
              ? said('ofCompany')
              : said('inWarehouses', {
                  'list': together(strings, [
                    for (final place in there)
                      said('inWarehouse', {
                        'what': quantitySaid(strings, formats, Metric.from(place['quantity'])),
                        'warehouse': named(place['name']),
                      }),
                  ]),
                }),
        ]),
      ),
  ];
}

String? _lines(List<String> words) => words.isEmpty ? null : words.join(' ');

/// That it is sold here although nothing in force lets it be, or nothing where there is nothing to
/// say.
Widget? soldHere(BuildContext context, Json file) {
  final strings = Strings.of(context);
  final trade = mapOf(file['trade']);
  if (trade['flag'] == null) return null;

  final here = nameOf(strings, file['market']) ?? '';
  final country = trade['country'] == null ? here : soldTo(strings, trade['country']);
  final which = trade['flag'] == 'only_in_part' ? 'soldBeside' : 'soldUnder';

  return NoteBox(
    tone: Urgency.warning,
    title: strings('legal.products.trade.$which', {'country': country}),
    lines: [
      strings('legal.products.trade.${which}Why', {'country': country, 'market': here}),
    ],
  );
}

/// The countries a product is sold to where no file of it is in force, each with what is on file
/// there.
///
/// It says what the records show. Whether a country asks for a registration is for its approved rules.
class SoldWithoutAFile extends StatelessWidget {
  const SoldWithoutAFile(this.lines, {super.key, required this.onFile, this.open});

  /// Every country it is sold to, `trade.countries` of a product.
  final Object? lines;

  /// Opens the file that is there and shows nothing in force.
  final void Function(Object? id) onFile;

  /// Opens a file for the country of a line, where this reader may.
  final Widget? Function(Json line)? open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final several = {for (final line in rowsOf(lines)) line['company_id']}.length > 1;

    return Panel(
      title: strings('legal.products.trade.flagged'),
      note: strings('legal.products.trade.flaggedNote'),
      rows: [
        for (final line in soldWithout(lines))
          RecordRow(
            title: soldTo(strings, line['country']),
            end: Text(
              quantitySaid(strings, formats, Metric.from(line['quantity'])),
              style: Theme.of(context).textTheme.bodyMedium,
            ),
            lines: [if (several) named(line['company'])],
            onTap: line['file'] == null ? null : () => onFile(mapOf(line['file'])['id']),
            children: [
              SaidText((text: _onFileThere(strings, line), tone: Urgency.warning)),
              if (line['file'] == null) ?open?.call(line),
            ],
          ),
      ],
    );
  }
}
