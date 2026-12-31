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
import '../../kit/kit.dart' hide Figure;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show RecordName;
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

  /// The words as they were when the page was opened, of the letter and of each paragraph of it.
  late final String _opened;
  late final Map<Paragraph, String> _openedEach;

  /// What was said of each paragraph when it was saved: whether what it rests on holds it, and why not.
  late final Map<Paragraph, Json> _judged;

  /// Watched by the button and by leaving, so that typing redraws neither the page nor the fields.
  final _changed = ValueNotifier(false);

  /// Counts what was typed, for the piece that says what is still open.
  final _typed = ValueNotifier(0);

  /// What may be named as a source, kept from one paragraph to the next.
  Json? _sources;

  /// The first words that are missing. They are asked for on the signal, and stay there while they are typed.
  Paragraph? _asked;

  /// The one that is being changed in its place in the letter.
  Paragraph? _isOpen;

  /// The language the letter is read in, which starts as the reader's and need not stay it.
  String? _language;

  @override
  void initState() {
    super.initState();
    // Taken now, because a later look would take the first change for what was there before it.
    _opened = writtenOut(_paragraphs);
    _openedEach = {
      for (final one in _paragraphs) one: writtenOut([one]),
    };
    _judged = {for (final (at, row) in rowsOf(_draft?['paragraphs']).indexed) _paragraphs[at]: row};
    _asked = _paragraphs.where(_isEmpty).firstOrNull;
    _isOpen = _asked != null
        ? null
        : _paragraphs.where((one) => _markOf(one) == Asked.short).firstOrNull;
  }

  @override
  void dispose() {
    _changed.dispose();
    _typed.dispose();
    super.dispose();
  }

  void _look() {
    _changed.value = writtenOut(_paragraphs) != _opened;
    _typed.value++;
  }

  /// A change to more than the words of one field.
  void _arrange(VoidCallback change) {
    setState(change);
    _look();
  }

  static bool _isEmpty(Paragraph one) => one.text.trim().isEmpty && one.textAr.trim().isEmpty;

  /// How a paragraph stands. What the server said of it holds until it is changed; after that it is known only that it
  /// names something it rests on, or nothing. A greeting states nothing and has no mark.
  Asked? _markOf(Paragraph one) {
    if (_isEmpty(one)) return Asked.missing;
    if (one.kind == 'wording') return null;
    final said = _untouched(one) ? _judged[one]!['supported'] : null;

    return switch (said) {
      true => Asked.held,
      false => Asked.short,
      _ => one.restsOn.isEmpty ? Asked.short : Asked.unchecked,
    };
  }

  bool _untouched(Paragraph one) => _judged[one] != null && writtenOut([one]) == _openedEach[one];

  void _bringIntoSight(Paragraph one) => WidgetsBinding.instance.addPostFrameCallback((_) {
    final place = GlobalObjectKey(one).currentContext;
    if (place == null || !place.mounted) return;
    Scrollable.ensureVisible(
      place,
      duration: MediaQuery.disableAnimationsOf(place) ? Duration.zero : Time.slow,
    );
  });

  void _add() {
    final added = Paragraph();
    _arrange(() {
      _paragraphs.add(added);
      _isOpen = added;
    });
    _bringIntoSight(added);
  }

  void _shift(Paragraph one, int by) => _arrange(() {
    final at = _paragraphs.indexOf(one);
    _paragraphs.insert(at + by, _paragraphs.removeAt(at));
  });

  /// Takes a paragraph out, with the way back: its words are nowhere else.
  void _remove(Paragraph one) {
    final at = _paragraphs.indexOf(one);
    final wasAsked = _asked == one;
    _arrange(() {
      _paragraphs.removeAt(at);
      if (wasAsked) _asked = null;
      if (_isOpen == one) _isOpen = null;
    });
    toast(
      context,
      Strings.of(context)('decisions.removed'),
      onUndo: () {
        if (!mounted) return;
        _arrange(() {
          _paragraphs.insert(at.clamp(0, _paragraphs.length), one);
          if (wasAsked) _asked = one;
        });
      },
    );
  }

  Future<void> _cite(Paragraph paragraph) async {
    final source = await showSheet<Json>(
      context,
      SourceSheet(
        open: widget.open,
        about: _isEmpty(paragraph) ? null : _wordsOf(paragraph).words,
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

  String _w(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('legal.letter.$key', args);

  String get _read => _language ?? (Strings.of(context).isArabic ? 'ar' : 'en');

  /// The words in the language that is read, or in the other where only that has any.
  ({String words, bool isOther}) _wordsOf(Paragraph one) {
    final (own, other) = _read == 'ar' ? (one.textAr, one.text) : (one.text, one.textAr);

    return own.trim().isEmpty && other.trim().isNotEmpty
        ? (words: other, isOther: true)
        : (words: own, isOther: false);
  }

  @override
  Widget build(BuildContext context) {
    final asked = _asked;

    return ValueListenableBuilder(
      valueListenable: _changed,
      builder: (context, changed, page) => AsksBeforeLeaving(changed: changed, child: page!),
      child: Scaffold(
        appBar: HeadBar(
          title: ScreenTitle(
            _w(widget.open.letter['replies_to_id'] == null ? 'write.titleOwn' : 'write.title'),
          ),
        ),
        bottomNavigationBar: ReachBar(
          child: ValueListenableBuilder(
            valueListenable: _changed,
            builder: (context, changed, _) => Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (refusals.isNotEmpty)
                  RefusalNote(refusals)
                else
                  ProseText(
                    changed ? _w('write.unsaved') : Strings.of(context)('legal.folder.doesWrite'),
                    style: context.type.bodySmall,
                  ),
                Act(
                  _w('write.save'),
                  kind: ActKind.main,
                  isWide: true,
                  onPressed: changed && !busy ? _save : null,
                ),
              ],
            ),
          ),
        ),
        body: SingleChildScrollView(
          padding: pageRoom(context),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              HeldTogether(
                above: _lead,
                below: (grip) => asked == null ? _letter(grip) : _missing(asked, grip),
              ),
              if (asked != null) _letter(null),
            ],
          ),
        ),
      ),
    );
  }

  /// Which letter it is, and what of it is still open: a mark for each statement.
  Widget _lead(Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: ListenableBuilder(
      listenable: _typed,
      builder: (context, _) {
        final strings = Strings.of(context);
        final letter = widget.open.letter;
        final marks = [for (final one in _paragraphs) ?_markOf(one)];
        int count(Asked state) => marks.where((one) => one == state).length;
        final (missing, short) = (count(Asked.missing), count(Asked.short));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            RecordName(
              subjectOf(strings, letter) ?? _w('subjectWithheld'),
              about: [named(nameOf(strings, letter['authority']))],
            ),
            Text(
              missing > 0
                  ? strings.plural('legal.letter.reply.gaps', missing)
                  : short > 0
                  ? strings.plural('legal.letter.reply.unsupported', short)
                  // Whether a source holds what was typed since is looked up when it is saved.
                  : _w(_changed.value ? 'write.unsaved' : 'reply.sound'),
              style: FigureSize.high.style(context).copyWith(height: 1.35),
            ),
            AskedMarks(marks, isLead: true),
            AboveGrip(
              grip,
              child: ProseText(
                _w('reply.notAdvice'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
            ),
          ],
        );
      },
    ),
  );

  /// What has to be written before the letter can go: what belongs there, and the fields for it.
  Widget _missing(Paragraph one, Cuts? grip) => HeldPart(
    key: GlobalObjectKey(one),
    grip: grip,
    rank: Rank.signal,
    title: Strings.of(context)('legal.folder.nextStep'),
    children: [
      Builder(
        builder: (context) => ProseText(
          one.kind == 'gap'
              ? gapText(Strings.of(context), one.about)
              : _w('write.kind', {'n': formatsOf(context).count(_paragraphs.indexOf(one) + 1)}),
          style: context.type.titleMedium,
        ),
      ),
      ..._fields(one),
    ],
  );

  /// The letter as it will be read. One paragraph of it is open to be changed, the others are its words.
  Widget _letter(Cuts? grip) => HeldPart(
    grip: grip,
    title: _w(widget.open.letter['replies_to_id'] == null ? 'reply.titleOwn' : 'reply.title'),
    children: [
      Segments<String>(
        isWide: true,
        choices: [('ar', _w('reply.arabic')), ('en', _w('reply.english'))],
        chosen: _read,
        onChoose: (chosen) => setState(() => _language = chosen),
      ),
      for (final (at, one) in _paragraphs.indexed)
        if (one == _isOpen && one != _asked)
          KeyedSubtree(key: GlobalObjectKey(one), child: _open(at, one))
        else
          _words(at, one),
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: Act(_w('write.add'), sign: Signs.add, onPressed: _add),
      ),
    ],
  );

  String _nameOf(int at) => _w('write.kind', {'n': formatsOf(context).count(at + 1)});

  /// A paragraph as it stands in the letter. Pressed, it opens there; the one asked for on the signal is shown above.
  Widget _words(int at, Paragraph one) {
    void press() {
      if (one != _asked) setState(() => _isOpen = one);
      _bringIntoSight(one);
    }

    return Semantics(
      key: one == _asked ? null : GlobalObjectKey(one),
      button: true,
      expanded: false,
      label: _nameOf(at),
      onTap: press,
      child: InkWell(
        borderRadius: BorderRadius.circular(Corner.inner),
        onTap: press,
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: ListenableBuilder(
            listenable: _typed,
            builder: (context, _) {
              final strings = Strings.of(context);
              final (:words, :isOther) = _wordsOf(one);
              final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

              return Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.three,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.one,
                      children: [
                        if (_isEmpty(one))
                          // What belongs there is said where it is asked for.
                          Unwritten(one == _asked ? null : one.about)
                        else
                          Text(
                            words,
                            textDirection: directionOf(words),
                            style: context.type.bodyLarge?.copyWith(height: 1.6),
                          ),
                        if (isOther) ProseText(_w('reply.otherLanguage'), style: quiet),
                        if (_markOf(one) == Asked.short) _short(one),
                        if (one.kind != 'wording' && one.restsOn.isNotEmpty)
                          ProseText(
                            '${_w('reply.restsOn')} '
                            '${formatsOf(context).list([for (final source in one.restsOn) named(sourceName(strings, source))])}',
                            style: quiet,
                          ),
                      ],
                    ),
                  ),
                  if (one != _asked)
                    Icon(Signs.pencil, size: Space.five, color: context.shades.text3),
                ],
              );
            },
          ),
        ),
      ),
    );
  }

  /// Why a statement rests on nothing that holds it, as far as the server has said so of these words.
  Widget _short(Paragraph one) => _untouched(one)
      ? Unsupported(rowsOf(_judged[one]!['unsupported_because']))
      : NewsMark(_w('reply.unsupportedMark'), news: News.watch);

  /// A paragraph open to be changed.
  Widget _open(int at, Paragraph one) => DecoratedBox(
    decoration: BoxDecoration(
      color: context.shades.up,
      borderRadius: BorderRadius.circular(Corner.inner),
    ),
    child: Padding(
      padding: const EdgeInsets.all(Space.four),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Row(
            spacing: Space.two,
            children: [
              Expanded(
                child: Semantics(
                  header: true,
                  child: ProseText(_nameOf(at), style: context.type.titleSmall),
                ),
              ),
              RoundAct(
                Signs.up,
                says: Strings.of(context)('app.close'),
                onPressed: () => setState(() => _isOpen = null),
              ),
            ],
          ),
          if (one.kind == 'gap')
            NewsMark(gapText(Strings.of(context), one.about), news: News.watch, size: TypeStep.one)
          else
            Semantics(
              container: true,
              label: _w('write.type'),
              child: Segments<String>(
                isWide: true,
                choices: [
                  for (final kind in const ['statement', 'wording']) (kind, _w('write.$kind')),
                ],
                chosen: one.kind,
                onChoose: (kind) => _arrange(() => one.kind = kind),
              ),
            ),
          if (_untouched(one) && _markOf(one) == Asked.short) _short(one),
          ..._fields(one),
        ],
      ),
    ),
  );

  /// The words in both languages, what they rest on, and where the paragraph stands.
  List<Widget> _fields(Paragraph one) {
    final at = _paragraphs.indexOf(one);
    final last = _paragraphs.length - 1;
    final written = [
      ('ar', one.textAr, (String words) => one.textAr = words),
      ('en', one.text, (String words) => one.text = words),
    ];

    return [
      // The language that is read comes first; a letter can be sent in either or in both.
      for (final (language, words, write) in _read == 'ar' ? written : written.reversed)
        WordsField(
          key: ValueKey(language),
          label: _w('reply.${language == 'ar' ? 'arabic' : 'english'}'),
          value: words,
          lines: 3,
          onChanged: (words) {
            write(words);
            _look();
          },
        ),
      if (one.kind != 'wording')
        for (final (index, source) in one.restsOn.indexed)
          SourceRow(
            source,
            open: widget.open,
            onRemove: () => _arrange(
              () => one.restsOn = [
                for (final (at, other) in one.restsOn.indexed)
                  if (at != index) other,
              ],
            ),
          ),
      if (one.kind != 'wording')
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: Act(_w('write.addSource'), sign: Signs.add, onPressed: () => _cite(one)),
        ),
      if (last > 0)
        Row(
          spacing: Space.two,
          children: [
            if (at > 0)
              RoundAct(Signs.north, says: _w('write.up'), onPressed: () => _shift(one, -1)),
            if (at < last)
              RoundAct(Signs.south, says: _w('write.down'), onPressed: () => _shift(one, 1)),
            const Spacer(),
            RoundAct(Signs.trash, says: _w('write.remove'), onPressed: () => _remove(one)),
          ],
        ),
    ];
  }
}

/// Saying what a statement rests on: a paper and the words in it, the letter being answered, or a
/// rule in force. Whether it is so is looked up when the version is saved.
class SourceSheet extends StatefulWidget {
  const SourceSheet({super.key, required this.open, required this.load, this.about});

  final OpenLetter open;
  final Future<Json> Function() load;

  /// The statement it is named for.
  final String? about;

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
      about: widget.about,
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
              Semantics(
                container: true,
                label: w('sourceKind'),
                child: Wrap(
                  spacing: Space.two,
                  runSpacing: Space.two,
                  children: [
                    for (final kind in [
                      'document',
                      if (offered['letter'] == true) 'letter',
                      if (offered['case'] == true) 'case',
                      'rule',
                    ])
                      Choice(
                        strings('legal.letter.reply.source.$kind'),
                        isOn: _kind == kind,
                        onChange: (_) => setState(() => _kind = kind),
                      ),
                  ],
                ),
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
      FoldRow(
        name: strings('legal.letter.write.passages'),
        figureText: formatsOf(context).count(_passages.length),
        // A few of them are read at once; many lie behind their name.
        isOpen: _passages.length < 5,
        within: within([for (final quote in _passages) _passage(quote)]),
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

  /// Words of the paper, to be taken as they stand there.
  Widget _passage(String quote) {
    final isChosen = _quote == quote;
    void choose() => setState(() => _quote = quote);

    return Semantics(
      inMutuallyExclusiveGroup: true,
      checked: isChosen,
      onTap: choose,
      child: GestureDetector(
        behavior: HitTestBehavior.opaque,
        onTap: choose,
        child: Row(
          spacing: Space.three,
          children: [
            Expanded(child: PaperSlip(quote)),
            SizedBox.square(
              dimension: Space.six,
              child: isChosen ? Icon(Signs.check, color: context.shades.text) : null,
            ),
          ],
        ),
      ),
    );
  }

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
