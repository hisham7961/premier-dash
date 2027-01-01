/// How the pages about competitors write an amount, a distance and a code, and the small parts they share:
/// a price as it was recorded, prices over time, and what may be said of an offer of ours and an item of theirs.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../data/strategy/rivals_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/cross_border.dart' show percentText;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' show InHue;
import '../../../widgets/figure_text.dart' show figureRun;
import '../../../widgets/metrics.dart' show TrendChart;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/asking.dart';
import '../parts/said.dart';
import '../parts/words.dart';

export '../parts/words.dart';

class RivalReader extends CenterReader {
  RivalReader({required super.auth, required super.filters, required super.subject})
    : repository = RivalsRepository(subject.desk);

  final RivalsRepository repository;

  bool get mayManage => may('strategy.manage_watchlists');
  bool get mayJudge => may('strategy.evaluate_sources');
  bool get mayPrepare => may('strategy.prepare');
}

/// `strategy.rivals.…` in the words of the reader.
String rivalSays(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.rivals.$key', args);

/// That a kind which was worked out is of before, in the words of the server. Null where a person said it.
Object? workedKindOfBefore(Json kind) =>
    kind['is_said_by_a_person'] == true ? null : kind['out_of_date'];

/// `{amount, currency, decimals}` in one piece that a sentence of either direction leaves as it is.
String? moneyOf(Object? money) => switch (mapOrNull(money)) {
  null => null,
  final said => switch (Decimal.tryParse('${said['amount']}')) {
    null => null,
    final amount => figureRun(
      const MoneyFormat().format(amount, decimals: (said['decimals'] as num?)?.toInt()),
      currency: said['currency'] as String?,
    ),
  },
};

/// The size of a distance without its sign: which way it goes is said in words.
String distanceOf(Object? percent) => percentText('$percent'.replaceFirst('-', '')) ?? '';

String wayOf(Object? percent) => switch (shareOf(percent) ?? 0) {
  0 => 'same',
  < 0 => 'below',
  _ => 'above',
};

/// The keys of one family of words, as a list or a form offers them.
List<(String, String, String?)> choicesOf(Strings strings, String family, List<String> keys) => [
  for (final key in keys) (key, strings('strategy.rivals.words.$family.$key'), null),
];

Signal signalOfRival(Object? state) => switch (state) {
  'suggested' => Signal.warning,
  'confirmed' => Signal.positive,
  _ => Signal.none,
};

/// What was seen, what does not fit, what is assumed and what is worked out ahead never look alike. The word
/// stands in each as well.
Signal signalOfNature(Object? nature) => switch (nature) {
  'observed_change' => Signal.info,
  'anomaly' => Signal.warning,
  'forecast' => Signal.positive,
  _ => Signal.none,
};

Signal signalOfWeight(Object? weight) => switch (weight) {
  'material' => Signal.warning,
  'notable' => Signal.info,
  _ => Signal.none,
};

/// A price of theirs as it was recorded, what it came to in the money of the company on that day, and
/// whatever limits it.
class RivalPrice extends StatelessWidget {
  const RivalPrice(this.price, {super.key, this.isPlain = false});

  /// As `RivalAnswer::price` gives it, or null where none was seen.
  final Json? price;

  /// Only the amounts, where the day and the terms stand beside it.
  final bool isPlain;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = Theme.of(context).textTheme.bodySmall;
    final price = this.price;
    if (price == null) return ProseText(rivalSays(context, 'price.none'), style: small);
    final base = mapOrNull(price['base']);
    final age = shareOf(price['rate_age_days']) ?? 0;
    final isConverted = base != null && base['currency'] != mapOf(price['amount'])['currency'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: 1,
      children: [
        Text(
          moneyOf(price['amount']) ?? strings('strategy.parts.notKnown'),
          style: Theme.of(context).textTheme.titleSmall,
        ),
        for (final line in [
          if (isConverted) rivalSays(context, 'price.worth', {'amount': moneyOf(base)}),
          if (isConverted && age > 0)
            rivalSays(context, 'price.rateAge', {'n': countOf(context, age)}),
          if (base == null) rivalSays(context, 'price.noRate'),
          if (!isPlain) ...[
            if (dayOf(context, price['seen_on']) case final day?)
              rivalSays(context, 'price.seen', {'day': day}),
            if (dayOf(context, price['valid_until']) case final day?)
              rivalSays(context, 'price.until', {'day': day}),
            [
              for (final terms in [price['tax'], price['shipping']])
                if (mapOf(terms)['value'] != 'unknown') ?codedOf(strings, terms),
            ].join('. '),
          ],
          ...sentencesOf(strings, price['doubts']),
        ])
          if (line.isNotEmpty) ProseText(line, style: small),
      ],
    );
  }
}

/// A reading of a price: the day it was seen and what it came to.
typedef PriceReading = ({String day, Json money});

/// Prices of one item over time, the last reading of each month. A month in which nobody looked is a gap in
/// the line: nothing is drawn that was not read. Every reading stands under it on the page that uses this.
class PriceLine extends StatelessWidget {
  const PriceLine({super.key, required this.title, required this.readings, this.method = const []});

  final String title;

  /// Days ascending, all in one currency.
  final List<PriceReading> readings;

  /// How the values were made comparable.
  final List<String> method;

  @override
  Widget build(BuildContext context) {
    final small = Theme.of(context).textTheme.bodySmall;
    final points = byMonth(readings);
    String amountOf(PriceReading one) => moneyOf(one.money) ?? '';
    // Only for their order. What is written is the amount itself.
    num worth(PriceReading one) => shareOf(one.money['amount']) ?? 0;
    int order(PriceReading a, PriceReading b) => worth(a).compareTo(worth(b));
    final byPrice = [...readings]..sort(order);
    // A price that never moved is one amount and two days: columns of one height would say it again.
    final isLevel = amountOf(byPrice.first) == amountOf(byPrice.last);

    return PartsBelow(spacing: 6, [
      Text(isolated(title), style: Theme.of(context).textTheme.titleSmall),
      // One month is a reading and no line.
      if (points.length < 2)
        ProseText(rivalSays(context, 'chart.tooShort'), style: small)
      else ...[
        ProseText(
          rivalSays(context, isLevel ? 'phone.level' : 'phone.line', {
            'first': amountOf(readings.first),
            'from': dayOf(context, readings.first.day),
            'last': amountOf(readings.last),
            'to': dayOf(context, readings.last.day),
            'low': amountOf(byPrice.first),
            'high': amountOf(byPrice.last),
          }),
        ),
        if (!isLevel)
          ExcludeSemantics(
            child: InHue(
              (hues) => hues.sky,
              child: TrendChart(
                points: points,
                currency: readings.first.money['currency'] as String?,
                decimals: (readings.first.money['decimals'] as num?)?.toInt(),
                grain: 'month',
              ),
            ),
          ),
        for (final line in [if (!isLevel) rivalSays(context, 'chart.byMonth'), ...method])
          ProseText(line, style: small),
      ],
    ]);
  }
}

/// The last reading of each month from the first to the last, `{bucket, value}`. A month without one has none.
List<Json> byMonth(List<PriceReading> readings) {
  if (readings.isEmpty) return const [];
  final last = {for (final one in readings) '${one.day.substring(0, 7)}-01': one.money['amount']};
  final months = last.keys.toList()..sort();
  final points = <Json>[];
  for (
    var at = DateTime.parse(months.first);
    !at.isAfter(DateTime.parse(months.last));
    at = DateTime(at.year, at.month + 1)
  ) {
    final bucket = isoDay(at);
    points.add({'bucket': bucket, 'value': last[bucket]});
  }

  return points;
}

/// The readings of one kind of price for a line: as they were recorded where all are in one currency, and
/// otherwise as they were worth on their days. Null where no currency holds them all. One that is doubted is
/// in the list of readings and not in the line.
({bool isConverted, List<PriceReading> readings})? historyOf(
  Object? prices, [
  String kind = 'list',
]) {
  final some = [
    for (final price in rowsOf(prices))
      if (price['kind'] == kind && listOf(price['doubts']).isEmpty) price,
  ];
  for (final (field, isConverted) in const [('amount', false), ('base', true)]) {
    final currencies = {for (final price in some) ?mapOrNull(price[field])?['currency']};
    if (currencies.length != 1) continue;

    return (
      isConverted: isConverted,
      readings: [
        for (final price in some)
          if (mapOrNull(price[field]) case final money?) (day: '${price['seen_on']}', money: money),
      ],
    );
  }

  return null;
}

/// Where a price holds and who asks it.
String whereOf(Strings strings, Json price) => switch (beside(strings, [
  countryName(strings, price['place']),
  if (price['seller'] case final String seller) isolated(seller),
])) {
  '' => strings('strategy.rivals.item.noPlace'),
  final where => where,
};

/// An offer of ours and an item of theirs: whether they are the same, what speaks for and against it, and who
/// looked at it. A person decides, and what they said is not taken back by the reckoning.
class MatchTile extends StatelessWidget {
  const MatchTile(
    this.one, {
    super.key,
    required this.reader,
    this.isOpened = true,
    this.isAsked = false,
    this.isInPanel = false,
  });

  /// It lies in a piece that has an edge of its own already.
  final bool isInPanel;

  /// It is the question its page asks, and the likely answer is pressed first.
  final bool isAsked;

  final Json one;
  final RivalReader reader;

  /// It leads to the item. On the page of that item it does not.
  final bool isOpened;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => rivalSays(context, 'match.$key', args);
    final item = mapOf(one['item']);
    final (state, verdict) = (mapOf(one['state'])['value'], mapOf(one['verdict'])['value']);
    final looksAgain = sentenceOf(strings, one['look_again']);
    final isDisputed = one['is_disputed'] == true;

    PageAct say(String to) => PageAct(t(to), (_) async {
      await reader.repository.judge(offer: one['offer_key'], item: item['id'], verdict: to);

      return null;
    });
    final waits = state == 'suggested';
    final holds = state == 'confirmed' && looksAgain == null;
    final acts = <(String, PageAct)>[
      for (final to in const ['exact', 'substitute'])
        if (!(holds && verdict == to)) (to, say(to)),
      if (state != 'refused')
        (
          'refused',
          actAsking(
            t('refuse'),
            title: t('refuseTitle'),
            about: t('pair', {
              'ours': isolated('${one['offer_name'] ?? ''}'),
              'theirs': isolated('${item['name'] ?? ''}'),
            }),
            body: t('refuseNote'),
            danger: true,
            asks: (_) => [reasonAsked(strings)],
            send: (said) async => reader.repository.judge(
              offer: one['offer_key'],
              item: item['id'],
              verdict: 'refused',
              because: '${said['because']}',
            ),
          ),
        ),
    ];
    final first = acts.where((act) => waits && act.$1 == verdict).firstOrNull;

    return RowTile(
      isAtEdge: isAsked || isInPanel,
      title: t('pair', {
        'ours': isolated('${one['offer_name'] ?? ''}'),
        'theirs': isolated('${item['name'] ?? ''}'),
      }),
      chips: [
        codedChip(context, one['verdict'], (_) => Signal.none),
        codedChip(
          context,
          one['state'],
          (state) => looksAgain != null ? Signal.warning : signalOfRival(state),
        ),
        if (isDisputed) const StandingChip('conflicting'),
      ],
      lines: [
        looksAgain,
        if (isOpened) t('of', {'who': isolated('${item['party'] ?? ''}')}),
        sentencesOf(strings, one['basis']).join(' '),
        if (sentencesOf(strings, one['against']) case final against when against.isNotEmpty)
          t('against', {'why': against.join(' ')}),
        if (one['decided_by'] case final String name)
          t('decided', {'name': isolated(name), 'day': dayOf(context, one['decided_at'])}),
        // What was decided of one who turned out to be the same, where that was another answer.
        for (final other in rowsOf(one['also_said']))
          t('alsoSaid', {
            'what': codedOf(strings, other),
            'name': isolated('${other['by'] ?? t('somebody')}'),
            'day': dayOf(context, other['at']) ?? strings('strategy.parts.notKnown'),
            'why': other['because'] == null ? '' : isolated('${other['because']}'),
          }).trim(),
      ],
      onTap: isOpened
          ? reader.tap(
              context,
              '/strategy/competitors/${item['party_id']}?tab=items&item=${item['id']}',
            )
          : null,
      children: [
        if (one['decided_because'] case final String why) QuoteText(why),
        if (waits)
          if (mapOrNull(one['confidence']) case final sure?)
            // Why two answers stand against each other is what somebody has to know before saying which holds.
            ConfidenceNote(isDisputed ? sure : {...sure, 'because': const <Object?>[]}),
        if (reader.mayJudge)
          ActBar(
            firm: isAsked,
            first: first?.$2,
            others: [
              for (final act in acts)
                if (act != first) act.$2,
            ],
          ),
      ],
    );
  }
}
