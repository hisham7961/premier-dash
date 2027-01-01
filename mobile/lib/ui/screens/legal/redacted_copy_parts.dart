part of 'redacted_copy_screen.dart';

String _titleOf(Strings strings, Json paper) =>
    titleOf(strings, paper) ?? strings('legal.document.nameWithheld');

/// The paper, and whose it is.
class _Named extends StatelessWidget {
  const _Named(this.name, {required this.whose});

  final String name;
  final String whose;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.one,
    children: [
      NameText(name, style: context.type.titleSmall),
      NameText(whose, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
    ],
  );
}

/// How many places are taken out, however many passages that took, and the sheets from afar with those places on them.
class _TakenOut extends StatelessWidget {
  const _TakenOut({required this.said, required this.sheets, this.onOpen});

  final String said;
  final List<({List<Inked> pieces, TextDirection way})> sheets;

  /// The same as the button in the corner, which is what whoever hears the page is given.
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final words = Semantics(
      liveRegion: true,
      child: MediaQuery.withClampedTextScaling(
        maxScaleFactor: 1.25,
        child: ProseText(said, style: context.type.headlineMedium),
      ),
    );
    final marks = PaperMarks(sheets, says: said);

    // One, two or three stand beside the words where these have room, more of them under.
    final isBeside = sheets.length < 4 && MediaQuery.textScalerOf(context).scale(1) < 1.2;

    return GestureDetector(
      behavior: HitTestBehavior.opaque,
      excludeFromSemantics: true,
      onTap: onOpen,
      child: isBeside
          ? Row(
              crossAxisAlignment: CrossAxisAlignment.end,
              spacing: Space.three,
              children: [
                Expanded(child: words),
                marks,
              ],
            )
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.three,
              children: [words, marks],
            ),
    );
  }
}

/// What keeps a copy from being made of a paper nobody could read.
class _InTheWay extends StatelessWidget {
  const _InTheWay({required this.name, required this.whose, required this.why});

  final String name;
  final String whose;
  final List<String> why;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          _Named(name, whose: whose),
          for (final said in why) ProseText(said, style: context.type.titleLarge),
        ],
      ),
    ),
  );
}

/// The sheets one after another. They can be hundreds, so they are laid out as they are reached.
class _Paper extends StatelessWidget {
  const _Paper({
    this.head = const [],
    required this.room,
    required this.sheets,
    required this.scroll,
  });

  final List<Widget> head;
  final EdgeInsets room;
  final ScrollController scroll;
  final List<Widget Function(BuildContext context)> sheets;

  @override
  Widget build(BuildContext context) => ListView.builder(
    controller: scroll,
    // Short words can still be pulled down to ask for them again.
    physics: const AlwaysScrollableScrollPhysics(),
    padding: room,
    itemCount: head.length + sheets.length,
    itemBuilder: (context, index) => Padding(
      padding: const EdgeInsets.only(bottom: Space.two),
      child: index < head.length ? head[index] : sheets[index - head.length](context),
    ),
  );
}

TextStyle? _onPaper(BuildContext context) => context.type.bodyLarge?.copyWith(height: 1.7);

/// The words of a sheet as they were read, to be marked with the finger. What is taken out stands under a black bar and can
/// still be read by whoever chooses.
class _PaperWords extends StatelessWidget {
  const _PaperWords(this.words, {required this.pieces, required this.onMarked});

  final String words;
  final List<Inked> pieces;

  /// What was marked, and how low on the screen it ends.
  final void Function(String words, double Function() end) onMarked;

  @override
  Widget build(BuildContext context) {
    final out = TextStyle(color: context.shades.tile, backgroundColor: context.shades.text);
    final shown = TextSpan(
      children: [
        const TextSpan(text: _open),
        for (final piece in pieces)
          TextSpan(text: _eachLine(piece.text), style: piece.out ? out : null),
        const TextSpan(text: _close),
      ],
    );

    // Heard with its name: a sheet of words alone would be a field of nothing.
    return Semantics(
      label: Strings.of(context)('legal.redaction.words'),
      child: SelectableText.rich(
        shown,
        textDirection: directionOf(words),
        style: _onPaper(context),
        // What was marked is acted on from the foot of the page. It is not offered to be copied.
        contextMenuBuilder: null,
        onSelectionChanged: (marked, _) => onMarked(
          marked.isValid ? _onOneLine(marked.textInside(shown.toPlainText())) : '',
          () => _endOf(context, marked),
        ),
      ),
    );
  }
}

/// How low on the screen the words marked in the sheet of [context] end.
double _endOf(BuildContext context, TextSelection marked) {
  RenderEditable? words;
  void find(RenderObject one) {
    if (one is RenderEditable) {
      words = one;
    } else if (words == null) {
      one.visitChildren(find);
    }
  }

  if (!context.mounted) return 0;
  if (context.findRenderObject() case final sheet?) find(sheet);

  return switch (words) {
    null => 0,
    final found => found.localToGlobal(found.getEndpointsForSelection(marked).last.point).dy,
  };
}

/// The words of a sheet as the copy will have them.
class _CopyWords extends StatelessWidget {
  const _CopyWords(this.words);

  final String words;

  @override
  Widget build(BuildContext context) => Text.rich(
    TextSpan(
      children: [
        const TextSpan(text: _open),
        for (final (index, piece) in _eachLine(words).split(redactionMark).indexed) ...[
          if (index > 0)
            TextSpan(
              text: redactionMark,
              semanticsLabel: Strings.of(context)('legal.redaction.removed'),
              // Not every font has the sign, so the bar is its ground.
              style: TextStyle(
                letterSpacing: -1,
                color: context.shades.text,
                backgroundColor: context.shades.text,
              ),
            ),
          TextSpan(text: piece),
        ],
        const TextSpan(text: _close),
      ],
    ),
    textDirection: directionOf(words),
    style: _onPaper(context),
  );
}

/// What lies on the lime piece, one under the other.
class _Steps extends StatelessWidget {
  const _Steps(this.children);

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Column(
    mainAxisSize: MainAxisSize.min,
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: children,
  );
}

/// The words just marked, how often they stand in the paper and what they are, before they are taken out everywhere.
class _Held extends StatelessWidget {
  const _Held(
    this.words, {
    required this.places,
    required this.kind,
    required this.wrong,
    required this.onTake,
    required this.onKeep,
  });

  final String words;
  final int places;
  final Widget kind;
  final String? wrong;
  final VoidCallback onTake;
  final VoidCallback onKeep;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return _Steps([
      Row(
        children: [
          Expanded(
            child: Text(
              isolated(words),
              maxLines: MediaQuery.textScalerOf(context).scale(1) < 1.2 ? 4 : 2,
              overflow: TextOverflow.ellipsis,
              style: context.type.titleMedium,
            ),
          ),
          IconButton(
            icon: const Icon(Signs.close),
            tooltip: strings('legal.redaction.keep'),
            onPressed: onKeep,
          ),
        ],
      ),
      _StandsAnd(places: places, child: kind),
      if (wrong case final why?) RefusalNote([why]),
      Act(
        strings('legal.redaction.takeSelected'),
        kind: ActKind.main,
        isWide: true,
        onPressed: onTake,
      ),
    ]);
  }
}

/// In how many places a passage stands, and beside it what can be said or done about it.
class _StandsAnd extends StatelessWidget {
  const _StandsAnd({required this.places, required this.child});

  final int places;
  final Widget child;

  @override
  Widget build(BuildContext context) => Wrap(
    alignment: WrapAlignment.spaceBetween,
    crossAxisAlignment: WrapCrossAlignment.center,
    spacing: Space.three,
    runSpacing: Space.one,
    children: [
      if (places > 0)
        ProseText(
          Strings.of(context).plural('legal.redaction.stands', places),
          style: context.type.bodyMedium,
        ),
      child,
    ],
  );
}

class _KindPick extends StatelessWidget {
  const _KindPick({required this.kinds, required this.kind, required this.onPick});

  final _Kinds kinds;
  final String kind;
  final ValueChanged<String> onPick;

  @override
  Widget build(BuildContext context) {
    final label = Strings.of(context)('legal.redaction.kind');

    return ScopePick(
      label: label,
      value:
          [
            for (final (key, name, _) in kinds)
              if (key == kind) name,
          ].firstOrNull ??
          label,
      onTap: () async {
        final chosen = await showChoiceSheet<String>(
          context,
          title: label,
          value: kind,
          choices: kinds,
        );
        if (chosen != null) onPick(chosen);
      },
    );
  }
}

/// Typing what is to be taken out, and everything taken out so far, each with how often it stands, to call it something
/// else or to leave it in after all.
class _Choosing extends StatefulWidget {
  const _Choosing({
    required this.passages,
    required this.kind,
    required this.read,
    required this.kinds,
    required this.takeOut,
    required this.onSheet,
  });

  final ValueNotifier<List<_Passage>> passages;
  final ValueNotifier<String> kind;
  final Redaction read;
  final _Kinds kinds;
  final String? Function(String passage) takeOut;
  final bool onSheet;

  @override
  State<_Choosing> createState() => _ChoosingState();
}

class _ChoosingState extends State<_Choosing> {
  String _typed = '';
  String? _wrong;

  void _take() {
    final wrong = widget.takeOut(_onOneLine(_typed));
    setState(() {
      _wrong = wrong;
      if (wrong == null) _typed = '';
    });
  }

  void _leaveIn(_Passage passage) {
    final left = [
      for (final one in widget.passages.value)
        if (one != passage) one,
    ];

    // With the last of them the sheet has nothing more to show.
    if (left.isEmpty && widget.onSheet) Navigator.of(context).pop();
    widget.passages.value = left;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final typed = _onOneLine(_typed);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        WordsField(
          label: strings('legal.redaction.typed'),
          value: _typed,
          error: _wrong,
          onChanged: (words) => setState(() {
            _typed = words;
            _wrong = null;
          }),
        ),
        _StandsAnd(
          places: isTooShort(typed) ? 0 : widget.read.placesOf(typed).length,
          child: Wrap(
            crossAxisAlignment: WrapCrossAlignment.center,
            spacing: Space.two,
            runSpacing: Space.one,
            children: [
              ValueListenableBuilder(
                valueListenable: widget.kind,
                builder: (context, kind, _) => _KindPick(
                  kinds: widget.kinds,
                  kind: kind,
                  onPick: (kind) => widget.kind.value = kind,
                ),
              ),
              Act(
                strings('legal.redaction.take'),
                kind: ActKind.bone,
                onPressed: typed.isEmpty ? null : _take,
              ),
            ],
          ),
        ),
        ValueListenableBuilder(
          valueListenable: widget.passages,
          builder: (context, chosen, _) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final passage in chosen)
                Padding(
                  key: ValueKey(passage.text),
                  padding: const EdgeInsets.only(top: Space.four),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      Text(isolated(passage.text), style: context.type.titleSmall),
                      ProseText(switch (widget.read.placesOf(passage.text).length) {
                        0 => strings('legal.redaction.notThere'),
                        final times => strings.plural('legal.redaction.stands', times),
                      }, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
                      Wrap(
                        crossAxisAlignment: WrapCrossAlignment.center,
                        spacing: Space.two,
                        children: [
                          _KindPick(
                            kinds: widget.kinds,
                            kind: passage.kind,
                            onPick: (kind) => widget.passages.value = [
                              for (final one in widget.passages.value)
                                one == passage ? (text: one.text, kind: kind) : one,
                            ],
                          ),
                          Act(
                            strings('legal.redaction.keep'),
                            kind: ActKind.plain,
                            onPressed: () => _leaveIn(passage),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}
