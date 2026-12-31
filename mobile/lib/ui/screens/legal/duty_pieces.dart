/// What the pages about duties are drawn with on a handset: a status as a word, what is confirmed
/// wrong, what nobody has recorded, and a sheet that first has to ask who can be chosen.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Figure;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';

Color? statusTone(BuildContext context, Object? status) {
  final colors = PremierColors.of(context);

  return switch (status) {
    'non_compliant' => colors.negative,
    'at_risk' => colors.warning,
    'under_review' => colors.info,
    'compliant' => colors.positive,
    _ => null,
  };
}

class StatusWord extends StatelessWidget {
  const StatusWord(this.status, {super.key});

  final Object? status;

  @override
  Widget build(BuildContext context) =>
      StatusChip(Strings.of(context)('legal.status.$status'), tone: statusTone(context, status));
}

/// Duties shown not to be met, and critical risks a person or an authority has confirmed.
///
/// Above every share and every filter. A share can be high while one of these stands, and a filter
/// that hid one would look exactly like its being over.
class ConfirmedFindings extends StatelessWidget {
  const ConfirmedFindings(
    this.found, {
    super.key,
    required this.link,
    this.named = false,
    this.grip,
    this.today,
    this.asked = const {},
  });

  /// The corner taken out of its foot, where the share under it grips in. What is said of that share stands beside it.
  final Cuts? grip;

  /// The `confirmed_critical` block of an answer.
  final Json found;

  /// Opens a record by its address, or null where this phone has no page for it.
  final VoidCallback? Function(String address) link;

  /// Name the entity on each line, where the answer covers more than one.
  final bool named;

  /// The day the answer is of, `2026-12-31`. With it the first one leads with how long ago its day was.
  final String? today;

  /// What this reader is asked to do about one of them, by the address of its record.
  final Map<String, List<String>> asked;

  /// The address of the record behind one of them.
  static String addressOf(Json item) =>
      '/legal/${item['kind'] == 'risk' ? 'risks' : 'status'}/${item['id']}'
      '?entity=${mapOf(item['legal_entity'])['id']}';

  @override
  Widget build(BuildContext context) {
    final count = (found['count'] as num?)?.toInt() ?? 0;
    if (count == 0) return const SizedBox.shrink();

    final strings = Strings.of(context);
    final items = rowsOf(found['items']);

    // What is known to be wrong is the block of coral of the page. Where nothing is, there is none.
    return Tile(
      grip: grip,
      block: (hues) => hues.coral,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            Row(
              spacing: Space.two,
              children: [
                const Icon(Signs.alert, size: 20),
                Expanded(child: Headline(strings('legal.duty.confirmed'))),
              ],
            ),
            if (grip == null)
              ProseText(strings('legal.duty.confirmedNote'), style: context.type.bodySmall),
            for (final (at, item) in items.indexed) _one(context, strings, item, leads: at == 0),
            if (count > items.length)
              Text(
                strings.plural('legal.duty.confirmedMore', count - items.length),
                style: context.type.bodySmall,
              ),
            if (grip != null)
              AboveGrip(
                grip,
                child: ProseText(
                  strings('legal.duty.confirmedNote'),
                  style: context.type.bodySmall,
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// One of them: what it is, whose, and why it is held to be so. The first leads with how long ago its day was, for that is
  /// what grows while nobody does anything.
  Widget _one(BuildContext context, Strings strings, Json item, {required bool leads}) {
    final small = context.type.bodySmall;
    final risk = item['kind'] == 'risk';
    final entity = mapOf(item['legal_entity']);
    final place = nameOf(strings, item['place']);
    final due = item['due_on'] as String?;
    final address = addressOf(item);
    final open = link(address);
    final far = switch ((due, today)) {
      (final day?, final now?) when leads => howFar(strings, daysBetween(now, day)),
      _ => null,
    };

    return RowTouch(
      onTap: open,
      padding: EdgeInsets.only(top: leads ? 0 : Space.two, bottom: Space.one),
      child: Row(
        spacing: Space.two,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 2,
              children: [
                if (far != null)
                  MediaQuery.withClampedTextScaling(
                    maxScaleFactor: 1.25,
                    child: Text(far, style: FigureSize.high.words(context)),
                  ),
                // A risk's own words can name people, so it is called what it is and read where they may be.
                Text(
                  risk
                      ? strings('legal.duty.confirmedRisk')
                      : isolated(saidOf(strings, item['title']) ?? ''),
                  style: leads ? context.type.titleMedium : context.type.titleSmall,
                ),
                ProseText(
                  together(strings, [
                    if (named) isolated(nameOf(strings, entity) ?? ''),
                    risk ? place : placeAndPeriod(strings, place, item['period_key']),
                  ]),
                  style: small,
                ),
                if (saidOf(strings, item['because']) case final why?) ProseText(why, style: small),
                if (due != null) LabelledDay(strings('legal.duty.due'), due),
                if (asked[address] case final words? when words.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: Space.one),
                    child: Row(
                      spacing: Space.two,
                      children: [
                        const Icon(Signs.flag, size: 16),
                        Expanded(
                          child: ProseText(
                            together(strings, [
                              for (final (at, one) in words.indexed) at == 0 ? one : amidLine(one),
                            ]),
                            style: context.type.titleSmall,
                          ),
                        ),
                      ],
                    ),
                  ),
              ],
            ),
          ),
          if (open != null) const Icon(Signs.onward, size: 18),
        ],
      ),
    );
  }
}

/// A day after the word that says what it is the day of.
class LabelledDay extends StatelessWidget {
  const LabelledDay(this.label, this.day, {super.key, this.tone});

  final String label;
  final String day;
  final Urgency? tone;

  @override
  Widget build(BuildContext context) => Text.rich(
    TextSpan(
      text: '$label ',
      children: [
        TextSpan(
          text: isolated(formatsOf(context).date(day)),
          style: TextStyle(
            color: toneColor(context, tone) ?? PremierColors.of(context).text,
            fontWeight: FontWeight.w500,
          ),
        ),
      ],
    ),
    style: Theme.of(context).textTheme.bodyMedium,
  );
}

/// What nobody has told this platform, and where to go and tell it.
///
/// One piece can hold up nine filings, so it is one line and names them.
class MissingPieces extends StatelessWidget {
  const MissingPieces(this.pieces, {super.key, required this.title, required this.link, this.note});

  final List<Json> pieces;
  final String title;
  final String? note;
  final VoidCallback? Function(String address) link;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Panel(
      title: title,
      note: note,
      rows: [
        for (final piece in pieces) PanelRow(children: linesOf(context, strings, piece, link)),
      ],
    );
  }

  /// One of them: what it is, why it is wanted, what it holds up and where it is told.
  static List<Widget> linesOf(
    BuildContext context,
    Strings strings,
    Json piece,
    VoidCallback? Function(String address) link,
  ) {
    final theme = Theme.of(context);
    final cure = mapOf(piece['remediation']);
    final waiting = {
      for (final duty in rowsOf(piece['obligations'])) named(saidOf(strings, duty['title'])),
    }.toList();
    final path = cure['path'];
    final open = path is String ? link(path) : null;

    return [
      Text(isolated(pieceName(strings, piece)), style: theme.textTheme.titleMedium),
      ProseText(
        [?saidOf(strings, piece['why']), ?saidOf(strings, cure)].join(' '),
        style: theme.textTheme.bodySmall,
      ),
      if (waiting.isNotEmpty)
        ProseText(
          strings('legal.duty.holdsUp', {'duties': formatsOf(context).list(waiting)}),
          style: theme.textTheme.bodySmall,
        ),
      if (open != null) LinkText(wayOut(strings, '$path'), onTap: open),
    ];
  }
}

/// The same under the line of a panel that opens on them.
class MissingLines extends StatelessWidget {
  const MissingLines(this.pieces, {super.key, required this.link, this.note});

  final List<Json> pieces;
  final String? note;
  final VoidCallback? Function(String address) link;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      if (note case final words? when words.isNotEmpty)
        ProseText(words, style: context.type.bodySmall),
      for (final piece in pieces)
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: MissingPieces.linesOf(context, Strings.of(context), piece, link),
          ),
        ),
    ],
  );
}

/// Where no approved rule says anything: one line a place, its subjects in a sentence, and the dates
/// only where part of the year is covered. Folded, since how many there are is said higher up.
class UncoveredSubjects extends StatelessWidget {
  const UncoveredSubjects(this.places, {super.key, this.note});

  /// `[{name, name_ar, is_switched_off, topics: [{topic, why, periods}]}]`
  final List<Json> places;
  final String? note;

  @override
  Widget build(BuildContext context) {
    return FoldedParts([
      (
        title: Strings.of(context)('legal.duty.uncovered'),
        said: note,
        children: [UncoveredPlaces(places)],
      ),
    ]);
  }
}

/// The places in which something has no approved rule. One whose every subject has a rule comes along and is not named: a
/// name with nothing under it would read as a gap.
List<Json> uncoveredIn(Object? places) => [
  for (final place in rowsOf(places))
    if (place['is_switched_off'] == true || rowsOf(place['topics']).isNotEmpty) place,
];

/// The same under the line of a panel that opens on them.
class UncoveredPlaces extends StatelessWidget {
  const UncoveredPlaces(this.places, {super.key, this.note});

  /// `[{name, name_ar, is_switched_off, topics: [{topic, why, periods}]}]`
  final List<Json> places;
  final String? note;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final formats = formatsOf(context);

    String subject(Json gap) {
      final topic = strings('legal.topic.${gap['topic']}');
      if (gap['why'] != 'part_of_the_year') return topic;

      return strings('legal.duty.partOfYear', {
        'topic': topic,
        'periods': formats.list([
          for (final one in rowsOf(gap['periods']))
            ?formats.range('${one['from']}', '${one['to']}'),
        ]),
      });
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (note case final words?) ...[
          ProseText(words, style: theme.textTheme.bodySmall),
          const SizedBox(height: Space.three),
        ],
        for (final (index, place) in uncoveredIn(places).indexed) ...[
          if (index > 0) const SizedBox(height: 12),
          Text(isolated(nameOf(strings, place) ?? ''), style: theme.textTheme.labelLarge),
          if (place['is_switched_off'] == true)
            ProseText(strings('legal.place.off.brings'), style: theme.textTheme.bodyMedium),
          if (rowsOf(place['topics']) case final gaps when gaps.isNotEmpty)
            ProseText(
              formats.list([for (final gap in gaps) subject(gap)]),
              style: theme.textTheme.bodyMedium,
            ),
        ],
      ],
    );
  }
}

/// A sheet that cannot be drawn before the server has said something: whom a duty can be given to.
class LoadedSheet<T> extends StatefulWidget {
  const LoadedSheet({super.key, required this.load, required this.builder});

  final Future<T> Function() load;
  final Widget Function(BuildContext context, T value) builder;

  @override
  State<LoadedSheet<T>> createState() => _LoadedSheetState<T>();
}

class _LoadedSheetState<T> extends State<LoadedSheet<T>> with Acts {
  T? _value;

  @override
  void initState() {
    super.initState();
    _ask();
  }

  void _ask() => act(() async {
    final read = await widget.load();
    if (mounted) setState(() => _value = read);
  });

  @override
  Widget build(BuildContext context) => switch (_value) {
    final value? => widget.builder(context, value),
    null => Padding(
      padding: const EdgeInsets.fromLTRB(20, 0, 20, 28),
      child: refusals.isEmpty
          ? const PanelSkeleton(rows: 2, panel: false, scrollable: false)
          // As high as what it says, with the way on under the thumb.
          : Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.four,
              children: [
                RefusalNote(refusals),
                Again(Strings.of(context)('app.retry'), onPressed: _ask),
              ],
            ),
    ),
  };
}

/// Opens an address on this phone, for a page that knows whose it is.
VoidCallback? Function(String address) linkerOf(BuildContext context, Desk desk) =>
    (address) => legalLink(context, address, auth: desk.auth, filters: desk.filters);
