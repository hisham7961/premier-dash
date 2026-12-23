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
import '../widgets/choice_menu.dart';
import '../widgets/figure_text.dart';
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

  /// The report about to be run.
  String? _chosen;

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
        SnackBar(
          content: Text(
            error.whyClosed ?? (error.isForbidden ? strings('state.forbidden') : error.message),
          ),
        ),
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
        filename: export.savedAs(strings.isArabic),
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
          fileNameOverrides: [export.savedAs(strings.isArabic)],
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

  Future<void> _choose(List<ReportKind> reports, Strings strings) async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('reports.catalogue'),
      value: _chosen,
      choices: [
        for (final report in reports)
          (
            report.key,
            report.title(strings.isArabic),
            report.available ? report.summary(strings.isArabic) : report.why(strings.isArabic),
          ),
      ],
    );
    if (chosen != null && mounted) setState(() => _chosen = chosen);
  }

  /// The report to run, the period it will cover, and the formats it comes in.
  Widget _toRun(List<ReportKind> reports, Strings strings) {
    final theme = Theme.of(context).textTheme;
    final formats = Formats(strings.locale.languageCode);
    final (from, to) = widget.filters.window();
    final report = reports.where((report) => report.key == _chosen).firstOrNull;
    final about = report == null
        ? null
        : report.available
        ? report.summary(strings.isArabic)
        : report.why(strings.isArabic) ?? strings('reports.unavailable');

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          ChooserRow(
            label: strings('reports.catalogue'),
            value: report?.title(strings.isArabic) ?? strings('reports.pickTitle'),
            empty: report == null,
            onTap: () => _choose(reports, strings),
          ),
          if (about != null) Text(about, style: theme.bodySmall),
          Text(
            strings('exports.periodNote', {
              'from': formats.date(_iso(from)),
              'to': formats.date(_iso(to)),
            }),
            style: theme.bodySmall,
          ),
          if (report?.includesSensitiveColumns == false)
            Text(
              strings('exports.sensitiveWithheld'),
              style: theme.bodySmall?.copyWith(color: PremierColors.of(context).warning),
            ),
          if (report != null && report.available)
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
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(Localizations.localeOf(context).languageCode);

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
              if (data.reports.isNotEmpty) ...[
                _toRun(data.reports, strings),
                const SizedBox(height: 14),
              ],
              SectionCard(
                title: strings('exports.history'),
                subtitle: strings('exports.retention', {
                  'hours': formats.count(data.retentionHours),
                }),
                child: data.recent.isEmpty
                    ? Text(strings('exports.noRuns'), style: Theme.of(context).textTheme.bodySmall)
                    : Column(
                        children: [
                          for (final (index, export) in data.recent.indexed) ...[
                            if (index > 0) const Divider(),
                            _HistoryRow(
                              export: export,
                              busy: _downloading == export.id,
                              written: _written,
                              total: _total,
                              onDownload: () => _download(export),
                              onCancel: () => _cancel(export),
                            ),
                          ],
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
        ? strings('exports.status.expired')
        : strings('exports.status.${export.status}');
    final small = Theme.of(context).textTheme.bodySmall;

    final facts = [
      export.format.toUpperCase(),
      if (export.rowCount != null) strings('exports.rows', {'n': formats.count(export.rowCount)}),
      // While it is still being written there is no total, but there is a count that moves,
      // which is the difference between a report in progress and one that has stalled.
      if (export.rowCount == null && (export.progressRows ?? 0) > 0)
        strings('exports.progressRows', {'n': formats.count(export.progressRows)}),
      if (export.fileSize != null) formats.fileSize(export.fileSize),
      formats.dateTime(export.createdAt?.toIso8601String()),
    ];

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
                  spacing: 3,
                  children: [
                    Text(
                      isolated(export.title(strings.isArabic)),
                      style: Theme.of(context).textTheme.bodyLarge,
                    ),
                    if (export.kindSaid(strings.isArabic) case final kind?)
                      Text(kind, style: small),
                    Wrap(
                      spacing: 12,
                      runSpacing: 4,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        StatusChip(label, tone: tone),
                        for (final fact in facts) Text(fact, style: small),
                      ],
                    ),
                    if (export.held) Text(strings('exports.held'), style: small),
                  ],
                ),
              ),
              const SizedBox(width: 8),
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
          if (export.errorSaid(strings.isArabic) case final why? when export.hasFailed)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(
                isolated(isolateFiguresInProse(why)),
                style: Theme.of(context).textTheme.bodySmall
                    ?.copyWith(color: PremierColors.of(context).negative),
              ),
            ),
        ],
      ),
    );
  }
}
