/// Files on a conversation — المرفقات.
///
/// A file the reader sends in is supplementary material, never a correction to the ledger:
/// nothing here writes to Odoo and nothing here changes a figure. The server reads the file,
/// decides what it got out of it, and says so; this screen prints that account and does not
/// improve on it. A scan nothing was read from is shown as one, and a file whose words were
/// recognised from a picture says that they may be wrong, because a reader told neither will
/// assume the answer covered the invoice as it stands.
///
/// Carrying a file on a question is a choice, and it is shown as one: a chip the reader ticks.
/// A file that could not be read cannot be carried — there would be nothing to carry — so its
/// chip is disabled rather than quietly ignored.
///
/// Text inside a document is quoted material. If a file tries to give the assistant
/// instructions the server flags it and the flag is printed here, so the reader learns that
/// someone tried it rather than only the server knowing.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../models/assistant.dart';
import '../../theme/app_theme.dart';
import '../kit/signs.dart';
import '../widgets/page_certainty.dart';

/// The band above the composer: one chip per file, plus a line when something needs saying.
class AttachmentBar extends StatelessWidget {
  const AttachmentBar({
    super.key,
    required this.files,
    required this.carried,
    required this.onToggle,
    required this.onManage,
  });

  final List<Attachment> files;

  /// Ids of the files this question is about.
  final Set<int> carried;

  final void Function(Attachment file) onToggle;
  final VoidCallback onManage;

  @override
  Widget build(BuildContext context) {
    if (files.isEmpty) return const SizedBox.shrink();

    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final unread = files.where((file) => !file.readable).length;
    final flagged = files.where((file) => file.warnings.isNotEmpty).length;

    return Padding(
      padding: const EdgeInsetsDirectional.fromSTEB(12, 0, 12, 4),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          SizedBox(
            height: 48,
            child: Row(
              children: [
                Expanded(
                  child: ListView.separated(
                    scrollDirection: Axis.horizontal,
                    itemCount: files.length,
                    separatorBuilder: (_, _) => const SizedBox(width: 6),
                    itemBuilder: (_, index) =>
                        _FileChip(file: files[index], carried: carried, onToggle: onToggle),
                  ),
                ),
                IconButton(
                  key: const Key('assistant.files'),
                  tooltip: strings('assistant.filesManage'),
                  icon: const Icon(Signs.more, size: 20),
                  onPressed: onManage,
                ),
              ],
            ),
          ),

          // One line under the chips, and it always starts with how many files there are:
          // only two or three chips fit on a handset, so without the count a reader scrolls
          // past a file without knowing one was there. What follows is whichever of these
          // matters most — a file nothing was read from, a file carrying text aimed at the
          // assistant, or simply how many the next question is about.
          GestureDetector(
            onTap: onManage,
            child: Padding(
              padding: const EdgeInsets.only(top: 2, bottom: 2),
              child: Text(
                [
                  '${strings.plural('assistant.filesOn', files.length)}.',
                  if (unread > 0)
                    strings.plural('assistant.filesUnread', unread)
                  else if (flagged > 0)
                    strings.plural('assistant.filesFlagged', flagged)
                  else
                    strings.plural('assistant.filesCarried', carried.length, {
                      'n': '${carried.length}',
                    }),
                ].join(' '),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  color: unread > 0 || flagged > 0
                      ? PremierColors.of(context).warning
                      : colors.muted,
                  height: 1.4,
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _FileChip extends StatelessWidget {
  const _FileChip({required this.file, required this.carried, required this.onToggle});

  final Attachment file;
  final Set<int> carried;
  final void Function(Attachment file) onToggle;

  @override
  Widget build(BuildContext context) {
    final on = carried.contains(file.id);

    return FilterChip(
      selected: on,
      // A file nothing was read from cannot be the subject of a question. Disabled, not
      // hidden: it is on the conversation and the reader has to be able to see that it is.
      onSelected: file.readable ? (_) => onToggle(file) : null,
      avatar: file.readable
          ? null
          : Icon(Signs.alert, size: 16, color: PremierColors.of(context).warning),
      visualDensity: VisualDensity.compact,
      label: ConstrainedBox(
        // Narrow on purpose. A wider chip looks better with one file and hides the second
        // and third on a handset, and which files a question is about is the whole point of
        // the row.
        constraints: const BoxConstraints(maxWidth: 124),
        child: Text(
          file.name,
          // The file's own name, isolated: an Arabic interface with a Latin filename must
          // not move the extension to the wrong end of it.
          textDirection: TextDirection.ltr,
          overflow: TextOverflow.ellipsis,
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ),
    );
  }
}

/// The whole list, with what the server made of each file and what can be done about it.
class AttachmentSheet extends StatelessWidget {
  const AttachmentSheet({
    super.key,
    required this.files,
    required this.carried,
    required this.limits,
    required this.onToggle,
    required this.onRemove,
    required this.onShare,
    this.isFull = false,
  });

  final List<Attachment> files;
  final Set<int> carried;
  final AttachmentLimits limits;

  /// One question carries no more than it does now: another file is taken only where one of these is put back.
  final bool isFull;

  final void Function(Attachment file) onToggle;
  final Future<void> Function(Attachment file) onRemove;
  final Future<void> Function(Attachment file) onShare;

  @override
  Widget build(BuildContext context) {
    // The files that need the reader's attention first: one nothing was read from, then one
    // carrying a warning. On a phone the rest of the list is a scroll away, and the row that
    // matters must not be the one below the fold.
    final ordered = [...files]
      ..sort((a, b) {
        int weight(Attachment file) => file.readable ? (file.warnings.isEmpty ? 2 : 1) : 0;
        return weight(a) - weight(b);
      });

    // Its name and how many one question takes stand in the head of the sheet.
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (isFull && files.any((file) => file.readable && !carried.contains(file.id)))
          Text(
            Strings.of(context).plural('assistant.tooManyCarried', limits.perQuestion),
            style: Theme.of(context).textTheme.bodyMedium,
          ),
        for (final file in ordered)
          _FileRow(
            file: file,
            carried: carried.contains(file.id),
            isShut: isFull && !carried.contains(file.id),
            onToggle: () => onToggle(file),
            onRemove: () => onRemove(file),
            onShare: () => onShare(file),
          ),
      ],
    );
  }
}

class _FileRow extends StatelessWidget {
  const _FileRow({
    required this.file,
    required this.carried,
    required this.isShut,
    required this.onToggle,
    required this.onRemove,
    required this.onShare,
  });

  final Attachment file;
  final bool carried;

  /// It could be read and cannot be taken along: the question carries as many as it may.
  final bool isShut;
  final VoidCallback onToggle;
  final Future<void> Function() onRemove;
  final Future<void> Function() onShare;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final theme = Theme.of(context);

    // Under the name and not under the tick, so that each file reads as one.
    Widget under(Widget says) => Padding(
      padding: const EdgeInsetsDirectional.only(start: 56, bottom: Space.one),
      child: says,
    );

    final canTick = file.readable && !isShut;
    final names = CheckboxListTile(
      value: carried,
      onChanged: canTick ? (_) => onToggle() : null,
      controlAffinity: ListTileControlAffinity.leading,
      contentPadding: EdgeInsets.zero,
      dense: true,
      // Nothing was read from it, or the question is full: its box is only a trace.
      side: canTick ? null : BorderSide(color: context.shades.line, width: 1.5),
      title: Text(
        file.withheld ? strings('assistant.fileNameWithheld') : file.name,
        textDirection: file.withheld ? null : TextDirection.ltr,
        // Read from the left, and standing where the page begins.
        textAlign: Directionality.of(context) == TextDirection.rtl
            ? TextAlign.right
            : TextAlign.left,
        style: theme.textTheme.titleSmall,
      ),
      // What was actually read out of the file, not a sentence saying it went well.
      // A reader comparing "5 rows" against the spreadsheet they sent can tell at a
      // glance that a sheet was missed.
      subtitle: Text(
        read(strings, file),
        // Chrome, not data: this line is the reader's own language with two Latin runs
        // in it — the extension and the size — so it follows the ambient direction and
        // lets the bidi algorithm keep each run whole. Forced to LTR the separators
        // resolved the other way and `1 KB` came apart, the size landing against the
        // wrong word. The dashboard lays the same line out the same way.
        style: theme.textTheme.bodySmall?.copyWith(
          color: colors.muted,
          fontFeatures: const [FontFeature.tabularFigures()],
        ),
      ),
    );
    // What may no longer be read may not be fetched or deleted either.
    final acts = [
      if (!file.withheld && !file.shut)
        IconButton(
          tooltip: strings('assistant.fileShare'),
          onPressed: onShare,
          icon: const Icon(Signs.share, size: 20),
        ),
      if (!file.withheld)
        IconButton(
          tooltip: strings('app.delete'),
          onPressed: onRemove,
          color: context.shades.text2,
          icon: const Icon(Signs.trash, size: 20),
        ),
    ];
    // In large letters the two acts would leave the name of the file half a line.
    final isLarge = MediaQuery.textScalerOf(context).scale(16) > 19;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (isLarge)
          names
        else
          Row(
            children: [
              Expanded(child: names),
              ...acts,
            ],
          ),
        // A sentence only where there is something to say. A file that was read says so by
        // being readable; a scan with no text layer, or one whose words came out of a
        // picture, has to say it in words, because silence there reads as success.
        if (!file.readable || file.recognition != null)
          under(
            Text(
              file.detail,
              style: theme.textTheme.bodySmall?.copyWith(color: colors.muted, height: 1.5),
            ),
          ),

        for (final warning in file.warnings)
          under(
            Text(
              warning,
              style: theme.textTheme.bodySmall?.copyWith(
                color: PremierColors.of(context).warning,
                height: 1.5,
              ),
            ),
          ),

        if (file.recognition case final seen?) under(PageCertainty(seen)),
        if (isLarge && acts.isNotEmpty)
          Row(mainAxisAlignment: MainAxisAlignment.end, children: acts),
      ],
    );
  }

  /// First-strong isolate and pop, by code point: a literal one is unreadable in source and
  /// the repository's lint refuses it.
  static final _isolate = String.fromCharCode(0x2068);
  static final _pop = String.fromCharCode(0x2069);

  /// Wraps a run in an isolate so the bidi algorithm cannot take it apart or move its pieces
  /// against the surrounding sentence. `1 KB` inside an Arabic line is the case that matters:
  /// without this the separators either side resolve against it and the size drifts away
  /// from the word it belongs to, differently in a browser and on a handset.
  static String _whole(String run) => '$_isolate$run$_pop';

  /// `CSV, 5 rows, 1 KB`, in the reader's language, with the figures isolated.
  static String read(Strings strings, Attachment file) {
    final parts = <String>[_whole(file.extension.toUpperCase())];

    if (file.sheets != null) {
      parts.add(strings.plural('assistant.fileSheets', file.sheets!));
    }
    if (file.pages != null) {
      parts.add(strings.plural('assistant.filePages', file.pages!));
    }
    if (file.rows != null) {
      parts.add(strings.plural('assistant.fileRows', file.rows!));
    }

    parts.add(_whole(size(file.bytes)));

    if (file.truncated) parts.add(strings('assistant.fileTruncated'));

    return Formats(strings.locale.languageCode).facts(parts);
  }

  /// Rounded, with a floor of one kilobyte — deliberately the same arithmetic as the
  /// dashboard's. The two clients show the reader the same file, and a phone that rounded
  /// up where the browser rounded to nearest would put 5 KB beside the browser's 4 KB and
  /// leave an owner wondering which of them had the file.
  static String size(int bytes) {
    if (bytes <= 0) return '';
    final mb = bytes / (1024 * 1024);
    if (mb >= 0.1) return '${mb.toStringAsFixed(1)} MB';
    final kb = (bytes / 1024).round();
    return '${kb < 1 ? 1 : kb} KB';
  }
}
