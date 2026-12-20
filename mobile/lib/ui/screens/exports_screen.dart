/// Reports: run one, and pick up the file it produced.
///
/// The phone runs the same exports the web does and hands the finished file to whatever the
/// handset shares with — mail, Files, a chat. It does not render a report itself: the figures
/// in a PDF have to be the figures on the dashboard, and the only way to be sure of that is
/// for one engine to produce both.
///
/// Three things this screen is careful about. A file is streamed to disk, never held in
/// memory, because an export of a year of invoices is tens of megabytes. A download link
/// expires, and an expired row says so instead of failing when it is tapped. And the period
/// and currency come from the shared filter, so the file covers the days the reader was just
/// looking at rather than a default nobody chose.
library;

import 'dart:async';
import 'dart:io';

import 'package:material_ui/material_ui.dart';
import 'package:share_plus/share_plus.dart';

import '../../core/api_client.dart';
import '../../core/formats.dart';
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/exports.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'filter_sheet.dart';

class ExportsScreen extends StatefulWidget {
  const ExportsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ExportsScreen> createState() => _ExportsScreenState();
}

class _ExportsScreenState extends State<ExportsScreen> {
  final _view = GlobalKey<AsyncViewState<ExportCatalogue>>();

  /// The export id currently being downloaded, and how far it has got.
  int? _downloading;
  int _written = 0;
  int? _total;

  /// Set while a run is being asked for, so the format buttons cannot be tapped twice.
  String? _running;

  Timer? _poll;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_refresh);
  }

  @override
  void dispose() {
    widget.filters.removeListener(_refresh);
    _poll?.cancel();
    super.dispose();
  }

  void _refresh() => _view.currentState?.refresh();

  /// Asks the server to run a report over the period the filter sheet is showing.
  Future<void> _run(ReportKind report, String format) async {
    if (_running != null) return;
    setState(() => _running = '${report.key}.$format');

    final strings = Strings.of(context);
    final messenger = ScaffoldMessenger.of(context);

    try {
      // The preset by name, resolved by the server, so the file covers the same days as the
      // figure it was run from rather than this handset's idea of them (ARC-05).
      final started = await widget.auth.exports.run(
        report: report.key,
        format: format,
        range: widget.filters.preset,
        from: widget.filters.preset == 'custom' && widget.filters.customStart != null
            ? _iso(widget.filters.customStart!)
            : null,
        to: widget.filters.preset == 'custom' && widget.filters.customEnd != null
            ? _iso(widget.filters.customEnd!)
            : null,
        currency: widget.filters.currency,
      );
      messenger.showSnackBar(
        SnackBar(
          content: Text(
            // A queued report is a different promise from a finished one: nothing to
            // download yet, and nothing wrong either.
            started.isRunning ? strings('exports.queuedNote') : strings('exports.started'),
          ),
        ),
      );
      _refresh();
      _watchForFinish();
    } on ApiException catch (error) {
      messenger.showSnackBar(
        SnackBar(content: Text(error.isForbidden ? strings('state.forbidden') : error.message)),
      );
    } finally {
      if (mounted) setState(() => _running = null);
    }
  }

  /// A run can finish long after the response, so the history is re-read while anything is
  /// still being built rather than left showing "queued" until the reader thinks to pull it
  /// down themselves.
  ///
  /// The cap used to be eight ticks — twenty-four seconds — which was the whole of a report
  /// built inside the request. A report of five years of invoice lines is now handed to a
  /// worker and takes minutes, so the watch lasts as long as the screen does and stops the
  /// moment nothing is in flight.
  void _watchForFinish() {
    _poll?.cancel();
    var ticks = 0;
    _poll = Timer.periodic(const Duration(seconds: 3), (timer) {
      ticks++;
      final running = _view.currentState?.value?.recent.any((e) => e.isRunning) ?? false;
      if (!mounted || ticks >= 200 || !running) {
        timer.cancel();
        return;
      }
      _refresh();
    });
  }

  /// Asks a report that is still being built to stop.
  Future<void> _cancel(ExportRecord export) async {
    final messenger = ScaffoldMessenger.of(context);
    final strings = Strings.of(context);

    try {
      await widget.auth.exports.cancel(export.id);
      messenger.showSnackBar(SnackBar(content: Text(strings('exports.cancelRequested'))));
      _refresh();
      _watchForFinish();
    } on ApiException catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
      _refresh();
    }
  }

  /// Streams the file to disk, then offers it to the handset's share sheet.
  Future<void> _download(ExportRecord export) async {
    if (_downloading != null) return;
    setState(() {
      _downloading = export.id;
      _written = 0;
      _total = export.fileSize;
    });

    final strings = Strings.of(context);
    final messenger = ScaffoldMessenger.of(context);

    try {
      final file = await widget.auth.downloads.fetch(
        ExportsRepository.downloadPath(export),
        filename: export.filename,
        onProgress: (written, total) {
          if (!mounted) return;
          setState(() {
            _written = written;
            _total = total ?? export.fileSize;
          });
        },
      );

      // iPadOS anchors the share sheet to a rectangle and throws without one. The screen's
      // own box is used rather than the button's: the sheet is for the whole screen's sake,
      // and a row that has scrolled away under the sheet would anchor it off-screen.
      if (!mounted) return;
      final box = context.findRenderObject() as RenderBox?;

      await SharePlus.instance.share(
        ShareParams(
          files: [XFile(file.path)],
          fileNameOverrides: [export.filename],
          sharePositionOrigin: box == null ? null : box.localToGlobal(Offset.zero) & box.size,
        ),
      );
    } on ApiException catch (error) {
      messenger.showSnackBar(
        SnackBar(
          content: Text(switch (error.code) {
            'expired' || 'file_missing' => strings('exports.expired'),
            'not_ready' => strings('exports.status.running'),
            _ => error.message,
          }),
        ),
      );
      _refresh();
    } on FileSystemException catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
    } finally {
      if (mounted) setState(() => _downloading = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = Strings.of(context).isArabic;
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(strings('exports.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<ExportCatalogue>(
        key: _view,
        load: widget.auth.exports.catalogue,
        builder: (context, data, state) {
          if (data.reports.isEmpty && data.recent.isEmpty) {
            return StateBlock(state: LoadState.empty, body: strings('exports.empty'));
          }

          // AsyncView already wraps this in a pull-to-refresh.
          return ListView(
            padding: const EdgeInsets.fromLTRB(14, 14, 14, 28),
            children: [
              Text(
                strings('exports.periodNote', {
                  'from': formats.date(_iso(widget.filters.window().$1)),
                  'to': formats.date(_iso(widget.filters.window().$2)),
                }),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
              const SizedBox(height: 12),
              for (final report in data.reports)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: SectionCard(
                    title: report.title(arabic),
                    subtitle: report.summary(arabic),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (report.includesSensitiveColumns == false)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 8),
                            child: StatusChip(
                              strings('exports.sensitiveWithheld'),
                              tone: PremierColors.of(context).warning,
                            ),
                          ),
                        Wrap(
                          spacing: 8,
                          runSpacing: 8,
                          children: [
                            for (final format in report.formats)
                              OutlinedButton(
                                onPressed: _running == null ? () => _run(report, format) : null,
                                child: Text(
                                  _running == '${report.key}.$format'
                                      ? strings('exports.starting')
                                      : format.toUpperCase(),
                                ),
                              ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
              const SizedBox(height: 6),
              SectionCard(
                title: strings('exports.history'),
                subtitle: strings('exports.retention', {
                  'hours': formats.count(data.retentionHours),
                }),
                child: data.recent.isEmpty
                    ? Text(strings('exports.noRuns'), style: Theme.of(context).textTheme.bodySmall)
                    : Column(
                        children: [
                          for (final export in data.recent)
                            _HistoryRow(
                              export: export,
                              busy: _downloading == export.id,
                              written: _written,
                              total: _total,
                              onDownload: () => _download(export),
                              onCancel: () => _cancel(export),
                            ),
                        ],
                      ),
              ),
            ],
          );
        },
      ),
    );
  }

  static String _iso(DateTime date) =>
      '${date.year.toString().padLeft(4, '0')}-'
      '${date.month.toString().padLeft(2, '0')}-'
      '${date.day.toString().padLeft(2, '0')}';
}

/// One run in the history: what it was, how it went, and the file if there still is one.
class _HistoryRow extends StatelessWidget {
  const _HistoryRow({
    required this.export,
    required this.busy,
    required this.written,
    required this.total,
    required this.onDownload,
    required this.onCancel,
  });

  final ExportRecord export;
  final bool busy;
  final int written;
  final int? total;
  final VoidCallback onDownload;
  final VoidCallback onCancel;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);
    final colors = PremierColors.of(context);

    final tone = switch (export.status) {
      'completed' =>
        export.hasExpired ? PremierColors.of(context).info : PremierColors.of(context).positive,
      'failed' => PremierColors.of(context).negative,
      'cancelled' || 'expired' => PremierColors.of(context).info,
      _ => PremierColors.of(context).warning,
    };
    final label = export.hasExpired && export.status == 'completed'
        ? strings('exports.expired')
        : strings('exports.status.${export.status}');

    final facts = [
      export.format.toUpperCase(),
      if (export.rowCount != null) strings('exports.rows', {'n': formats.count(export.rowCount)}),
      // While it is still being written there is no total, but there is a count that moves,
      // which is the difference between a report in progress and one that has stalled.
      if (export.rowCount == null && (export.progressRows ?? 0) > 0)
        strings('exports.progressRows', {'n': formats.count(export.progressRows)}),
      if (export.fileSize != null) formats.fileSize(export.fileSize),
      formats.dateTime(export.createdAt?.toIso8601String()),
    ].join(' · ');

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      export.report.replaceAll('_', ' '),
                      style: Theme.of(context).textTheme.bodyMedium,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                    ),
                    Text(
                      facts,
                      style: Theme.of(context).textTheme.bodySmall
                          ?.copyWith(fontSize: 11.5, color: colors.muted),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 8),
              StatusChip(label, tone: tone),
              if (export.isStoppable)
                IconButton(
                  tooltip: strings('exports.cancel'),
                  onPressed: onCancel,
                  icon: const Icon(Icons.stop_circle_outlined),
                ),
              if (export.isDownloadable)
                IconButton(
                  tooltip: strings('exports.share'),
                  onPressed: busy ? null : onDownload,
                  icon: busy
                      ? const SizedBox(
                          width: 18,
                          height: 18,
                          child: CircularProgressIndicator.adaptive(strokeWidth: 2),
                        )
                      : const Icon(Icons.ios_share_rounded),
                ),
            ],
          ),
          if (busy)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: LinearProgressIndicator(
                // Null while the server sent no length: an indeterminate bar is honest, a
                // bar guessing at a percentage is not.
                value: total != null && total! > 0 ? (written / total!).clamp(0, 1) : null,
              ),
            ),
          if (export.cancelRequested && export.isRunning)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(
                strings('exports.cancelRequested'),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ),
          if (export.revoked != null)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(
                strings.or(
                  'exports.revoked_${export.revoked}',
                  strings('exports.revoked_company_revoked'),
                ),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ),
          if (export.hasFailed && export.error != null)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(
                export.error!,
                style: Theme.of(context).textTheme.bodySmall
                    ?.copyWith(color: PremierColors.of(context).negative),
              ),
            ),
        ],
      ),
    );
  }
}
