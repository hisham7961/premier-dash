/// Writing the clauses of a template or a draft: in order, in the languages of the text, and the rule
/// one rests on where it rests on one.
///
/// It saves a version and overwrites none. A refusal leaves every word where it was, and leaving with
/// words that were not saved asks first.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/contract_texts.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'contract_pieces.dart';
import 'paper_pieces.dart';

/// Answers with the text as it stands once a version was saved, or with null where none was.
Future<Object?> writeContract(BuildContext context, OpenContract open) =>
    openPage<Object>(context, ContractWritingScreen(open));

class ContractWritingScreen extends StatefulWidget {
  const ContractWritingScreen(this.open, {super.key});

  final OpenContract open;

  @override
  State<ContractWritingScreen> createState() => _ContractWritingScreenState();
}

class _ContractWritingScreenState extends State<ContractWritingScreen> with Acts {
  late final List<ClauseDraft> _clauses = ClauseDraft.opened(widget.open.text['clauses']);

  /// The words as they were when the page was opened.
  late final String _opened;

  /// Watched by the button and by leaving, so that typing redraws neither the page nor the fields.
  final _changed = ValueNotifier(false);

  /// The clause that is being written. The others stand above and beneath it as rows.
  late ClauseDraft _now = _clauses.where(_wants).firstOrNull ?? _clauses.first;

  /// Something was missing in it when it was opened. It stays on lime while that is typed.
  late bool _isAwaited = _wants(_now);

  /// Turned with every letter, for what tells of all clauses without drawing their fields again.
  final _typed = ValueNotifier(0);

  Json get _text => widget.open.text;

  List<String> _wordsOf(ClauseDraft clause) => [
    for (final language in writtenIn(_strings, _text['language']))
      language == 'ar' ? clause.textAr : clause.text,
  ];

  /// A place stands in each language of a clause. Where both leave as many open they are the same ones, named as the reader reads.
  Set<String> _openIn(ClauseDraft clause) {
    final open = [
      for (final words in _wordsOf(clause))
        {
          for (final piece in atOpenPlaces(words))
            if (piece.open) piece.words,
        },
    ];

    return open.every((one) => one.length == open.first.length)
        ? open.first
        : {for (final one in open) ...one};
  }

  bool _isUnwritten(ClauseDraft clause) => _wordsOf(clause).every((words) => words.trim().isEmpty);

  /// Nothing is written in it yet, or a place of it is still open. A template leaves its places open on purpose.
  bool _wants(ClauseDraft clause) =>
      _isUnwritten(clause) || (widget.open.isDraft && _openIn(clause).isNotEmpty);

  late Strings _strings;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _strings = Strings.of(context);
  }

  @override
  void initState() {
    super.initState();
    // Taken now, because a later look would take the first change for what was there before it.
    _opened = clausesOut(_clauses);
  }

  @override
  void dispose() {
    _changed.dispose();
    _typed.dispose();
    super.dispose();
  }

  String _w(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('legal.contractText.writing.$key', args);

  void _look() {
    _changed.value = clausesOut(_clauses) != _opened;
    _typed.value++;
  }

  /// A change to more than the words of one field.
  void _arrange(VoidCallback change) {
    setState(change);
    _look();
  }

  void _add() {
    final added = ClauseDraft();
    _arrange(() => _clauses.add(added));
    _goTo(added);
  }

  /// Opens a clause, and brings its beginning into sight.
  void _goTo(ClauseDraft clause) {
    setState(() {
      _now = clause;
      _isAwaited = _wants(clause);
    });
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final card = GlobalObjectKey(clause).currentContext;
      if (card == null || !card.mounted) return;
      Scrollable.ensureVisible(
        card,
        duration: MediaQuery.disableAnimationsOf(card)
            ? Duration.zero
            : const Duration(milliseconds: 220),
      );
    });
  }

  Future<void> _save() async {
    Json? text;
    final done = await act(
      () async => text = await widget.open.act('versions', {
        ...widget.open.asItStands,
        'clauses': [for (final clause in _clauses) clause.written],
      }),
    );
    if (!done || !mounted) return;

    _changed.value = false;
    // Leaving is allowed only once the page has been told that nothing is unsaved.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) Navigator.of(context).pop(text);
    });
  }

  /// The rules one can rest on: those in force, and one that no longer is for as long as a clause
  /// names it.
  List<(String, String, String?)> _rules(Strings strings) => [
    for (final rule in rowsOf(_text['rules']))
      (
        '${rule['rule_version_id']}',
        strings('legal.contractText.versionOf', {
          'title': named(titleOf(strings, rule)),
          'n': rule['version'],
        }),
        null,
      ),
    for (final clause in rowsOf(_text['clauses']))
      if (mapOrNull(clause['rests_on']) case final rule? when rule['in_force'] != true)
        (
          '${rule['rule_version_id']}',
          named(titleOf(strings, rule)),
          strings('legal.contractText.clause.noLongerInForce'),
        ),
  ];

  /// What saving a change does to an approval, and which places fill themselves, which only a
  /// template has to name.
  List<String> _notes(Strings strings) => [
    if (_text['state'] == 'awaiting_approval') _w('waits'),
    if (_text['state'] == 'approved') _w(widget.open.isDraft ? 'approved' : 'approvedTemplate'),
    if (!widget.open.isDraft)
      if (rowsOf(widget.open.words['places']) case final places when places.isNotEmpty)
        _w('places', {
          'places': formatsOf(context).list([
            for (final place in places)
              named(
                '[${switch (_text['language']) {
                  'ar' => place['name_ar'],
                  'en' => place['name'],
                  _ => nameOf(strings, place),
                }}]',
              ),
          ]),
        }),
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final rules = _rules(strings);
    final at = _clauses.indexOf(_now);

    return ValueListenableBuilder(
      valueListenable: _changed,
      builder: (context, changed, page) => AsksBeforeLeaving(changed: changed, child: page!),
      child: Scaffold(
        appBar: HeadBar(title: ScreenTitle(strings('legal.contractText.write'))),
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
                  Text(strings('legal.letter.write.unsaved'), style: theme.textTheme.bodySmall),
                FilledButton(
                  style: FilledButton.styleFrom(minimumSize: const Size(0, 48)),
                  onPressed: changed && !busy ? _save : null,
                  child: Text(strings('legal.letter.write.save'), textAlign: TextAlign.center),
                ),
              ],
            ),
          ),
        ),
        body: PageBody(
          pieces: [
            ValueListenableBuilder(
              valueListenable: _typed,
              builder: (context, _, _) => _allOfIt(context),
            ),
            if (at > 0) _rows(0, at),
            KeyedSubtree(key: GlobalObjectKey(_now), child: _card(at, _now, rules)),
            if (at < _clauses.length - 1) _rows(at + 1, _clauses.length),
            Act(_w('add'), sign: Signs.add, onPressed: _add),
          ],
        ),
      ),
    );
  }

  /// The whole contract before its clauses: a mark for each, what is still open in them, and what a change does.
  Widget _allOfIt(BuildContext context) {
    final strings = Strings.of(context);
    final open = {
      if (widget.open.isDraft)
        for (final clause in _clauses) ..._openIn(clause),
    };
    final title = titleOf(strings, _text);

    return Tile(
      rank: Rank.lead,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Semantics(
              header: true,
              child: NameText(
                title == null ? strings('legal.document.nameWithheld') : named(title),
                style: context.type.headlineLarge,
              ),
            ),
            AskedMarks([
              for (final clause in _clauses)
                _isUnwritten(clause)
                    ? Asked.short
                    : _wants(clause)
                    ? Asked.unchecked
                    : Asked.held,
            ], isLead: true),
            if (open.isNotEmpty)
              ProseText(
                strings('legal.contractText.says.open', {
                  'places': formatsOf(
                    context,
                  ).list([for (final place in open) named(place.substring(1, place.length - 1))]),
                }),
                style: context.type.titleMedium,
              ),
            for (final note in _notes(strings))
              ProseText(
                note,
                style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
              ),
          ],
        ),
      ),
    );
  }

  /// The clauses that are not being written, each by its heading and how it begins.
  Widget _rows(int from, int to) => RowPanel(
    children: [
      for (var at = from; at < to; at++)
        if (_clauses[at] case final clause) _row(at, clause),
    ],
  );

  Widget _row(int at, ClauseDraft clause) {
    final strings = _strings;
    final isArabic = writtenIn(strings, _text['language']).first == 'ar';
    final heading = (isArabic ? clause.headingAr : clause.heading).trim();
    final words = (isArabic ? clause.textAr : clause.text).trim();
    final number = formatsOf(context).count(at + 1);

    return EntryRow(
      name: heading.isEmpty ? _w('clause', {'n': number}) : '$number. $heading',
      about: words.isEmpty
          ? null
          : words.length > 90
          ? '${words.characters.take(90)}…'
          : words,
      state: _isUnwritten(clause)
          ? NewsMark(strings('legal.contractText.clause.notWritten'), news: News.watch)
          : widget.open.isDraft && _openIn(clause).isNotEmpty
          ? NewsMark(
              strings.plural('legal.contractText.openCount', _openIn(clause).length),
              news: News.watch,
            )
          : null,
      goesOn: true,
      onTap: () => _goTo(clause),
    );
  }

  Widget _card(int at, ClauseDraft clause, List<(String, String, String?)> rules) {
    final strings = Strings.of(context);
    final name = _w('clause', {'n': formatsOf(context).count(at + 1)});
    final last = _clauses.length - 1;
    final languages = writtenIn(strings, _text['language']);

    void shift(int by) => _arrange(() {
      _clauses.insert(at + by, _clauses.removeAt(at));
    });
    PopupMenuItem<VoidCallback> item(String word, VoidCallback does) =>
        PopupMenuItem(value: does, child: Text(strings('legal.letter.write.$word')));
    // The language is said only where there are two to tell apart.
    String label(String word, String language) => languages.length == 1
        ? _w(word)
        : '${_w(word)} (${strings('legal.frame.${language == 'ar' ? 'inArabic' : 'inEnglish'}')})';

    return Tile(
      rank: _isAwaited ? Rank.signal : Rank.usual,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Row(
              children: [
                Expanded(
                  child: Semantics(
                    header: true,
                    child: Text(name, style: context.type.headlineSmall),
                  ),
                ),
                if (last > 0)
                  PopupMenuButton<VoidCallback>(
                    tooltip: strings('legal.letter.write.arrange', {'paragraph': name}),
                    onSelected: (chosen) => chosen(),
                    itemBuilder: (_) => [
                      if (at > 0) item('up', () => shift(-1)),
                      if (at < last) item('down', () => shift(1)),
                      item('remove', () {
                        _arrange(() => _clauses.removeAt(at));
                        _goTo(_clauses[at < last ? at : last - 1]);
                      }),
                    ],
                  )
                else
                  const SizedBox(height: 48),
              ],
            ),
            for (final language in languages) ...[
              WordsField(
                key: ValueKey('heading-$language'),
                label: label('heading', language),
                value: language == 'ar' ? clause.headingAr : clause.heading,
                onChanged: (words) {
                  language == 'ar' ? clause.headingAr = words : clause.heading = words;
                  _look();
                },
              ),
              WordsField(
                key: ValueKey('words-$language'),
                label: label('words', language),
                value: language == 'ar' ? clause.textAr : clause.text,
                lines: 5,
                onChanged: (words) {
                  language == 'ar' ? clause.textAr = words : clause.text = words;
                  _look();
                },
              ),
            ],
            if (rules.isNotEmpty)
              ChoiceField(
                label: _w('rule'),
                value: clause.rule,
                choices: rules,
                hint: clause.rule == null ? _w('noRule') : null,
                onChanged: (rule) => _arrange(() => clause.rule = rule),
              ),
            if (at < last) Act(_w('next'), isWide: true, onPressed: () => _goTo(_clauses[at + 1])),
          ],
        ),
      ),
    );
  }
}
