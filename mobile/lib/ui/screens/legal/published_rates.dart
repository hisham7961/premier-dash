/// The exchange rates an authority of a place publishes: each list as it was printed, the text it was
/// read from, and who decided on it. And the rate a figure was brought in at, in words.
///
/// Nothing is worked out from a list before somebody approved it. One that was wrong is taken back
/// with a reason and stays readable, because figures were worked out from it. The rates of the books
/// are another thing and are not listed here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../data/places_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show plainDecimal;
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart';
import 'common_asks.dart';
import 'compliance_pieces.dart' show FirstFew, FootButton, RowTile, RowsCard;
import 'paper_pieces.dart';
import 'place_parts.dart';
import 'source_pieces.dart';
import 'source_screen.dart';

/// "0.3075 KWD for 1 USD, published 1 July": a rate of the books, or one the authority publishes,
/// which says so and may be printed for a hundred of a currency.
String rateInWords(Strings strings, Formats formats, Json rate) =>
    strings('legal.taxWork.working.${rate['units'] == null ? 'rateOf' : 'rateOfAuthority'}', {
      'rate': named(plainDecimal(rate['rate'])),
      'currency': named(rate['currency']),
      if (rate['units'] != null) 'units': named(plainDecimal(rate['units'])),
      'per': named(rate['per']),
      'on': isolated(formats.date('${rate['published_on']}')),
    });

/// How a figure came into the currency of what it is compared with, and at which rate where one rate
/// was taken for all of it. Null where nothing was converted.
String? broughtIn(Strings strings, Formats formats, Json converted) {
  final how = saidOf(strings, converted);
  final rates = rowsOf(converted['rates']);
  if (how == null) return null;

  return [
    how,
    if (rates.isNotEmpty)
      strings('legal.threshold.atRate', {
        'rate': [for (final rate in rates) rateInWords(strings, formats, rate)].join('; '),
      }),
  ].join(' ');
}

class PublishedRates extends StatefulWidget {
  const PublishedRates({super.key, required this.desk, required this.place});

  final Desk desk;
  final int place;

  @override
  State<PublishedRates> createState() => _PublishedRatesState();
}

class _PublishedRatesState extends State<PublishedRates> {
  late final _places = PlacesRepository(widget.desk.auth.api);

  /// How many pages of lists somebody has asked for.
  int _pages = 1;

  /// How often something changed from here, so that the lists are read again.
  int _changed = 0;

  Future<Json> _load() async {
    final answers = [
      for (var page = 1; page <= _pages; page++) await _places.rates(widget.place, page: page),
    ];

    return {
      ...answers.last,
      'data': [for (final answer in answers) ...rowsOf(answer['data'])],
    };
  }

  Future<void> _done(Object answer) async {
    if (answer is String) sayDone(context, answer);
    if (mounted) setState(() => _changed++);
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    key: ValueKey((widget.place, _pages, _changed)),
    title: Strings.of(context)('legal.place.rates.title'),
    load: _load,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final lists = rowsOf(answer['data']);
      // With nothing to read and nobody to write it, there is nothing here to know.
      if (lists.isEmpty && !widget.desk.keepsSources) return const SizedBox.shrink();

      return PartOfPlace(
        name: strings('legal.place.rates.title'),
        stands: lists.isEmpty ? strings('legal.place.nothingHeld') : _nameOf(strings, lists.first),
        isOpen: lists.any((list) => mapOf(list['state'])['code'] == 'proposed'),
        child: RowsCard(
          title: null,
          note: strings('legal.place.rates.subtitle'),
          empty: strings('legal.place.rates.none'),
          rows: [for (final list in lists) _list(context, strings, list)],
          foot: [
            if (_pages < ((mapOf(answer['meta'])['pages'] as num?)?.toInt() ?? 1))
              FootButton(strings('app.more'), () => setState(() => _pages++)),
            if (widget.desk.keepsSources) ActRow([_record(context, strings)], done: _done),
          ],
        ),
      );
    },
  );

  static String _nameOf(Strings strings, Json list) {
    final text = mapOf(list['text']);

    return [
      named(nameOf(strings, text) ?? ''),
      if ('${text['version'] ?? ''}'.isNotEmpty) named(text['version']),
    ].join(' ');
  }

  Widget _list(BuildContext context, Strings strings, Json list) {
    final small = Theme.of(context).textTheme.bodySmall;
    final colors = PremierColors.of(context);
    final state = mapOf(list['state']);
    final text = mapOf(list['text']);
    final rates = rowsOf(list['rates']);
    final waits = state['code'] == 'proposed';
    final where = '${list['source_locator'] ?? ''}';
    final acts = [
      if (waits && widget.desk.keepsSources) _correct(context, strings, list),
      if (waits && widget.desk.decidesOnTexts) ...[
        _decide(context, strings, list, 'refuse', reason: true),
        _decide(context, strings, list, 'approve', primary: true),
      ],
      if (state['code'] == 'approved' && widget.desk.decidesOnTexts)
        _decide(context, strings, list, 'withdraw', reason: true, danger: true),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FirstFew(
          count: rates.length,
          most: 5,
          builder: (context, shown, more) => RowTile(
            title: _nameOf(strings, list),
            chips: [
              StatusChip(
                saidOf(strings, state) ?? '',
                tone: switch (state['code']) {
                  'approved' => colors.positive,
                  'proposed' => colors.warning,
                  _ => null,
                },
              ),
            ],
            lines: [
              if (where.isNotEmpty) strings('legal.place.rates.at', {'where': named(where)}),
              ..._whoDecided(context, strings, list),
            ],
            children: [
              for (final rate in rates.take(shown))
                ProseText(saidOf(strings, rate['said']) ?? '', style: small),
              ...more,
              // What stands between a waiting list and its approval, before anybody tries.
              if (waits && text['is_accepted'] != true)
                ProseText(
                  strings('legal.place.rates.notAccepted'),
                  style: small?.copyWith(color: colors.negative),
                )
              else if (waits && text['was_compared'] != true)
                ProseText(
                  strings('legal.place.rates.notCompared'),
                  style: small?.copyWith(color: colors.negative),
                ),
              LinkText(
                strings('legal.place.rates.openText'),
                onTap: widget.desk.intoRecord(
                  'legal.source',
                  text['source_id'],
                  () => openPage<void>(
                    context,
                    SourceScreen(desk: widget.desk, id: idOf(text['source_id'])),
                  ),
                ),
              ),
            ],
          ),
        ),
        if (acts.isNotEmpty) UnderRow(child: ActRow(acts, done: _done)),
      ],
    );
  }

  /// Who did what with a list, and when, in the order it happened.
  List<String> _whoDecided(BuildContext context, Strings strings, Json list) {
    final formats = formatsOf(context);
    final request = mapOf(list['request']);
    String? by(String key, Object? who, Object? when) => when == null
        ? null
        : strings('legal.place.rates.$key', {
            'name': who == null ? strings('legal.drafting.somebody') : named(who),
            'when': isolated(formats.dateTime('$when')),
          });

    return [
      by('recordedBy', list['recorded_by'], list['recorded_at']),
      by('askedBy', request['asked_by'], request['asked_at']),
      by(
        mapOf(list['state'])['code'] == 'refused' ? 'refusedBy' : 'approvedBy',
        list['decided_by'],
        list['decided_at'],
      ),
      list['decision_note'] as String?,
      by('withdrawnBy', list['withdrawn_by'], list['withdrawn_at']),
      list['withdrawn_because'] as String?,
    ].nonNulls.toList();
  }

  // ─── Recording one, and deciding on it ───

  RecordAct _record(BuildContext context, Strings strings) => RecordAct.asking(
    strings('legal.place.rates.record'),
    () => _form(
      context,
      strings,
      title: strings('legal.place.rates.record'),
      body: strings('legal.place.rates.recordBody'),
      action: strings('legal.place.rates.record'),
      send: (body) => _places
          .recordRates(widget.place, body)
          .then((_) => strings('legal.place.rates.recorded')),
    ),
  );

  RecordAct _correct(BuildContext context, Strings strings, Json list) {
    final text = mapOf(list['text']);

    return RecordAct.asking(
      strings('legal.source.correct'),
      () => _form(
        context,
        strings,
        title: strings('legal.source.correctOf', {'name': _nameOf(strings, list)}),
        action: strings('app.save'),
        held: {
          'legal_source_version_id': ('${text['source_version_id']}', _nameOf(strings, list), null),
          'source_locator': list['source_locator'],
          'rates': [
            for (final rate in rowsOf(list['rates'])) {for (final name in _boxes) name: rate[name]},
          ],
        },
        send: (body) =>
            _places.correctRates(widget.place, idOf(list['id']), body).then((_) => true),
      ),
      quiet: true,
    );
  }

  RecordAct _decide(
    BuildContext context,
    Strings strings,
    Json list,
    String act, {
    bool reason = false,
    bool primary = false,
    bool danger = false,
  }) => RecordAct.asking(
    strings('legal.place.rates.$act'),
    () => AskSheet(
      title: strings('legal.place.rates.${act}Of', {'name': _nameOf(strings, list)}),
      body: act == 'refuse' ? null : strings('legal.place.rates.${act}Body'),
      action: strings('legal.place.rates.$act'),
      danger: danger,
      asks: (_) => [
        reason
            ? FormAsk.words('reason', strings('legal.place.rates.why'), required: true, lines: 3)
            : FormAsk.words('note', strings('legal.place.rates.note'), lines: 3),
      ],
      send: (body) =>
          _places.decideRates(widget.place, idOf(list['id']), act, body).then((_) => true),
    ),
    primary: primary,
    quiet: !primary,
  );

  static const _boxes = [
    'of_amount',
    'of_currency',
    'in_amount',
    'in_currency',
    'holds_from',
    'holds_to',
  ];

  Widget _form(
    BuildContext context,
    Strings strings, {
    required String title,
    required String action,
    required Future<Object?> Function(Json body) send,
    String? body,
    Json held = const {},
  }) {
    final asking = Asking(context, widget.desk.auth);
    String w(String key) => strings('legal.place.rates.$key');

    return AskSheet(
      title: title,
      body: body,
      action: action,
      held: held,
      asks: (_) => [
        asking.acceptedText('legal_source_version_id', label: w('text')),
        FormAsk.words('source_locator', strings('legal.place.whereInText'), hint: w('whereHint')),
        linesAsk(
          'rates',
          w('asPrinted'),
          add: w('addOne'),
          required: true,
          asks: (_) => [
            FormAsk.words('of_amount', w('amount'), number: true, required: true),
            FormAsk.words('of_currency', w('currency'), required: true),
            FormAsk.words('in_amount', w('isWorth'), number: true, required: true),
            FormAsk.words('in_currency', w('inCurrency'), required: true),
            FormAsk.day('holds_from', w('from'), required: true),
            FormAsk.day('holds_to', w('to'), hint: w('toHint')),
          ],
          said: (rate) => (
            '${isolated('${figureTyped(rate['of_amount'])} ${_code(rate['of_currency'])}')} = '
                '${isolated('${figureTyped(rate['in_amount'])} ${_code(rate['in_currency'])}')}',
            asking.formats.range(rate['holds_from'] as String?, _last(rate) as String?),
          ),
        ),
      ],
      // Printed for one day, it holds for that day.
      send: (body) => send({
        ...body,
        'rates': [
          for (final rate in rowsOf(body['rates']))
            {
              ...rate,
              for (final name in const ['of_amount', 'in_amount']) name: figureTyped(rate[name]),
              for (final name in const ['of_currency', 'in_currency']) name: _code(rate[name]),
              'holds_to': _last(rate),
            },
        ],
      }),
    );
  }

  static String _code(Object? typed) => '${typed ?? ''}'.trim().toUpperCase();

  static Object? _last(Json rate) =>
      '${rate['holds_to'] ?? ''}'.isEmpty ? rate['holds_from'] : rate['holds_to'];
}
