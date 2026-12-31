/// What the pages about a company's record are drawn with: whose record it is, a record that opens
/// to who says so, what a part lacks, and how much of the company its owners account for.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/company_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_words.dart';
import 'law_pieces.dart' show IfAny, unlessGone;
import 'legal_page.dart';
import 'paper_pieces.dart';

/// Whose record a page reads and what its reader may do with it, handed on to the pages opened
/// from it.
class CompanyDesk {
  CompanyDesk({
    required this.auth,
    required this.filters,
    required this.company,
    required this.companies,
  });

  /// The one a page of the center is about.
  factory CompanyDesk.of(AuthController auth, FiltersController filters, LegalSubject subject) =>
      CompanyDesk(
        auth: auth,
        filters: filters,
        company: subject.entity,
        companies: rowsOf(subject.directory['data']),
      );

  /// The one a record of a list was opened at.
  factory CompanyDesk.at(Desk desk) => CompanyDesk(
    auth: desk.auth,
    filters: desk.filters,
    company: desk.entity,
    companies: rowsOf(desk.filters.legal.directoryFor(desk.filters.companyIds)?['data']),
  );

  final AuthController auth;
  final FiltersController filters;

  /// The row of `GET /legal/entities`.
  final Json company;

  /// Every company this reader may see, this one among them.
  final List<Json> companies;

  int get id => idOf(company['id']);
  late final record = CompanyRepository(auth.api, id);

  bool get isPlanned => company['kind'] == 'planned';
  bool may(String permission) => auth.user?.can(permission) ?? false;
  bool get mayWrite => may('legal.manage_entities');

  /// Whether the books it keeps here open to them at all: they work in them, or they may see money.
  /// What they may do in them is said by the server beside each record.
  bool get opensBooks =>
      may('finance.view') || _booksRights.any((one) => auth.user?.canAt('books.$one', id) ?? false);

  /// Whether what these books say may leave the platform with them.
  bool get mayTakeBooks => may('reports.export') && (auth.user?.canAt('books.export', id) ?? false);

  static const _booksRights = [
    'prepare',
    'record',
    'review',
    'approve',
    'export',
    'view_statements',
    'view_sensitive',
  ];

  /// Whoever keeps the accounts of this platform says who does what in them.
  bool get givesBooks => may('admin.manage_users') && !auth.fromOutside;

  String name(Strings strings) => legalEntityName(strings, company);

  /// Its standing with a tax authority is kept by whoever manages tax registrations: those for a
  /// tax, and the tax number the company itself carries.
  bool get keepsTaxes => may('tax.manage_registrations');

  /// What another company on this platform is called, or that it is not among this reader's.
  String nameOfCompany(Strings strings, Object? id) =>
      switch (companies.where((row) => row['id'] == id).firstOrNull) {
        final row? => legalEntityName(strings, row),
        null => strings('legal.shared.withheld'),
      };
}

Color? markColor(BuildContext context, Mark mark) {
  final colors = PremierColors.of(context);

  return switch (mark) {
    Mark.good => colors.positive,
    Mark.info => colors.info,
    Mark.warning => colors.warning,
    Mark.bad => colors.negative,
    Mark.none => null,
  };
}

class StandingChip extends StatelessWidget {
  const StandingChip(this.standing, {super.key});

  final Standing standing;

  @override
  Widget build(BuildContext context) =>
      StatusChip(standing.label, tone: markColor(context, standing.mark));
}

/// A page about one company that is opened from another page, and reads what it needs once.
class CompanyPage<T> extends StatelessWidget {
  const CompanyPage({
    super.key,
    required this.desk,
    required this.title,
    required this.load,
    required this.regions,
    this.notFound,
  });

  final CompanyDesk desk;
  final String title;
  final Future<T> Function() load;
  final List<Widget> Function(BuildContext context, T read) regions;

  /// Said where the page is about one record and the company has none under that number.
  final ({String title, String body})? notFound;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(title)),
      body: SectionedPage(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // Every page says whose record it is: two companies can hold the same part.
            Padding(
              padding: const EdgeInsets.fromLTRB(2, 0, 2, 12),
              child: Text(
                isolated(desk.name(strings)),
                style: context.type.bodyMedium?.copyWith(color: context.shades.text3),
              ),
            ),
            AsyncSection<T?>(
              load: () => notFound == null ? load() : unlessGone(load),
              rows: 5,
              builder: (context, read) => read == null
                  ? Padding(
                      padding: const EdgeInsets.symmetric(vertical: 28),
                      child: Blank(title: notFound!.title, body: notFound!.body),
                    )
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.two,
                      children: regions(context, read),
                    ),
            ),
          ],
        ),
      ),
    );
  }
}

/// The rows of a [Panel] keep their own distance from its edge, those of a [RowPanel] stand in the room the panel has.
double _edge(BuildContext context) =>
    context.findAncestorWidgetOfExactType<Panel>() == null ? 0 : Tile.room.left;

/// Words that stand where a list would, because there is nothing in it or it is withheld.
class SaidInstead extends StatelessWidget {
  const SaidInstead(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.symmetric(horizontal: _edge(context), vertical: Space.two),
    child: ProseText(words, style: context.type.bodyMedium?.copyWith(color: context.shades.text3)),
  );
}

/// The records of one kind: what stands now, what may be done about each and, folded away, what no
/// longer stands.
class RecordPanel extends StatelessWidget {
  const RecordPanel({
    super.key,
    required this.title,
    required this.rows,
    required this.empty,
    this.earlier = const [],
    this.note,
    this.said,
    this.acts,
    this.foot,
    this.more = const [],
    this.onWritten,
  });

  final String title;
  final String? note;
  final List<RecordRow> rows;
  final List<RecordRow> earlier;

  /// What to say where nothing is on record.
  final String empty;

  /// What stands over the facts of a record that stands, where it has to be read before them.
  final Widget? Function(RecordRow row)? said;

  /// What this reader may do about a record that stands.
  final List<RecordAct?> Function(RecordRow row)? acts;

  /// What this reader may add.
  final RecordAct? foot;

  /// What this reader may do with the records that stand, taken together.
  final List<RecordAct?> more;
  final Future<void> Function()? onWritten;

  /// There is nothing in it and nothing to say of it, so it is one line among others of which that is true.
  bool get isBare => rows.isEmpty && earlier.isEmpty && note == null;

  // The button says no more than "Add", so whoever does not see the piece is told whose it is.
  Widget? _add(List<RecordAct> offered) => offered.isEmpty
      ? null
      : Semantics(
          container: true,
          label: title,
          child: ActRow(offered, done: (_) async => onWritten?.call()),
        );

  /// The same as one line: what it is called, that there is none, and the way to write one down.
  Widget line() => EntryRow(
    name: title,
    about: empty,
    figure: switch (_add([?foot])) {
      final add? => IntrinsicWidth(child: add),
      null => null,
    },
  );

  @override
  Widget build(BuildContext context) => rows.isEmpty && earlier.isEmpty
      ? RowPanel(
          children: [
            if (note case final said?)
              Padding(
                padding: const EdgeInsets.only(top: Space.three),
                child: ProseText(
                  said,
                  style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                ),
              ),
            line(),
          ],
        )
      : RowPanel(
          title: title,
          about: note,
          foot: switch (_add([foot, if (rows.isNotEmpty) ...more].nonNulls.toList())) {
            final add? => Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: add,
            ),
            null => null,
          },
          children: [
            if (rows.isEmpty) SaidInstead(empty),
            for (final row in rows)
              RecordFold(
                row,
                said: said?.call(row),
                acts: acts?.call(row).nonNulls.toList() ?? const [],
                onWritten: onWritten,
              ),
            if (earlier.isNotEmpty)
              FoldRow(
                name: Strings.of(context).plural('legal.record.earlier', earlier.length),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [for (final row in earlier) RecordFold(row)],
                ),
              ),
          ],
        );
}

/// Panels of which some hold nothing: those that hold something as they are, and the others as lines of one piece after them.
List<Widget> bareTogether(List<Widget> panels) {
  final bare = [
    for (final panel in panels)
      if (panel is RecordPanel && panel.isBare) panel,
  ];

  return bare.length < 2
      ? panels
      : [
          for (final panel in panels)
            if (!bare.contains(panel)) panel,
          RowPanel(children: [for (final panel in bare) panel.line()]),
        ];
}

/// One record behind the line that names it: what it says, who says so, and what may be done.
class RecordFold extends StatelessWidget {
  const RecordFold(this.row, {super.key, this.said, this.acts = const [], this.onWritten});

  final RecordRow row;

  /// What has to be read before the rest. A record with any opens by itself.
  final Widget? said;
  final List<RecordAct> acts;
  final Future<void> Function()? onWritten;

  /// Somebody checked it: that is how a record is meant to stand, and who it was is told inside.
  static NewsMark? stateOf(Standing? standing) => switch (standing) {
    null || (label: _, mark: Mark.good) => null,
    (:final label, mark: Mark.bad) => NewsMark(label, news: News.critical),
    (:final label, mark: Mark.warning) => NewsMark(label, news: News.watch),
    (:final label, mark: _) => NewsMark(label, news: News.calm),
  };

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final aside = row.aside;
    // A share, a day or a number stands at the end. A word that tells what somebody is stands with the rest that is told.
    final isFigure = aside != null && aside.length < 16 && aside.contains(RegExp('[0-9]'));
    final about = [
      if (aside != null && !isFigure) isolated(aside),
      ?row.about?.ifAny,
    ].join(strings.isArabic ? '، ' : ', ').ifAny;
    final figure = isFigure ? Text(isolated(aside), style: EntryRow.figureStyle(context)) : null;
    final state = stateOf(row.standing);

    Widget placed(Widget child) => switch (_edge(context)) {
      0 => child,
      final edge => Padding(
        padding: EdgeInsets.symmetric(horizontal: edge),
        child: child,
      ),
    };

    // There is no more to it for this reader, so it offers nothing to open.
    if (row.lines.isEmpty && acts.isEmpty && said == null) {
      return placed(EntryRow(name: isolated(row.name), about: about, figure: figure, state: state));
    }

    return placed(
      FoldRow(
        name: isolated(row.name),
        about: about,
        figure: figure,
        state: state,
        isOpen: said != null,
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ?said,
            Pairs([
              for (final line in row.lines)
                if (line.value case final value? when value.isNotEmpty)
                  (line.label, isolated(value)),
            ]),
            if (acts.isNotEmpty) ActRow(acts, done: (_) async => onWritten?.call()),
          ],
        ),
      ),
    );
  }
}

/// What a part of the record lacks: the names, and beneath them the one reason they share.
class LackLines extends StatelessWidget {
  const LackLines(this.lacks, {super.key});

  final List<Lack> lacks;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        for (final lack in lacks)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 2,
            children: [
              Text(
                formatsOf(context).list([for (final name in lack.names) isolated(name)]),
                style: context.type.titleSmall,
              ),
              ProseText(lack.why, style: context.type.bodyMedium),
            ],
          ),
      ],
    );
  }
}
