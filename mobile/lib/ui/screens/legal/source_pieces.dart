/// What the pages about official texts share on a handset: a changed text as a row, what a source
/// and a text are described with, bringing a text, and reading one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/file_source.dart';
import '../../../data/sources_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'change_screen.dart';
import 'duty_pieces.dart';
import 'paper_pieces.dart';

/// What this reader may do about the law itself. Keeping the sources, deciding what a text is worth
/// and letting this platform read an address are three permissions, and three separate acts.
extension SourceRights on Desk {
  bool _may(String permission) => auth.user?.can(permission) ?? false;

  bool get keepsSources => _may('legal.manage_jurisdictions');
  bool get decidesOnTexts => _may('legal.approve_rules');
  bool get opensTheNetwork => _may('legal.manage_settings');

  /// Say what becomes of something settled under an earlier rule.
  bool get settlesTheEarlier => _may('legal.approve_actions');

  SourcesRepository get law => SourcesRepository(auth.api);
}

Color? healthTone(BuildContext context, Object? code) {
  final colors = PremierColors.of(context);

  return switch (code) {
    'current' => colors.positive,
    'overdue' || 'out_of_reach' => colors.warning,
    'withdrawn' => colors.negative,
    _ => null,
  };
}

Color? changeTone(BuildContext context, Object? code) {
  final colors = PremierColors.of(context);

  return switch (code) {
    'open' => colors.warning,
    'accepted' => colors.positive,
    _ => null,
  };
}

/// Several rows of a card that has its heading elsewhere, a line between each two.
class Ruled extends StatelessWidget {
  const Ruled(this.rows, {super.key});

  final List<Widget> rows;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final (index, row) in rows.indexed) ...[if (index > 0) const Divider(), row],
    ],
  );
}

/// A part of a page that is only there when there is something in it, clear of what stands above.
class OptionalPart extends StatelessWidget {
  const OptionalPart({
    super.key,
    required this.title,
    required this.load,
    required this.rows,
    this.note,
  });

  final String title;
  final String? note;
  final Future<Json> Function() load;

  /// A line of the card for each thing that was found.
  final List<Widget> Function(BuildContext context, Json answer) rows;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: title,
    load: load,
    builder: (context, answer) {
      final found = rows(context, answer);
      if (found.isEmpty) return const SizedBox.shrink();

      return Padding(
        padding: const EdgeInsets.only(top: 14),
        child: Panel(title: title, note: note, rows: found),
      );
    },
  );
}

/// What can be done about one row of a list, under the row and clear of its tap.
class UnderRow extends StatelessWidget {
  const UnderRow({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) =>
      Padding(padding: const EdgeInsets.fromLTRB(16, 0, 16, 12), child: child);
}

/// A text that no longer says what it said: what moved in it, what somebody made of that, whom it
/// concerns and who has it.
class ChangeRow extends StatelessWidget {
  const ChangeRow(
    this.change, {
    super.key,
    required this.onTap,
    this.ofOne = false,
    this.places = const [],
  });

  final Json change;
  final VoidCallback onTap;

  /// They are all of one source, so a row is named by the day it was found on.
  final bool ofOne;
  final List<Json> places;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    final source = mapOf(change['source']);
    final day = isolated(formatsOf(context).date(change['detected_at'] as String?));

    return Padding(
      padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
      child: EntryRow(
        name: ofOne
            ? strings('legal.change.foundOn', {'date': day})
            : isolated(nameOf(strings, source) ?? ''),
        // A source nobody has accepted: what changed in it changes no law here.
        state: !ofOne && mapOf(source['review_state'])['code'] == 'observed'
            ? NewsMark(strings('legal.lawSearch.found.states.observed'))
            : null,
        about: ofOne
            ? null
            : strings('legal.change.placeFound', {
                'place': placeOfSource(strings, source, places),
                'date': day,
              }),
        beneath: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            ProseText(howItDiffers(strings, change['size']), style: context.type.bodyLarge),
            ProseText(
              together(strings, [
                saidOf(strings, change['kind']),
                concerns(strings, change['entities_concerned']),
                heldBy(strings, change),
              ]),
              style: small,
            ),
            // Before anybody has read it there is no day to miss.
            if (change['takes_effect_on'] case final String from)
              LabelledDay(strings('legal.change.from'), from)
            else if (change['read_at'] != null)
              ProseText(strings('legal.change.noDay'), style: small),
          ],
        ),
        goesOn: true,
        onTap: onTap,
      ),
    );
  }
}

/// A changed text that waits, in full and with the way to read it. Of [ofOne] source the source is not named again.
class ChangeInFull extends StatelessWidget {
  const ChangeInFull(
    this.change, {
    super.key,
    required this.onRead,
    this.ofOne = false,
    this.places = const [],
  });

  final Json change;
  final VoidCallback onRead;
  final bool ofOne;
  final List<Json> places;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final source = mapOf(change['source']);
    final small = context.type.bodySmall;
    final day = isolated(formatsOf(context).date(change['detected_at'] as String?));
    final differs = howItDiffers(strings, change['size']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.one,
          children: [
            Text(
              ofOne ? differs : isolated(nameOf(strings, source) ?? ''),
              style: context.type.titleLarge,
            ),
            if (!ofOne) ProseText(differs, style: context.type.titleSmall),
            ProseText(
              ofOne
                  ? strings('legal.change.foundOn', {'date': day})
                  : strings('legal.change.placeFound', {
                      'place': placeOfSource(strings, source, places),
                      'date': day,
                    }),
              style: small,
            ),
            // A source nobody has accepted: what changed in it changes no law here.
            if (!ofOne && mapOf(source['review_state'])['code'] == 'observed')
              NewsMark(strings('legal.lawSearch.found.states.observed')),
            ProseText(
              together(strings, [
                saidOf(strings, change['kind']),
                concerns(strings, change['entities_concerned']),
              ]),
              style: small,
            ),
            ProseText(heldBy(strings, change), style: small),
            if (change['takes_effect_on'] case final String from)
              LabelledDay(strings('legal.change.from'), from)
            else if (change['read_at'] != null)
              ProseText(strings('legal.change.noDay'), style: small),
          ],
        ),
        Act(strings('legal.source.read'), kind: ActKind.bone, onPressed: onRead),
      ],
    );
  }
}

/// Codes and their words as the server sends them, for a menu.
List<(String, String, String?)> choicesOf(Strings strings, Object? rows) => [
  for (final row in rowsOf(rows)) ('${row['code']}', saidOf(strings, row) ?? '', null),
];

/// The form that adds a source, and the one that corrects it. [worded] is what a source can be,
/// [places] the ones it may speak for, and [authorities] every one on record. Which of them can be
/// chosen follows from the place among the [answers].
List<FormAsk> sourceAsks(
  Strings strings,
  Json worded,
  List<Json> places,
  List<Json> authorities,
  Json answers,
) {
  final place = places
      .where((one) => '${one['id']}' == '${answers['jurisdiction_id']}')
      .firstOrNull;
  final names = [
    FormAsk.words('name', strings('legal.source.nameEn'), required: true),
    FormAsk.words('name_ar', strings('legal.source.nameAr')),
  ];

  return [
    FormAsk.choice('jurisdiction_id', strings('legal.source.place'), [
      for (final place in places) ('${place['id']}', isolated(nameOf(strings, place) ?? ''), null),
    ], required: true),
    FormAsk.choice(
      'kind',
      strings('legal.source.kind'),
      choicesOf(strings, worded['kinds']),
      required: true,
    ),
    ...strings.isArabic ? names.reversed : names,
    FormAsk.words(
      'url',
      strings('legal.source.address'),
      hint: strings('legal.source.addressHint'),
    ),
    FormAsk.choice('original_language', strings('legal.source.language'), [
      for (final code in lawLanguages) (code, languageName(strings, code), null),
    ], required: true),
    FormAsk.choice(
      'trust_tier',
      strings('legal.source.weight'),
      choicesOf(strings, worded['trust_tiers']),
      required: true,
    ),
    FormAsk.words(
      'staleness_days',
      strings('legal.source.every'),
      hint: strings('legal.source.everyHint'),
      number: true,
    ),
    FormAsk.yes(
      'text_is_permitted',
      strings('legal.source.mayCopy'),
      hint: strings('legal.source.mayCopyHint'),
    ),
    FormAsk.choice('authority_id', strings('legal.source.authority'), [
      for (final one in authoritiesFor(place, authorities))
        (
          '${one['id']}',
          isolated(nameOf(strings, one) ?? ''),
          mapOf(one['jurisdiction'])['id'] == place?['id']
              ? null
              : nameOf(strings, one['jurisdiction']),
        ),
    ], hint: strings('legal.source.authorityHint')),
    FormAsk.words('document_identifier', strings('legal.source.document')),
    FormAsk.words('terms_note', strings('legal.source.terms'), lines: 3),
  ];
}

/// What of it may stay open: asked for behind one line that names it.
const sourceMayWait = {'authority_id', 'document_identifier', 'terms_note'};

/// The same for a text. What is said beside its words is no law, and is written where somebody has it to say.
const textMayWait = {
  'supersedes_id',
  'published_on',
  'article_section',
  'applicability_note',
  'exceptions_note',
  'translation',
  'translation_language',
  'interpretation',
};

/// One place's authorities are not another's, so the choice is made again.
void settleSource(String name, Json answers) {
  if (name == 'jurisdiction_id') answers.remove('authority_id');
}

/// Which original a text was held beside, and when. Where its source is not itself the original, the
/// official text is named, or nobody could look it up again.
List<FormAsk> _comparedWith(Strings strings, {required bool authoritative}) => [
  FormAsk.words(
    'compared_with',
    strings('legal.source.comparedWith'),
    hint: strings(
      authoritative ? 'legal.source.comparedWithHint' : 'legal.source.comparedWithNeeded',
    ),
    required: !authoritative,
  ),
  FormAsk.words('compared_with_url', strings('legal.source.comparedWithUrl')),
  FormAsk.day(
    'compared_on',
    strings('legal.source.comparedOn'),
    hint: strings('legal.source.comparedOnHint'),
  ),
];

/// The form in which somebody who held a text beside the original says how it came out.
List<FormAsk> comparisonAsks(Strings strings, Json answers, {required bool authoritative}) => [
  FormAsk.choice('outcome', strings('legal.source.cameOut'), [
    for (final how in const ['same', 'differs']) (how, strings('legal.source.outcomes.$how'), null),
  ], required: true),
  if (answers['outcome'] == 'differs')
    FormAsk.words('note', strings('legal.source.whatDiffers'), required: true, lines: 3),
  ..._comparedWith(strings, authoritative: authoritative),
];

/// The form that records a text, given what was answered so far.
///
/// [kinds] is what sort of text it can be, unless a change has said so already, and [earlier] the
/// texts it can replace. Where [wordsKept], its words are on record and are not asked for again. A
/// translation is a copy in other words, so it is asked for only where a copy may be kept.
List<FormAsk> textAsks(
  Strings strings,
  Json answers, {
  required bool mayCopy,
  required bool authoritative,
  required Object? states,
  Object? kinds,
  List<Json> earlier = const [],
  bool wordsKept = false,
}) => [
  FormAsk.words(
    'version_label',
    strings('legal.source.textName'),
    hint: strings('legal.source.textNameHint'),
    required: true,
  ),
  if (kinds != null)
    FormAsk.choice(
      'change_kind',
      strings('legal.change.kind'),
      choicesOf(strings, kinds),
      required: true,
    ),
  if (earlier.isNotEmpty)
    FormAsk.choice('supersedes_id', strings('legal.source.replaces'), [
      for (final text in earlier) ('${text['id']}', isolated('${text['version_label']}'), null),
    ]),
  if (!wordsKept)
    if (mayCopy)
      FormAsk.words('original_text', strings('legal.source.words'), required: true, lines: 6)
    else
      FormAsk.words(
        'evidence_reference',
        strings('legal.source.whereFound'),
        hint: strings('legal.source.whereFoundHint'),
        required: true,
      ),
  FormAsk.day('effective_from', strings('legal.source.from')),
  FormAsk.day('effective_to', strings('legal.source.until')),
  FormAsk.day('published_on', strings('legal.source.publishedOn')),
  FormAsk.words('article_section', strings('legal.source.article')),
  FormAsk.choice(
    'verification_state',
    strings('legal.source.comparedState'),
    choicesOf(strings, states),
  ),
  ...switch (answers['verification_state']) {
    'human_verified' => _comparedWith(strings, authoritative: authoritative),
    'machine_checked' => [
      FormAsk.words(
        'confidence',
        strings('legal.source.confidence'),
        hint: strings('legal.source.confidenceHint'),
        number: true,
      ),
    ],
    _ => const [],
  },
  FormAsk.words(
    'applicability_note',
    strings('legal.source.conditions'),
    hint: strings('legal.source.conditionsHint'),
    lines: 3,
  ),
  FormAsk.words(
    'exceptions_note',
    strings('legal.source.exceptions'),
    hint: strings('legal.source.exceptionsHint'),
    lines: 3,
  ),
  if (mayCopy || wordsKept) ...[
    FormAsk.words(
      'translation',
      strings('legal.source.translation'),
      hint: strings('legal.source.translationHint'),
      lines: 4,
    ),
    if ('${answers['translation'] ?? ''}'.trim().isNotEmpty)
      FormAsk.choice('translation_language', strings('legal.source.translationLanguage'), [
        for (final code in lawLanguages) (code, languageName(strings, code), null),
      ], required: true),
  ],
  FormAsk.words(
    'interpretation',
    strings('legal.source.interpretation'),
    hint: strings('legal.source.interpretationHint'),
    lines: 3,
  ),
];

/// What that form sends. How sure a machine was is typed as a percentage and kept as a part of one.
Json textBody(List<FormAsk> asks, Json answers) {
  final body = filledIn([for (final ask in asks) ask.name], answers);

  return {
    ...body,
    if (body['supersedes_id'] case final earlier?) 'supersedes_id': int.parse('$earlier'),
    if (body['confidence'] case final sure?)
      'confidence': switch (double.tryParse(plainNumber(sure))) {
        final percent? => percent / 100,
        null => sure,
      },
  };
}

/// The first of the codes a menu offers, for a question that opens answered.
String? firstCode(Object? rows) => rowsOf(rows).firstOrNull?['code'] as String?;

/// A text somebody brings to a source, as a file or as its words. It is kept as a copy and compared
/// with the text on record. Null where the source lets nobody copy it, or it is not this reader's
/// to do.
RecordAct? bringText(Desk desk, Strings strings, Json source) {
  if (!desk.keepsSources || source['text_is_permitted'] != true) return null;
  final id = idOf(source['id']);

  return RecordAct.asking(
    strings('legal.source.bring'),
    () => LoadedSheet<List<String>>(
      // Which kinds of file the server reads is the server's to say.
      load: () async => [
        for (final kind in listOf(mapOf((await desk.law.copies(id))['meta'])['accepted_types']))
          '$kind',
      ],
      builder: (context, kinds) => FormSheet(
        title: strings('legal.source.bringOf', {'name': named(nameOf(strings, source))}),
        body: strings('legal.source.bringBody'),
        action: strings('legal.source.bring'),
        held: const {'as': 'file'},
        asks: (answers) => [
          FormAsk.own(
            'as',
            strings('legal.source.bringAs'),
            (value, onChanged, _) => Pick(
              label: strings('legal.source.bringAs'),
              value: '$value',
              choices: [
                ('file', strings('legal.source.aFile')),
                ('words', strings('legal.source.theWords')),
              ],
              onChanged: onChanged,
            ),
          ),
          if (answers['as'] == 'words')
            FormAsk.words('words', strings('legal.source.words'), required: true, lines: 8)
          else
            FormAsk.file(
              'file',
              strings('legal.source.text'),
              kinds,
              hint: strings('legal.source.fileKinds', {
                'kinds': isolated(formatsOf(context).list(kinds)),
              }),
              required: true,
            ),
        ],
        send: (answers) => answers['as'] == 'words'
            ? desk.law.bring(id, words: '${answers['words']}'.trim())
            : desk.law.bring(id, file: answers['file'] as ChosenFile),
      ),
    ),
  );
}

/// Where a text that was brought leads: to the change it opened, or to what became of it in words.
Future<void> afterBringing(BuildContext context, Desk desk, Object answer) async {
  final strings = Strings.of(context);
  final copy = mapOf(answer);
  final change = copy['change_id'];

  sayDone(
    context,
    change == null
        ? saidOf(strings, copy['state']) ?? strings('app.saved')
        : strings('legal.source.differs'),
  );
  if (change != null) {
    await openPage<void>(context, ChangeScreen(desk: desk, id: idOf(change)));
  }
}

/// One of a few things, all of them in sight.
class Pick extends StatelessWidget {
  const Pick({
    super.key,
    required this.label,
    required this.value,
    required this.choices,
    required this.onChanged,
  });

  /// What is being chosen, for somebody who listens.
  final String label;
  final String value;
  final List<(String, String)> choices;
  final ValueChanged<String> onChanged;

  @override
  Widget build(BuildContext context) => Semantics(
    container: true,
    label: label,
    child: Wrap(
      spacing: 8,
      runSpacing: 6,
      children: [
        for (final (key, words) in choices)
          ChoiceChip(label: Text(words), selected: key == value, onSelected: (_) => onChanged(key)),
      ],
    ),
  );
}

/// The words of one text, opened to be read: a copy the server keeps, or a text on record.
///
/// They are shown as they came, in their own direction. A copy that is no longer what was read has
/// no words to show, and says so. What somebody wrote beside them stands under its own name, so that
/// nobody takes it for the law itself.
class TextScreen extends StatefulWidget {
  const TextScreen({
    super.key,
    required this.title,
    required this.load,
    this.when,
    this.facts = const [],
    this.parts = const [],
  });

  final String title;

  /// Whose it is, the days it covers and how it was last held against the original: a line each.
  final List<String> facts;

  /// When it came in, for a copy.
  final String? when;

  final List<TextPart> parts;

  /// The text with its `words`, and what the server says of the copy they are in.
  final Future<Json> Function() load;

  @override
  State<TextScreen> createState() => _TextScreenState();
}

class _TextScreenState extends State<TextScreen> {
  /// Which of the parts beside the words is read. Null is the text itself.
  int? _part;

  /// What names a part of a law at the head of a line: "Article 12.", "المادة 7:".
  static final _named = RegExp(
    r'^\s*(article|section|chapter|part|schedule|المادة|مادة|الباب|الفصل|القسم)\s+[^\s.:،]{1,12}\s*[.:\-–]',
    caseSensitive: false,
  );

  /// The same where the name is all the line says.
  static final _heading = RegExp(
    r'^\s*(article|section|chapter|part|schedule|المادة|مادة|الباب|الفصل|القسم)\s+\S{1,16}(\s*[:.\-–(].*)?$',
    caseSensitive: false,
  );

  /// A line that closes with a stop after more than the name is the article itself, however short.
  static bool _isHeading(String line) =>
      line.length < 90 &&
      _heading.hasMatch(line) &&
      !(line.trimRight().endsWith('.') && line.trim().split(' ').length > 3);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.source.text'))),
      body: AsyncView<Json>(
        load: widget.load,
        builder: (context, copy, _) {
          final words = '${copy['words'] ?? ''}';
          final parts = widget.parts;
          final notes = [
            if (copy['note'] case final String note when note.trim().isNotEmpty) note,
            if (copy['is_intact'] == false) strings('legal.source.altered'),
            if (copy['addresses_an_assistant'] == true) strings('legal.source.aimed'),
            if (copy['truncated'] == true) strings('legal.source.cut'),
            ?picturesIn(strings, copy),
          ];
          // Without words of its own the first of what stands beside them is read.
          final at = _part ?? (words.isEmpty && parts.isNotEmpty ? 0 : null);
          final part = at == null ? null : parts[at];
          final read = part?.words ?? words;
          final lines = read.trim().isEmpty ? const <String>[] : read.split('\n');

          final room = pageRoom(context);
          final grip = Gripping.isFor(context)
              ? SheetGrip(MediaQuery.sizeOf(context).width - room.horizontal)
              : null;
          final lead = _lead(context, notes, grip?.above);
          final sides = EdgeInsets.only(left: room.left, right: room.right);

          return SelectionArea(
            child: CustomScrollView(
              // Each of them is read from its top.
              key: ValueKey(at),
              slivers: [
                SliverPadding(
                  padding: sides + EdgeInsets.only(top: room.top),
                  sliver: grip == null
                      ? SliverToBoxAdapter(
                          child: Padding(
                            padding: const EdgeInsets.only(bottom: CutCorner.gap),
                            child: lead,
                          ),
                        )
                      : SliverGripping(overlap: grip.overlap, child: lead),
                ),
                SliverPadding(
                  padding: sides + EdgeInsets.only(bottom: room.bottom),
                  sliver: RowsGround(
                    grip: grip?.below,
                    head: Padding(
                      padding: Tile.room.copyWith(bottom: Space.three),
                      child: _head(context, strings, words, at, grip?.below),
                    ),
                    rows: lines.isEmpty
                        ? SliverToBoxAdapter(
                            child: Padding(
                              padding: Tile.room.copyWith(top: 0),
                              child: ProseText(
                                saidOf(strings, copy['state']) ?? strings('legal.source.noWords'),
                                style: context.type.bodyLarge,
                              ),
                            ),
                          )
                        // A law can run to hundreds of pages, so it is laid out line by line as it is reached.
                        : SliverList.builder(
                            itemCount: lines.length,
                            itemBuilder: (context, index) => _line(context, lines[index], index),
                          ),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }

  /// Whose words they are, and what is to be known before they are believed.
  Widget _lead(BuildContext context, List<String> notes, Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          Semantics(
            header: true,
            child: Text(isolated(widget.title), style: context.type.headlineSmall),
          ),
          for (final words in notes) ProseText(words, style: context.type.bodyMedium),
          FractionallySizedBox(
            widthFactor: grip == null ? 1 : 0.46,
            alignment: AlignmentDirectional.centerStart,
            child: ConstrainedBox(
              constraints: BoxConstraints(minHeight: grip == null ? 0 : Space.seven),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 2,
                children: [
                  for (final fact in [
                    ...widget.facts,
                    if (widget.when case final day?) isolated(day),
                  ])
                    ProseText(fact, style: context.type.bodySmall),
                ],
              ),
            ),
          ),
        ],
      ),
    ),
  );

  /// Which of the words are read, and what else can be read beside them.
  Widget _head(BuildContext context, Strings strings, String words, int? at, Cuts? grip) {
    final parts = widget.parts;
    final part = at == null ? null : parts[at];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        BesideGrip(
          grip,
          child: Semantics(
            header: true,
            child: Headline(part?.title ?? strings('legal.source.words')),
          ),
        ),
        if (parts.length + (words.isEmpty ? 0 : 1) > 1)
          Segments<int?>(
            chosen: at,
            choices: [
              if (words.isNotEmpty) (null, strings('legal.source.text')),
              for (final (index, part) in parts.indexed) (index, part.title),
            ],
            onChoose: (part) => setState(() => _part = part),
          ),
        if (part?.note case final note?) ProseText(note, style: context.type.bodySmall),
      ],
    );
  }

  /// A line as it came, in its own direction. One that names an article stands over what it says.
  Widget _line(BuildContext context, String words, int index) {
    if (words.trim().isEmpty) return const SizedBox(height: Space.two);
    final isHeading = _isHeading(words);

    return Padding(
      padding: EdgeInsets.fromLTRB(
        Tile.room.left,
        isHeading && index > 0 ? Space.five : 0,
        Tile.room.right,
        Space.two,
      ),
      child: Semantics(
        header: isHeading,
        child: Text.rich(
          TextSpan(
            children: switch (isHeading ? null : _named.firstMatch(words)) {
              final name? => [
                TextSpan(text: name[0], style: context.type.titleSmall?.copyWith(height: 1.75)),
                TextSpan(text: words.substring(name.end)),
              ],
              null => [TextSpan(text: words)],
            },
          ),
          textDirection: directionOf(words),
          style: isHeading
              ? context.type.titleMedium
              : context.type.bodyLarge?.copyWith(height: 1.75),
        ),
      ),
    );
  }
}

/// How a source is read, as a lane from the day of its last reading to the day it is to be read again.
Widget laneOf(Json source, {double high = 12}) => ReadingLane(
  read: DateTime.tryParse('${source['last_succeeded_at'] ?? ''}')?.toLocal(),
  every: (source['staleness_days'] as num?)?.toInt(),
  isLate: const {'overdue', 'out_of_reach', 'withdrawn'}.contains(healthOf(source)),
  high: high,
);
