/// The places that tax one profit: which part of it each of them taxes by an approved rule, and what
/// somebody recorded for that or has still to record.
///
/// No figure here is read off the books. Which sales or wages a law counts in a place is the law's to
/// say, so a person records them, and nought is recorded too.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'filing_acts.dart' show Filings;
import 'market_pieces.dart' show quantityOf;
import 'paper_pieces.dart';

class PlacesOfProfit extends StatelessWidget {
  const PlacesOfProfit(
    this.places, {
    super.key,
    required this.measures,
    required this.desk,
    required this.of,
    required this.currency,
    required this.mayRecord,
  });

  final List<Json> places;

  /// What can be recorded for one, each with its name and with what has to be given for it.
  final List<Json> measures;
  final Desk desk;

  /// The books and the period a figure is recorded for, as the request names them.
  final Json of;
  final String currency;
  final bool mayRecord;

  static String _word(Strings strings, String key, [Json? args]) =>
      strings('legal.filing.adjustments.$key', args);

  Json _measure(Object? code) =>
      measures.where((one) => one['code'] == code).firstOrNull ?? const {};

  static String _placeName(Strings strings, Json place) =>
      isolated(inLanguage(strings, place['name'], place['name_ar']) ?? '');

  static String _called(Strings strings, Json measure) =>
      inLanguage(strings, measure['en'], measure['ar']) ?? '';

  /// The first place whose part of the profit nobody can work out yet, with the figure its rule asks for where one is missing.
  ({String name, String why, RecordAct? act})? first(Strings strings) {
    final place = places.where((one) => one['is_open'] == true).firstOrNull;
    if (place == null) return null;
    final missing = rowsOf(place['figures']).where((one) => one['id'] == null).firstOrNull;
    final said =
        inLanguage(strings, place['why'], place['why_ar']) ?? _word(strings, 'places.unsettledWhy');
    if (missing == null) return (name: _placeName(strings, place), why: said, act: null);

    return (
      name: _placeName(strings, place),
      why:
          '${isolated(_called(strings, _measure(missing['measure'])))}\n'
          '${_word(strings, 'places.missing')}',
      act: mayRecord ? _asksFor(strings, place, missing) : null,
    );
  }

  /// Records what the rule of a place asks for.
  RecordAct _asksFor(Strings strings, Json place, Json figure) {
    final measure = _measure(figure['measure']);

    return RecordAct.asking(
      _word(strings, 'record'),
      () => _form(
        strings,
        place,
        title: _word(strings, 'places.recordOf', {
          'place': _placeName(strings, place),
          'what': isolated(_called(strings, measure)),
        }),
        measure: measure,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: _word(strings, 'places.title'),
      about: _word(strings, 'places.body'),
      children: [for (final place in places) _place(context, strings, place)],
    );
  }

  Widget _place(BuildContext context, Strings strings, Json place) {
    final small = context.type.bodySmall;
    final rule = mapOrNull(place['rule']);
    final open = place['is_open'] == true;
    final figures = rowsOf(place['figures']);
    final also = rowsOf(place['also']);
    final others = [
      for (final measure in measures)
        if (!figures.any((figure) => figure['measure'] == measure['code'])) measure,
    ];
    String? words(Json? of) => of == null ? null : inLanguage(strings, of['en'], of['ar']);

    final name = _placeName(strings, place);
    final state = open ? NewsMark(_word(strings, 'places.open'), news: News.watch) : null;
    final about = rule == null
        ? inLanguage(strings, place['why'], place['why_ar'])
        : _word(strings, 'under', {
            'rule': named(inLanguage(strings, rule['title'], rule['title_ar'])),
          });
    final within = [
      if (words(mapOrNull(rule?['says'])) case final says?) ProseText(says, style: small),
      if (words(mapOrNull(rule?['counts'])) case final what?)
        ProseText(_word(strings, 'places.counted', {'what': isolated(what)}), style: small),
      // What the law of the home country makes of a profit that is taxed here too.
      for (final one in also)
        if (words(one) case final said?)
          one['is_open'] == true ? NewsMark(said, news: News.watch) : ProseText(said, style: small),
      for (final figure in figures) _figure(context, strings, place, figure),
      if (mayRecord && others.isNotEmpty)
        ActRow([
          RecordAct.asking(
            _word(strings, 'places.record'),
            () => _form(
              strings,
              place,
              title: _word(strings, 'places.recordFor', {'place': name}),
              offered: others,
            ),
            quiet: true,
          ),
        ], done: (_) => SectionedPage.refresh(context)),
    ];

    return within.isEmpty
        ? EntryRow(name: name, about: about, state: state)
        : FoldRow(
            name: name,
            about: about,
            state: state,
            // Whatever its rule asks for or the law at home adds is what the reader came for.
            isOpen: open && (figures.isNotEmpty || also.isNotEmpty),
            within: (_) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: within,
            ),
          );
  }

  /// One thing the rule asks for, or that somebody recorded besides: its share of the whole as a bar.
  Widget _figure(BuildContext context, Strings strings, Json place, Json figure) {
    final small = context.type.bodySmall;
    final formats = formatsOf(context);
    final measure = _measure(figure['measure']);
    final about = {
      'place': _placeName(strings, place),
      'what': isolated(_called(strings, measure)),
    };
    final own = figure['currency'] as String?;
    // Money keeps every decimal it came with; a number of people or things only those it needs.
    String written(Object? value) =>
        isolated(switch (own == null ? null : Decimal.tryParse('$value')) {
          final amount? => '${const MoneyFormat().format(amount)} $own',
          null => [quantityOf(formats, value), ?own].join(' '),
        });
    final label = Text(_called(strings, measure), style: context.type.titleSmall);
    Widget pieces(List<Widget> children) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: children,
    );

    if (figure['id'] == null) {
      return pieces([
        FigureRow(
          start: label,
          end: NewsMark(_word(strings, 'open'), news: News.watch),
        ),
        const _Part(),
        ProseText(_word(strings, 'places.missing'), style: small),
        if (mayRecord)
          ActRow([_asksFor(strings, place, figure)], done: (_) => SectionedPage.refresh(context)),
      ]);
    }

    final (here, all) = (
      double.tryParse('${figure['here']}'),
      double.tryParse('${figure['everywhere']}'),
    );

    return pieces([
      FigureRow(
        start: label,
        end: own == null ? Text(written(figure['here'])) : MoneyText(figure['here'], currency: own),
      ),
      if (here != null && all != null && all > 0) _Part(here / all),
      if (figure['everywhere'] != null)
        ProseText(
          _word(strings, 'places.ofAll', {'all': written(figure['everywhere'])}),
          style: small,
        ),
      if (figure['basis'] case final basis?) QuoteText('$basis'),
      ProseText(
        _word(strings, 'by', {
          'name': named(figure['recorded_by']),
          'date': isolated(formats.date('${figure['recorded_at'] ?? ''}')),
        }),
        style: small,
      ),
      if (mayRecord)
        ActRow([
          RecordAct.asking(
            _word(strings, 'places.correct'),
            () => _form(
              strings,
              place,
              title: _word(strings, 'places.correctOf', about),
              measure: measure,
              instead: figure,
            ),
            quiet: true,
          ),
          RecordAct.asking(
            _word(strings, 'takeOut'),
            () => FormSheet(
              title: _word(strings, 'places.takeOutOf', about),
              action: _word(strings, 'takeOut'),
              body: _word(strings, 'places.takeOutBody'),
              danger: true,
              asks: (_) => [_why(strings)],
              send: (answers) =>
                  desk.filings.takeOutOfAPlace(idOf(figure['id']), '${answers['reason']}'.trim()),
            ),
            quiet: true,
          ),
        ], done: (_) => SectionedPage.refresh(context)),
    ]);
  }

  static FormAsk _why(Strings strings) => FormAsk.words(
    'reason',
    _word(strings, 'why'),
    hint: _word(strings, 'whyHint'),
    required: true,
  );

  /// The form of one figure: of what is named, or of whatever of [offered] is chosen in it.
  Widget _form(
    Strings strings,
    Json place, {
    required String title,
    Json? measure,
    List<Json> offered = const [],
    Json? instead,
  }) {
    Json chosen(Json answers) => measure ?? _measure(answers['measure']);
    String label(String words) => measure == null || measure['is_a_number'] == true
        ? words
        : '$words (${isolated(currency)})';

    return FormSheet(
      title: title,
      action: instead == null ? _word(strings, 'record') : strings('app.save'),
      body: instead == null ? null : _word(strings, 'places.correctBody'),
      held: {
        if (instead != null) ...{
          'here': instead['here'],
          'everywhere': ?instead['everywhere'],
          'basis': instead['basis'],
        },
      },
      asks: (answers) => [
        if (measure == null)
          FormAsk.choice(
            'measure',
            _word(strings, 'places.what'),
            [for (final one in offered) ('${one['code']}', _called(strings, one), null)],
            hint: _word(strings, 'places.unit', {'currency': isolated(currency)}),
            required: true,
          ),
        FormAsk.words(
          'here',
          label(_word(strings, 'places.here', {'place': _placeName(strings, place)})),
          number: true,
          required: true,
        ),
        if (chosen(answers)['has_a_whole'] == true)
          FormAsk.words(
            'everywhere',
            label(_word(strings, 'places.everywhere')),
            number: true,
            required: true,
          ),
        FormAsk.words(
          'basis',
          _word(strings, 'basis'),
          hint: _word(strings, 'basisHint'),
          required: true,
          lines: 3,
        ),
        if (instead != null) _why(strings),
      ],
      send: (answers) => desk.filings.recordOfAPlace(desk.entityId, {
        ...of,
        'jurisdiction_id': place['id'],
        'measure': chosen(answers)['code'],
        'here': figureTyped(answers['here']),
        if (chosen(answers)['has_a_whole'] == true)
          'everywhere': figureTyped(answers['everywhere']),
        'basis': '${answers['basis']}'.trim(),
        if (instead != null) ...{
          'instead_of': instead['id'],
          'reason': '${answers['reason']}'.trim(),
        },
      }),
    );
  }
}

/// The part of a whole that falls to one place, and hatched where nobody recorded it.
class _Part extends StatelessWidget {
  const _Part([this.share]);

  final double? share;

  @override
  Widget build(BuildContext context) => ClipRRect(
    borderRadius: BorderRadius.circular(Corner.pill),
    child: SizedBox(
      height: 8,
      child: switch (share) {
        null => Hatched(color: context.shades.text3),
        final part => ColoredBox(
          color: context.shades.text.withValues(alpha: .08),
          child: FractionallySizedBox(
            alignment: AlignmentDirectional.centerStart,
            widthFactor: part.clamp(.01, 1.0),
            child: ColoredBox(color: context.hues.violet.hue),
          ),
        ),
      },
    ),
  );
}
