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
import '../kit/kit.dart';
import '../widgets/choice_menu.dart';
import '../widgets/primitives.dart' show ProseText, ScreenTitle;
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
      if (!mounted) return;
      // A queued report is a different promise from a finished one: nothing to download yet, and nothing wrong either.
      toast(context, strings(started.isRunning ? 'exports.queuedNote' : 'exports.started'));
      _refresh();
      _watchForFinish();
    } on ApiException catch (error) {
      if (!mounted) return;
      toast(
        context,
        error.whyClosed ?? (error.isForbidden ? strings('state.forbidden') : error.message),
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
    final strings = Strings.of(context);

    try {
      await widget.auth.exports.cancel(export.id);
      if (!mounted) return;
      toast(context, strings('exports.cancelRequested'));
      _refresh();
      _watchForFinish();
    } on ApiException catch (error) {
      if (!mounted) return;
      toast(context, error.message);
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
      if (!mounted) return;
      toast(context, switch (error.code) {
        'expired' || 'file_missing' => strings('exports.expired'),
        'not_ready' => strings('exports.status.running'),
        _ => error.message,
      });
      _refresh();
    } on FileSystemException catch (error) {
      if (mounted) toast(context, error.message);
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
  Widget _toRun(List<ReportKind> reports, {required bool leads}) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(strings.locale.languageCode);
    final (from, to) = widget.filters.window();
    final report = reports.where((report) => report.key == _chosen).firstOrNull;
    final about = report == null
        ? null
        : report.available
        ? report.summary(arabic)
        : report.why(arabic) ?? strings('reports.unavailable');

    return Tile(
      rank: leads ? Rank.lead : Rank.usual,
      title: strings('exports.new'),
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              NamedPick(
                label: strings('reports.catalogue'),
                value: report?.title(arabic) ?? strings('reports.pickTitle'),
                onTap: () => _choose(reports, strings),
              ),
              if (about != null) ProseText(about, style: quiet),
              if (report?.includesSensitiveColumns == false)
                NewsMark(strings('exports.sensitiveWithheld'), news: News.watch),
              if (report != null && report.available)
                Row(
                  spacing: Space.two,
                  children: [
                    for (final format in report.formats)
                      Expanded(
                        child: Act(
                          format.toUpperCase(),
                          isWide: true,
                          isUnderWay: _running == '${report.key}.$format',
                          onPressed: _running == null ? () => _run(report, format) : null,
                        ),
                      ),
                  ],
                ),
              ProseText(
                strings('exports.periodNote', {
                  'from': formats.date(_iso(from)),
                  'to': formats.date(_iso(to)),
                }),
                style: quiet,
              ),
            ],
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) => CenterLight(
    HouseCenter.sales,
    child: Scaffold(
      appBar: HeadBar(
        title: ScreenTitle(Strings.of(context)('exports.title')),
        actions: [FilterButton(filters: widget.filters)],
      ),
      body: AsyncView<ExportCatalogue>(
        key: _view,
        skeleton: const PageShape(),
        load: widget.auth.exports.catalogue,
        builder: (context, data, state) => _page(context, data),
      ),
    ),
  );

  Widget _page(BuildContext context, ExportCatalogue data) {
    final strings = Strings.of(context);
    if (data.reports.isEmpty && data.recent.isEmpty) {
      return PageBody(
        pieces: [Tile(child: Blank(title: strings('exports.empty')))],
      );
    }
    // What was asked for last: the file that is being made, or the newest one there is to take.
    final first = data.recent.where((one) => one.isRunning || one.isDownloadable).firstOrNull;
    final rest = [
      for (final one in data.recent)
        if (one != first) one,
    ];
    _File file(ExportRecord one, {bool leads = false}) => _File(
      one,
      leads: leads,
      isBusy: _downloading == one.id,
      written: _written,
      total: _total,
      onTake: () => _download(one),
      onStop: () => _cancel(one),
    );

    return PageBody(
      hasSides: true,
      cautions: [
        if (data.recent.isNotEmpty)
          Caution(
            title: strings.plural('exports.retention', data.retentionHours),
            news: News.calm,
            sign: Signs.clock,
          ),
      ],
      pieces: [
        Sides([
          if (first != null) file(first, leads: true),
          if (data.reports.isNotEmpty)
            first == null
                ? _toRun(data.reports, leads: true)
                : Aside(_toRun(data.reports, leads: false)),
          if (first == null || rest.isNotEmpty)
            first == null
                ? Aside(_runs(rest, file, hours: data.retentionHours))
                : _runs(rest, file, hours: data.retentionHours),
        ]),
      ],
    );
  }

  /// The other files. Where there is none yet, how long one will be kept: no line over the page says it then.
  Widget _runs(
    List<ExportRecord> rest,
    Widget Function(ExportRecord one) file, {
    required int hours,
  }) => Tile(
    title: Strings.of(context)('exports.history'),
    child: rest.isEmpty
        ? Blank(
            title: Strings.of(context)('exports.noRuns'),
            body: Strings.of(context).plural('exports.retention', hours),
            room: Room.row,
          )
        : ShortList([for (final one in rest) file(one)], first: 8),
  );

  static String _iso(DateTime date) =>
      '${date.year.toString().padLeft(4, '0')}-'
      '${date.month.toString().padLeft(2, '0')}-'
      '${date.day.toString().padLeft(2, '0')}';
}

/// One file: what it is, how it went, and the way to take it while there still is one. The newest leads the page.
class _File extends StatelessWidget {
  const _File(
    this.export, {
    required this.isBusy,
    required this.written,
    required this.total,
    required this.onTake,
    required this.onStop,
    this.leads = false,
  });

  final ExportRecord export;
  final bool leads;
  final bool isBusy;
  final int written;
  final int? total;
  final VoidCallback onTake;
  final VoidCallback onStop;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final arabic = strings.isArabic;
    final formats = Formats(strings.locale.languageCode);
    final hasGone = export.hasExpired && export.status == 'completed';
    final state = switch (export.status) {
      // One that is ready is the usual one, and what it offers says so.
      'completed' when !hasGone => null,
      'completed' || 'expired' => NewsMark(strings('exports.status.expired')),
      'failed' => NewsMark(strings('exports.status.failed'), news: News.critical),
      'cancelled' => NewsMark(strings('exports.status.cancelled')),
      _ => NewsMark(
        strings('exports.status.${export.status}'),
        news: News.watch,
        sign: Signs.clock,
      ),
    };
    final facts = [
      export.format.toUpperCase(),
      if (export.rowCount != null) strings('exports.rows', {'n': formats.count(export.rowCount)}),
      // While it is still being written there is no total, but there is a count that moves, which is the difference
      // between a report in progress and one that has stalled.
      if (export.rowCount == null && (export.progressRows ?? 0) > 0)
        strings('exports.progressRows', {'n': formats.count(export.progressRows)}),
      if (export.fileSize != null) formats.fileSize(export.fileSize),
      formats.dateTime(export.createdAt?.toIso8601String()),
    ];
    final notes = [
      if (export.held) strings('exports.held'),
      if (export.cancelRequested && export.isRunning) strings('exports.cancelRequested'),
      if (export.revoked != null)
        strings.or('exports.revoked_${export.revoked}', strings('exports.revoked_company_revoked')),
      if (export.hasFailed) ?export.errorSaid(arabic),
    ];
    // Null while the server sent no length: a bar that does not know is honest, one that guesses at a share is not.
    final progress = LinearProgressIndicator(
      value: total != null && total! > 0 ? (written / total!).clamp(0, 1) : null,
      borderRadius: BorderRadius.circular(Corner.pill),
      minHeight: 6,
    );

    if (!leads) {
      return Row(
        children: [
          Expanded(
            child: EntryRow(
              name: export.title(arabic),
              about: [?export.kindSaid(arabic), formats.facts(facts)].join('\n'),
              state: state,
              way: export.isDownloadable ? Signs.share : null,
              goesOn: export.isDownloadable,
              onTap: export.isDownloadable && !isBusy ? onTake : null,
              beneath: notes.isEmpty && !isBusy
                  ? null
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.one,
                      children: [
                        for (final note in notes) ProseText(note, style: context.type.bodySmall),
                        if (isBusy) progress,
                      ],
                    ),
            ),
          ),
          if (export.isStoppable)
            RoundAct(Signs.stop, says: strings('exports.cancel'), onPressed: onStop),
        ],
      );
    }

    return Tile(
      rank: Rank.lead,
      title: strings('exports.latest'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            ProseText(export.title(arabic), style: context.type.headlineSmall),
            if (export.kindSaid(arabic) case final kind?)
              ProseText(kind, style: context.type.bodyMedium),
            ?state,
            Text(
              formats.facts(facts),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
            for (final note in notes) ProseText(note, style: context.type.bodySmall),
            if (isBusy || export.isRunning)
              Padding(
                padding: const EdgeInsets.only(top: Space.two),
                child: isBusy ? progress : const LinearProgressIndicator(minHeight: 6),
              ),
            const SizedBox(height: Space.one),
            if (export.isDownloadable)
              Act(
                strings('exports.share'),
                kind: ActKind.main,
                sign: Signs.share,
                isWide: true,
                isUnderWay: isBusy,
                onPressed: isBusy ? null : onTake,
              )
            else if (export.isStoppable)
              Act(strings('exports.cancel'), sign: Signs.stop, isWide: true, onPressed: onStop),
          ],
        ),
      ),
    );
  }
}
