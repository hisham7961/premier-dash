/// What the pages of contracts being written share: the text on screen, how it is told apart in a
/// list, and how far one has come on the entry of its contract.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show said;
import '../../../models/contract_texts.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show RowsCard;
import 'contract_beginning.dart';
import 'contract_text_screen.dart';
import 'law_pieces.dart' show IfAny;
import 'legal_links.dart';
import 'market_pieces.dart' show openAndReturn;
import 'paper_pieces.dart';

/// One template or one draft, with what its parts need to act on it and to open what it names.
class OpenContract {
  const OpenContract(this.desk, this.text, this.words);

  final Desk desk;
  final Json text;

  /// The kinds, the languages and the places that fill themselves.
  final Json words;

  int get id => idOf(text['id']);
  bool get isDraft => text['kind'] == 'draft';
  bool get mayWrite => text['may_write'] == true;

  Future<Json> act(String name, [Json body = const {}]) => desk.papers.onContract(id, name, body);

  /// Sent with every change to the words: the version they started from. Where somebody saved another
  /// meanwhile the change is refused, and nothing is written over.
  Json get asItStands => {'based_on_version': text['version']};

  VoidCallback? opens(BuildContext context, Object? to) =>
      legalLink(context, to as String?, auth: desk.auth, filters: desk.filters);
}

/// Whose version it is and when it was saved.
String versionLine(BuildContext context, Json version) =>
    Strings.of(context)('legal.contractText.versionBy', {
      'n': formatsOf(context).count(version['version'] as num?),
      'who': version['by_the_officer'] == true
          ? Strings.of(context)('legal.officer.mark.itself')
          : named(version['written_by']),
      'when': formatsOf(context).dateTime('${version['written_at'] ?? ''}'),
    });

/// How far a text has come: written, agreed by a second person, and for a draft signed. One that was put aside has
/// left the way.
List<String> wayOf(Json text) => [
  ...switch (text['state']) {
    'awaiting_approval' => const ['done', 'now', 'open'],
    'refused' => const ['done', 'failed', 'open'],
    'approved' => const ['done', 'done', 'now'],
    'signed' => const ['done', 'done', 'done'],
    'put_aside' => const ['open', 'open', 'open'],
    _ => const ['now', 'open', 'open'],
  }.take(text['kind'] == 'draft' ? 3 : 2),
];

/// What a text is and what it was made from: its kind and its language, and the template.
List<String> _isOf(BuildContext context, Json text) {
  final strings = Strings.of(context);

  return [
    nameOf(strings, text['contract_type_label']) ?? '',
    nameOf(strings, text['language_label']) ?? '',
    if (mapOrNull(text['template']) case final template?)
      strings('legal.contractText.madeFrom', {
        'title': named(titleOf(strings, template)),
        'n': formatsOf(context).count(template['version'] as num?),
      }),
  ];
}

/// What all of several texts are, said once under them and in no row.
List<String> agreedOf(BuildContext context, List<Json> texts) {
  if (texts.length < 2) return const [];
  final each = [for (final text in texts) _isOf(context, text).toSet()];

  return each
      .reduce((held, one) => held.intersection(one))
      .where((said) => said.isNotEmpty)
      .toList();
}

/// The kind and the language on one line, and the template on the next.
List<String> _onTwoLines(Strings strings, List<String> are, bool Function(int at) isSaid) => [
  together(strings, [
    for (final (at, said) in are.take(2).indexed)
      if (isSaid(at)) said,
  ]),
  for (final (at, said) in are.indexed)
    if (at > 1 && isSaid(at)) said,
].where((line) => line.isNotEmpty).toList();

/// What still keeps a draft from being approved: its open places, and what a model worded.
List<String> stillOpenIn(Strings strings, Json text) {
  int count(String name) => (text[name] as num?)?.toInt() ?? 0;

  return [
    if (text['kind'] == 'draft' && !isEnded(text) && count('open_places') > 0)
      strings.plural('legal.contractText.openCount', count('open_places')),
    if (count('by_model') > 0) strings.plural('legal.contractText.modelCount', count('by_model')),
  ];
}

/// One of a list: what it is, how it stands, and what is still missing in it. A draft shows how far it has come.
class ContractRow extends StatelessWidget {
  const ContractRow(
    this.text, {
    super.key,
    required this.onTap,
    this.agreed = const [],
    this.onItsEntry = false,
    this.isStateTold = false,
  });

  /// The part it stands in says already how it stands.
  final bool isStateTold;

  final Json text;
  final VoidCallback onTap;

  /// What [agreedOf] says of the whole list.
  final List<String> agreed;

  /// It stands on the entry of its contract, which says already what kind of contract it is.
  final bool onItsEntry;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final title = titleOf(strings, text);
    final inUse = text['version_in_use'] as num?;
    final are = _isOf(context, text);
    final of = _onTwoLines(
      strings,
      are,
      (at) => !agreed.contains(are[at]) && !(onItsEntry && at < 2),
    );

    final state = nameOf(strings, text['state_label']) ?? '';
    // What waits, came back or was agreed is news. That one is still being written is what most of them are.
    final news = switch (toneOfText(text)) {
      ContractTone.waits => News.signal,
      ContractTone.sentBack => News.critical,
      ContractTone.stands when !isEnded(text) => News.good,
      _ => null,
    };

    return EntryRow(
      name: title == null ? strings('legal.document.nameWithheld') : named(title),
      state: isStateTold ? null : NewsMark(state, news: news ?? News.calm, isQuiet: news == null),
      beneath: isEnded(text) || text['kind'] != 'draft'
          ? null
          : InHue((hues) => hues.teal, child: WayMarks(wayOf(text), high: 8)),
      about: [
        if (stillOpenIn(strings, text) case final open when open.isNotEmpty)
          together(strings, open),
        if (inUse != null && inUse != text['version'])
          strings('legal.contractText.says.stillUsed', {'n': formatsOf(context).count(inUse)}),
        // One word that is left of what it is stands before who wrote it, and takes no line of its own.
        if (of.length == 1 && !of.single.contains('\n'))
          together(strings, [of.single, amidLine(versionLine(context, text))])
        else ...[
          ...of,
          versionLine(context, text),
        ],
      ].join('\n'),
      goesOn: true,
      onTap: onTap,
    );
  }
}

/// How far the writing of a contract has come, on its entry in the register.
///
/// A contract that was signed before it was entered has nothing to say here, and nothing is drawn for
/// it.
class ItsDraft extends StatelessWidget {
  const ItsDraft(this.desk, this.record, {super.key});

  final Desk desk;

  /// The contract's entry.
  final Json record;

  int get _id => idOf(record['id']);

  /// As its entry is called, on the sheet that begins a draft of it.
  String? _name(Strings strings) => said(strings, record).ifAny;

  Future<void> _begin(BuildContext context) async {
    final made = await showSheet<Json>(
      context,
      draftSheet(Strings.of(context), desk, record: _id, about: _name(Strings.of(context))),
    );
    if (made != null && context.mounted) await _open(context, made);
  }

  Future<void> _open(BuildContext context, Json text) =>
      openAndReturn(context, ContractTextScreen(desk: desk, id: idOf(text['id'])));

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String w(String key) => strings('legal.contractText.$key');

    return AsyncSection<Json>(
      title: w('itsDraft'),
      load: () =>
          desk.papers.contractTexts({'kind': 'draft', 'record_id': '$_id', 'include_ended': '1'}),
      builder: (context, answer) {
        final drafts = rowsOf(answer['data']);
        // The server lists what can still be drafted, for whoever may write one, and which contracts
        // have a draft already.
        final mayBegin =
            record['document'] == null &&
            rowsOf(mapOf(mapOf(answer['meta'])['begin'])['contracts'])
                .any((one) => one['id'] == record['id'] && one['draft_id'] == null);
        if (drafts.isEmpty && !mayBegin) return const SizedBox.shrink();

        return RowsCard(
          title: w('itsDraft'),
          action: mayBegin ? (w('begin.draft'), () => _begin(context)) : null,
          empty: w('noDraft'),
          rows: [
            for (final one in drafts)
              Padding(
                padding: EdgeInsets.symmetric(horizontal: Tile.room.left),
                child: ContractRow(one, onItsEntry: true, onTap: () => _open(context, one)),
              ),
          ],
        );
      },
    );
  }
}
