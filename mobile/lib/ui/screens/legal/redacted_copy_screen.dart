/// Making a copy of a paper without some of its words.
///
/// The paper itself leads: its sheets lie on the page, and what is taken out of them is a black bar over the words, wherever
/// they stand. One piece on lime lies under the thumb and says the next step: how a word is marked, what was marked and how
/// often it stands there, then the copy as it will read, and only out of that the making of it.
///
/// Nothing of the words is kept on the phone: whoever leaves the page leaves them behind.
library;

import 'package:flutter/rendering.dart' show RenderEditable;
import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../core/formats.dart';
import '../../../core/redaction.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart' show ProseText, ScreenTitle, directionOf, isolated;
import '../../widgets/states.dart' show AsyncView, LoadState, StateBlock;
import 'act_sheet.dart';
import 'choosing.dart' show inBoth, sendable;
import 'document_screen.dart';
import 'paper_pieces.dart';

part 'redacted_copy_parts.dart';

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

  /// What the next passage is. It stays as it was said last: names are taken out one after another.
  final _kind = ValueNotifier('person');

  /// The paper as far as this page needs it, with what the server says about a copy of it.
  Json _paper = const {};
  Json _meta = const {};

  /// Its words. Null where it has none to choose from.
  Redaction? _read;
  List<Stretch> _sheets = const [];

  /// What the passages cover together.
  List<Stretch> _parts = const [];

  /// What was marked in the words and not decided about yet.
  String? _held;
  String? _wrongHeld;

  final _scroll = ScrollController();
  final _foot = GlobalKey();

  /// The words stand as the copy will have them, from which alone it can be made.
  bool _isCopy = false;

  @override
  void initState() {
    super.initState();
    _passages.addListener(_mark);
    _kind.addListener(_redraw);
  }

  @override
  void dispose() {
    _passages.dispose();
    _kind.dispose();
    _scroll.dispose();
    super.dispose();
  }

  void _redraw() => setState(() {});

  void _mark() => setState(() {
    _parts = _read?.partsOf([for (final passage in _passages.value) passage.text]) ?? const [];
    if (_parts.isEmpty) _isCopy = false;
  });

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
      _passages.value = [...chosen, (text: passage, kind: _kind.value)];
    }
    Feel.choose();
    _unmark();

    return null;
  }

  /// Puts away whatever is marked in words that are about to be drawn anew.
  void _unmark() => FocusScope.of(context).unfocus();

  void _takeHeld(String held) {
    final wrong = _takeOut(held);
    setState(() {
      _wrongHeld = wrong;
      if (wrong == null) _held = null;
    });
  }

  void _hold(String words, [double Function()? end]) {
    final isFirst = _held == null && words.isNotEmpty;
    setState(() {
      _held = words.isEmpty ? null : words;
      _wrongHeld = null;
    });

    // The piece at the foot grows with what is said of them, and must not come to lie over them.
    if (isFirst && end != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        final foot = _foot.currentContext?.findRenderObject() as RenderBox?;
        if (!mounted || foot == null || !_scroll.hasClients) return;
        final under = end() + Space.six - foot.localToGlobal(Offset.zero).dy;
        if (under <= 0) return;
        final there = _scroll.offset + under;
        if (MediaQuery.disableAnimationsOf(context)) return _scroll.jumpTo(there);
        _scroll.animateTo(there, duration: Time.base, curve: Curves.easeOut);
      });
    }
  }

  /// Turns the same sheets into the copy, or back into the paper.
  void _turn({required bool isCopy}) {
    _unmark();
    setState(() {
      _held = null;
      _isCopy = isCopy;
    });
  }

  /// The way back goes from the copy to the paper first, and leaves what was chosen only when told to.
  Future<void> _back() async {
    if (_isCopy) return _turn(isCopy: false);
    final leaves = await askToLeave(context);
    if (leaves && mounted) Navigator.of(context).pop();
  }

  _Kinds _kinds(Strings strings) => [
    for (final kind in rowsOf(_meta['kinds']))
      ('${kind['key']}', nameOf(strings, kind) ?? '${kind['key']}', null),
  ];

  Widget _choosing(Strings strings, {bool onSheet = false}) => _Choosing(
    passages: _passages,
    kind: _kind,
    read: _read!,
    kinds: _kinds(strings),
    takeOut: _takeOut,
    onSheet: onSheet,
  );

  Future<void> _choose() {
    final strings = Strings.of(context);
    _unmark();
    if (_held != null) _hold('');

    return openSheet<void>(
      context,
      title: strings('legal.redaction.choose'),
      half: 0.72,
      // The name of its field stands on the edge of it, and wants room under the head of the sheet.
      builder: (_) => Padding(
        padding: const EdgeInsets.only(top: Space.two),
        child: _choosing(strings, onSheet: true),
      ),
      acts: [
        Builder(
          builder: (sheet) =>
              Act(strings('app.close'), isWide: true, onPressed: () => Navigator.of(sheet).pop()),
        ),
      ],
    );
  }

  Future<void> _made(Object copy) async {
    if (!mounted) return;
    toast(context, Strings.of(context)('legal.redaction.made'));
    await Navigator.of(context).pushReplacement(
      MaterialPageRoute<void>(
        builder: (_) => DocumentScreen(desk: widget.desk, id: idOf(mapOf(copy)['id'])),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;
    final step = _read == null ? null : _step(strings, isWide: isWide);

    return PopScope<Object>(
      canPop: _passages.value.isEmpty && !_isCopy,
      onPopInvokedWithResult: (left, _) {
        if (!left) _back();
      },
      child: Scaffold(
        extendBody: true,
        appBar: HeadBar(title: ScreenTitle(strings('legal.redaction.title'))),
        bottomNavigationBar: isWide || step == null ? null : ReachBar(key: _foot, child: step),
        body: AsyncView<Json>(
          load: _ask,
          builder: (context, paper, _) {
            final room = pageRoom(context, hasSides: isWide);
            if (_read == null) {
              return ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: room,
                children: [
                  if (paper.isEmpty)
                    StateBlock(
                      state: LoadState.empty,
                      title: strings('legal.document.notFoundTitle'),
                      body: strings('legal.document.notFoundBody'),
                    )
                  else
                    _InTheWay(
                      name: _titleOf(strings, paper),
                      whose: widget.desk.entityName(strings),
                      why: [
                        for (final why in rowsOf(_meta['in_the_way']))
                          ?inLanguage(strings, why['text'], why['text_ar']),
                      ],
                    ),
                ],
              );
            }

            final head = [
              _lead(strings, opens: !isWide),
              if (_cautions(strings) case final said when said.isNotEmpty) StateLine(said),
            ];
            if (!isWide) {
              return _Paper(
                head: head,
                room: room,
                scroll: _scroll,
                sheets: [
                  ..._drawn(strings),
                  if (_isForeword && !Gripping.isFor(context)) _foreword,
                ],
              );
            }

            return Padding(
              padding: EdgeInsets.only(left: room.left, right: room.right),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  Expanded(
                    child: _Paper(
                      room: EdgeInsets.only(top: room.top, bottom: room.bottom),
                      scroll: _scroll,
                      sheets: [
                        ..._drawn(strings),
                        if (_isForeword && !Gripping.isFor(context)) _foreword,
                      ],
                    ),
                  ),
                  SizedBox(
                    width: 372,
                    child: ListView(
                      primary: false,
                      padding: EdgeInsets.only(top: room.top, bottom: room.bottom),
                      children: [
                        for (final piece in [
                          ...head,
                          ?step,
                          Tile(title: strings('legal.redaction.choose'), child: _choosing(strings)),
                        ])
                          Padding(
                            padding: const EdgeInsets.only(bottom: Space.two),
                            child: piece,
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            );
          },
        ),
      ),
    );
  }

  /// How much is taken out, and where on its sheets it stood.
  Widget _lead(Strings strings, {required bool opens}) => Tile(
    rank: Rank.lead,
    onOpen: opens ? (_) => _choose() : null,
    openSays: strings('legal.redaction.choose'),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Padding(
            padding: EdgeInsetsDirectional.only(end: opens ? Tile.besideTheButton : 0),
            child: _Named(_titleOf(strings, _paper), whose: widget.desk.entityName(strings)),
          ),
          _TakenOut(
            onOpen: opens ? _choose : null,
            said: _parts.isEmpty
                ? strings('legal.redaction.nothingYet')
                : strings.plural('legal.redaction.places', _parts.length),
            sheets: [
              for (final sheet in _sheets)
                (
                  pieces: _read!.pieces(_parts, sheet),
                  way: directionOf(_read!.words.substring(sheet.$1, sheet.$2)),
                ),
            ],
          ),
          if (_isForeword && Gripping.isFor(context)) _foreword(context),
        ],
      ),
    ),
  );

  /// Said before anything is taken out: what comes of it is a paper of its own. In large letters it stands under the
  /// sheets, so that the words to be held are in sight.
  bool get _isForeword => _parts.isEmpty && !_isCopy;

  Widget _foreword(BuildContext context) => ProseText(
    Strings.of(context)('legal.redaction.subtitle'),
    style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
  );

  /// What a redacted copy is and what it is not, as the server says it.
  Json get _means => mapOf(_meta['means']);

  List<Caution> _cautions(Strings strings) => [
    if (mapOrNull(_meta['recognised']) case final warning?)
      Caution(
        title: strings('legal.document.file.recognised'),
        body: inLanguage(strings, warning['text'], warning['text_ar']) ?? '',
      ),
    if (_isCopy)
      if (inLanguage(strings, _means['text'], _means['text_ar']) case final said?)
        Caution(title: strings('legal.redaction.means'), body: said, news: News.calm),
  ];

  /// The sheets of the paper, or of the copy.
  List<Widget Function(BuildContext context)> _drawn(Strings strings) {
    final read = _read!;
    final words = _isCopy ? read.without(_parts) : read.words;
    final sheets = _isCopy ? sheetsOf(words) : _sheets;
    final has = words.trim().contains('');

    return [
      for (final (index, sheet) in sheets.indexed)
        (context) {
          final own = words.substring(sheet.$1, sheet.$2);
          // A long page lies on several sheets, and is named at the foot of the last.
          final ends =
              index == sheets.length - 1 ||
              words.substring(sheet.$2, sheets[index + 1].$1).contains('');

          return PaperLeaf(
            way: directionOf(own),
            place: has && ends
                ? strings('legal.document.place.page', {
                    'page': ''.allMatches(words.substring(0, sheet.$1)).length + 1,
                  })
                : null,
            child: _isCopy
                ? _CopyWords(own)
                : _PaperWords(own, pieces: read.pieces(_parts, sheet), onMarked: _hold),
          );
        },
    ];
  }

  /// The next step, on lime under the thumb.
  Widget _step(Strings strings, {required bool isWide}) {
    final Widget Function(BuildContext context) within;

    if (_held case final held?) {
      within = (context) => _Held(
        held,
        places: _read!.placesOf(held).length,
        kind: _KindPick(
          kinds: _kinds(strings),
          kind: _kind.value,
          onPick: (kind) => _kind.value = kind,
        ),
        wrong: _wrongHeld,
        onTake: () => _takeHeld(held),
        onKeep: () {
          _unmark();
          _hold('');
        },
      );
    } else if (_isCopy) {
      within = (context) => _Steps([
        ActRow(
          [
            RecordAct.asking(
              strings('legal.redaction.make'),
              () => _making(strings),
              primary: true,
            ),
          ],
          fill: true,
          done: _made,
        ),
        Act(
          strings('legal.redaction.choose'),
          kind: ActKind.plain,
          onPressed: () => _turn(isCopy: false),
        ),
      ]);
    } else {
      final types = isWide
          ? null
          : Act(
              strings(_parts.isEmpty ? 'legal.redaction.typed' : 'legal.redaction.choose'),
              kind: _parts.isEmpty ? ActKind.usual : ActKind.plain,
              onPressed: _choose,
            );
      within = (context) => _parts.isEmpty
          ? _Steps([
              ProseText(strings('legal.redaction.hold'), style: context.type.bodyMedium),
              ?types,
            ])
          : _Steps([
              Act(
                strings('legal.redaction.asCopied'),
                kind: ActKind.main,
                isWide: true,
                onPressed: () => _turn(isCopy: true),
              ),
              ?types,
            ]);
    }

    return Tile(
      rank: Rank.signal,
      padding: const EdgeInsets.fromLTRB(16, 14, 16, 12),
      child: Builder(builder: within),
    );
  }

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

  Widget _making(Strings strings) {
    final passages = _passages.value;

    return FormSheet(
      title: strings('legal.redaction.makeOne'),
      about: _titleOf(strings, _paper),
      body: strings('legal.redaction.subtitle'),
      action: strings('legal.redaction.make'),
      doing: strings('legal.document.upload.saving'),
      asks: (_) => _asks(strings),
      // The name goes out with the copy, and the reason is read by whoever may read the copy here.
      wrong: (name, answers) =>
          says(answers[name] as String?, [for (final passage in passages) passage.text])
          ? strings('legal.redaction.stillSaid')
          : null,
      send: (answers) => widget.desk.papers.makeCopy(idOf(_paper['id']), {
        'passages': [
          for (final (:text, :kind) in passages) {'text': text, 'kind': kind},
        ],
        ...sendable(_asks(strings), answers),
      }),
    );
  }
}
