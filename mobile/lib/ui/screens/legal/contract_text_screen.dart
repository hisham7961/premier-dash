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
import '../../kit/kit.dart';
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
      regions: (context, text, words) => _parts(context, OpenContract(desk, text, words)),
    );
  }

  List<Widget> _parts(BuildContext context, OpenContract open) {
    final strings = Strings.of(context);
    final text = open.text;

    return [
      HeldTogether(
        above: (grip) => _Way(open, grip: grip),
        below: (grip) => _Standing(open, grip: grip),
      ),
      if (text['from_the_officer'] case final trace?)
        OfficerMark(trace, link: linkerOf(context, desk)),
      for (final one in rowsOf(text['beside']))
        if (inLanguage(strings, one['text'], one['text_ar']) case final said?) RecordNote(said),
      ContractWords(open),
      _GoesWithIt(open),
    ];
  }
}

/// What it is and how far it has come: its stretches with their names under them, the one it stands on lit.
class _Way extends StatelessWidget {
  const _Way(this.open, {this.grip});

  final OpenContract open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final text = open.text;
        final title = titleOf(strings, text);
        final way = wayOf(text);
        final names = [
          'written',
          if (open.isDraft) ...['approved', 'signed'] else 'used',
        ];
        final small = context.type.bodySmall?.copyWith(color: context.shades.text2);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(
                  strings('legal.contractText.${open.isDraft ? 'draftOf' : 'templateOf'}', {
                    'type': named(nameOf(strings, text['contract_type_label'])),
                  }),
                  style: small,
                ),
                Semantics(
                  header: true,
                  child: NameText(
                    title == null ? strings('legal.document.nameWithheld') : named(title),
                    style: context.type.headlineLarge,
                  ),
                ),
              ],
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                InHue((hues) => hues.teal, child: WayMarks(way, high: 20)),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  spacing: 3,
                  children: [
                    for (final (at, name) in names.indexed)
                      Expanded(
                        child: Text(
                          strings('legal.contractText.way.$name'),
                          style: way[at] == 'now' || way[at] == 'failed'
                              ? context.type.titleSmall
                              : small,
                        ),
                      ),
                  ],
                ),
              ],
            ),
            AboveGrip(grip, child: Text(named(open.desk.entityName(strings)), style: small)),
          ],
        );
      },
    ),
  );
}

/// Where a text stands, what is still missing, and the one thing to do about it next. It is on lime only where this
/// reader can do that.
///
/// Approved words are words somebody may take outside, and never a contract. The page says which of
/// the two there is.
class _Standing extends StatelessWidget {
  const _Standing(this.open, {this.grip});

  final OpenContract open;
  final Cuts? grip;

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

  /// What keeps it back. Open places are said by name instead.
  List<String> _lacks(Strings strings) => [
    if (text['state'] != 'approved')
      for (final one in rowsOf(text['in_the_way']))
        if (one['key'] != 'open_places') ?inLanguage(strings, one['text'], one['text_ar']),
  ];

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final next = nextOf(context, open);
    final places = open.isDraft ? openPlaces(strings, text) : const <String>[];
    final inUse = text['version_in_use'] as num?;

    return HeldPart(
      grip: grip,
      rank: next == null ? Rank.usual : Rank.signal,
      title: nameOf(strings, text['state_label']) ?? '',
      children: [
        Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (_why(context) case final why?) ProseText(why, style: context.type.bodyLarge),
              if (_wrote case final words?) QuoteText('$words'),
              if (places.isNotEmpty)
                ProseText(
                  strings('legal.contractText.says.open', {
                    'places': formatsOf(context).list(places),
                  }),
                  style: context.type.headlineSmall?.copyWith(height: 1.4),
                ),
              for (final lack in _lacks(strings)) ProseText(lack, style: context.type.bodyMedium),
              if (inUse != null && inUse != text['version'])
                ProseText(
                  strings('legal.contractText.says.stillUsed', {
                    'n': formatsOf(context).count(inUse),
                  }),
                  style: context.type.bodyMedium,
                ),
              if (next != null) ActRow([next]),
            ],
          ),
        ),
      ],
    );
  }
}

/// What it is of and what it was made from, what was filled in, who was asked to approve it, and what else can be done
/// about it.
class _GoesWithIt extends StatelessWidget {
  const _GoesWithIt(this.open);

  final OpenContract open;

  Json get text => open.text;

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
    final acts = actsOn(context, open);
    final filled = rowsOf(text['filled']);

    return RowPanel(
      title: strings('legal.contractText.belongs'),
      foot: acts.isEmpty ? null : ActRow(acts),
      children: [
        for (final one in _belongs(context))
          if (open.opens(context, one.to) case final go)
            EntryRow(name: one.name, about: one.label, goesOn: go != null, onTap: go),
        if (filled.isNotEmpty)
          FoldRow(
            name: strings('legal.contractText.filled'),
            figureText: formatsOf(context).count(filled.length),
            within: within([for (final one in filled) _filled(context, one)]),
          ),
        if (text['erased_at'] == null) _approval(context),
      ],
    );
  }

  /// One place that was filled: with what and from where. One that has a page opens it.
  Widget _filled(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final go = open.opens(context, one['to']);

    return EntryRow(
      name: named(inLanguage(strings, one['value'], one['value_ar'])),
      about: together(strings, [labelOf(strings, one['name'], ''), nameOf(strings, one['from'])]),
      goesOn: go != null,
      onTap: go,
    );
  }

  /// Who was asked to approve which version, and what they decided.
  Widget _approval(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final title = strings('legal.letter.approval.title');
    final approval = mapOrNull(text['approval']);
    if (approval == null) {
      return EntryRow(name: title, about: strings('legal.letter.approval.none'));
    }

    final status = '${approval['status']}';
    Map<String, Object?> by(String how) => {
      'who': named(approval['${how}_by']),
      'when': formats.dateTime('${approval['${how}_at'] ?? ''}'),
    };

    return FoldRow(
      name: title,
      about: strings('legal.contractText.approval.about', {
        'n': formats.count(approval['version'] as num?),
      }),
      within: within([
        // The sentence of one that waits begins with those very words.
        if (status != 'pending' || approval['is_of_this_version'] == false)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: ApprovalChip(status, strayed: approval['is_of_this_version'] == false),
          ),
        ProseText(switch (status) {
          'pending' => strings('legal.letter.approval.waiting', by('requested')),
          'approved' => strings('legal.letter.approval.approved', by('decided')),
          'rejected' => strings('legal.letter.approval.refused', by('decided')),
          'withdrawn' => strings('legal.letter.approval.withdrawn'),
          _ => strings('legal.contractText.approval.closed'),
        }, style: context.type.bodyMedium),
        ActRow([
          RecordAct.asking(
            strings('legal.letter.approval.read'),
            () => approvalOfContract(open, approval),
            quiet: true,
          ),
        ]),
      ]),
    );
  }
}
