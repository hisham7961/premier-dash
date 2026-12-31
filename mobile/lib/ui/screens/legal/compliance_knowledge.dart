/// What the approved law, the approved rules and the company's own papers say about a word.
///
/// The question stays on the black piece, and once it is asked the three places it was looked for in stand under it with
/// what each gave. The first passage of the law grips into it, with the word marked in it; the other passages, the rules and
/// the papers follow. Every passage carries where it came from. What was not searched is said with the answer, because
/// "nothing found" is only as good as what was looked through.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/json.dart';
import '../../../models/sources.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart';
import 'compliance_pieces.dart';
import 'law_pieces.dart' show IfAny;
import 'rule_version_screen.dart';
import 'searched_list.dart' show bringIntoView;
import 'source_screen.dart';

String _word(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('legal.compliance.knowledge.$key', args);

/// Where the word is looked for, in the order the answer is read in.
const _places = ['law', 'rules', 'documents'];

class KnowledgePanel extends StatefulWidget {
  const KnowledgePanel(this.desk, {super.key});

  final ComplianceDesk desk;

  @override
  State<KnowledgePanel> createState() => _KnowledgePanelState();
}

class _KnowledgePanelState extends State<KnowledgePanel> {
  final _written = TextEditingController();
  final _at = {for (final place in _places) place: GlobalKey()};

  /// The words the answer on screen is about, which are not always the ones being typed.
  String _looked = '';

  /// What came of them, or null while that is on its way.
  Json? _found;

  @override
  void dispose() {
    _written.dispose();
    super.dispose();
  }

  /// One letter is in every passage there is.
  bool get _isEnough => _written.text.trim().length > 1;

  void _look() {
    if (!_isEnough) return;
    FocusManager.instance.primaryFocus?.unfocus();
    setState(() {
      _found = null;
      _looked = _written.text.trim();
    });
  }

  Future<Json> _load() async {
    final words = _looked;
    final answer = await widget.desk.repository.knowledge(words);
    if (mounted && words == _looked) setState(() => _found = mapOf(answer['data']));

    return answer;
  }

  @override
  Widget build(BuildContext context) {
    final law = rowsOf(_found?['law']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ...gripped(
          context,
          above: (grip) => _question(context, grip),
          below: law.isEmpty ? null : (grip) => _first(context, law.first, grip),
        ),
        if (_looked.isNotEmpty)
          AsyncSection<Json>(
            key: ValueKey(_looked),
            load: _load,
            rows: 4,
            builder: (context, answer) => _rest(context, mapOf(answer['data'])),
          ),
      ],
    );
  }

  Widget _question(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      title: _word(strings, 'startTitle'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            ListenableBuilder(
              listenable: _written,
              builder: (context, _) => Row(
                spacing: Space.two,
                children: [
                  Expanded(
                    // Its name is heard once something is written in it as well.
                    child: Semantics(
                      label: _word(strings, 'ask'),
                      child: FindField(
                        says: _word(strings, 'ask'),
                        controller: _written,
                        direction: _written.text.trim().isEmpty ? null : directionOf(_written.text),
                        onSubmitted: (_) => _look(),
                      ),
                    ),
                  ),
                  Act(
                    _word(strings, 'look'),
                    kind: ActKind.main,
                    onPressed: _isEnough ? _look : null,
                  ),
                ],
              ),
            ),
            if (_found case final found?) _counts(context, found),
            AboveGrip(grip, child: Text(_word(strings, 'start'), style: context.type.bodySmall)),
          ],
        ),
      ),
    );
  }

  /// What each place gave. A press brings its part into view.
  Widget _counts(BuildContext context, Json found) {
    final strings = Strings.of(context);

    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [
        for (final place in _places)
          if (rowsOf(found[place]).length case final n)
            Expanded(
              child: Semantics(
                button: n > 0,
                child: RowTouch(
                  padding: EdgeInsets.zero,
                  onTap: n == 0 ? null : () => bringIntoView(_at[place]!),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        formatsOf(context).count(n),
                        style: FigureSize.high
                            .style(context)
                            .copyWith(color: n == 0 ? context.shades.text3 : null),
                      ),
                      Text(_word(strings, place), style: context.type.bodySmall),
                    ],
                  ),
                ),
              ),
            ),
      ],
    );
  }

  /// The passage found first, large enough to be read where it stands.
  Widget _first(BuildContext context, Json one, Cuts? grip) => Tile(
    key: _at['law'],
    block: (hues) => hues.sky,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(_word(Strings.of(context), 'law'))),
          _passage(context, one, style: context.type.titleMedium),
        ],
      ),
    ),
  );

  /// The words of the law, then whose they are and whether they still hold, then the rest of where they come from.
  Widget _passage(BuildContext context, Json one, {TextStyle? style}) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    final url = one['url'] as String?;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Marked('${one['passage']}', _looked, style: style ?? context.type.bodyLarge),
        const SizedBox(height: Space.two),
        if (one['in_force'] != true) NewsMark(_word(strings, 'notInForce'), news: News.watch),
        if (one['is_a_translation'] == true)
          NewsMark(_word(strings, 'translation'), news: News.watch),
        if (one['is_verified'] != true) NewsMark(howChecked(strings, one), news: News.watch),
        EntryRow(
          name: isolated(said(strings, one, 'source')),
          about: together(strings, [
            said(strings, one['jurisdiction'], 'name'),
            daysCovered(strings, one['effective_from'], one['effective_to']),
          ]).ifAny,
          goesOn: true,
          onTap: () => widget.desk.open(
            context,
            SourceScreen(desk: widget.desk.center, id: idOf(one['source_id'])),
          ),
        ),
        FoldRow(
          name: strings('legal.law.whereItSays'),
          about: one['is_verified'] == true ? howChecked(strings, one) : null,
          within: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              SmallWords([
                together(strings, [
                  said(strings, one, 'authority'),
                  one['document'],
                  one['section'],
                  _version(strings, one),
                ]),
                if (one['published_on'] case final String day)
                  _word(strings, 'published', {'date': formatsOf(context).date(day)}),
                for (final part in besideTheWords(strings, one))
                  '${part.title}: ${isolated(part.words)}',
              ]),
              if (url != null) SelectableText(url, textDirection: TextDirection.ltr, style: small),
            ],
          ),
        ),
      ],
    );
  }

  static String? _version(Strings strings, Json one) =>
      one['version'] == null ? null : _word(strings, 'version', {'version': one['version']});

  Widget _rest(BuildContext context, Json found) {
    final strings = Strings.of(context);
    final law = rowsOf(found['law']).skip(1);
    final rules = rowsOf(found['rules']);
    final papers = rowsOf(found['documents']);
    final isNothing = _places.every((place) => rowsOf(found[place]).isEmpty);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (isNothing)
          Tile(
            child: Blank(
              title: _word(strings, 'nothing', {'words': isolated(_looked)}),
              body: _word(strings, 'nothingBody'),
            ),
          ),
        if (law.isNotEmpty)
          Tile(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.five,
              children: [for (final one in law) _passage(context, one)],
            ),
          ),
        if (rules.isNotEmpty) KeyedSubtree(key: _at['rules'], child: _rules(context, rules)),
        if (papers.isNotEmpty)
          RowPanel(
            key: _at['documents'],
            title: _word(strings, 'documents'),
            children: [
              ShortList([
                for (final one in papers)
                  EntryRow(
                    name: one['withheld'] == true
                        ? strings('legal.compliance.evidence.titleWithheld')
                        : isolated(said(strings, one, 'title')),
                  ),
              ]),
            ],
          ),
        // Said with the answer and not behind it: what was found is only as much as what was looked through.
        if (rowsOf(found['not_searched']) case final unread when unread.isNotEmpty)
          Tile(
            rank: Rank.quiet,
            title: _word(strings, 'notSearched'),
            gap: Space.one,
            child: SmallWords([for (final one in unread) '${one[strings.isArabic ? 'ar' : 'en']}']),
          ),
      ],
    );
  }

  /// The rules by name. A country or a day that all of them share is said once over them.
  Widget _rules(BuildContext context, List<Json> rules) {
    final strings = Strings.of(context);
    String place(Json one) => said(strings, one['jurisdiction'], 'name');
    String since(Json one) => switch (one['effective_from']) {
      final String day => _word(strings, 'from', {'date': formatsOf(context).date(day)}),
      _ => '',
    };
    final shared = [
      for (final of in [place, since])
        if (sharedState(rules, of) case final String words when words.isNotEmpty) words,
    ];

    return RowPanel(
      title: _word(strings, 'rules'),
      about: shared.isEmpty ? null : together(strings, shared),
      children: [
        ShortList([
          for (final one in rules)
            EntryRow(
              name: isolated(said(strings, one, 'title')),
              about: together(strings, [
                for (final words in [place(one), since(one)])
                  if (!shared.contains(words)) words,
                _version(strings, one),
              ]).ifAny,
              goesOn: true,
              onTap: () => widget.desk.open(
                context,
                RuleVersionScreen(desk: widget.desk.center, id: idOf(one['rule_version_id'])),
              ),
            ),
        ]),
      ],
    );
  }
}

/// A passage in its own direction, with the words that were looked for marked in it as with a pen.
class _Marked extends StatelessWidget {
  const _Marked(this.passage, this.words, {required this.style});

  final String passage;
  final String words;
  final TextStyle? style;

  @override
  Widget build(BuildContext context) {
    final ink = context.shades.text;
    final found = style?.copyWith(
      fontWeight: FontWeight.w700,
      backgroundColor: ink.withValues(alpha: 0.16),
    );
    final each = <TextSpan>[];
    var from = 0;
    for (final at in RegExp(RegExp.escape(words), caseSensitive: false).allMatches(passage)) {
      each
        ..add(TextSpan(text: passage.substring(from, at.start)))
        ..add(TextSpan(text: at[0], style: found));
      from = at.end;
    }

    return Text.rich(
      TextSpan(
        style: style,
        children: [
          ...each,
          TextSpan(text: passage.substring(from)),
        ],
      ),
      textDirection: directionOf(passage),
      textAlign: readersEdge(context),
    );
  }
}
