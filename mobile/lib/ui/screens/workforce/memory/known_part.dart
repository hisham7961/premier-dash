/// A question to what is known: everything open to the reader about it, and what of it would be told to an
/// employee. Looking sends nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/memory_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../strategy/parts/said.dart' show StandingChip;
import '../../strategy/parts/words.dart' show beside;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart' show dayInRow;
import '../studio/step_asks.dart' show ownWords;
import '../studio/studio_parts.dart' show StepFields;
import 'memory_acts.dart' show among;
import 'memory_words.dart';

/// A question with what narrows it. It is asked at a press and never while somebody types: every look is
/// written into the log.
class _Question extends StatefulWidget {
  const _Question({
    required this.title,
    required this.says,
    required this.subjects,
    required this.asks,
    required this.action,
    required this.onAsk,
    this.held = const {},
  });

  final String title;

  /// What an answer is made of, or what is not done with it.
  final String says;

  /// What can be asked about at a press.
  final List<String> subjects;

  /// The first of them is the question itself.
  final List<FormAsk> asks;
  final String action;
  final Json held;
  final ValueChanged<Json> onAsk;

  @override
  State<_Question> createState() => _QuestionState();
}

class _QuestionState extends State<_Question> {
  late Json _answers = {...widget.held};
  var _isMissing = false;
  var _isOpen = false;

  void _ask() {
    final isBlank = '${_answers[widget.asks.first.name] ?? ''}'.trim().isEmpty;
    setState(() => _isMissing = isBlank);
    if (isBlank) return;
    FocusScope.of(context).unfocus();
    widget.onAsk(_answers);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    Widget fields(List<FormAsk> asks) => StepFields(
      asks: asks,
      answers: _answers,
      errors: {if (_isMissing) widget.asks.first.name: strings('legal.compliance.form.needed')},
      onChanged: (name, answer) => setState(() => _answers = {..._answers, name: answer}),
    );

    return Tile(
      rank: Rank.lead,
      title: widget.title,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            fields([widget.asks.first]),
            if (widget.subjects.isNotEmpty)
              Wrap(
                spacing: Space.two,
                runSpacing: Space.two,
                children: [
                  for (final (at, subject) in widget.subjects.indexed)
                    Act(
                      subject,
                      key: ValueKey('subject:$at'),
                      onPressed: () {
                        setState(() => _answers = {..._answers, widget.asks.first.name: subject});
                        _ask();
                      },
                    ),
                ],
              ),
            // What narrows it may wait, and says so while it is folded.
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.folds(
                strings('list.narrow'),
                isOpen: _isOpen,
                onPressed: () => setState(() => _isOpen = !_isOpen),
              ),
            ),
            if (_isOpen) fields(widget.asks.skip(1).toList()),
            Act(widget.action, kind: ActKind.main, isWide: true, onPressed: _ask),
            ProseText(
              widget.says,
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          ],
        ),
      ),
    );
  }
}

class KnownPart extends StatefulWidget {
  const KnownPart(
    this.memory, {
    super.key,
    required this.subjects,
    required this.auth,
    required this.filters,
  });

  final MemoryRepository memory;
  final List<String> subjects;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<KnownPart> createState() => _KnownPartState();
}

class _KnownPartState extends State<KnownPart> {
  Json? _asked;
  var _times = 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => memorySay(strings, 'known.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _Question(
          title: memorySay(strings, 'parts.known'),
          says: word('subtitle'),
          subjects: widget.subjects,
          asks: [
            FormAsk.words('about', word('about'), hint: word('aboutHint')),
            FormAsk.choice(
              'layer',
              word('layer'),
              among(strings, 'layer', const ['company', 'work', 'employee', 'person', 'public']),
              hint: word('everywhere'),
            ),
            FormAsk.day('since', word('since')),
          ],
          action: word('look'),
          onAsk: (answers) => setState(() {
            _asked = answers;
            _times++;
          }),
        ),
        if (_asked case final asked?)
          AsyncSection<List<Json>>(
            key: ValueKey(_times),
            load: () => widget.memory.known(
              '${asked['about']}'.trim(),
              layer: asked['layer'] as String?,
              since: asked['since'] as String?,
            ),
            rows: 5,
            panel: true,
            builder: (context, known) {
              final groups = besideWhatDisagrees(known);
              final alone = [
                for (final group in groups)
                  if (group.length == 1) group.single,
              ];

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  // Neither is told to be the right one: they stand together, and somebody decides.
                  for (final group in groups)
                    if (group.length > 1)
                      Tile(
                        block: (hues) => hues.amber,
                        title: word('disagree'),
                        child: Builder(
                          builder: (context) => Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              for (final one in group) _row(one),
                              ProseText(word('disagreeNote'), style: context.type.bodySmall),
                            ],
                          ),
                        ),
                      ),
                  if (known.isEmpty)
                    Tile(
                      child: Blank(title: word('none'), sign: Signs.search),
                    )
                  else if (alone.isNotEmpty)
                    RowPanel(
                      title: word('results'),
                      children: [for (final one in alone) _row(one)],
                    ),
                ],
              );
            },
          ),
      ],
    );
  }

  Widget _row(Json one) => KnownRow(one, auth: widget.auth, filters: widget.filters);
}

/// One thing that is known, with where it comes from and as of when.
class KnownRow extends StatelessWidget {
  const KnownRow(
    this.known, {
    super.key,
    required this.auth,
    required this.filters,
    this.notes = const [],
  });

  final Json known;
  final AuthController auth;
  final FiltersController filters;
  final List<Widget> notes;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => memorySay(strings, 'known.$key', args);
    final source = mapOrNull(known['source']);
    // A record is opened where it stands, and what is remembered on its own page.
    final open = anywhere(
      context,
      known['id'] == null ? known['link'] as String? : '/workforce/memory/${known['id']}',
      auth: auth,
      filters: filters,
    );

    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final about = ownWords(strings, known, 'about');
    final from = source == null ? null : memoryWord(strings, 'source', source['kind']);

    return EntryRow(
      name: isolated(about ?? from ?? ''),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          if (known['standing'] case final String standing)
            Align(alignment: AlignmentDirectional.centerStart, child: StandingChip(standing)),
          NameText(ownWords(strings, known, 'text') ?? '', style: context.type.bodyMedium),
          if (known['out_of_date'] != null)
            WarnLine(memoryWord(strings, 'outOfDate', known['out_of_date'])),
          if (known['is_cut'] == true) WarnLine(word('cut')),
          ProseText(
            beside(strings, [
              if (from != null && about != null) from,
              if (source?['title'] case final String title when title != about) isolated(title),
              memoryWord(strings, 'layer', known['layer']),
              memoryWord(strings, 'kind', known['kind']),
              if (known['id'] != null) memoryWord(strings, 'authority', known['authority']),
              // Beside the day it holds until, a day without a word says nothing.
              if (known['as_of'] != null) word('asOf', {'day': dayInRow(context, known['as_of'])}),
              if (known['until'] != null) word('until', {'day': dayInRow(context, known['until'])}),
            ]),
            style: quiet,
          ),
          ...notes,
          if (open != null)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: MergeSemantics(
                child: Semantics(
                  label: about ?? from,
                  child: WordLink.on(word('read'), onPressed: open),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

class PreviewPart extends StatefulWidget {
  const PreviewPart(
    this.memory, {
    super.key,
    required this.employees,
    required this.subjects,
    required this.auth,
    required this.filters,
  });

  final MemoryRepository memory;
  final List<String> subjects;
  final List<Json> employees;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<PreviewPart> createState() => _PreviewPartState();
}

class _PreviewPartState extends State<PreviewPart> {
  Json? _asked;
  var _times = 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => memorySay(strings, 'preview.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        _Question(
          title: memorySay(strings, 'parts.preview'),
          says: word('subtitle'),
          subjects: widget.subjects,
          held: {'language': strings.isArabic ? 'ar' : 'en'},
          asks: [
            FormAsk.words('about', word('about')),
            FormAsk.choice('who', word('who'), [
              for (final one in widget.employees)
                ('${one['id']}', isolated(ownWords(strings, one) ?? ''), null),
            ], hint: word('self')),
            FormAsk.choice(
              'language',
              word('language'),
              among(strings, 'preview.languages', const ['ar', 'en']),
              required: true,
            ),
          ],
          action: word('show'),
          onAsk: (answers) => setState(() {
            _asked = answers;
            _times++;
          }),
        ),
        if (_asked case final asked?)
          AsyncSection<Json>(
            key: ValueKey(_times),
            load: () => widget.memory.preview(
              '${asked['about']}'.trim(),
              employee: int.tryParse('${asked['who']}'),
              language: asked['language'] as String?,
            ),
            rows: 5,
            panel: true,
            builder: _told,
          ),
      ],
    );
  }

  Widget _told(BuildContext context, Json told) {
    final strings = Strings.of(context);
    String word(String key) => memorySay(strings, 'preview.$key');
    final items = rowsOf(told['items']);
    if (items.isEmpty) {
      return Tile(
        child: Blank(
          title: switch (told['why_nothing']) {
            null => word('nothing'),
            final why => strings.or('workforce.memory.preview.why.$why', word('nothing')),
          },
          sign: Signs.search,
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        // What a model would get, measured: how much, how long, of what class, and whether with names.
        Tile(
          block: (hues) => hues.orchid,
          title: word('results'),
          child: Builder(
            builder: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [
                Text(
                  strings.plural('workforce.memory.preview.items', items.length),
                  style: context.type.headlineMedium,
                ),
                Pairs([
                  (
                    word('length'),
                    strings.plural(
                      'workforce.memory.preview.size',
                      (told['characters'] as num? ?? 0).toInt(),
                    ),
                  ),
                  (word('class'), word('classes.${told['classification']}')),
                  (
                    word('names'),
                    word(told['names_are_taken_out'] == true ? 'namesOut' : 'namesIn'),
                  ),
                ]),
                ProseText(word('notSent'), style: context.type.bodySmall),
              ],
            ),
          ),
        ),
        RowPanel(
          children: [
            for (final one in items)
              KnownRow(
                {...one, 'text': one['as_told'], 'text_ar': null},
                auth: widget.auth,
                filters: widget.filters,
                notes: [
                  if (listOf(one['flags']).isNotEmpty) WarnLine(memorySay(strings, 'flagged')),
                  if (one['names_taken_out'] == true) QuietLine(word('namesHere')),
                ],
              ),
            FoldRow(
              name: word('whole'),
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [SelectableText('${told['text'] ?? ''}')],
              ),
            ),
          ],
        ),
      ],
    );
  }
}
