/// A list read over every company its reader may open, and not over the chosen one alone: whose each
/// line is, what each company has, and the way to a record under its own company.
///
/// Nothing here adds one company's figure to another's.
library;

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

/// What each company has in a list read over every one of them: a line a company with its own
/// counts, which opens that company's own list.
///
/// There is no line for all of them together. Each answers for itself, and what one has is no part
/// of what another has. A company this part of the center is turned off for is left out and said to
/// be.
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
    this.without,
    this.rank = Rank.lead,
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

  /// The counts of a company as a drawing. The list then leads its page: those that have something stand first with what
  /// they have, and the others are one line that opens.
  final Widget Function(Json counts)? drawn;

  /// The name of that line.
  final String? without;

  /// What it is on its page where the counts are drawn: the piece that leads, unless another one does.
  final Rank rank;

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

    if (widget.drawn case final drawn?) return _lead(context, strings, companies, drawn, note);

    return Panel(
      title: widget.title ?? strings('legal.frame.eachCompany'),
      note: strings('legal.frame.eachCompanyNote'),
      rows: [
        for (final company in companies)
          PanelRow(
            onTap: busy ? null : () => _read(idOf(company['legal_entity_id'])),
            children: [
              Text(companyOf(strings, company), style: Theme.of(context).textTheme.titleSmall),
              ..._counts(mapOf(company['counts'])),
            ],
          ),
      ],
      foot: note,
    );
  }

  Widget _lead(
    BuildContext context,
    Strings strings,
    List<Json> companies,
    Widget Function(Json counts) drawn,
    Widget? note,
  ) {
    int all(Json company) => widget.figures.fold(
      0,
      (sum, one) => sum + ((one.count(mapOf(company['counts'])) as num?)?.toInt() ?? 0),
    );
    final having = [
      for (final company in companies)
        if (all(company) > 0) company,
    ]..sort((a, b) => all(b) - all(a));
    final without = [
      for (final company in companies)
        if (all(company) == 0) company,
    ];
    String counted(Json company) => [
      for (final figure in widget.figures)
        if ((figure.count(mapOf(company['counts'])) as num?)?.toInt() case final n? when n > 0)
          '${figure.label}: ${isolated(formatsOf(context).count(n))}',
    ].join(strings.isArabic ? '، ' : ', ');
    Widget row(Json company, {Widget? beneath}) => EntryRow(
      name: isolated(companyOf(strings, company)),
      about: beneath == null ? null : counted(company),
      beneath: beneath,
      goesOn: true,
      onTap: busy ? null : () => _read(idOf(company['legal_entity_id'])),
    );

    return Tile(
      title: widget.title ?? strings('legal.frame.eachCompany'),
      about: strings('legal.frame.eachCompanyNote'),
      rank: widget.rank,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final company in having) row(company, beneath: drawn(mapOf(company['counts']))),
            if (without.isNotEmpty)
              FoldRow(
                name: widget.without ?? strings('legal.frame.eachCompany'),
                figureText: formatsOf(context).count(without.length),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final company in without) row(company)],
                ),
              ),
            ?note,
          ],
        ),
      ),
    );
  }

  List<Widget> _counts(Json counts) {
    final theme = Theme.of(context);
    if (widget.instead?.call(counts) case final words?) {
      return [
        Text(
          words,
          style: theme.textTheme.bodyMedium?.copyWith(color: PremierColors.of(context).muted),
        ),
      ];
    }

    return [
      Wrap(
        spacing: 16,
        runSpacing: 2,
        children: [for (final figure in widget.figures) _figure(figure, counts)],
      ),
      ?widget.under?.call(counts),
    ];
  }

  Widget _figure(CompanyFigure figure, Json counts) {
    final count = (figure.count(counts) as num?)?.toInt();

    return Counted(
      figure.label,
      count == null
          ? Strings.of(context)('legal.frame.notCounted')
          : formatsOf(context).count(count),
      tone: (count ?? 0) > 0 ? figure.tone : null,
    );
  }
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
