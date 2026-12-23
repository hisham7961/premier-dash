/// One template or one draft of a contract: where it stands, its words clause by clause, and what it
/// was filled with.
///
/// The button at the foot of the page is the one thing to do next. Every change is a new version, and
/// every act answers with the text as it then stands. Nothing here sends a contract or signs one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/contract_texts.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'approval_sheet.dart';
import 'contract_acts.dart';
import 'contract_pieces.dart';
import 'contract_words.dart';
import 'duty_pieces.dart' show linkerOf;
import 'officer_pieces.dart' show OfficerMark;
import 'paper_pieces.dart';

class ContractTextScreen extends StatelessWidget {
  const ContractTextScreen({super.key, required this.desk, required this.id});

  final Desk desk;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.contractText.title'),
      load: () => desk.papers.contractText(id),
      words: () => desk.papers.contractWords(),
      open: (id) => ContractTextScreen(desk: desk, id: id),
      notFound: (
        title: strings('legal.contractText.notFoundTitle'),
        body: strings('legal.contractText.notFoundBody'),
      ),
      next: (context, text, words) => nextOf(context, OpenContract(desk, text, words)),
      regions: (context, text, words) => _parts(context, OpenContract(desk, text, words)),
    );
  }

  List<Widget> _parts(BuildContext context, OpenContract open) {
    final strings = Strings.of(context);
    final text = open.text;
    final title = titleOf(strings, text);
    final filled = rowsOf(text['filled']);

    return [
      RecordHead(
        title: title ?? strings('legal.document.nameWithheld'),
        quiet: title == null,
        lines: [
          strings('legal.contractText.${open.isDraft ? 'draftOf' : 'templateOf'}', {
            'type': named(nameOf(strings, text['contract_type_label'])),
          }),
          named(desk.entityName(strings)),
        ],
      ),
      if (text['from_the_officer'] case final trace?)
        OfficerMark(trace, link: linkerOf(context, desk)),
      for (final one in rowsOf(text['beside']))
        NoteBox(tone: Urgency.info, lines: [?inLanguage(strings, one['text'], one['text_ar'])]),
      _Standing(open),
      ContractWords(open),
      if (filled.isNotEmpty) _Filled(open, filled),
      if (text['erased_at'] == null) _Approval(open),
    ];
  }
}

/// Where a text stands, what is still missing, and what it belongs to.
///
/// Approved words are words somebody may take outside, and never a contract. The page says which of
/// the two there is.
class _Standing extends StatelessWidget {
  const _Standing(this.open);

  final OpenContract open;

  Json get text => open.text;

  String? _why(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final approval = mapOf(text['approval']);
    String says(String key, [Map<String, Object?>? args]) =>
        strings('legal.contractText.says.$key', args);
    Map<String, Object?> by(Object? who, Object? at) => {
      'who': named(who),
      'when': formats.dateTime('${at ?? ''}'),
    };

    return switch (text['state']) {
      'awaiting_approval' => says('asked', by(approval['requested_by'], approval['requested_at'])),
      'refused' => says('refused', by(approval['decided_by'], approval['decided_at'])),
      'approved' when open.isDraft => says('outside'),
      'approved' => says('usable', {'n': formats.count(text['version_in_use'] as num?)}),
      'put_aside' => says('aside', by(text['ended_by'], text['ended_at'])),
      'signed' => says('signed'),
      _ => null,
    };
  }

  /// What a person wrote about it: with the request, with the refusal, or when they put it aside.
  Object? get _wrote => switch (text['state']) {
    'awaiting_approval' => mapOf(text['approval'])['request_note'],
    'refused' => mapOf(text['approval'])['decision_note'],
    'put_aside' => text['ended_because'],
    _ => null,
  };

  List<Widget> _notes(BuildContext context) {
    final strings = Strings.of(context);
    final (inUse, places) = (text['version_in_use'] as num?, openPlaces(strings, text));

    return [
      // Open places are said by name instead.
      if (text['state'] != 'approved')
        for (final one in rowsOf(text['in_the_way']))
          if (one['key'] != 'open_places')
            SaidText((
              text: inLanguage(strings, one['text'], one['text_ar']) ?? '',
              tone: Urgency.warning,
            )),
      if (open.isDraft && places.isNotEmpty)
        SaidText((
          text: strings('legal.contractText.says.open', {
            'places': formatsOf(context).list(places),
          }),
          tone: Urgency.warning,
        )),
      if (inUse != null && inUse != text['version'])
        ProseText(
          strings('legal.contractText.says.stillUsed', {'n': formatsOf(context).count(inUse)}),
          style: Theme.of(context).textTheme.bodyMedium,
        ),
    ];
  }

  /// The contract it is of, the template it began from and its papers, each with the page it opens.
  List<({String label, String name, Object? to})> _belongs(BuildContext context) {
    final strings = Strings.of(context);
    final count = formatsOf(context).count;
    String w(String key, [Map<String, Object?>? args]) => strings('legal.contractText.$key', args);

    final [contract, template, signed, paper] = [
      for (final name in const ['contract', 'template', 'signed_paper', 'paper'])
        mapOrNull(text[name]),
    ];
    String nameIn(Json row) =>
        named(titleOf(strings, row) ?? strings('legal.document.nameWithheld'));

    return [
      if (contract != null) (label: w('begin.record'), name: nameIn(contract), to: contract['to']),
      if (template != null)
        (
          label: w('begin.from'),
          name: w('versionOf', {
            'title': nameIn(template),
            'n': count(template['version'] as num?),
          }),
          to:
              '/legal/documents/contracts/${template['id']}'
              '?entity=${text['legal_entity_id']}',
        ),
      if (signed != null)
        (label: w('end.paper'), name: w('openPaper'), to: signed['to'])
      else if (paper != null)
        (
          label: w('itsPaper'),
          name: w('version', {'n': count(paper['of_version'] as num?)}),
          to: paper['to'],
        ),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final acts = actsOn(context, open);

    return LeadFigure(
      label: strings('legal.contractText.stands'),
      verdict: nameOf(strings, text['state_label']),
      answer: [
        if (_why(context) case final why?) ProseText(why, style: theme.textTheme.bodyMedium),
        if (_wrote case final words?) QuoteText('$words'),
        ..._notes(context),
      ],
      scope: [
        for (final one in _belongs(context)) ...[
          Text(one.label, style: theme.textTheme.bodySmall),
          LinkText(one.name, onTap: open.opens(context, one.to)),
        ],
        if (acts.isNotEmpty) ActRow(acts),
      ],
    );
  }
}

/// Which places were filled and from where. One that has a page opens it.
class _Filled extends StatelessWidget {
  const _Filled(this.open, this.rows);

  final OpenContract open;
  final List<Json> rows;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Panel(
      title: strings('legal.contractText.filled'),
      rows: [
        for (final one in rows)
          PanelRow(
            onTap: open.opens(context, one['to']),
            children: [
              FigureRow(
                start: Text(labelOf(strings, one['name'], ''), style: theme.textTheme.bodyMedium),
                end: Text(
                  named(inLanguage(strings, one['value'], one['value_ar'])),
                  style: theme.textTheme.bodyLarge,
                ),
              ),
              ProseText(nameOf(strings, one['from']) ?? '', style: theme.textTheme.bodySmall),
            ],
          ),
      ],
    );
  }
}

/// Who was asked to approve which version, and what they decided.
class _Approval extends StatelessWidget {
  const _Approval(this.open);

  final OpenContract open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final body = Theme.of(context).textTheme.bodyMedium;
    final title = strings('legal.letter.approval.title');
    final approval = mapOrNull(open.text['approval']);
    if (approval == null) return Panel(title: title, note: strings('legal.letter.approval.none'));

    final status = '${approval['status']}';
    Map<String, Object?> by(String how) => {
      'who': named(approval['${how}_by']),
      'when': formats.dateTime('${approval['${how}_at'] ?? ''}'),
    };

    return Panel(
      title: title,
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: ApprovalChip(status, strayed: approval['is_of_this_version'] == false),
            ),
            ProseText(
              strings('legal.contractText.approval.about', {
                'n': formats.count(approval['version'] as num?),
              }),
              style: body,
            ),
            ProseText(switch (status) {
              'pending' => strings('legal.letter.approval.waiting', by('requested')),
              'approved' => strings('legal.letter.approval.approved', by('decided')),
              'rejected' => strings('legal.letter.approval.refused', by('decided')),
              'withdrawn' => strings('legal.letter.approval.withdrawn'),
              _ => strings('legal.contractText.approval.closed'),
            }, style: body),
          ],
        ),
      ],
      foot: ActRow([
        RecordAct.asking(
          strings('legal.letter.approval.read'),
          () => approvalOfContract(open, approval),
          quiet: true,
        ),
      ]),
    );
  }
}
