/// Making a copy of a paper without some of its words.
///
/// The passages are chosen from the words as they were read, because those are what the copy is made
/// of. Each is marked wherever it stands, and what is left is read once more before anything is made,
/// so that whoever chooses sees what the copy will not hold, and what it still will.
///
/// Nothing of the words is kept on the phone: whoever leaves the page leaves them behind.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../core/redaction.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../kit/panes.dart';
import '../../kit/signs.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'choosing.dart' show inBoth, sendable;
import 'document_screen.dart';
import 'paper_pieces.dart';

/// Words to leave out, and what they are, which is kept with the copy.
typedef _Passage = ({String text, String kind});

/// What a passage can be: its key and its name.
typedef _Kinds = List<(String, String, String?)>;

const _open = Formats.firstStrongIsolate;
const _close = Formats.popDirectionalIsolate;

/// A paper can be in two languages, so every line of it runs the way it is written.
String _eachLine(String words) => words.replaceAll('\n', '$_close\n$_open');

/// Words marked in the text or typed, as one line. How they were broken makes no difference to where
/// they are found.
String _onOneLine(String words) =>
    words.replaceAll(RegExp('[$_open$_close]'), '').trim().split(RegExp(r'\s+')).join(' ');

class RedactedCopyScreen extends StatefulWidget {
  const RedactedCopyScreen({super.key, required this.desk, required this.id});

  final Desk desk;

  /// The paper the copy is made from.
  final int id;

  /// Whoever files papers here. No engagement opens this to an adviser.
  static bool isFor(Desk desk) => desk.mayFile && !desk.fromOutside;

  @override
  State<RedactedCopyScreen> createState() => _RedactedCopyScreenState();
}

class _RedactedCopyScreenState extends State<RedactedCopyScreen> {
  /// In the order they were chosen.
  final _passages = ValueNotifier<List<_Passage>>(const []);

  /// The paper as far as this page needs it, with what the server says about a copy of it.
  Json _paper = const {};
  Json _meta = const {};

  /// Its words. Null where it has none to choose from.
  Redaction? _read;
  List<Stretch> _sheets = const [];

  /// What the passages cover together.
  List<Stretch> _parts = const [];

  String _kind = 'person';
  String _typed = '';
  String? _wrongTyped;

  /// What was marked in the words and not decided about yet.
  String? _held;
  String? _wrongHeld;

  @override
  void initState() {
    super.initState();
    _passages.addListener(_mark);
  }

  @override
  void dispose() {
    _passages.dispose();
    super.dispose();
  }

  void _mark() => setState(
    () =>
        _parts = _read?.partsOf([for (final passage in _passages.value) passage.text]) ?? const [],
  );

  /// The paper with its words, or nothing where it is not among this entity's.
  Future<Json> _ask() async {
    Json answer = const {};
    try {
      answer = await widget.desk.papers.words(widget.id);
    } on ApiException catch (cause) {
      if (cause.status != 404) rethrow;
    }

    final paper = mapOf(answer['data']);
    if (mounted) _show(paper, mapOf(answer['meta']));

    return paper;
  }

  void _show(Json paper, Json meta) {
    final words = paper['words'] as String?;

    _paper = paper;
    _meta = meta;
    // Asked for again and found as they were, they stay as they are marked.
    if (words != _read?.words) {
      _read = words == null ? null : Redaction(words);
      _sheets = words == null ? const [] : sheetsOf(words);
      _held = null;
    }
    _mark();
  }

  /// Leaves [passage] out wherever it stands, or answers why it cannot be.
  String? _takeOut(String passage) {
    final strings = Strings.of(context);
    final chosen = _passages.value;
    final most = (_meta['most_passages'] as num?)?.toInt() ?? 0;

    if (isTooShort(passage)) return strings('legal.redaction.tooShort');
    if (_read!.placesOf(passage).isEmpty) return strings('legal.redaction.notThere');
    if (!chosen.any((one) => one.text == passage)) {
      if (chosen.length >= most) return strings('legal.redaction.most', {'n': most});
      _passages.value = [...chosen, (text: passage, kind: _kind)];
    }
    _unmark();

    return null;
  }

  /// Puts away the keyboard, behind which the foot of the page is, and whatever is marked in words
  /// that are about to be drawn anew.
  void _unmark() => FocusScope.of(context).unfocus();

  void _takeTyped() {
    final wrong = _takeOut(_onOneLine(_typed));
    setState(() {
      _wrongTyped = wrong;
      if (wrong == null) _typed = '';
    });
  }

  void _takeHeld(String held) {
    final wrong = _takeOut(held);
    setState(() {
      _wrongHeld = wrong;
      if (wrong == null) _held = null;
    });
  }

  void _hold(String words) => setState(() {
    _held = words.isEmpty ? null : words;
    _wrongHeld = null;
  });

  Future<void> _readOnceMore(Redaction read) async {
    final strings = Strings.of(context);
    final left = read.without(_parts);
    final means = mapOf(_meta['means']);
    final copy = await openPage<Object>(
      context,
      _WhatIsLeft(
        desk: widget.desk,
        paper: _paper,
        passages: _passages.value,
        places: _parts.length,
        means: inLanguage(strings, means['text'], means['text_ar']),
        sheets: [for (final (from, to) in sheetsOf(left)) left.substring(from, to)],
      ),
    );

    if (copy case final Json made when mounted) {
      await Navigator.of(context).pushReplacement(
        MaterialPageRoute<void>(
          builder: (_) => DocumentScreen(desk: widget.desk, id: idOf(made['id'])),
        ),
      );
    }
  }

  _Kinds _kinds(Strings strings) => [
    for (final kind in rowsOf(_meta['kinds']))
      ('${kind['key']}', nameOf(strings, kind) ?? '${kind['key']}', null),
  ];

  Widget _kindField(Strings strings) => ChoiceField(
    label: strings('legal.redaction.kind'),
    value: _kind,
    choices: _kinds(strings),
    required: true,
    onChanged: (kind) => setState(() => _kind = kind ?? _kind),
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.redaction.title'))),
      bottomNavigationBar: _foot(strings),
      body: AsyncView<Json>(
        load: _ask,
        builder: (context, paper, _) {
          final head = paper.isEmpty
              ? [
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 28),
                    child: StateBlock(
                      state: LoadState.empty,
                      title: strings('legal.document.notFoundTitle'),
                      body: strings('legal.document.notFoundBody'),
                    ),
                  ),
                ]
              : [
                  RecordHead(
                    title: _titleOf(strings, paper),
                    lines: [
                      named(widget.desk.entityName(strings)),
                      strings('legal.redaction.subtitle'),
                    ],
                  ),
                  if (_read == null)
                    NoteBox(
                      tone: Urgency.warning,
                      lines: [
                        for (final why in rowsOf(_meta['in_the_way']))
                          ?inLanguage(strings, why['text'], why['text_ar']),
                      ],
                    )
                  else ...[
                    if (mapOrNull(_meta['recognised']) case final warning?)
                      NoteBox(
                        tone: Urgency.warning,
                        title: strings('legal.document.file.recognised'),
                        lines: [?inLanguage(strings, warning['text'], warning['text_ar'])],
                      ),
                    _choosing(strings),
                    _WordsHead(_said(strings, _parts.length)),
                  ],
                ];

          return _InSheets(
            head: head,
            count: _sheets.length,
            sheet: (context, index) => _sheet(context, _sheets[index]),
          );
        },
      ),
    );
  }

  Widget _choosing(Strings strings) => SectionCard(
    title: strings('legal.redaction.choose'),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        Text(strings('legal.redaction.hold'), style: Theme.of(context).textTheme.bodyMedium),
        _kindField(strings),
        WordsField(
          label: strings('legal.redaction.typed'),
          value: _typed,
          error: _wrongTyped,
          onChanged: (words) => setState(() {
            _typed = words;
            _wrongTyped = null;
          }),
        ),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: OutlinedButton(
            onPressed: _typed.trim().isEmpty ? null : _takeTyped,
            child: Text(strings('legal.redaction.take')),
          ),
        ),
      ],
    ),
  );

  /// A stretch of the words, in which whatever is taken out stands struck through.
  Widget _sheet(BuildContext context, Stretch stretch) {
    final theme = Theme.of(context);
    final color = PremierColors.of(context).negative;
    final out = TextStyle(
      color: color,
      backgroundColor: color.withValues(alpha: 0.12),
      decoration: TextDecoration.lineThrough,
    );
    final words = _read!.words.substring(stretch.$1, stretch.$2);
    final shown = TextSpan(
      children: [
        const TextSpan(text: _open),
        for (final piece in _read!.pieces(_parts, stretch))
          TextSpan(text: _eachLine(piece.text), style: piece.out ? out : null),
        const TextSpan(text: _close),
      ],
    );

    return SelectableText.rich(
      shown,
      textDirection: directionOf(words),
      style: theme.textTheme.bodyLarge?.copyWith(height: 1.7),
      // What was marked is acted on from the foot of the page. It is not offered to be copied.
      contextMenuBuilder: null,
      onSelectionChanged: (marked, _) =>
          _hold(marked.isValid ? _onOneLine(marked.textInside(shown.toPlainText())) : ''),
    );
  }

  /// What is within reach of a thumb: the words just marked, or else what was taken out so far and
  /// the way to what is left.
  Widget? _foot(Strings strings) {
    final theme = Theme.of(context);

    if (_held case final held?) {
      return ReachBar(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 10,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    isolated(held),
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.titleMedium,
                  ),
                ),
                IconButton(
                  icon: const Icon(Signs.close),
                  tooltip: strings('legal.redaction.keep'),
                  onPressed: () {
                    _unmark();
                    _hold('');
                  },
                ),
              ],
            ),
            _kindField(strings),
            if (_wrongHeld case final why?) RefusalNote([why]),
            FilledButton(
              onPressed: () => _takeHeld(held),
              child: Text(strings('legal.redaction.takeSelected'), textAlign: TextAlign.center),
            ),
          ],
        ),
      );
    }

    final read = _read;
    if (read == null || _passages.value.isEmpty) return null;

    return ReachBar(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Semantics(
            liveRegion: true,
            child: LinkText(
              _said(strings, _parts.length),
              onTap: () => showSheet<void>(
                context,
                _Chosen(passages: _passages, read: read, kinds: _kinds(strings)),
              ),
            ),
          ),
          FilledButton(
            onPressed: () => _readOnceMore(read),
            child: Text(strings('legal.redaction.asCopied'), textAlign: TextAlign.center),
          ),
        ],
      ),
    );
  }
}

/// How many places are taken out, however many passages that took.
String _said(Strings strings, int places) => places == 0
    ? strings('legal.redaction.nothingYet')
    : strings.plural('legal.redaction.places', places);

String _titleOf(Strings strings, Json paper) =>
    titleOf(strings, paper) ?? strings('legal.document.nameWithheld');

class _WordsHead extends StatelessWidget {
  const _WordsHead(this.said);

  final String said;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 3,
      children: [
        Semantics(
          header: true,
          child: Text(
            Strings.of(context)('legal.redaction.words'),
            style: theme.textTheme.titleMedium,
          ),
        ),
        ProseText(said, style: theme.textTheme.bodySmall),
      ],
    );
  }
}

/// A page that is mostly the words of a paper. They can run to hundreds of pages, so they are laid
/// out as they are reached.
class _InSheets extends StatelessWidget {
  const _InSheets({required this.head, required this.count, required this.sheet});

  final List<Widget> head;
  final int count;
  final Widget Function(BuildContext context, int index) sheet;

  @override
  Widget build(BuildContext context) => ListView.builder(
    // Short words can still be pulled down to ask for them again.
    physics: const AlwaysScrollableScrollPhysics(),
    padding: pageRoom(context),
    itemCount: head.length + count,
    itemBuilder: (context, index) => Padding(
      padding: const EdgeInsets.only(bottom: 14),
      child: index < head.length ? head[index] : sheet(context, index - head.length),
    ),
  );
}

/// What was chosen so far, each passage with how often it stands, to call it something else or to
/// leave it in after all.
class _Chosen extends StatelessWidget {
  const _Chosen({required this.passages, required this.read, required this.kinds});

  final ValueNotifier<List<_Passage>> passages;
  final Redaction read;
  final _Kinds kinds;

  void _leaveIn(BuildContext context, _Passage passage) {
    final left = [
      for (final one in passages.value)
        if (one != passage) one,
    ];

    // With the last of them the sheet has nothing more to show.
    if (left.isEmpty) Navigator.of(context).pop();
    passages.value = left;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return ConstrainedBox(
      constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.88),
      child: ValueListenableBuilder(
        valueListenable: passages,
        builder: (context, chosen, _) => ListView(
          shrinkWrap: true,
          padding: const EdgeInsets.fromLTRB(20, 0, 20, 20),
          children: [
            ProseText(
              _said(strings, read.partsOf([for (final one in chosen) one.text]).length),
              style: theme.textTheme.titleLarge,
            ),
            for (final passage in chosen)
              Padding(
                key: ValueKey(passage.text),
                padding: const EdgeInsets.only(top: 18),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: 6,
                  children: [
                    Text(isolated(passage.text), style: theme.textTheme.titleMedium),
                    ProseText(switch (read.placesOf(passage.text).length) {
                      0 => strings('legal.redaction.notThere'),
                      final times => strings.plural('legal.redaction.stands', times),
                    }, style: theme.textTheme.bodySmall),
                    const SizedBox(height: 2),
                    ChoiceField(
                      label: strings('legal.redaction.kind'),
                      value: passage.kind,
                      choices: kinds,
                      required: true,
                      onChanged: (kind) => passages.value = [
                        for (final one in passages.value)
                          one == passage ? (text: one.text, kind: kind ?? one.kind) : one,
                      ],
                    ),
                    Align(
                      alignment: AlignmentDirectional.centerStart,
                      child: TextButton(
                        onPressed: () => _leaveIn(context, passage),
                        child: Text(strings('legal.redaction.keep')),
                      ),
                    ),
                  ],
                ),
              ),
            const SizedBox(height: 12),
            OutlinedButton(
              onPressed: () => Navigator.of(context).pop(),
              child: Text(strings('app.close')),
            ),
          ],
        ),
      ),
    );
  }
}

/// The words as the copy will have them, read once more before it is made. Answers with the copy.
class _WhatIsLeft extends StatelessWidget {
  const _WhatIsLeft({
    required this.desk,
    required this.paper,
    required this.passages,
    required this.places,
    required this.means,
    required this.sheets,
  });

  final Desk desk;
  final Json paper;
  final List<_Passage> passages;
  final int places;

  /// What a redacted copy is and what it is not, as the server says it.
  final String? means;
  final List<String> sheets;

  List<FormAsk> _asks(Strings strings) => [
    FormAsk.words(
      'reason',
      strings('legal.redaction.reason'),
      hint: strings('legal.redaction.reasonHint'),
      required: true,
      lines: 2,
    ),
    ...inBoth(
      strings,
      'title',
      strings('legal.redaction.name'),
      hint: strings('legal.redaction.nameHint'),
    ),
  ];

  Widget _making(Strings strings) => FormSheet(
    title: strings('legal.redaction.makeOne'),
    action: strings('legal.redaction.make'),
    doing: strings('legal.document.upload.saving'),
    asks: (_) => _asks(strings),
    // The name goes out with the copy, and the reason is read by whoever may read the copy here.
    wrong: (name, answers) =>
        says(answers[name] as String?, [for (final passage in passages) passage.text])
        ? strings('legal.redaction.stillSaid')
        : null,
    send: (answers) => desk.papers.makeCopy(idOf(paper['id']), {
      'passages': [
        for (final (:text, :kind) in passages) {'text': text, 'kind': kind},
      ],
      ...sendable(_asks(strings), answers),
    }),
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.redaction.title'))),
      bottomNavigationBar: ReachBar(
        child: ActRow(
          [
            RecordAct.asking(
              strings('legal.redaction.make'),
              () => _making(strings),
              primary: true,
            ),
          ],
          fill: true,
          done: (copy) async {
            if (!context.mounted) return;
            sayDone(context, strings('legal.redaction.made'));
            Navigator.of(context).pop(copy);
          },
        ),
      ),
      body: _InSheets(
        head: [
          RecordHead(title: _titleOf(strings, paper), lines: [_said(strings, places)]),
          NoteBox(tone: Urgency.info, title: strings('legal.redaction.means'), lines: [?means]),
        ],
        count: sheets.length,
        sheet: (context, index) => Text.rich(
          TextSpan(
            children: [
              const TextSpan(text: _open),
              for (final (index, words) in _eachLine(
                sheets[index],
              ).split(redactionMark).indexed) ...[
                if (index > 0)
                  TextSpan(
                    text: redactionMark,
                    semanticsLabel: strings('legal.redaction.removed'),
                    style: const TextStyle(letterSpacing: -1),
                  ),
                TextSpan(text: words),
              ],
              const TextSpan(text: _close),
            ],
          ),
          textDirection: directionOf(sheets[index]),
          style: theme.textTheme.bodyLarge?.copyWith(height: 1.7),
        ),
      ),
    );
  }
}
