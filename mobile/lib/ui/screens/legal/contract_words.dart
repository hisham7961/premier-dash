/// The clauses of a contract as they read, numbered as on its paper, and its earlier versions.
///
/// A place nobody has filled keeps its square brackets and is marked. Under a clause stands what
/// cannot be seen in its words: that a model wrote them, that they are not those of the approved
/// template, and the rule they rest on.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/contract_texts.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'contract_acts.dart';
import 'contract_pieces.dart';
import 'paper_pieces.dart';

/// Every save is a version of its own. An older one is read here and never edited.
class ContractWords extends StatefulWidget {
  const ContractWords(this.open, {super.key});

  final OpenContract open;

  @override
  State<ContractWords> createState() => _ContractWordsState();
}

class _ContractWordsState extends State<ContractWords> {
  /// The language being read, which starts as the reader's and need not stay it.
  String? _language;
  int? _older;

  OpenContract get open => widget.open;
  Json get text => open.text;

  @override
  void didUpdateWidget(ContractWords old) {
    super.didUpdateWidget(old);
    // A version saved meanwhile is the one to read next.
    if (old.open.text['version'] != text['version']) _older = null;
  }

  /// Why there is nothing to read, where the words are gone or are kept from this reader.
  String? _hidden(Strings strings) => text['erased_at'] == null
      ? inLanguage(
          strings,
          mapOf(text['withheld_because'])['en'],
          mapOf(text['withheld_because'])['ar'],
        )
      : strings('legal.contractText.says.erased', {
          'when': formatsOf(context).dateTime('${text['erased_at']}'),
        });

  String _saved(Json version) => [
    versionLine(context, version),
    ?nameOf(Strings.of(context), version['how_label']),
  ].join('\n');

  /// A version before this one: whose it is, and how it came about.
  (String, String) _before(Json version) => (
    versionLine(context, version),
    together(Strings.of(context), [
      nameOf(Strings.of(context), version['how_label']),
      if (version['approved'] == true) Strings.of(context)('legal.contractText.approval.given'),
    ]),
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final count = formatsOf(context).count;
    final hidden = _hidden(strings);
    final languages = writtenIn(strings, text['language']);
    final language = languages.contains(_language) ? _language! : languages.first;
    final older = _older;
    final versions = rowsOf(text['versions']);
    final model = mapOf(text['model']);

    final change = older == null ? changing(context, open) : null;

    return RowPanel(
      title: strings('legal.contractText.words'),
      about: versions.isEmpty ? null : _saved(versions.first),
      foot: change == null ? null : ActRow([change]),
      children: [
        if (hidden != null)
          ProseText(hidden, style: theme.textTheme.bodyMedium)
        else ...[
          if (languages.length > 1 || older != null)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: Space.two),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  if (languages.length > 1)
                    Segments<String>(
                      choices: [
                        for (final (value, name) in const [('ar', 'arabic'), ('en', 'english')])
                          (value, strings('legal.letter.reply.$name')),
                      ],
                      chosen: language,
                      onChoose: (chosen) => setState(() => _language = chosen),
                    ),
                  if (older != null)
                    NoteBox(
                      tone: Urgency.info,
                      title: strings('legal.letter.reply.readOnly', {
                        'n': count(older),
                        'latest': count(text['version'] as num?),
                      }),
                      action: LinkText(
                        strings('legal.letter.reply.latest'),
                        onTap: () => setState(() => _older = null),
                      ),
                    ),
                ],
              ),
            ),
          if (older == null) ...[
            ..._clauses(text['clauses'], language, mayAct: open.mayWrite),
            if (inLanguage(strings, mapOf(model['why_not'])['en'], mapOf(model['why_not'])['ar'])
                case final why? when open.mayWrite && model['can_be_asked'] != true)
              ProseText(
                strings('legal.contractText.model.notNow', {'why': why}),
                style: theme.textTheme.bodySmall,
              ),
          ] else
            AsyncSection<Json>(
              key: ValueKey(older),
              rows: 5,
              load: () => open.desk.papers.contractVersion(open.id, older),
              builder: (context, version) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [..._clauses(version['clauses'], language, mayAct: false)],
              ),
            ),
        ],
        if (versions.length > 1)
          FoldRow(
            name: strings('legal.letter.reply.older'),
            figureText: count(versions.length - 1),
            within: within([
              for (final version in versions.skip(1))
                if (version['version'] == older || version['erased_at'] != null || hidden != null)
                  EntryRow(name: _before(version).$1, about: _before(version).$2)
                else
                  EntryRow(
                    name: _before(version).$1,
                    about: _before(version).$2,
                    beneath: WordLink(
                      strings('legal.letter.reply.loadOlder'),
                      onPressed: () => setState(() => _older = (version['version'] as num).toInt()),
                    ),
                  ),
            ]),
          ),
      ],
    );
  }

  List<Widget> _clauses(Object? clauses, String language, {required bool mayAct}) => [
    for (final (at, clause) in rowsOf(clauses).indexed)
      _Clause(
        clause,
        open: open,
        number: formatsOf(context).count(at + 1),
        language: language,
        mayAct: mayAct,
      ),
  ];
}

class _Clause extends StatelessWidget {
  const _Clause(
    this.clause, {
    required this.open,
    required this.number,
    required this.language,
    required this.mayAct,
  });

  final Json clause;
  final OpenContract open;
  final String number;
  final String language;

  /// It is of the newest version, and this reader may change it.
  final bool mayAct;

  static String _w(Strings strings, String key, [Map<String, Object?>? args]) =>
      strings('legal.contractText.$key', args);

  /// Who made the words of a model the business's own, or that they are not the template's.
  String? _history(BuildContext context) {
    final strings = Strings.of(context);
    if (clause['by'] == 'model') return null;
    if (clause['model'] != null) {
      return _w(strings, 'clause.takenOver', {
        'who': named(clause['taken_over_by']),
        'when': formatsOf(context).dateTime('${clause['taken_over_at'] ?? ''}'),
      });
    }

    return open.isDraft && clause['by'] == 'person' ? _w(strings, 'clause.changed') : null;
  }

  Future<void> _askModel(BuildContext context) async {
    final page = RecordPage.of(context);
    final answer = await showSheet<Object>(context, modelSheet(Strings.of(context), open, clause));
    if (answer case final Json text) await page.take(text);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final colors = PremierColors.of(context);
    final (:heading, :words) = clauseIn(clause, language);
    final direction = language == 'ar' ? TextDirection.rtl : TextDirection.ltr;
    // An amount written into an Arabic clause keeps its currency at its own end.
    String whole(String said) => language == 'ar' ? isolateFiguresInProse(said) : said;
    final byModel = clause['by'] == 'model';
    final mayAsk = mayAct && mapOf(open.text['model'])['can_be_asked'] == true;
    // For the clauses that wait for words it stands in the open, for the others behind a mark.
    final waits = byModel || isUnwritten(clause);
    final rule = mapOrNull(clause['rests_on']);

    final read = Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      // The mark beside a heading is as high as a thumb wants it, and is room enough over the words.
      spacing: mayAsk && !waits ? 0 : Space.two,
      children: [
        Row(
          children: [
            Expanded(
              child: Semantics(
                header: true,
                child: Text(
                  whole('$number. ${heading ?? ''}'),
                  textDirection: direction,
                  style: theme.textTheme.titleSmall?.copyWith(height: 1.6),
                ),
              ),
            ),
            if (mayAsk && !waits)
              SizedBox.square(
                dimension: 44,
                child: PopupMenuButton<bool>(
                  tooltip: '${_w(strings, 'model.ask')}: $number',
                  padding: EdgeInsets.zero,
                  onSelected: (_) => _askModel(context),
                  itemBuilder: (_) => [
                    PopupMenuItem(value: true, child: Text(_w(strings, 'model.ask'))),
                  ],
                ),
              ),
          ],
        ),
        if (words == null)
          SaidText((text: _w(strings, 'clause.notWritten'), tone: Urgency.warning))
        else
          Text.rich(
            TextSpan(
              children: [
                for (final piece in atOpenPlaces(words))
                  TextSpan(
                    text: whole(piece.words),
                    // A line under it as on the paper, so that it is found without its colour.
                    style: piece.open
                        ? TextStyle(
                            color: colors.warning,
                            fontWeight: FontWeight.w500,
                            decoration: TextDecoration.underline,
                            decorationStyle: TextDecorationStyle.dotted,
                            decorationColor: colors.warning,
                          )
                        : null,
                  ),
              ],
            ),
            textDirection: direction,
            style: theme.textTheme.bodyLarge?.copyWith(height: 1.7),
          ),
        if (byModel)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: NewsMark(nameOf(strings, clause['by_label']) ?? '', news: News.watch),
          ),
        if (_history(context) case final how?) ProseText(how, style: theme.textTheme.bodySmall),
        if (rule != null) ...[
          EntryRow(
            name: _w(strings, 'versionOf', {
              'title': named(titleOf(strings, rule)),
              'n': rule['version'],
            }),
            about: _w(strings, 'clause.restsOn'),
            state: rule['in_force'] == true
                ? null
                : NewsMark(_w(strings, 'clause.noLongerInForce'), news: News.watch),
            goesOn: open.opens(context, rule['to']) != null,
            onTap: open.opens(context, rule['to']),
          ),
        ],
        if (mayAct && waits)
          ActRow([
            if (byModel)
              RecordAct(
                _w(strings, 'model.takeOver'),
                () => open.act('wording-accepted', {...open.asItStands, 'clause': clause['key']}),
              ),
            if (mayAsk)
              RecordAct.asking(
                _w(strings, 'model.ask'),
                () => modelSheet(strings, open, clause),
                quiet: true,
              ),
          ]),
      ],
    );

    // One that waits for somebody stands on a ground of its own among those that are read.
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.two),
      child: waits && mayAct ? Tile(rank: Rank.quiet, child: read) : read,
    );
  }
}
