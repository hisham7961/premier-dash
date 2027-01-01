/// Where one product is sold and what stands on file there: a place a line, all of them on one scale.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/legal_products.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show LeadCount, SmallWords;
import 'law_pieces.dart' show IfAny;
import 'product_pieces.dart';
import 'product_trade.dart';

/// The product by its name, how many countries buy it with no file in force, and every place it has a file in or is
/// sold to. The bar is what was sold there: teal under a file in force, coral without one.
class SellsWhere extends StatelessWidget {
  const SellsWhere(
    this.product, {
    super.key,
    required this.onFile,
    this.open,
    this.opener,
    this.grip,
  });

  final Json product;
  final void Function(Object? id) onFile;

  /// Opens a file for the country of a line that has none, where this reader may.
  final Widget Function(Json line)? open;

  /// Opens one for any market.
  final Widget? opener;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final files = rowsOf(product['files']);
    final countries = rowsOf(mapOf(product['trade'])['countries']);
    final flagged = soldWithout(countries);
    // What went to customers whose country nobody knows is told under the figures and is no country.
    final places = {for (final line in countries) ?mapOf(line['country'])['code']}.length;
    final inForce = files.where((file) => mapOf(file['status'])['permits_marketing'] == true);
    final bare = [
      for (final line in flagged)
        if (line['file'] == null) line,
    ];
    final amounts = [
      for (final file in files) _amount(mapOf(file['trade'])['sold']),
      for (final line in bare) _amount(line['quantity']),
    ];
    final scale = amounts.nonNulls.fold(0.0, math.max);
    final sellers = {for (final file in files) file['legal_entity_id']};
    final companies = {for (final line in countries) line['company_id']};

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                Semantics(
                  header: true,
                  child: NameText(
                    isolated('${product['name']}'),
                    style: context.type.headlineSmall,
                  ),
                ),
                SmallWords([
                  if (product['reference'] != null)
                    strings('legal.products.one.code', {'code': named(product['reference'])}),
                  together(strings, [named(product['brand']), named(product['category'])]),
                ]),
              ],
            ),
            Text(
              strings(
                flagged.isEmpty ? 'legal.products.one.markets' : 'legal.products.trade.flagged',
              ),
              style: context.type.titleSmall,
            ),
            if (files.isEmpty && flagged.isEmpty)
              ProseText(strings('legal.products.one.marketsNone'), style: context.type.titleMedium)
            else
              Wrap(
                spacing: Space.six,
                runSpacing: Space.two,
                crossAxisAlignment: WrapCrossAlignment.end,
                children: [
                  LeadCount(flagged.isEmpty ? files.length : flagged.length),
                  BesideAnswers([
                    if (places > 0)
                      (
                        words: strings('legal.products.one.soldIn'),
                        figure: formats.count(places),
                        news: News.calm,
                      ),
                    (
                      words: strings('legal.products.one.inForce'),
                      figure: formats.count(inForce.length),
                      news: News.calm,
                    ),
                  ]),
                ],
              ),
            if (files.isEmpty && flagged.isNotEmpty)
              ProseText(strings('legal.products.one.marketsNone'), style: context.type.bodyMedium),
            // One company holds all of them: its name stands once over them.
            if (sellers.length == 1 && files.length > 1)
              SmallWords([
                strings('legal.products.one.entityOfAll', {
                  'name': named(files.first['legal_entity']),
                }),
              ]),
            for (final line in bare)
              _Place(
                name: soldTo(strings, line['country']),
                sold: line['quantity'],
                scale: scale,
                isCovered: false,
                about: [if (companies.length > 1) named(line['company'])],
                news: [NewsMark(onFileThere(strings, line), news: News.watch)],
                act: open?.call(line),
              ),
            for (final file in files)
              _ofFile(
                context,
                file,
                flagged
                    .where((line) => '${mapOf(line['file'])['id']}' == '${file['id']}')
                    .firstOrNull,
                scale: scale,
                saysWhose: sellers.length > 1 || files.length == 1,
              ),
            SoldRestsOn(product),
            AboveGrip(grip, child: opener),
          ],
        ),
      ),
    );
  }

  static double? _amount(Object? quantity) =>
      quantity == null ? null : double.tryParse('${Metric.from(quantity).decimal}');

  Widget _ofFile(
    BuildContext context,
    Json file,
    Json? flag, {
    required double scale,
    required bool saysWhose,
  }) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final standing = mapOf(file['status'])['status'];
    final signal = standingSignal(standing);
    final trade = mapOf(file['trade']);
    final next = mapOrNull(file['next_expiry']);
    final role = strings('legal.products.role.${file['role']}');
    final left = next == null ? null : (next['days'] as num?)?.toInt() ?? 0;
    final word = strings('legal.products.state.$standing');

    return _Place(
      name: nameOf(strings, file['market']) ?? '',
      state: signal == Signal.positive ? null : NewsMark(word, news: newsOfSignal(signal)),
      sold: trade['sold'],
      scale: scale,
      isCovered: flag == null && mapOf(file['status'])['permits_marketing'] == true,
      about: [
        if (signal == Signal.positive) word,
        saysWhose
            ? strings('legal.products.file.as', {
                'role': role,
                'entity': named(file['legal_entity']),
              })
            : signal == Signal.positive
            ? amidLine(role)
            : role,
        if (trade['stock'] case final stock?)
          '${amidLine(strings('legal.products.trade.stock'))}: '
              '${quantitySaid(strings, formats, Metric.from(stock))}',
      ],
      news: [
        if (flag != null) NewsMark(onFileThere(strings, flag), news: News.watch),
        if (next != null)
          NewsMark(
            strings('legal.products.one.${left! < 0 ? 'ranOut' : 'runsOutNext'}', {
              'what': paperName(strings, next),
              'when': timeLeft(strings, left).text,
            }),
            news: left < 0
                ? News.critical
                : left <= 90
                ? News.watch
                : News.calm,
          ),
      ],
      onOpen: () => onFile(file['id']),
    );
  }
}

class _Place extends StatelessWidget {
  const _Place({
    required this.name,
    this.state,
    required this.sold,
    required this.scale,
    required this.isCovered,
    this.about = const [],
    this.news = const [],
    this.act,
    this.onOpen,
  });

  final String name;
  final NewsMark? state;
  final Object? sold;
  final double scale;
  final bool isCovered;
  final List<String> about;
  final List<Widget> news;
  final Widget? act;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final amount = SellsWhere._amount(sold);

    return EntryRow(
      name: name,
      state: state,
      about: together(strings, about).ifAny,
      goesOn: onOpen != null,
      onTap: onOpen,
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.two,
        children: [
          if (sold != null)
            Text(
              '${strings('legal.products.trade.sold')}: '
              '${quantitySaid(strings, formatsOf(context), Metric.from(sold))}',
              style: context.type.bodyMedium,
            ),
          if (amount != null && scale > 0)
            InHue(
              (hues) => isCovered ? hues.teal : hues.coral,
              child: Bullet(value: amount, of: scale),
            ),
          ...news,
          ?act,
        ],
      ),
    );
  }
}

/// What the figures of the piece rest on, under it.
class SoldRestsOn extends StatelessWidget {
  const SoldRestsOn(this.product, {super.key});

  final Json product;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final countries = mapOf(product['trade'])['countries'];

    return SmallWords([
      if (soldWithout(countries).isNotEmpty) strings('legal.products.trade.flaggedNote'),
      ...tradeNotes(strings, formatsOf(context), product),
    ]);
  }
}
