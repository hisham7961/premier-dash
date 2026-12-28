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
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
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
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final source = mapOf(change['source']);
    final day = isolated(formatsOf(context).date(change['detected_at'] as String?));

    return PanelRow(
      onTap: onTap,
      children: [
        Text(
          ofOne
              ? strings('legal.change.foundOn', {'date': day})
              : isolated(nameOf(strings, source) ?? ''),
          style: theme.textTheme.titleMedium,
        ),
        if (!ofOne)
          ProseText(
            strings('legal.change.placeFound', {
              'place': placeOfSource(strings, source, places),
              'date': day,
            }),
            style: small,
          ),
        // A source nobody has accepted: what changed in it changes no law here.
        if (!ofOne && mapOf(source['review_state'])['code'] == 'observed')
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StatusChip(
              strings('legal.lawSearch.found.states.observed'),
              tone: PremierColors.of(context).info,
            ),
          ),
        ProseText(howItDiffers(strings, change['size']), style: theme.textTheme.bodyLarge),
        ProseText(saidOf(strings, change['kind']) ?? '', style: small),
        // Before anybody has read it there is no day to miss.
        if (change['takes_effect_on'] case final String from)
          LabelledDay(strings('legal.change.from'), from)
        else if (change['read_at'] != null)
          ProseText(strings('legal.change.noDay'), style: small),
        ProseText(concerns(strings, change['entities_concerned']), style: small),
        ProseText(heldBy(strings, change), style: small),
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
    ...strings.isArabic ? names.reversed : names,
    FormAsk.choice('jurisdiction_id', strings('legal.source.place'), [
      for (final place in places) ('${place['id']}', isolated(nameOf(strings, place) ?? ''), null),
    ], required: true),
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
    FormAsk.choice(
      'kind',
      strings('legal.source.kind'),
      choicesOf(strings, worded['kinds']),
      required: true,
    ),
    FormAsk.words(
      'url',
      strings('legal.source.address'),
      hint: strings('legal.source.addressHint'),
    ),
    FormAsk.words('document_identifier', strings('legal.source.document')),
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
    FormAsk.words('terms_note', strings('legal.source.terms'), lines: 3),
  ];
}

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
class TextScreen extends StatelessWidget {
  const TextScreen({
    super.key,
    required this.title,
    required this.load,
    this.when,
    this.parts = const [],
  });

  final String title;

  /// When it came in, for a copy.
  final String? when;

  final List<TextPart> parts;

  /// The text with its `words`, and what the server says of the copy they are in.
  final Future<Json> Function() load;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.source.text'))),
      body: AsyncView<Json>(
        load: load,
        builder: (context, copy, _) {
          final words = '${copy['words'] ?? ''}';
          final notes = [
            ?(copy['note'] as String?),
            if (copy['is_intact'] == false) strings('legal.source.altered'),
            if (copy['addresses_an_assistant'] == true) strings('legal.source.aimed'),
            if (copy['truncated'] == true) strings('legal.source.cut'),
            ?picturesIn(strings, copy),
          ];
          final head = [
            Semantics(
              header: true,
              child: Text(isolated(title), style: theme.textTheme.titleLarge),
            ),
            if (when case final day?) Text(isolated(day), style: theme.textTheme.bodySmall),
            for (final note in notes) ProseText(note, style: theme.textTheme.bodyMedium),
            if (words.isEmpty && notes.isEmpty && parts.isEmpty)
              ProseText(
                saidOf(strings, copy['state']) ?? strings('legal.source.noWords'),
                style: theme.textTheme.bodyMedium,
              ),
          ];
          // A law can run to hundreds of pages, so it is laid out line by line as it is reached.
          final lines = words.isEmpty ? const <String>[] : words.split('\n');
          Widget line(String words) =>
              Text(words, textDirection: directionOf(words), style: theme.textTheme.bodyLarge);
          final beside = [
            for (final part in parts) ...[
              const Divider(height: 24),
              Semantics(header: true, child: Text(part.title, style: theme.textTheme.titleMedium)),
              if (part.note case final note?) ProseText(note, style: theme.textTheme.bodySmall),
              for (final words in part.words.split('\n')) line(words),
            ],
          ];

          return SelectionArea(
            child: ListView.builder(
              padding: const EdgeInsets.fromLTRB(18, 14, 18, 32),
              itemCount: head.length + lines.length + beside.length,
              itemBuilder: (context, index) => Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: switch (index - head.length) {
                  < 0 => head[index],
                  final at when at < lines.length => line(lines[at]),
                  final at => beside[at - lines.length],
                },
              ),
            ),
          );
        },
      ),
    );
  }
}
