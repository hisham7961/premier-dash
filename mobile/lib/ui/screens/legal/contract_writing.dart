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
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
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

  Json get _text => widget.open.text;

  @override
  void initState() {
    super.initState();
    // Taken now, because a later look would take the first change for what was there before it.
    _opened = clausesOut(_clauses);
  }

  @override
  void dispose() {
    _changed.dispose();
    super.dispose();
  }

  String _w(String key, [Map<String, Object?>? args]) =>
      Strings.of(context)('legal.contractText.writing.$key', args);

  void _look() => _changed.value = clausesOut(_clauses) != _opened;

  /// A change to more than the words of one field.
  void _arrange(VoidCallback change) {
    setState(change);
    _look();
  }

  void _add() {
    final added = ClauseDraft();
    _arrange(() => _clauses.add(added));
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
        body: SingleChildScrollView(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              for (final note in _notes(strings))
                ProseText(note, style: theme.textTheme.bodyMedium),
              for (final (at, clause) in _clauses.indexed)
                KeyedSubtree(key: GlobalObjectKey(clause), child: _card(at, clause, rules)),
              OutlinedButton(
                style: OutlinedButton.styleFrom(minimumSize: const Size(0, 48)),
                onPressed: _add,
                child: Text(_w('add')),
              ),
            ],
          ),
        ),
      ),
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

    return Card(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 12,
          children: [
            Row(
              children: [
                Expanded(
                  child: Semantics(
                    header: true,
                    child: ProseText(name, style: Theme.of(context).textTheme.titleMedium),
                  ),
                ),
                if (last > 0)
                  PopupMenuButton<VoidCallback>(
                    tooltip: strings('legal.letter.write.arrange', {'paragraph': name}),
                    onSelected: (chosen) => chosen(),
                    itemBuilder: (_) => [
                      if (at > 0) item('up', () => shift(-1)),
                      if (at < last) item('down', () => shift(1)),
                      item('remove', () => _arrange(() => _clauses.removeAt(at))),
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
          ],
        ),
      ),
    );
  }
}
