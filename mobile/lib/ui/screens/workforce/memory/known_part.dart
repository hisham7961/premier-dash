/// A question to what is known: everything open to the reader about it, and what of it would be told to an
/// employee. Looking sends nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/memory_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/said.dart' show StandingChip;
import '../../strategy/parts/words.dart' show beside;
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart' show dayOf;
import '../studio/step_asks.dart' show ownWords;
import '../studio/studio_parts.dart' show StepFields;
import 'memory_acts.dart' show among;
import 'memory_words.dart';

/// A question with what narrows it. It is asked at a press and never while somebody types: every look is
/// written into the log.
class _Question extends StatefulWidget {
  const _Question({
    required this.asks,
    required this.action,
    required this.onAsk,
    this.held = const {},
  });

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

  void _ask() {
    final isBlank = '${_answers[widget.asks.first.name] ?? ''}'.trim().isEmpty;
    setState(() => _isMissing = isBlank);
    if (isBlank) return;
    FocusScope.of(context).unfocus();
    widget.onAsk(_answers);
  }

  @override
  Widget build(BuildContext context) => SectionCard(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        StepFields(
          asks: widget.asks,
          answers: _answers,
          errors: {
            if (_isMissing)
              widget.asks.first.name: Strings.of(context)('legal.compliance.form.needed'),
          },
          onChanged: (name, answer) => setState(() => _answers = {..._answers, name: answer}),
        ),
        FilledButton(onPressed: _ask, child: Text(widget.action)),
      ],
    ),
  );
}

class KnownPart extends StatefulWidget {
  const KnownPart(this.memory, {super.key, required this.auth, required this.filters});

  final MemoryRepository memory;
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
        QuietLine(word('subtitle')),
        _Question(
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
            builder: (context, known) => RowsCard(
              title: word('results'),
              empty: word('none'),
              rows: [
                for (final group in besideWhatDisagrees(known))
                  if (group.length == 1)
                    _row(group.single)
                  else
                    // Neither is told to be the right one: they stand side by side, and somebody decides.
                    Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Padding(
                          padding: const EdgeInsets.fromLTRB(16, 14, 16, 0),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            spacing: 2,
                            children: [WarnLine(word('disagree')), QuietLine(word('disagreeNote'))],
                          ),
                        ),
                        for (final one in group) _row(one),
                      ],
                    ),
              ],
            ),
          )
        else
          StateBlock(state: LoadState.empty, title: word('begin')),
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

    return RowTile(
      title: isolated(
        ownWords(strings, known, 'about') ?? memoryWord(strings, 'source', source?['kind']),
      ),
      chips: [if (known['standing'] case final String standing) StandingChip(standing)],
      children: [
        ProseText(isolated(ownWords(strings, known, 'text') ?? '')),
        if (known['out_of_date'] != null)
          WarnLine(memoryWord(strings, 'outOfDate', known['out_of_date'])),
        if (known['is_cut'] == true) WarnLine(word('cut')),
        QuietLine(
          beside(strings, [
            if (source != null) memoryWord(strings, 'source', source['kind']),
            if (source?['title'] case final String title) isolated(title),
            memoryWord(strings, 'layer', known['layer']),
            memoryWord(strings, 'kind', known['kind']),
            if (known['id'] != null) memoryWord(strings, 'authority', known['authority']),
            if (known['as_of'] != null) word('asOf', {'day': dayOf(context, known['as_of'])}),
            if (known['until'] != null) word('until', {'day': dayOf(context, known['until'])}),
          ]),
        ),
        ...notes,
        if (open != null) LinkLine(word('read'), open),
      ],
    );
  }
}

class PreviewPart extends StatefulWidget {
  const PreviewPart(
    this.memory, {
    super.key,
    required this.employees,
    required this.auth,
    required this.filters,
  });

  final MemoryRepository memory;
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
        QuietLine(word('subtitle')),
        _Question(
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
          )
        else
          StateBlock(state: LoadState.empty, title: word('begin')),
      ],
    );
  }

  Widget _told(BuildContext context, Json told) {
    final strings = Strings.of(context);
    String word(String key) => memorySay(strings, 'preview.$key');
    final items = rowsOf(told['items']);
    if (items.isEmpty) {
      return StateBlock(
        state: LoadState.empty,
        title: switch (told['why_nothing']) {
          null => word('nothing'),
          final why => strings.or('workforce.memory.preview.why.$why', word('nothing')),
        },
      );
    }

    return RowsCard(
      title: word('results'),
      note: word('notSent'),
      head: [
        FactRow(
          word('count'),
          value: strings.plural('workforce.memory.preview.items', items.length),
        ),
        FactRow(
          word('length'),
          value: strings.plural(
            'workforce.memory.preview.size',
            (told['characters'] as num? ?? 0).toInt(),
          ),
        ),
        FactRow(word('class'), value: word('classes.${told['classification']}')),
        FactRow(
          word('names'),
          value: word(told['names_are_taken_out'] == true ? 'namesOut' : 'namesIn'),
        ),
      ],
      rows: [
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
      ],
      foot: [
        Folded(
          title: word('whole'),
          flush: true,
          children: [SelectableText('${told['text'] ?? ''}')],
        ),
      ],
    );
  }
}
