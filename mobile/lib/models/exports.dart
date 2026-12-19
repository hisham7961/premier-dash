/// Reports a person may run, and the files those runs produced.
///
/// The catalogue is whatever the server says this role may export — it is not a fixed list
/// in the app, because the figures inside a report sit behind their own permissions and the
/// server is the only thing that knows which of them this reader holds.
library;

class ReportKind {
  const ReportKind({
    required this.key,
    required this.name,
    required this.nameAr,
    required this.formats,
    this.description,
    this.descriptionAr,
    this.includesSensitiveColumns,
  });

  final String key;
  final String name;
  final String nameAr;
  final List<String> formats;
  final String? description;

  /// The same line in Arabic. Without it the Arabic exports screen listed six Arabic report
  /// names each followed by an English sentence.
  final String? descriptionAr;

  /// Whether this run will contain the report's sensitive columns, or null when the report
  /// has none to withhold. A false here is why a column is missing from the file, so it is
  /// worth saying on the screen rather than leaving a reader to wonder.
  final bool? includesSensitiveColumns;

  String title(bool arabic) => arabic && nameAr.isNotEmpty ? nameAr : name;

  String? summary(bool arabic) =>
      arabic && (descriptionAr?.isNotEmpty ?? false) ? descriptionAr : description;

  factory ReportKind.from(Map<String, dynamic> map) => ReportKind(
    key: '${map['key']}',
    name: '${map['name'] ?? map['key']}',
    nameAr: '${map['name_ar'] ?? ''}',
    formats: ((map['formats'] as List?) ?? const ['csv']).map((f) => '$f').toList(),
    description: map['description'] as String?,
    descriptionAr: map['description_ar'] as String?,
    includesSensitiveColumns: map['includes_sensitive_columns'] as bool?,
  );
}

/// One run of a report: what it was, how it went, and whether the file is still there.
class ExportRecord {
  const ExportRecord({
    required this.id,
    required this.report,
    required this.format,
    required this.status,
    this.rowCount,
    this.progressRows,
    this.cancelRequested = false,
    this.fileSize,
    this.error,
    this.expiresAt,
    this.createdAt,
    this.downloadToken,
    this.revoked,
  });

  final int id;
  final String report;
  final String format;
  final String status;
  final int? rowCount;

  /// How many rows the worker has written so far, while it is still writing them.
  ///
  /// A long report is built by a worker, not inside the request that asked for it, so the
  /// row exists before the file does. This is the only thing that distinguishes a report
  /// that is progressing from one that is stuck.
  final int? progressRows;

  /// Whether a stop has been asked for. Honoured at the next block of rows, so the row says
  /// so for a moment before the status changes — and the button must not keep offering it.
  final bool cancelRequested;

  final int? fileSize;
  final String? error;
  final DateTime? expiresAt;
  final DateTime? createdAt;

  /// The token out of the server's download URL, not the URL itself.
  ///
  /// The app rebuilds the request against the server it was configured with. A URL is
  /// rebuilt rather than followed so that a bearer token is never sent to a host this app
  /// was not pointed at — the server composes that URL from its own APP_URL, which is a
  /// setting, and a setting is a thing that can be wrong.
  final String? downloadToken;

  /// Why the file is no longer this reader's to fetch, or null while it still is.
  ///
  /// `company_revoked` when it covers a company they have lost, `not_permitted` when their
  /// role no longer includes the figures in it. The record of the export stays either way —
  /// they ran it, and that is history — but the server will refuse the file, so the button
  /// is not offered and this says why rather than leaving a row that looks broken.
  final String? revoked;

  bool get isRunning => status == 'queued' || status == 'running';
  bool get hasFailed => status == 'failed';
  bool get wasCancelled => status == 'cancelled';

  /// Whether this run can still be stopped, and has not already been told to.
  bool get isStoppable => isRunning && !cancelRequested;
  bool get hasExpired => expiresAt != null && expiresAt!.isBefore(DateTime.now().toUtc());
  bool get isDownloadable => status == 'completed' && downloadToken != null && !hasExpired;

  /// What the file should be called once it is on the handset.
  String get filename => '$report-${createdAt?.toIso8601String().split('T').first ?? id}.$format';

  factory ExportRecord.from(Map<String, dynamic> map) => ExportRecord(
    id: map['id'] as int,
    report: '${map['report'] ?? ''}',
    format: '${map['format'] ?? 'csv'}',
    status: '${map['status'] ?? 'queued'}',
    rowCount: map['row_count'] as int?,
    progressRows: map['progress_rows'] as int?,
    cancelRequested: map['cancel_requested'] == true,
    fileSize: map['file_size'] as int?,
    error: map['error'] as String?,
    expiresAt: _utc(map['expires_at'] as String?),
    createdAt: _utc(map['created_at'] as String?),
    downloadToken: tokenOf(map['download_url'] as String?),
    revoked: map['revoked'] as String?,
  );

  /// The last path segment of the download URL, which is the token.
  static String? tokenOf(String? url) {
    if (url == null || url.isEmpty) return null;
    final segments = Uri.tryParse(url)?.pathSegments.where((s) => s.isNotEmpty).toList();
    return segments == null || segments.isEmpty ? null : segments.last;
  }

  static DateTime? _utc(String? iso) => iso == null ? null : DateTime.tryParse(iso)?.toUtc();
}
