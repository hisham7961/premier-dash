/// A list read over every company its reader may open, and not over the chosen one alone: whose each
/// line is, what each company has, and the way to a record under its own company.
///
/// Nothing here adds one company's figure to another's.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'legal_page.dart';
import 'of_entity.dart';
import 'paper_pieces.dart';
import 'scenario_words.dart' show liesIn;

/// The desk of what a page is about: of the chosen company, or of every one.
Desk deskOf(LegalSubject subject, AuthController auth, FiltersController filters) => subject.every
    ? Desk.ofEvery(auth: auth, filters: filters)
    : Desk(auth: auth, filters: filters, entity: subject.entity);

/// The company a line is of, by the name the reader's language has for it.
String companyOf(Strings strings, Json row) =>
    named(inLanguage(strings, row['legal_entity'], row['legal_entity_ar']));

/// One of the companies has something on record, whatever the list is narrowed to. [meta] is what came
/// with the list, and [count] what is counted of it for each.
bool anyHas(Json meta, [String count = 'total']) =>
    rowsOf(meta['companies']).any((company) => (mapOf(company['counts'])[count] as num? ?? 0) > 0);

extension OfEveryCompany on Desk {
  /// The company of a line where the list is of several, and null where it is of one.
  String? whose(Strings strings, Json row) => every ? companyOf(strings, row) : null;

  /// Opens a record of a list under the company it belongs to, and is done when its reader is back.
  /// The list stays as it was behind it. [booksOf] is the company of the books the record is from,
  /// where its own company keeps several.
  Future<void> openUnder(
    BuildContext context,
    Json row,
    Widget Function(Desk desk) page, {
    required String title,
    int? booksOf,
  }) {
    if (!every) return openPage<void>(context, page(this));

    final entity = idOf(row['legal_entity_id']);

    return filters.legal.reading(
      entity,
      () => openPage<void>(
        context,
        OfEntity(
          auth: auth,
          filters: filters,
          entityId: entity,
          title: title,
          page: (found) => page(Desk(auth: auth, filters: filters, entity: found)),
        ),
      ),
      booksOf: booksOf,
    );
  }
}

/// One thing counted for each company: its name, how it is read out of the company's own counts, and
/// whether it wants attention where it is not nought.
typedef CompanyFigure = ({String label, Object? Function(Json counts) count, Urgency? tone});

/// What each company has in a list read over every one of them. On a phone a company is a row: its name, the one count that
/// is read over all of them on one scale, what presses in a word and a shape, and the rest of its counts under it when it is
/// pressed. In a window the companies stand beside each other, each with everything counted for it.
///
/// There is no line for all of them together. Each answers for itself, and what one has is no part
/// of what another has. Those with nothing are one line of names. A company this part of the center is turned off for is
/// left out and said to be.
class EachCompany extends StatefulWidget {
  const EachCompany(
    this.meta, {
    super.key,
    required this.desk,
    required this.figures,
    this.title,
    this.instead,
    this.under,
    this.drawn,
    this.isTold = false,
    this.saysNoughts = false,
    this.isFirstUnknown = false,
    this.without,
    this.rank = Rank.lead,
    this.grip,
    this.below,
  });

  /// What came with the list: `companies` and `turned_off_for`.
  final Json meta;
  final Desk desk;
  final List<CompanyFigure> figures;

  /// What is counted, on a page with more than one such list.
  final String? title;

  /// Said in the place of a company's counts where they would say something that is not so. Null where
  /// they stand.
  final String? Function(Json counts)? instead;

  /// What else a company has, under its counts.
  final Widget Function(Json counts)? under;

  /// The counts of a company as a drawing of the page's own, in the place of the first of them on its scale. Its counts are
  /// then said in one line, and the row leads straight on.
  final Widget Function(Json counts)? drawn;

  /// The drawing says its counts itself, so that no line repeats them.
  final bool isTold;

  /// A count that is nought for every company is said in sight, once over them.
  final bool saysNoughts;

  /// The first count is of what nobody can tell: rings, and no whole dots.
  final bool isFirstUnknown;

  /// The name of the line of those with nothing.
  final String? without;

  /// What it is on its page: the piece that leads, unless another one does.
  final Rank rank;

  /// The corner taken out of its head, where what stands over it grips in.
  final Cuts? grip;

  /// The corner taken out of its foot, where what stands under it grips in.
  final Cuts? below;

  @override
  State<EachCompany> createState() => _EachCompanyState();
}

class _EachCompanyState extends State<EachCompany> with Acts {
  /// The page goes on as that company's own list.
  Future<void> _read(int entity) async {
    final desk = widget.desk;
    Json? found;
    final asked = await act(() async {
      found = await broughtIntoView(
        context,
        auth: desk.auth,
        filters: desk.filters,
        entityId: entity,
      );
    });
    if (asked && found != null) return desk.filters.legal.chooseEntity(entity);
    if (mounted) {
      sayDone(context, refusals.firstOrNull ?? Strings.of(context)('legal.frame.outOfReach'));
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final companies = rowsOf(widget.meta['companies']);
    final off = (widget.meta['turned_off_for'] as num?)?.toInt() ?? 0;
    if (companies.isEmpty && off == 0) return const SizedBox.shrink();

    final note = off == 0
        ? null
        : ProseText(
            strings.plural('legal.frame.turnedOffFor', off),
            style: Theme.of(context).textTheme.bodySmall,
          );
    if (companies.isEmpty) return note!;

    final having = [
      for (final company in companies)
        if (_has(company)) company,
    ]..sort((a, b) => _weight(b).compareTo(_weight(a)));
    final without = [
      for (final company in companies)
        if (!_has(company)) company,
    ];
    final isDrawn = widget.drawn != null;
    final scale = [for (final company in having) _first(company) ?? 0].fold(0, math.max);

    return LayoutBuilder(
      builder: (context, room) {
        final isWindow = room.maxWidth >= Bento.from;
        final name = widget.title ?? strings('legal.frame.eachCompany');
        final column = isDrawn || isWindow || having.isEmpty
            ? null
            : _Column(widget.figures.first.label);

        return Tile(
          title: widget.grip == null ? name : null,
          about: widget.grip == null ? strings('legal.frame.eachCompanyNote') : null,
          rank: widget.rank,
          grip: widget.grip ?? widget.below,
          // What the figure at the end of each row counts is said once, over all of them.
          beside: widget.grip == null ? column : null,
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // Beside the foot that grips in there is room for the name alone.
                if (widget.grip != null) ...[
                  BesideGrip(widget.grip, child: Headline(name)),
                  const SizedBox(height: Space.two),
                  ?column,
                ],
                if (_nobodyHas(companies) case final noughts?)
                  ProseText(
                    strings('legal.frame.inEach', {'counts': noughts}),
                    style: context.type.bodySmall,
                  ),
                if (isWindow)
                  _beside(context, having, scale, room.maxWidth)
                else
                  for (final company in having) _row(context, company, scale),
                if (without.isNotEmpty) _without(context, without),
                if (widget.below == null) ?note else AboveGrip(widget.below, child: note),
              ],
            ),
          ),
        );
      },
    );
  }

  int? _count(CompanyFigure figure, Json company) =>
      (figure.count(mapOf(company['counts'])) as num?)?.toInt();

  int? _first(Json company) => _count(widget.figures.first, company);

  HueStep _hue(Spectrum hues) => switch (widget.figures.first.tone) {
    _ when widget.isFirstUnknown => hues.amber,
    Urgency.danger => hues.coral,
    Urgency.warning => hues.amber,
    _ => hues.sky,
  };

  /// Something is counted for it, or could not be: what nobody could count is not nothing.
  bool _has(Json company) =>
      widget.instead?.call(mapOf(company['counts'])) == null &&
      widget.figures.any((figure) => _count(figure, company) != 0);

  /// What presses comes first, then who has the most of what is read over all of them.
  int _weight(Json company) {
    final late = widget.figures
        .where((figure) => figure.tone == Urgency.danger)
        .fold(0, (sum, figure) => sum + (_count(figure, company) ?? 0));

    return late * 100000 + (_first(company) ?? 0);
  }

  /// The counts that are nought for every one of them, where the page has them said: one line over the rows and none in each.
  String? _nobodyHas(List<Json> companies) {
    if (!widget.saysNoughts) return null;
    final strings = Strings.of(context);
    final noughts = [
      for (final figure in widget.figures)
        if (companies.every((company) => _count(figure, company) == 0))
          '${figure.label}: ${isolated(_said(0))}',
    ];

    return noughts.isEmpty ? null : noughts.join(strings.isArabic ? '، ' : ', ');
  }

  String _said(int? count) => count == null
      ? Strings.of(context)('legal.frame.notCounted')
      : formatsOf(context).count(count);

  /// What presses in one company, the gravest of its counts. The first of them stands at the end of the row by itself and
  /// is drawn in the hue of what it is.
  CompanyFigure? _gravest(Json company) {
    for (final tone in const [Urgency.danger, Urgency.warning]) {
      for (final figure in widget.figures.skip(1)) {
        if (figure.tone == tone && (_count(figure, company) ?? 0) > 0) return figure;
      }
    }

    return null;
  }

  NewsMark? _presses(Json company) => switch (_gravest(company)) {
    final figure? => NewsMark(
      '${figure.label}: ${isolated(_said(_count(figure, company)))}',
      news: figure.tone == Urgency.danger ? News.critical : News.watch,
    ),
    null => null,
  };

  VoidCallback? _opens(Json company) => busy ? null : () => _read(idOf(company['legal_entity_id']));

  /// The count that is read over all of them: a dot for each as long as they can be told apart, and a bar on the scale of
  /// the largest from there on.
  Widget? _onScale(Json company, int scale) => switch (_first(company)) {
    null || 0 => null,
    final n when scale <= 40 => ExcludeSemantics(
      child: CountDots(
        [(widget.figures.first.label, n, _hue)],
        says: '',
        unsure: {if (widget.isFirstUnknown) 0},
      ),
    ),
    final n => InHue(
      _hue,
      child: Bullet(value: n.toDouble(), of: scale.toDouble(), high: 8),
    ),
  };

  /// Each of its counts in a line, but for those that are nought.
  String _inOneLine(Json company) {
    final strings = Strings.of(context);

    return [
      for (final figure in widget.figures)
        if (_count(figure, company) case final n? when n > 0)
          '${figure.label}: ${isolated(_said(n))}',
    ].join(strings.isArabic ? '، ' : ', ');
  }

  Widget _row(BuildContext context, Json company, int scale) {
    final strings = Strings.of(context);
    final name = isolated(companyOf(strings, company));
    if (widget.drawn case final drawn?) {
      return EntryRow(
        name: name,
        about: widget.isTold ? null : _inOneLine(company),
        beneath: drawn(mapOf(company['counts'])),
        goesOn: true,
        onTap: _opens(company),
      );
    }

    return FoldRow(
      name: name,
      state: _presses(company),
      figureText: _said(_first(company)),
      beneath: _onScale(company, scale),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          ?_others(company),
          ?widget.under?.call(mapOf(company['counts'])),
          WordLink.on(strings('legal.frame.openCompany'), onPressed: _opens(company)),
        ],
      ),
    );
  }

  /// What is counted for it besides: neither the figure at its end nor what presses, which are both in sight.
  Widget? _others(Json company) {
    final said = {widget.figures.first.label, _gravest(company)?.label};
    final others = [
      for (final figure in widget.figures)
        if (!said.contains(figure.label)) (figure.label, _said(_count(figure, company))),
    ];

    return others.isEmpty ? null : Pairs(others);
  }

  /// Two or three beside each other. One press anywhere on a company opens its own list.
  Widget _beside(BuildContext context, List<Json> companies, int scale, double wide) {
    final strings = Strings.of(context);
    final across = wide >= 900 && companies.length > 2 ? 3 : 2;

    Widget one(Json company) => RowTouch(
      onTap: _opens(company),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: NameText(
                  isolated(companyOf(strings, company)),
                  style: context.type.titleSmall,
                ),
              ),
              Icon(Signs.onward, size: 18, color: context.shades.text3),
            ],
          ),
          if (widget.drawn case final drawn?) ...[
            if (!widget.isTold) Text(_inOneLine(company), style: context.type.bodySmall),
            drawn(mapOf(company['counts'])),
          ] else ...[
            Row(
              crossAxisAlignment: CrossAxisAlignment.baseline,
              textBaseline: TextBaseline.alphabetic,
              spacing: Space.two,
              children: [
                Text(_said(_first(company)), style: FigureSize.high.words(context)),
                Flexible(child: Text(widget.figures.first.label, style: context.type.bodySmall)),
              ],
            ),
            ?_onScale(company, scale),
            ?_presses(company),
            ?_others(company),
            ?widget.under?.call(mapOf(company['counts'])),
          ],
        ],
      ),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (var at = 0; at < companies.length; at += across)
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.six,
            children: [
              for (var here = at; here < at + across; here++)
                Expanded(
                  child: here < companies.length ? one(companies[here]) : const SizedBox.shrink(),
                ),
            ],
          ),
      ],
    );
  }

  /// Those with nothing: how many, their names, and each the way to its own list.
  Widget _without(BuildContext context, List<Json> companies) {
    final strings = Strings.of(context);
    String? instead(Json company) => widget.instead?.call(mapOf(company['counts']));
    final words = {for (final company in companies) instead(company)};
    final isShared = words.length == 1;

    return FoldRow(
      name:
          widget.without ?? (isShared ? words.single : null) ?? strings('legal.frame.withNothing'),
      about: liesIn(strings, [
        for (final company in companies) isolated(companyOf(strings, company)),
      ]),
      figureText: formatsOf(context).count(companies.length),
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final company in companies)
            EntryRow(
              name: isolated(companyOf(strings, company)),
              about: isShared ? null : instead(company),
              goesOn: true,
              onTap: _opens(company),
            ),
        ],
      ),
    );
  }
}

/// What the figures of a column count, at its head.
class _Column extends StatelessWidget {
  const _Column(this.words);

  final String words;

  @override
  Widget build(BuildContext context) => Text(
    words,
    textAlign: TextAlign.end,
    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
  );
}

/// What a country or an activity left out of a list only because nobody wrote one on it. Nobody can
/// say whether it belongs there, and a list that kept quiet about it would look complete.
///
/// [meta] is what came with the list: `names_no_place` and `names_no_activity`, for it or for each of
/// its companies.
List<String> namesNone(BuildContext context, Json meta) {
  final strings = Strings.of(context);

  String? said(String key, String words) {
    if (!meta.containsKey('companies')) {
      final left = (meta[key] as num? ?? 0).toInt();

      return left == 0 ? null : strings.plural(words, left);
    }

    final names = [
      for (final company in rowsOf(meta['companies']))
        if ((mapOf(company['counts'])[key] as num? ?? 0) > 0) companyOf(strings, company),
    ];

    return names.isEmpty
        ? null
        : strings('${words}Of', {'companies': formatsOf(context).list(names)});
  }

  return [
    ?said('names_no_place', 'legal.view.namesNoPlace'),
    ?said('names_no_activity', 'legal.view.namesNoActivity'),
  ];
}

/// The same for a part of a page that has no list of its own to say it under. Nothing is drawn where
/// nothing was left out.
class LeftOut extends StatelessWidget {
  const LeftOut(this.meta, {super.key, this.above = 0});

  final Json meta;

  /// The room between it and what stands over it.
  final double above;

  @override
  Widget build(BuildContext context) {
    final notes = namesNone(context, meta);
    if (notes.isEmpty) return const SizedBox.shrink();

    return Padding(
      padding: EdgeInsets.fromLTRB(2, above, 2, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          for (final note in notes) ProseText(note, style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
    );
  }
}
