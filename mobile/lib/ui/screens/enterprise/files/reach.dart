/// How far each source of files is brought: a lane for each over the same days, and what is to be done next with them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, amidLine;
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated, readersEdge;
import '../../legal/act_sheet.dart' show formatsOf;
import 'file_words.dart';

String? _stateOf(Json file) => mapOf(file['state'])['key'] as String?;

bool isWaiting(Json file) => const {'looked', 'stopped'}.contains(_stateOf(file));

/// The sources as they want a hand: one whose file waits, then by how far it is brought, then those whose files name no
/// days, and last what nothing came for.
List<Json> byReach(List<Json> sources, List<Json> files) {
  final waits = {
    for (final one in files)
      if (isWaiting(one)) mapOf(one['source'])['id'],
  };
  int rank(Json one) => waits.contains(one['id'])
      ? 0
      : one['covered_to'] != null
      ? 1
      : one['has_files'] == true
      ? 2
      : 3;

  return [...sources]..sort((one, other) {
    final by = rank(one) - rank(other);

    return by != 0 ? by : '${one['covered_to'] ?? ''}'.compareTo('${other['covered_to'] ?? ''}');
  });
}

DateTime _dayOf(String day) => DateTime.parse('${day}T00:00:00Z');

/// Where a file lies on the days: those it holds, or the day it was brought where it names none.
({DateTime from, DateTime to, bool isStroke})? _spanOf(Json file) {
  final from = file['from'] as String?;
  final came = mapOf(file['looked'])['at'] as String?;
  if (from != null) {
    return (from: _dayOf(from), to: _dayOf('${file['to'] ?? from}'), isStroke: false);
  }
  if (came == null) return null;
  final day = _dayOf(Formats.apiDate(Formats.toBusiness(DateTime.parse(came))));

  return (from: day, to: day, isStroke: true);
}

/// A lane for each source, the one that wants a hand first. What it is and the way to bring its next file open under it.
class ReachLanes extends StatefulWidget {
  const ReachLanes({super.key, required this.sources, required this.files, required this.onBring});

  final List<Json> sources;
  final List<Json> files;
  final ValueChanged<Json> onBring;

  @override
  State<ReachLanes> createState() => _ReachLanesState();
}

class _ReachLanesState extends State<ReachLanes> {
  static const int _inSight = 4;
  bool _isWhole = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String t(String key, [Map<String, Object?>? args]) => strings('enterprise.files.$key', args);
    final spans = [
      for (final one in widget.files)
        if (_spanOf(one) case final span?) (file: one, span: span),
    ];
    final today = _dayOf(Formats.apiDate(Formats.toBusiness(DateTime.now().toUtc())));
    final first = spans.fold(
      today,
      (least, one) => one.span.from.isBefore(least) ? one.span.from : least,
    );
    final last = spans.fold(today, (most, one) => one.span.to.isAfter(most) ? one.span.to : most);
    final all = byReach(widget.sources, widget.files);
    final shown = _isWhole || all.length <= _inSight + 1 ? all : all.take(_inSight).toList();

    Widget lane(Json source) {
      final its = [
        for (final one in spans)
          if (mapOf(one.file['source'])['id'] == source['id']) one,
      ];
      final news = its.where((one) => _stateOf(one.file) != 'taken').firstOrNull;
      final about = formats.facts([
        if (source['covered_to'] case final String day)
          t('source.covered', {'day': isolated(formats.dayInList(day))})
        else if (source['has_files'] != true)
          t('source.none')
        else if (its.any((one) => one.span.isStroke))
          t('reach.noDays'),
        if (news != null) amidLine(nameOf(strings, news.file['state']) ?? ''),
      ]);

      return FoldRow(
        key: ValueKey('source.${source['id']}'),
        name: isolated('${source['name']}'),
        // All of its files are further back than the list was read: what it is, is known without them.
        about: about.isEmpty ? nameOf(strings, source['kind']) ?? '' : about,
        beneath: ExcludeSemantics(
          child: SizedBox(
            height: Space.four,
            width: double.infinity,
            child: CustomPaint(
              painter: _Lane(
                context,
                [for (final one in its) (state: _stateOf(one.file) ?? '', span: one.span)],
                first,
                last.difference(first).inDays + 1,
              ),
            ),
          ),
        ),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.two,
          children: [
            Text(
              formats.facts([
                nameOf(strings, source['kind']),
                if (source['currency'] case final String currency) isolated(currency),
              ]),
            ),
            Act(
              t('bring.title'),
              key: ValueKey('bring.${source['id']}'),
              onPressed: () => widget.onBring(source),
            ),
          ],
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final one in shown) lane(one),
        if (spans.isNotEmpty)
          ExcludeSemantics(
            child: DefaultTextStyle.merge(
              style: context.type.bodySmall,
              child: Row(
                textDirection: TextDirection.ltr,
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    isolated(formats.dayInList(Formats.apiDate(first))),
                    textDirection: Directionality.of(context),
                  ),
                  Text(
                    last.isAfter(today)
                        ? isolated(formats.dayInList(Formats.apiDate(last)))
                        : t('reach.today'),
                  ),
                ],
              ),
            ),
          ),
        if (shown.length < all.length || _isWhole)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink.folds(
              strings('enterprise.hub.showAll'),
              isOpen: _isWhole,
              onPressed: () => setState(() => _isWhole = !_isWhole),
            ),
          ),
      ],
    );
  }
}

/// The days of one source from left to right, today at their end. What is taken in is whole, what waits is an outline,
/// what was taken back is broken; a file that names no days is a stroke on the day it was brought.
class _Lane extends Painted {
  _Lane(super.context, this.files, this.first, this.days);

  final List<({String state, ({DateTime from, DateTime to, bool isStroke}) span})> files;
  final DateTime first;
  final int days;

  @override
  List<Object?> get drawn => [...files, first, days];

  @override
  void paint(Canvas canvas, Size size) {
    const high = 12.0;
    final middle = size.height / 2;
    Paint line(Color colour, double wide) => Paint()
      ..color = colour
      ..style = PaintingStyle.stroke
      ..strokeCap = StrokeCap.round
      ..strokeWidth = wide;
    void broken(Offset from, double to, double y, Paint brush) {
      for (var at = from.dx; at < to; at += 8) {
        canvas.drawLine(Offset(at, y), Offset(at + 3 > to ? to : at + 3, y), brush);
      }
    }

    if (files.isEmpty) {
      broken(Offset(1, middle), size.width, middle, line(hues.mute.hue, 1.5));

      return;
    }
    canvas.drawLine(Offset(0, middle), Offset(size.width, middle), line(shades.line, 1.5));
    for (final (:state, :span) in files.reversed) {
      final from = size.width * span.from.difference(first).inDays / days;
      final to = size.width * (span.to.difference(first).inDays + 1) / days;
      final least = span.isStroke ? 5.0 : high;
      final left = (to - from < least ? (from + to - least) / 2 : from).clamp(
        0.0,
        size.width - least,
      );
      final wide = to - from < least ? least : to - from;
      final box = RRect.fromRectAndRadius(
        span.isStroke
            ? Rect.fromLTWH(left, 1, wide, size.height - 2)
            : Rect.fromLTWH(left, middle - high / 2, wide, high),
        const Radius.circular(high / 2),
      );
      // The line is no part of what lies on it.
      canvas.drawRRect(box.inflate(2), Paint()..color = shades.tile);
      switch (state) {
        case 'taken':
          canvas.drawRRect(box, Paint()..color = hues.teal.hue);
        case 'undone' || 'let_go':
          final brush = line(hues.mute.hue, 1.5);
          broken(Offset(left + 3, 0), left + wide - 2, middle - high / 2, brush);
          broken(Offset(left + 3, 0), left + wide - 2, middle + high / 2, brush);
        default:
          canvas.drawRRect(
            box.deflate(1.25),
            line(state == 'stopped' ? hues.coral.hue : hues.lime.hue, 2.5),
          );
      }
    }
  }
}

/// The next step: a file that waits for this reader, on lime; one that is being worked on; else the source that is
/// furthest behind, with bringing its next file.
class NextFile extends StatelessWidget {
  const NextFile({
    super.key,
    required this.sources,
    required this.files,
    required this.onOpen,
    required this.onBring,
    this.grip,
    this.isAbove = false,
  });

  final List<Json> sources;
  final List<Json> files;
  final ValueChanged<Json> onOpen;
  final ValueChanged<Json> onBring;
  final Cuts? grip;

  /// It opens the page, and the lanes hold on to its foot.
  final bool isAbove;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('enterprise.files.$key', args);
    final head = isAbove ? null : grip;
    final waiting = files.where(isWaiting).toList();
    final first = waiting.firstOrNull ?? files.where(isUnderWay).firstOrNull;
    final behind = byReach(sources, files).firstOrNull;

    return Tile(
      rank: waiting.isEmpty ? Rank.usual : Rank.signal,
      block: waiting.isEmpty && first != null ? (hues) => hues.sky : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              head,
              child: Headline(
                first == null ? t('next.title') : nameOf(strings, first['state']) ?? '',
              ),
            ),
            if (first != null) ...[
              Text(
                isolated('${first['name']}'),
                style: context.type.titleLarge,
                textAlign: readersEdge(context),
              ),
              Text(_holds(strings, first)),
              for (final one in waiting.skip(1))
                EntryRow(
                  name: isolated('${one['name']}'),
                  about: _holds(strings, one),
                  goesOn: true,
                  onTap: () => onOpen(one),
                ),
              AboveGrip(
                isAbove ? grip : null,
                child: Act(
                  t('next.look'),
                  key: const ValueKey('files.first'),
                  kind: waiting.isEmpty ? ActKind.usual : ActKind.main,
                  isWide: !isAbove,
                  onPressed: () => onOpen(first),
                ),
              ),
            ] else if (behind != null) ...[
              Text(
                isolated('${behind['name']}'),
                style: context.type.titleLarge,
                textAlign: readersEdge(context),
              ),
              Text(switch (behind['covered_to']) {
                final String day => t('source.covered', {
                  'day': isolated(formatsOf(context).dayInList(day)),
                }),
                _ => nameOf(strings, behind['kind']) ?? '',
              }),
              Act(
                t('bring.title'),
                key: const ValueKey('files.next'),
                kind: ActKind.main,
                isWide: true,
                onPressed: () => onBring(behind),
              ),
            ],
          ],
        ),
      ),
    );
  }

  static String _holds(Strings strings, Json file) => [
    ?nameOf(strings, file['kind']),
    isolated('${mapOf(file['source'])['name'] ?? ''}'),
  ].join('\n');
}
