/// One brief as this reader may read it: when it was written and who took it on, what it came to, and its
/// points. Told, nothing changed, not known and not open to them are four answers, and none of them is
/// drawn as another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../guard/guard_words.dart' as guard show say, signalOfSource;
import '../parts/said.dart';
import '../parts/words.dart' show PartsBelow;
import 'brief_work.dart';
import 'office_parts.dart';

class BriefHead extends StatefulWidget {
  const BriefHead(this.brief, {super.key, required this.desk, this.isOnItsOwn = true});

  final Json brief;
  final OfficeDesk desk;

  /// It stands on its own page, and not on the page of the day, which leads there.
  final bool isOnItsOwn;

  @override
  State<BriefHead> createState() => _BriefHeadState();
}

class _BriefHeadState extends State<BriefHead> {
  /// The brief put into words by a model. They are read here and kept nowhere.
  Json? _words;

  @override
  void didUpdateWidget(BriefHead old) {
    super.didUpdateWidget(old);
    if (old.brief['id'] != widget.brief['id']) _words = null;
  }

  @override
  Widget build(BuildContext context) {
    final (brief, desk) = (widget.brief, widget.desk);
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final marks = mapOf(brief['marks']);
    final acts = [
      if (!isTaken(brief)) takeOnAct(context, brief['id'], desk),
      if (desk.mayPrepare) followUpAct(context, brief, desk),
      if (desk.mayWord) _putIntoWords(context),
      if (desk.mayTakeAlong) ...fileActs(context, brief, desk),
    ];

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Semantics(
            header: true,
            child: ProseText(sentence(context, brief['title']) ?? '', style: theme.titleLarge),
          ),
          if (sentence(context, brief['came_to']) case final came?)
            ProseText(came, style: theme.titleMedium),
          if (brief['severity'] case final String severity)
            Align(alignment: AlignmentDirectional.centerStart, child: SeverityChip(severity)),
          ProseText(
            strings.isArabic
                ? _about(context, brief).join('، ')
                : _about(context, brief).join(', '),
            style: theme.bodySmall,
          ),
          ProseText(takenBy(context, marks), style: theme.bodySmall),
          if (brief['later_edition'] case final later?)
            NoteBox(
              tone: Urgency.warning,
              lines: [say(context, 'brief.later')],
              action: switch (desk.tap(context, _addressOf(later, desk))) {
                final open? => LinkLine(say(context, 'brief.openLater'), open),
                null => null,
              },
            ),
          if (!widget.isOnItsOwn)
            if (desk.tap(context, brief['link'] as String?) case final open?)
              LinkLine(say(context, 'brief.toPage'), open),
          if (acts.isNotEmpty)
            ActBar(
              first: acts.first,
              others: acts.sublist(1),
              firm: brief['kind'] == 'event' && !isTaken(brief),
            ),
          if (_words case final words?) ...[
            Directionality(
              textDirection: words['language'] == 'ar' ? TextDirection.rtl : TextDirection.ltr,
              child: ProseText('${words['text']}'),
            ),
            ProseText(
              say(context, 'acts.wordsBy', {'at': at(context, words['written_at'])}),
              style: theme.bodySmall,
            ),
          ],
        ],
      ),
    );
  }

  static String _addressOf(Object? brief, OfficeDesk desk) =>
      '/strategy/briefings/$brief?entity=${desk.subject.company['id']}';

  static List<String> _about(BuildContext context, Json brief) => [
    say(context, 'brief.written', {'at': at(context, brief['made_at'])}),
    say(context, 'brief.because.${brief['because']}'),
    say(context, 'brief.edition', {'n': countOf(context, brief['edition'])}),
  ];

  PageAct _putIntoWords(BuildContext context) => PageAct.taking(say(context, 'acts.words'), (
    page,
  ) async {
    final brief = widget.brief['id'];
    final words = await widget.desk.repository.words(brief, Strings.of(page).locale.languageCode);
    // Another brief can stand here by now, and these words are not about it.
    if (mounted && widget.brief['id'] == brief) setState(() => _words = words);

    return null;
  });
}

class BriefBody extends StatelessWidget {
  const BriefBody(this.brief, {super.key, required this.desk});

  final Json brief;
  final OfficeDesk desk;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme;
    final sections = rowsOf(brief['sections']);
    // Points can be left out because there are too many. What says so is told, too.
    bool isTold(Json one) =>
        one['state'] == 'told' && (rowsOf(one['facts']).isNotEmpty || howMany(one['more']) > 0);
    // A part none of whose points is open to them told something, and not that nothing happened.
    bool isClosed(Json one) =>
        one['state'] == 'withheld' ||
        one['state'] == 'told' && !isTold(one) && one['some_are_withheld'] == true;
    final lines = rowsOf(brief['lines']);
    final sources = rowsOf(mapOf(brief['rests_on'])['sources']);
    final rest = [
      (
        'nothingChanged',
        [
          for (final one in sections)
            if (one['state'] == 'nothing_changed') one,
        ],
      ),
      ('withheld', sections.where(isClosed).toList()),
    ];

    return PartsBelow([
      for (final one in sections.where(isTold))
        RowsCard(
          key: ValueKey('${one['section']}'),
          title: sentence(context, one['title']) ?? '',
          rows: pointsOf(context, brief, rowsOf(one['facts']), desk),
          most: 5,
          foot: [
            if (howMany(one['more']) case final more when more > 0)
              ProseText(sayMany(context, 'brief.morePoints', more), style: theme.bodySmall),
            if (one['some_are_withheld'] == true) const RegionNotes(isWithheld: true),
          ],
        ),
      NotKnownNote(mapOf(brief['not_known'])),
      if (rest.any((one) => one.$2.isNotEmpty))
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              for (final (key, own) in rest)
                if (own.isNotEmpty)
                  SaidLines([
                    for (final one in own) one['title'],
                  ], title: say(context, 'brief.$key')),
            ],
          ),
        ),
      if (lines.isNotEmpty)
        SectionCard(
          title: say(context, 'brief.lines'),
          subtitle: say(context, 'brief.linesNote'),
          child: LinesOverTime(lines),
        ),
      Card(
        child: Folded(
          title: say(context, 'brief.madeFrom'),
          flush: true,
          children: [
            if (sources.isEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 14),
                child: ProseText(say(context, 'brief.noSources')),
              ),
            for (final one in sources) ...[const Divider(), _source(context, one)],
          ],
        ),
      ),
      if (brief['withheld'] == true)
        ProseText(say(context, 'brief.somethingWithheld'), style: theme.bodySmall),
    ]);
  }

  static Widget _source(BuildContext context, Json one) => RowTile(
    title: _opening(sentence(context, one['name'])),
    chips: [
      StateChip(_opening(sentence(context, one['state_said'])), guard.signalOfSource(one['state'])),
    ],
    lines: [
      '${guard.say(context, 'guardians.read')}: '
          '${isolated(moment(context, one['last_read']) ?? guard.say(context, 'guardians.neverRead'))}',
    ],
  );

  /// The server's words for a source stand inside sentences too, so they begin small. Here they begin a row.
  static String _opening(String? words) =>
      words == null || words.isEmpty ? '' : '${words[0].toUpperCase()}${words.substring(1)}';
}
