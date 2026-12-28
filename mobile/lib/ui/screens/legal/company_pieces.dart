/// What the pages about a company's record are drawn with: whose record it is, a record that opens
/// to who says so, what a part lacks, and how much of the company its owners account for.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../data/company_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_words.dart';
import 'law_pieces.dart' show unlessGone;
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
                style: Theme.of(context).textTheme.bodyMedium,
              ),
            ),
            AsyncSection<T?>(
              load: () => notFound == null ? load() : unlessGone(load),
              rows: 5,
              builder: (context, read) => read == null
                  ? Padding(
                      padding: const EdgeInsets.symmetric(vertical: 28),
                      child: StateBlock(
                        state: LoadState.empty,
                        title: notFound!.title,
                        body: notFound!.body,
                      ),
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

/// Words that stand where a list would, because there is nothing in it or it is withheld.
class SaidInstead extends StatelessWidget {
  const SaidInstead(this.words, {super.key});

  final String words;

  @override
  Widget build(BuildContext context) => PanelRow(
    children: [
      ProseText(
        words,
        style: Theme.of(context).textTheme.bodyMedium
            ?.copyWith(color: PremierColors.of(context).muted),
      ),
    ],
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

  @override
  Widget build(BuildContext context) {
    // The button says no more than "Add", so whoever does not see the card is told whose it is.
    final offered = [foot, if (rows.isNotEmpty) ...more].nonNulls.toList();
    final add = offered.isEmpty
        ? null
        : Semantics(
            container: true,
            label: title,
            child: ActRow(offered, done: (_) async => onWritten?.call()),
          );

    return Panel(
      title: title,
      note: note,
      rows: [
        if (rows.isEmpty)
          if (add == null)
            SaidInstead(empty)
          else
            PanelRow(
              children: [
                FigureRow(
                  start: Text(
                    empty,
                    style: Theme.of(context).textTheme.bodyMedium
                        ?.copyWith(color: PremierColors.of(context).muted),
                  ),
                  end: IntrinsicWidth(child: add),
                ),
              ],
            ),
        for (final row in rows)
          RecordFold(
            row,
            said: said?.call(row),
            acts: acts?.call(row).nonNulls.toList() ?? const [],
            onWritten: onWritten,
          ),
        if (earlier.isNotEmpty) _Earlier(earlier),
      ],
      foot: rows.isEmpty ? null : add,
    );
  }
}

class _Earlier extends StatelessWidget {
  const _Earlier(this.rows);

  final List<RecordRow> rows;

  @override
  Widget build(BuildContext context) => ExpansionTile(
    shape: const Border(),
    collapsedShape: const Border(),
    tilePadding: const EdgeInsets.symmetric(horizontal: 16),
    childrenPadding: EdgeInsets.zero,
    title: Text(
      Strings.of(context).plural('legal.record.earlier', rows.length),
      style: Theme.of(context).textTheme.bodyMedium,
    ),
    children: [
      for (final row in rows) ...[const Divider(), RecordFold(row)],
    ],
  );
}

/// One record behind the line that names it: what it says, who says so, and what may be done.
class RecordFold extends StatelessWidget {
  const RecordFold(this.row, {super.key, this.said, this.acts = const [], this.onWritten});

  final RecordRow row;

  /// What has to be read before the rest. A record with any opens by itself.
  final Widget? said;
  final List<RecordAct> acts;
  final Future<void> Function()? onWritten;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final name = FigureRow(
      start: Text(isolated(row.name), style: theme.textTheme.titleSmall),
      end: switch (row.aside) {
        final words? => Text(isolated(words), style: theme.textTheme.titleSmall),
        null => const SizedBox.shrink(),
      },
    );
    final about = FigureRow(
      start: ProseText(row.about ?? '', style: theme.textTheme.bodySmall),
      end: switch (row.standing) {
        final standing? => StandingChip(standing),
        null => const SizedBox.shrink(),
      },
    );

    // There is no more to it for this reader, so it offers nothing to open.
    if (row.lines.isEmpty && acts.isEmpty && said == null) return PanelRow(children: [name, about]);

    return ExpansionTile(
      initiallyExpanded: said != null,
      shape: const Border(),
      collapsedShape: const Border(),
      tilePadding: const EdgeInsetsDirectional.fromSTEB(16, 4, 12, 4),
      childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
      expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
      title: name,
      subtitle: Padding(padding: const EdgeInsets.only(top: 3), child: about),
      children: [
        ?said,
        for (final line in row.lines)
          if (line.value case final value? when value.isNotEmpty) Fact(line.label, isolated(value)),
        if (acts.isNotEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: ActRow(acts, done: (_) async => onWritten?.call()),
          ),
      ],
    );
  }
}

/// What a part of the record lacks: the names, and beneath them the one reason they share.
class LackLines extends StatelessWidget {
  const LackLines(this.lacks, {super.key});

  final List<Lack> lacks;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        for (final lack in lacks)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 2,
            children: [
              Text(
                formatsOf(context).list([for (final name in lack.names) isolated(name)]),
                style: theme.textTheme.titleSmall,
              ),
              ProseText(lack.why, style: theme.textTheme.bodyMedium),
            ],
          ),
      ],
    );
  }
}

/// How much of a company its recorded owners account for, class by class, said and then drawn.
class HoldingsPanel extends StatelessWidget {
  const HoldingsPanel(this.register, {super.key, this.rows = const [], this.title, this.unknown});

  /// The answer of `/legal/entities/{id}/ownership`.
  final Json register;

  /// Under the bars: the owners by name, where the page has no list of them of its own.
  final List<Widget> rows;

  /// What it is called, and what it says where nobody recorded an owner, on a page of an earlier day.
  final String? title;
  final String? unknown;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final classes = rowsOf(register['classes']);
    final instead = register['withheld'] == true
        ? strings('legal.owners.withheld')
        : register['state'] == 'unknown' || classes.isEmpty
        ? unknown ?? strings('legal.owners.unknown')
        : null;

    return Panel(
      title: title ?? strings('legal.owners.title'),
      rows: [
        if (instead != null)
          SaidInstead(instead)
        else
          for (final one in classes)
            PanelRow(children: [_Holding(one, isNamed: classes.length > 1)]),
        ...rows,
      ],
    );
  }
}

class _Holding extends StatelessWidget {
  const _Holding(this.one, {required this.isNamed});

  final Json one;
  final bool isNamed;

  static int _parts(Object? share) {
    final hundredths = Decimal.tryParse('${share ?? ''}')?.roundTo(2);

    return hundredths == null ? 0 : int.parse(hundredths.digits.isEmpty ? '0' : hundredths.digits);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final wrong = one['state'] == 'over_one_hundred';
    final said = strings('legal.owners.${one['state']}', {
      'known': shareText(one['total']),
      'rest': shareText(one['unknown']),
    });

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 8,
      children: [
        if (isNamed)
          Text(
            isolated('${one['class'] ?? strings('legal.owners.noClass')}'),
            style: theme.textTheme.titleSmall,
          ),
        ProseText(
          said,
          style: theme.textTheme.bodyLarge?.copyWith(color: wrong ? colors.negative : null),
        ),
        // The part nobody recorded is drawn as well: a bar that ended at what is known would read
        // as the whole.
        ExcludeSemantics(
          child: ClipRRect(
            borderRadius: BorderRadius.circular(Corner.pill),
            child: Row(
              spacing: 2,
              children: [
                for (final (index, fact) in bySize(rowsOf(one['holders'])).indexed)
                  if (_parts(mapOf(fact['value'])['percentage']) case final width when width > 0)
                    Expanded(
                      flex: width,
                      child: Container(
                        height: 10,
                        color: (wrong ? colors.negative : colors.brand).withValues(
                          alpha: index.isEven ? 1 : 0.7,
                        ),
                      ),
                    ),
                if (one['state'] == 'incomplete')
                  if (_parts(one['unknown']) case final width when width > 0)
                    Expanded(
                      flex: width,
                      child: Container(height: 10, color: colors.muted.withValues(alpha: 0.22)),
                    ),
              ],
            ),
          ),
        ),
      ],
    );
  }
}
