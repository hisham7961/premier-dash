/// Writing our answer, paragraph by paragraph, in both languages, with what each statement rests on.
///
/// It is a page of its own, because it is the one place where something long is typed. A refusal
/// leaves every word where it was, and leaving with words that were not saved asks first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'letter_answer.dart';
import 'letter_parts.dart';
import 'paper_pieces.dart';

/// Answers with the letter as it stands once a version was saved, or with null where none was.
Future<Object?> writeAnswer(BuildContext context, OpenLetter open) =>
    openPage<Object>(context, WritingScreen(open));

class WritingScreen extends StatefulWidget {
  const WritingScreen(this.open, {super.key});

  final OpenLetter open;

  @override
  State<WritingScreen> createState() => _WritingScreenState();
}

class _WritingScreenState extends State<WritingScreen> with Acts {
  late final Json? _draft = mapOrNull(widget.open.letter['draft']);
  late final List<Paragraph> _paragraphs = Paragraph.opened(_draft);

  /// The words as they were when the page was opened.
  late final String _opened;

  /// Watched by the button and by leaving, so that typing redraws neither the page nor the fields.
  final _changed = ValueNotifier(false);

  /// What may be named as a source, kept from one paragraph to the next.
  Json? _sources;

  @override
  void initState() {
    super.initState();
    // Taken now, because a later look would take the first change for what was there before it.
    _opened = writtenOut(_paragraphs);
  }

  @override
  void dispose() {
    _changed.dispose();
    super.dispose();
  }

  void _look() => _changed.value = writtenOut(_paragraphs) != _opened;

  /// A change to more than the words of one field.
  void _arrange(VoidCallback change) {
    setState(change);
    _look();
  }

  void _add() {
    final added = Paragraph();
    _arrange(() => _paragraphs.add(added));
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final card = GlobalObjectKey(added).currentContext;
      if (card == null || !card.mounted) return;
      Scrollable.ensureVisible(
        card,
        duration: MediaQuery.disableAnimationsOf(card)
            ? Duration.zero
            : const Duration(milliseconds: 220),
      );
    });
  }

  Future<void> _cite(Paragraph paragraph) async {
    final source = await showSheet<Json>(
      context,
      SourceSheet(
        open: widget.open,
        load: () async =>
            _sources ??= mapOf((await widget.open.desk.papers.sources(widget.open.id))['data']),
      ),
    );
    if (source != null) _arrange(() => paragraph.restsOn = [...paragraph.restsOn, source]);
  }

  Future<void> _save() async {
    Json? letter;
    final done = await act(
      () async => letter = await widget.open.act('drafts', {
        // The version these words started from. One saved by somebody else meanwhile is refused
        // instead of being written over.
        'based_on_version': _draft?['version'] ?? 0,
        'paragraphs': [for (final paragraph in _paragraphs) paragraph.written],
      }),
    );
    if (!done || !mounted) return;

    _changed.value = false;
    // Leaving is allowed only once the page has been told that nothing is unsaved.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) Navigator.of(context).pop(letter);
    });
  }

  Future<void> _leave() async {
    final strings = Strings.of(context);
    final leaves = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        content: Text(strings('legal.letter.write.leave')),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(false),
            child: Text(strings('app.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.of(dialog).pop(true),
            child: Text(strings('legal.letter.write.discard')),
          ),
        ],
      ),
    );
    if (leaves != true || !mounted) return;

    _changed.value = false;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) Navigator.of(context).pop();
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    String w(String key) => strings('legal.letter.write.$key');

    return ValueListenableBuilder(
      valueListenable: _changed,
      builder: (context, changed, page) => PopScope<Object>(
        canPop: !changed,
        onPopInvokedWithResult: (left, _) {
          if (!left) _leave();
        },
        child: page!,
      ),
      child: Scaffold(
        appBar: AppBar(
          title: ScreenTitle(w(widget.open.letter['replies_to_id'] == null ? 'titleOwn' : 'title')),
        ),
        bottomNavigationBar: ReachBar(
          child: ValueListenableBuilder(
            valueListenable: _changed,
            builder: (context, changed, _) => Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: [
                if (refusals.isNotEmpty)
                  RefusalNote(refusals)
                else if (changed)
                  Text(w('unsaved'), style: theme.textTheme.bodySmall),
                FilledButton(
                  style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
                  onPressed: changed && !busy ? _save : null,
                  child: Text(w('save'), textAlign: TextAlign.center),
                ),
              ],
            ),
          ),
        ),
        body: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 14,
            children: [
              ProseText(strings('legal.letter.reply.notAdvice'), style: theme.textTheme.bodyMedium),
              for (final (at, paragraph) in _paragraphs.indexed)
                KeyedSubtree(key: GlobalObjectKey(paragraph), child: _card(at, paragraph)),
              OutlinedButton(
                style: OutlinedButton.styleFrom(minimumSize: const Size(0, 48)),
                onPressed: _add,
                child: Text(w('add')),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _card(int at, Paragraph paragraph) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final name = strings('legal.letter.write.kind', {'n': formatsOf(context).count(at + 1)});
    final written = [
      ('ar', paragraph.textAr, (String words) => paragraph.textAr = words),
      ('en', paragraph.text, (String words) => paragraph.text = words),
    ];
    final last = _paragraphs.length - 1;

    void shift(int by) => _arrange(() {
      _paragraphs.insert(at + by, _paragraphs.removeAt(at));
    });

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            Row(
              children: [
                Expanded(
                  child: Semantics(
                    header: true,
                    child: ProseText(name, style: theme.textTheme.titleMedium),
                  ),
                ),
                if (last > 0)
                  PopupMenuButton<VoidCallback>(
                    tooltip: strings('legal.letter.write.arrange', {'paragraph': name}),
                    onSelected: (chosen) => chosen(),
                    itemBuilder: (_) => [
                      if (at > 0)
                        PopupMenuItem(
                          value: () => shift(-1),
                          child: Text(strings('legal.letter.write.up')),
                        ),
                      if (at < last)
                        PopupMenuItem(
                          value: () => shift(1),
                          child: Text(strings('legal.letter.write.down')),
                        ),
                      PopupMenuItem(
                        value: () => _arrange(() => _paragraphs.removeAt(at)),
                        child: Text(strings('legal.letter.write.remove')),
                      ),
                    ],
                  )
                else
                  const SizedBox(height: 48),
              ],
            ),
            if (paragraph.kind == 'gap')
              NoteBox(tone: Urgency.warning, lines: [gapText(strings, paragraph.about)])
            else
              ChoiceMenu<String>(
                value: paragraph.kind,
                label: strings('legal.letter.write.type'),
                choices: [
                  for (final kind in const ['statement', 'wording'])
                    (kind, strings('legal.letter.write.$kind')),
                ],
                onChanged: (kind) {
                  if (kind != null) _arrange(() => paragraph.kind = kind);
                },
              ),
            // The reader's own language first; a letter can be sent in either or in both.
            for (final (language, words, write) in strings.isArabic ? written : written.reversed)
              WordsField(
                key: ValueKey(language),
                label: strings('legal.letter.reply.${language == 'ar' ? 'arabic' : 'english'}'),
                value: words,
                lines: 3,
                onChanged: (words) {
                  write(words);
                  _look();
                },
              ),
            if (paragraph.kind != 'wording') ...[
              for (final (index, source) in paragraph.restsOn.indexed)
                SourceRow(
                  source,
                  open: widget.open,
                  onRemove: () => _arrange(
                    () => paragraph.restsOn = [
                      for (final (at, other) in paragraph.restsOn.indexed)
                        if (at != index) other,
                    ],
                  ),
                ),
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: OutlinedButton(
                  style: OutlinedButton.styleFrom(
                    minimumSize: const Size(0, 44),
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                  ),
                  onPressed: () => _cite(paragraph),
                  child: Text(strings('legal.letter.write.addSource')),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

/// Saying what a statement rests on: a paper and the words in it, the letter being answered, or a
/// rule in force. Whether it is so is looked up when the version is saved.
class SourceSheet extends StatefulWidget {
  const SourceSheet({super.key, required this.open, required this.load});

  final OpenLetter open;
  final Future<Json> Function() load;

  @override
  State<SourceSheet> createState() => _SourceSheetState();
}

class _SourceSheetState extends State<SourceSheet> {
  String _kind = 'document';
  Json? _paper;
  Json? _rule;
  String _quote = '';

  /// What was read off the chosen paper, as passages to quote.
  List<String> _passages = const [];

  Json? get _source => switch (_kind) {
    'letter' || 'case' => {'kind': _kind},
    'rule' when _rule != null => {
      'kind': 'rule',
      'rule_version_id': _rule!['rule_version_id'],
      ..._named(_rule!),
    },
    'document' when _paper != null => {
      'kind': 'document',
      'document_id': _paper!['id'],
      'quote': _quote.trim().isEmpty ? null : _quote.trim(),
      ..._named(_paper!),
    },
    _ => null,
  };

  static Json _named(Json from) => {
    'title': from['title'],
    'title_ar': from['title_ar'],
    'version': from['version'],
  };

  Future<void> _choose(Json paper) async {
    setState(() {
      _paper = paper;
      _quote = '';
      _passages = const [];
    });

    try {
      final read = await widget.open.desk.papers.document(idOf(paper['id']));
      if (!mounted || _paper?['id'] != paper['id']) return;
      setState(
        () => _passages = {
          for (final row in [...rowsOf(read['values']), ...rowsOf(read['clauses'])])
            if (row['quote'] case final String quote when quote.isNotEmpty) quote,
        }.toList(),
      );
    } on ApiException {
      // The passage can still be typed, or the whole paper named.
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String w(String key) => strings('legal.letter.write.$key');

    return ActSheet(
      title: w('addSource'),
      action: w('use'),
      busy: false,
      refusals: const [],
      onDone: _source == null ? null : () => Navigator.of(context).pop(_source),
      children: [
        AsyncSection<Json>(
          load: widget.load,
          rows: 2,
          builder: (context, offered) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              ChoiceMenu<String>(
                value: _kind,
                label: w('sourceKind'),
                choices: [
                  for (final kind in [
                    'document',
                    if (offered['letter'] == true) 'letter',
                    if (offered['case'] == true) 'case',
                    'rule',
                  ])
                    (kind, strings('legal.letter.reply.source.$kind')),
                ],
                onChanged: (kind) {
                  if (kind != null) setState(() => _kind = kind);
                },
              ),
              ...switch (_kind) {
                'document' => _asksPaper(strings, rowsOf(offered['documents'])),
                'rule' => [_asksRule(strings, rowsOf(offered['rules']))],
                _ => const <Widget>[],
              },
            ],
          ),
        ),
      ],
    );
  }

  List<Widget> _asksPaper(Strings strings, List<Json> papers) => [
    ChoiceField(
      label: strings('legal.letter.write.document'),
      value: _paper == null ? null : '${_paper!['id']}',
      hint: strings(papers.isEmpty ? 'legal.document.choice.none' : 'legal.document.choice.choose'),
      required: true,
      choices: [
        for (final paper in papers)
          (
            '${paper['id']}',
            named(titleOf(strings, paper) ?? strings('legal.document.nameWithheld')),
            widget.open.words.papers.kind(strings, paper['classification']),
          ),
      ],
      onChanged: (id) => _choose(papers.firstWhere((paper) => '${paper['id']}' == id)),
    ),
    if (_passages.isNotEmpty)
      ChoiceField(
        label: strings('legal.letter.write.passages'),
        value: _passages.contains(_quote) ? _quote : null,
        choices: [for (final quote in _passages) (quote, quote, null)],
        onChanged: (quote) => setState(() => _quote = quote ?? ''),
      ),
    if (_paper != null)
      WordsField(
        label: strings('legal.letter.write.passage'),
        hint: strings('legal.letter.write.passageHint'),
        value: _quote,
        lines: 3,
        onChanged: (words) => setState(() => _quote = words),
      ),
  ];

  Widget _asksRule(Strings strings, List<Json> rules) => rules.isEmpty
      ? ProseText(
          strings('legal.letter.write.noRules'),
          style: Theme.of(context).textTheme.bodyMedium,
        )
      : ChoiceField(
          label: strings('legal.letter.write.rule'),
          value: _rule == null ? null : '${_rule!['rule_version_id']}',
          required: true,
          choices: [
            for (final rule in rules)
              (
                '${rule['rule_version_id']}',
                named(inLanguage(strings, rule['title'], rule['title_ar'])),
                named(rule['version']),
              ),
          ],
          onChanged: (id) => setState(
            () => _rule = rules.firstWhere((rule) => '${rule['rule_version_id']}' == id),
          ),
        );
}
