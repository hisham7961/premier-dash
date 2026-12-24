/// The Reports Centre, as the phone reads it.
///
/// A report is a declaration on the server — what it measures, from which records, which
/// filters it answers to, which permission it needs — and running one goes through the same
/// engine as the dashboard, so the same figure cannot differ between the two screens. None
/// of that is decided here: this file only reads what the server declared.
///
/// A saved setup is configuration and never an answer, which is why opening one somebody
/// shared shows the reader their own companies and their own permissions.
library;

import '../l10n/strings.dart';
import 'analysis.dart';
import 'json.dart';
import 'papers.dart' show Json, rowsOf;

/// One report in the catalogue.
class ReportInfo {
  const ReportInfo({
    required this.id,
    required this.category,
    required this.label,
    required this.labelAr,
    required this.description,
    required this.descriptionAr,
    required this.kind,
    required this.dimensions,
    required this.optionalDimensions,
    required this.filters,
    required this.visualisation,
    required this.formats,
    required this.respondsToTax,
    required this.autoGrain,
    required this.grain,
    required this.available,
    required this.reason,
    required this.reasonAr,
    this.artifactClass,
    this.fileNeeds,
    this.needsPeriod = false,
    this.aboutLegalEntities = false,
    this.shape = ReportShape.records,
  });

  final String id;
  final String category;
  final String label;
  final String labelAr;
  final String? description;
  final String? descriptionAr;

  /// `analysis` — a declared question for the engine — or `records`, a table of rows.
  final String kind;

  final List<String> dimensions;
  final List<String> optionalDimensions;
  final List<String> filters;
  final String visualisation;
  final List<String> formats;
  final bool respondsToTax;
  final bool autoGrain;
  final String? grain;

  /// False when the records this report reads were never imported. It is still listed, with
  /// the reason, so the catalogue says what the system cannot yet answer.
  final bool available;
  final String? reason;
  final String? reasonAr;

  /// What kind of document it is: `management_report`, `accounting_statement`, `draft`, and so on.
  final String? artifactClass;

  /// Why this reader may read it and not take it in a file, as `{en, ar}`, or null where they may.
  final Object? fileNeeds;

  /// It covers a period, and says nothing until somebody has chosen which.
  final bool needsPeriod;

  /// It is answered from the legal record, so a company that is not on Odoo is in it too.
  final bool aboutLegalEntities;

  /// How its rows are read.
  final ReportShape shape;

  bool get isRecords => kind == 'records';
  bool get takesGrain => filters.contains('grain');

  String name(bool arabic) => arabic ? labelAr : label;
  String? about(bool arabic) => arabic ? descriptionAr : description;
  String? why(bool arabic) => arabic ? reasonAr : reason;

  factory ReportInfo.from(Map<String, dynamic> row) => ReportInfo(
    id: '${row['id']}',
    category: '${row['category']}',
    label: '${row['label']}',
    labelAr: '${row['label_ar']}',
    description: row['description'] as String?,
    descriptionAr: row['description_ar'] as String?,
    kind: '${row['kind']}',
    dimensions: _strings(row['dimensions']),
    optionalDimensions: _strings(row['optional_dimensions']),
    filters: _strings(row['filters']),
    visualisation: '${row['visualisation'] ?? 'table'}',
    formats: _strings(row['formats']),
    respondsToTax: row['responds_to_tax'] == true,
    autoGrain: row['auto_grain'] == true,
    grain: row['grain'] as String?,
    available: row['available'] != false,
    reason: row['reason'] as String?,
    reasonAr: row['reason_ar'] as String?,
    artifactClass: row['artifact_class'] as String?,
    fileNeeds: row['file_needs'],
    needsPeriod: row['needs_period'] == true,
    aboutLegalEntities: row['about_legal_entities'] == true,
    shape: shapeOf(_columns(row['columns'])),
  );
}

/// A heading in the catalogue, with the reports under it.
class ReportCategory {
  const ReportCategory({
    required this.id,
    required this.label,
    required this.labelAr,
    required this.reports,
    this.closed = const [],
    this.note,
    this.noteAr,
  });

  final String id;
  final String label;
  final String labelAr;
  final List<ReportInfo> reports;

  /// Those of this shelf that rest on a permission this reader was not given, under what opens them:
  /// `{needs: {en, ar}, reports: [{id, label, label_ar}]}`.
  final List<Json> closed;

  /// What has to be known of the whole shelf: why it is kept for a company that registered nothing.
  final String? note;
  final String? noteAr;

  String name(bool arabic) => arabic ? labelAr : label;
  String? said(bool arabic) => arabic ? noteAr ?? note : note ?? noteAr;

  factory ReportCategory.from(Map<String, dynamic> row) => ReportCategory(
    id: '${row['id']}',
    label: '${row['label']}',
    labelAr: '${row['label_ar']}',
    reports: ((row['reports'] as List?) ?? const [])
        .whereType<Map>()
        .map((r) => ReportInfo.from(r.cast<String, dynamic>()))
        .toList(),
    closed: rowsOf(row['closed']),
    note: row['note'] as String?,
    noteAr: row['note_ar'] as String?,
  );
}

/// One column of a record report, as the server declared it.
///
/// A column needing a permission the reader lacks is not in this list and not in the rows
/// either: a blank column still discloses that the figure exists.
class ReportColumn {
  const ReportColumn({
    required this.id,
    required this.label,
    required this.labelAr,
    required this.type,
    required this.currencyFrom,
    required this.sort,
    required this.note,
    required this.noteAr,
    required this.statusSet,
    required this.localised,
    this.leads = false,
  });

  final String id;
  final String label;
  final String labelAr;

  /// `text`, `money`, `quantity`, `count`, `percent`, `decimal`, `date`, `status`.
  final String type;

  /// The column holding this amount's currency, when the report mixes several.
  final String? currencyFrom;
  final String? sort;
  final String? note;
  final String? noteAr;
  final String? statusSet;

  /// Whether the cell is prose this platform wrote, with `<id>_ar` beside `<id>` in the row.
  /// A coded value is a `status` column with a named vocabulary instead; this is for sentences.
  final bool localised;

  /// It is what a row is called by, wherever among the columns it stands.
  final bool leads;

  bool get isNumeric => const {'money', 'quantity', 'count', 'percent', 'decimal'}.contains(type);

  String name(bool arabic) => arabic ? labelAr : label;
  String? caveat(bool arabic) => arabic ? noteAr : note;

  factory ReportColumn.from(Map<String, dynamic> row) => ReportColumn(
    id: '${row['id']}',
    label: '${row['label']}',
    labelAr: '${row['label_ar']}',
    type: '${row['type']}',
    currencyFrom: row['currency_from'] as String?,
    sort: row['sort'] as String?,
    note: row['note'] as String?,
    noteAr: row['note_ar'] as String?,
    statusSet: row['status_set'] as String?,
    localised: row['localised'] == true,
    leads: row['leads'] == true,
  );
}

/// What a row says in one column, in the reader's language where the platform wrote it. A sentence
/// in the other language can still be read, and a blank one reads as nothing to say.
Object? cellOf(Map<String, dynamic> row, String column, bool arabic) =>
    (arabic ? row['${column}_ar'] : null) ?? row[column];

/// How a table of records is read.
///
/// A statement is lines under headings with totals below them. A ledger is entries under the
/// account they were posted to. Drawn as rows like any other, either one repeats the company and the
/// account until the figures are out of sight, and shows a heading as a figure nobody has.
enum ReportShape { statement, ledger, records }

ReportShape shapeOf(List<ReportColumn> columns) {
  bool has(String id) => columns.any((column) => column.id == id);

  if (has('line') || has('party')) return ReportShape.statement;

  return const ['account', 'entry', 'debit', 'credit', 'balance'].every(has)
      ? ReportShape.ledger
      : ReportShape.records;
}

/// A statement's columns and its lines.
typedef Lines = ({List<ReportColumn> columns, List<Map<String, dynamic>> rows});

/// The lines of a statement. Where every row names the party it was with, so that a file can be
/// read from any row of it, that party is a heading over its rows and is not said again on each.
Lines linesOf(List<ReportColumn> columns, List<Map<String, dynamic>> rows) {
  if (columns.any((column) => column.id == 'line')) return (columns: columns, rows: rows);

  Map<String, dynamic> as(String column, String from, Map<String, dynamic> row) => {
    column: row[from],
    '${column}_ar': row['${from}_ar'],
  };

  return (
    columns: columns
        .where((column) => !const {'party', 'basis', 'document'}.contains(column.id))
        .toList(),
    rows: [
      for (final own in _together(rows, (row) => (row['company'], row['party']))) ...[
        if (own.first['party'] != null)
          {
            'company': own.first['company'],
            'level': 'heading',
            ...as('line', 'party', own.first),
            ...as('note', 'basis', own.first),
          },
        for (final row in own)
          // What the list could not cover is a line of its own words.
          row['document'] != null
              ? {...row, ...as('line', 'document', row)}
              : {...row, ...as('line', 'note', row), 'note': null, 'note_ar': null},
      ],
    ],
  );
}

/// One company's rows. [currency] is the one all of them share, and null where they are in two:
/// each figure then says its own.
typedef CompanyRows = ({String? company, String? currency, List<Map<String, dynamic>> rows});

/// The rows as each company's own, in the order they came.
List<CompanyRows> booksOf(List<Map<String, dynamic>> rows) => [
  for (final own in _together(rows, (row) => row['company']))
    (
      company: own.first['company'] as String?,
      currency: switch ({for (final row in own) ?row['currency']}) {
        final said when said.length == 1 => '${said.single}',
        _ => null,
      },
      rows: own,
    ),
];

/// The entries posted to one account.
typedef AccountEntries = ({String? code, String? name, List<Map<String, dynamic>> entries});

/// A company's entries under their accounts, in the order they came.
List<AccountEntries> accountsOf(List<Map<String, dynamic>> entries) => [
  for (final own in _together(entries, (entry) => (entry['account'], entry['account_name'])))
    (
      code: own.first['account'] as String?,
      name: own.first['account_name'] as String?,
      entries: own,
    ),
];

/// Neighbours that share a key. One that comes back further down starts a group of its own.
List<List<Map<String, dynamic>>> _together(
  List<Map<String, dynamic>> rows,
  Object? Function(Map<String, dynamic> row) by,
) {
  final groups = <List<Map<String, dynamic>>>[];
  Object? last;
  for (final row in rows) {
    final key = by(row);
    if (groups.isEmpty || key != last) groups.add([]);
    groups.last.add(row);
    last = key;
  }

  return groups;
}

/// Which columns a phone can show, and in what order.
///
/// There is room for a row title and four figures beside it. Choosing them by position — the
/// first four after the title — is how a receivables report came to show customer, date, due
/// date and days overdue while dropping the balance: `ReportCatalogue` declares money columns
/// last in ten of the eleven record reports that declare any at all, so position selected
/// precisely the columns that are not the answer.
///
/// They are chosen by what they are instead. Figures are taken first, then text, dates and
/// statuses fill whatever room is left — but the chosen ones are rendered back in the order
/// the report declares them, so the reading order is the report's own and only the dropping
/// is decided here.
///
/// A column that exists only to name another column's currency is never given a slot. The
/// code is printed beside the figure it belongs to, so spending a slot on it would print the
/// same thing twice — which is what the phone did on `financial_summary`, the one record
/// report whose money column falls inside the first four.
class HandsetColumns {
  const HandsetColumns({required this.lead, required this.shown});

  /// The row's title: the column the report calls its rows by, and its first one otherwise.
  final ReportColumn? lead;

  /// The columns drawn beneath it, in the report's own declared order.
  final List<ReportColumn> shown;

  /// How many columns fit beside the title on a phone.
  static const int slots = 4;

  factory HandsetColumns.of(List<ReportColumn> columns, {int slots = slots}) {
    if (columns.isEmpty) {
      return const HandsetColumns(lead: null, shown: <ReportColumn>[]);
    }

    final lead = columns.firstWhere((column) => column.leads, orElse: () => columns.first);
    final rest = columns.where((column) => column != lead).toList();

    final currencySources = columns
        .where((c) => c.type == 'money' && c.currencyFrom != null)
        .map((c) => c.currencyFrom!)
        .toSet();

    final candidates = rest.where((c) => !currencySources.contains(c.id)).toList();

    final chosen = <String>{};
    for (final column in candidates.where((c) => c.isNumeric)) {
      if (chosen.length >= slots) break;
      chosen.add(column.id);
    }
    for (final column in candidates.where((c) => !c.isNumeric)) {
      if (chosen.length >= slots) break;
      chosen.add(column.id);
    }

    return HandsetColumns(
      lead: lead,
      shown: candidates.where((c) => chosen.contains(c.id)).toList(),
    );
  }

  /// Whether this amount's own currency column is on screen in its own right. It is not,
  /// by construction — `of()` never gives one a slot — unless the report puts it first, in
  /// which case it is the row's title and the code need not be repeated beside the figure.
  bool showsCurrencyFor(ReportColumn column) {
    final from = column.currencyFrom;
    if (from == null) return false;

    return lead?.id == from || shown.any((c) => c.id == from);
  }
}

/// What came back from running one report.
///
/// An analytical report carries [analysis]; a record report carries [columns] and [rows].
/// A report whose source data was never imported carries neither and says why — not an
/// error, and not a zero.
class ReportAnswer {
  const ReportAnswer({
    required this.report,
    required this.label,
    required this.labelAr,
    required this.kind,
    required this.available,
    required this.reason,
    required this.reasonAr,
    required this.methodology,
    required this.methodologyAr,
    this.remarks = const [],
    this.withheldDimensions = const [],
    this.taxBasisNote,
    this.taxBasisNoteAr,
    required this.formats,
    required this.currency,
    required this.grain,
    required this.sort,
    required this.direction,
    required this.total,
    required this.currentPage,
    required this.lastPage,
    required this.perPage,
    required this.generatedAt,
    required this.columns,
    required this.rows,
    required this.totals,
    required this.analysis,
  });

  final String report;
  final String label;
  final String labelAr;
  final String kind;
  final bool available;
  final String? reason;
  final String? reasonAr;
  final String? methodology;
  final String? methodologyAr;

  /// What is not known about the rows of this period, a sentence in each language.
  final List<Map<String, dynamic>> remarks;

  /// Columns this reader's role does not open, named rather than silently absent.
  ///
  /// The server drops the dimension from the question and from the header and says so here,
  /// so a reader comparing two answers can tell a column that is withheld from one that was
  /// never asked for. Empty for anyone holding the permission, which is why the owner sees
  /// nothing new. Each entry carries a reason code the dictionary already translates.
  final List<WithheldDimension> withheldDimensions;

  /// Each withheld column as one sentence in the reader's language.
  List<String> withheldSaid(Strings strings, bool arabic) => withheldDimensions
      .map((entry) => '${entry.label(arabic)} — ${strings('metric.reason.${entry.reason}')}')
      .toList();

  /// Which of this report's own figures the tax switch cannot move, as the server names
  /// them, in each language.
  ///
  /// Under "Including tax" a report like `sales_by_customer` serves a gross revenue column
  /// beside an average order value, a gross profit and a margin percentage that are all
  /// computed from net columns and stay net whatever the switch says. Average order value
  /// times order count then does not reconcile to the revenue in the same row, and the
  /// margin is a percentage of a base the reader cannot see. `ReportFile::notes()` has
  /// always written this sentence into the exported file — its own comment says "The file
  /// outlives the screen, so it is the file that has to say so" — and the screen that
  /// renders the switch said nothing. The sentence belongs to the report, so it comes from
  /// the server rather than being derived here a third time.
  final String? taxBasisNote;
  final String? taxBasisNoteAr;
  final List<String> formats;
  final String? currency;
  final String? grain;
  final String? sort;
  final String? direction;
  final int total;
  final int currentPage;
  final int lastPage;
  final int perPage;
  final String? generatedAt;

  final List<ReportColumn> columns;
  final List<Map<String, dynamic>> rows;
  final Map<String, dynamic> totals;
  final AnalysisResult? analysis;

  bool get isRecords => kind == 'records';

  String name(bool arabic) => arabic ? labelAr : label;
  String? why(bool arabic) => arabic ? reasonAr : reason;
  String? how(bool arabic) => arabic ? methodologyAr : methodology;

  /// The mixed-basis disclosure for the presentation this answer was computed under, or null
  /// when there is nothing mixed to disclose.
  String? staysNet(bool arabic) {
    final said = arabic ? (taxBasisNoteAr ?? taxBasisNote) : (taxBasisNote ?? taxBasisNoteAr);

    return said == null || said.isEmpty ? null : said;
  }

  /// The caveats the visible columns carry, which is not the same as the report's own.
  List<String> caveats(bool arabic) =>
      [for (final column in columns) column.caveat(arabic)].whereType<String>().toList();

  factory ReportAnswer.from(Map<String, dynamic> body) {
    final data = mapOf(body['data']);
    final meta = mapOf(body['meta']);
    final records = '${meta['kind']}' == 'records';

    return ReportAnswer(
      report: '${meta['report']}',
      label: '${meta['label']}',
      labelAr: '${meta['label_ar']}',
      kind: '${meta['kind']}',
      available: meta['available'] != false,
      reason: meta['unavailable_reason'] as String?,
      reasonAr: meta['unavailable_reason_ar'] as String?,
      methodology: meta['methodology'] as String?,
      methodologyAr: meta['methodology_ar'] as String?,
      remarks: listOf(meta['remarks']).map(mapOf).toList(),
      withheldDimensions: listOf(meta['withheld_dimensions'])
          .map((raw) => WithheldDimension.from(mapOf(raw)))
          .toList(),
      taxBasisNote: meta['tax_basis_note'] as String?,
      taxBasisNoteAr: meta['tax_basis_note_ar'] as String?,
      formats: _strings(meta['formats']),
      currency: meta['currency'] as String?,
      grain: meta['grain'] as String?,
      sort: meta['sort'] as String?,
      direction: meta['direction'] as String?,
      total: meta['total'] as int? ?? 0,
      currentPage: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
      perPage: meta['per_page'] as int? ?? 25,
      generatedAt: meta['generated_at'] as String?,
      columns: records ? _columns(data['columns']) : const [],
      rows: records
          ? ((data['rows'] as List?) ?? const [])
                .whereType<Map>()
                .map((r) => r.cast<String, dynamic>())
                .toList()
          : const [],
      // An empty totals object arrives as `[]`, because that is what PHP encodes an empty
      // associative array as. Reading it as a map without checking threw on every record
      // report that has no totals row.
      totals: records && data['totals'] is Map ? mapOf(data['totals']) : const {},
      // An analytical answer is handed to the same renderer the Statistics Centre and the
      // Data Explorer use, so one figure is drawn by one piece of code wherever it appears.
      analysis: records || data.isEmpty ? null : AnalysisResult.from(body),
    );
  }
}

/// A report kept the way somebody set it up.
///
/// [definition] is stored configuration — the report, its groupings, its sort, its page
/// size, how it is drawn and its period — never a query and never an answer.
class SavedReportSetup {
  const SavedReportSetup({
    required this.id,
    required this.name,
    required this.description,
    required this.definition,
    required this.shared,
    required this.mine,
    required this.author,
    required this.lastRunAt,
  });

  final int id;
  final String name;
  final String? description;
  final Map<String, dynamic> definition;
  final bool shared;
  final bool mine;
  final String? author;
  final String? lastRunAt;

  String get report => '${definition['report']}';

  factory SavedReportSetup.from(Map<String, dynamic> row) => SavedReportSetup(
    id: row['id'] as int,
    name: '${row['name']}',
    description: row['description'] as String?,
    definition: mapOf(row['definition']).cast<String, dynamic>(),
    shared: row['shared'] == true,
    mine: row['mine'] != false,
    author: row['author'] as String?,
    lastRunAt: row['last_run_at'] as String?,
  );
}

/// A report produced without anybody asking on the day.
///
/// Personal: never shared, never listed to anyone else, and revalidated against its owner's
/// access at every delivery — so a schedule cannot keep reading a report after the access
/// behind it was withdrawn. [lastStatus] is `running`, `delivered`, `skipped` or `failed`, and a
/// skipped delivery carries the reason in [lastReason].
class ReportScheduleRow {
  const ReportScheduleRow({
    required this.id,
    required this.name,
    required this.definition,
    required this.format,
    required this.cadence,
    required this.hour,
    required this.weekday,
    required this.dayOfMonth,
    required this.enabled,
    required this.lastStatus,
    this.lastLateSince,
    required this.lastReason,
    required this.lastReasonAr,
    required this.lastRunAt,
  });

  final int id;
  final String name;
  final Map<String, dynamic> definition;
  final String format;

  /// `daily`, `weekly` or `monthly`.
  final String cadence;

  /// The hour of business time it is produced at, 0–23.
  final int hour;

  /// 0 is Sunday, matching the server's own numbering.
  final int? weekday;
  final int? dayOfMonth;
  final bool enabled;
  final String? lastStatus;

  /// The day it was due, where it was made on a later one.
  final String? lastLateSince;
  final String? lastReason;

  /// The same in Arabic, where the server kept it in both.
  final String? lastReasonAr;
  final String? lastRunAt;

  String get report => '${definition['report']}';

  factory ReportScheduleRow.from(Map<String, dynamic> row) => ReportScheduleRow(
    id: row['id'] as int,
    name: '${row['name']}',
    definition: mapOf(row['definition']).cast<String, dynamic>(),
    format: '${row['format']}',
    cadence: '${row['cadence']}',
    hour: row['hour'] as int? ?? 7,
    weekday: row['weekday'] as int?,
    dayOfMonth: row['day_of_month'] as int?,
    enabled: row['enabled'] != false,
    lastStatus: row['last_status'] as String?,
    lastLateSince: row['last_late_since'] as String?,
    lastReason: row['last_reason'] as String?,
    lastReasonAr: row['last_reason_ar'] as String?,
    lastRunAt: row['last_run_at'] as String?,
  );
}

List<ReportColumn> _columns(Object? value) => ((value as List?) ?? const [])
    .whereType<Map>()
    .map((c) => ReportColumn.from(c.cast<String, dynamic>()))
    .toList();

List<String> _strings(Object? value) => ((value as List?) ?? const []).map((v) => '$v').toList();

/// A grouping the server left out of an answer because the reader's role does not open it.
class WithheldDimension {
  const WithheldDimension({
    required this.id,
    required this.labelEn,
    required this.labelAr,
    required this.reason,
  });

  final String id;
  final String labelEn;
  final String labelAr;

  /// A reason code, not a sentence: both locale tables already translate it.
  final String reason;

  String label(bool arabic) => arabic && labelAr.isNotEmpty ? labelAr : labelEn;

  factory WithheldDimension.from(Map<String, dynamic> map) => WithheldDimension(
    id: '${map['id'] ?? ''}',
    labelEn: '${map['label'] ?? map['id'] ?? ''}',
    labelAr: '${map['label_ar'] ?? ''}',
    reason: '${map['reason'] ?? 'not_permitted'}',
  );
}
