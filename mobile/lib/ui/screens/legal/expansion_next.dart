/// What to find out or do next about each place a study compares, and what the company's own file
/// leaves open, each remark with what it rests on: what the study asks, what somebody found and
/// where they read it, the approved rule with its text, and what is on file.
///
/// The web's `WhatFollows.vue`, `NextSteps.vue` and `RestsOn.vue`. A place with nothing under it has
/// not been approved of, and is said not to have been.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/planning_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'area_pieces.dart' show SmallWords;
import 'compliance_pieces.dart' show FirstFew;
import 'expansion_words.dart';
import 'legal_links.dart';
import 'paper_pieces.dart';

/// More than this stands behind a button: what may stop the plan comes first.
const _shown = 3;

class WhatFollows extends StatelessWidget {
  const WhatFollows({
    super.key,
    required this.desk,
    required this.study,
    required this.on,
    required this.only,
    required this.record,
    required this.recorded,
    this.known,
    this.led,
  });

  final Desk desk;
  final Json study;

  /// The day whose rules are read, where one was chosen.
  final String? on;

  /// The answer, where the page has read it with the places already. Without it this asks by itself.
  final Json? known;

  /// The place whose first remark leads the page, so that it does not stand here again.
  final Object? led;

  /// The one place being read, where the reader chose one of them.
  final int? only;

  /// Writes down what was found about a place. Null where nothing can be, or not by this reader.
  final RecordAct? Function(Json place) record;
  final Future<void> Function() recorded;

  @override
  Widget build(BuildContext context) => known != null
      ? _said(context, known!)
      : AsyncSection<Json>(
          called: Strings.of(context)('legal.expansion.next.title'),
          key: ValueKey('next/${study['id']}/$on'),
          load: () => ExpansionRepository(desk.auth.api).advice(idOf(study['id']), on: on),
          rows: 6,
          builder: _said,
        );

  Widget _said(BuildContext context, Json answer) {
    final strings = Strings.of(context);
    final advice = mapOf(answer['data']);
    final about = mapOf(advice['about_the_places']);
    final places = [
      for (final place in rowsOf(about['places']))
        // The one that leads the page with all there is to say of it stands there, with its form.
        if ((only == null || idOf(place['id']) == only) &&
            (place['id'] != led || rowsOf(place['remarks']).length > 1))
          place,
    ];
    final several = only == null ? rowsOf(about['together']) : const <Json>[];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (places.isNotEmpty)
          RowPanel(
            title: strings('legal.expansion.next.title'),
            about: wordsOf(strings, mapOf(answer['meta']), 'places_note'),
            children: [
              for (final place in places)
                _Steps(
                  [...rowsOf(place['remarks']).skip(place['id'] == led ? 1 : 0)],
                  desk: desk,
                  company: study['legal_entity_id'],
                  // Whose they are goes without saying where one place alone is being read.
                  name: only == null ? isolated(wordsOf(strings, place, 'name') ?? '') : null,
                  act: record(place),
                  done: recorded,
                ),
              if (several.isNotEmpty)
                _Steps(
                  several,
                  desk: desk,
                  company: study['legal_entity_id'],
                  name: strings('legal.expansion.next.together'),
                ),
            ],
          ),
        if (study['is_about_a_prospect'] != true) _file(context, strings, advice),
      ],
    );
  }

  /// What is on file about the company itself that the study turns on.
  Widget _file(BuildContext context, Strings strings, Json advice) {
    final remarks = rowsOf(advice['recommendations']);
    final open = _theFile(context, desk, study['legal_entity_id']);

    return RowPanel(
      title: strings('legal.expansion.fromTheFile'),
      about: strings('legal.expansion.fromTheFileNote'),
      foot: open == null ? null : LinkText(strings('legal.expansion.openTheFile'), onTap: open),
      children: [
        if (remarks.isEmpty)
          SmallWords([wordsOf(strings, advice, 'reason')])
        else
          _Steps(remarks, desk: desk, company: study['legal_entity_id']),
      ],
    );
  }
}

VoidCallback? _theFile(BuildContext context, Desk desk, Object? company) => company == null
    ? null
    : legalLink(context, '/legal/entities?entity=$company', auth: desk.auth, filters: desk.filters);

/// The remarks about one place in the order they matter, and the way to write down what was found.
class _Steps extends StatelessWidget {
  const _Steps(
    this.remarks, {
    required this.desk,
    required this.company,
    this.name,
    this.act,
    this.done,
  });

  final List<Json> remarks;
  final Desk desk;
  final Object? company;
  final String? name;
  final RecordAct? act;
  final Future<void> Function()? done;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: Space.two),
      child: FirstFew(
        count: remarks.length,
        most: _shown,
        builder: (context, shown, more) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 4,
          children: [
            if (name case final words?)
              Semantics(header: true, child: Text(words, style: theme.textTheme.titleSmall)),
            if (remarks.isEmpty)
              ProseText(strings('legal.expansion.next.nothing'), style: theme.textTheme.bodySmall),
            for (final remark in remarks.take(shown))
              AdviceRemark(remark, key: ValueKey(remark['key']), desk: desk, company: company),
            ...more,
            if (act != null) ActRow([act], done: (_) async => done?.call()),
          ],
        ),
      ),
    );
  }
}

/// One thing to find out or to do, and what it rests on.
class AdviceRemark extends StatelessWidget {
  const AdviceRemark(this.remark, {super.key, required this.desk, required this.company});

  final Json remark;
  final Desk desk;
  final Object? company;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final byKind = <String, List<Json>>{};
    // A remark about the company's own file rests on nothing but facts, and names no kind.
    for (final one in rowsOf(remark['rests_on'])) {
      (byKind['${one['kind'] ?? 'fact'}'] ??= []).add(one);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const SizedBox(height: 6),
        ProseText(wordsOf(strings, remark, 'statement') ?? '', style: theme.textTheme.bodyLarge),
        if (byKind.isNotEmpty)
          ExpansionTile(
            dense: true,
            shape: const Border(),
            collapsedShape: const Border(),
            tilePadding: EdgeInsets.zero,
            childrenPadding: const EdgeInsets.only(bottom: 8),
            expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
            title: Text(
              strings('legal.expansion.next.restsOn'),
              style: small?.copyWith(fontWeight: FontWeight.w500),
            ),
            children: [
              for (final MapEntry(key: kind, value: these) in byKind.entries)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        strings('legal.expansion.next.$kind'),
                        style: small?.copyWith(fontWeight: FontWeight.w500),
                      ),
                      for (final one in these) ..._lines(context, strings, kind, one),
                    ],
                  ),
                ),
            ],
          ),
      ],
    );
  }

  /// What one thing says, what is known of it, and the texts behind it.
  List<Widget> _lines(BuildContext context, Strings strings, String kind, Json one) {
    final theme = Theme.of(context);
    Widget note(String words) => ProseText(words, style: theme.textTheme.bodySmall);
    Widget opens(String words, String address) => LinkText(
      words,
      onTap: legalLink(context, address, auth: desk.auth, filters: desk.filters),
    );

    return switch (kind) {
      'asked' => [
        Fact(wordsOf(strings, one, 'label') ?? '', written(wordsOf(strings, one, 'says') ?? '')),
      ],
      'finding' => [
        const SizedBox(height: 4),
        ProseText(
          '${[?wordsOf(strings, one, 'place'), ?wordsOf(strings, one, 'label')].map(isolated).join(' ')}'
          ': ${written(wordsOf(strings, one, 'says') ?? '')}',
          style: theme.textTheme.bodyMedium?.copyWith(color: theme.colorScheme.onSurface),
        ),
        note(
          strings('legal.expansion.source.readIn', {
            'date': dayOf(strings, one['read_on']),
            'where': named(one['read_in']),
          }),
        ),
        if (one['provenance'] == 'ai_proposed')
          note(strings('legal.expansion.standing.ai_proposed'))
        else if (one['is_checked'] != true)
          note(strings('legal.expansion.unchecked')),
        if (mapOrNull(one['source']) case final text?) TextOnFile(text, desk: desk),
      ],
      'rule' => [
        opens(
          named(wordsOf(strings, one, 'title')),
          '/legal/rules/versions/${one['rule_version_id']}',
        ),
        note(
          strings('legal.expansion.next.version', {
            'v': named(one['version']),
            'date': dayOf(strings, one['effective_from']),
          }),
        ),
        for (final text in rowsOf(one['texts'])) TextOnFile(text, desk: desk),
      ],
      'place' => [
        opens(
          named(wordsOf(strings, one, 'name')),
          '/legal/jurisdictions/${one['jurisdiction_id']}',
        ),
        note(
          strings('legal.expansion.next.${one['is_covered'] == true ? 'reviewed' : 'notReviewed'}'),
        ),
      ],
      _ => [
        LinkText(
          strings('legal.entity.fact.${one['fact_key']}'),
          onTap: _theFile(context, desk, company),
        ),
        note(strings('legal.expansion.standing.${one['provenance']}')),
      ],
    };
  }
}

/// An official text on file, which opens for whoever may read it, and how it stands where the server
/// says so: a rule's own texts are all accepted.
class TextOnFile extends StatelessWidget {
  const TextOnFile(this.text, {super.key, required this.desk});

  final Json text;
  final Desk desk;

  /// "Company law, 2025, Article 9".
  static String called(Strings strings, Json text) => together(strings, [
    for (final part in [wordsOf(strings, text, 'name'), text['version'], text['article']])
      named(part),
  ]);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final standing = saidOf(strings, text['standing']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        LinkText(
          called(strings, text),
          onTap: legalLink(context, '${text['to']}', auth: desk.auth, filters: desk.filters),
        ),
        if (standing != null)
          Text(
            standing,
            style: Theme.of(context).textTheme.bodySmall?.copyWith(fontWeight: FontWeight.w500),
          ),
      ],
    );
  }
}
