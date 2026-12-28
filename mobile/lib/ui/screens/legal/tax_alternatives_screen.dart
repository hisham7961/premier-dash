/// What the approved rules let a business do instead: the reliefs and treaty rates they name, what
/// each reads, and what the record says of it.
///
/// Every one is for a qualified person to review, and one the record does not show takes nothing off
/// any figure here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'tax_pieces.dart';

class TaxAlternativesScreen extends StatelessWidget {
  const TaxAlternativesScreen({super.key, required this.auth, required this.filters, this.now});

  final AuthController auth;
  final FiltersController filters;

  /// Stated by a test and a picture, so that neither changes with the quarter it is run in.
  final DateTime? now;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxPosition,
    page: 'legal.taxAlternatives',
    title: Strings.of(context)('legal.taxWork.tabs.alternatives'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    now: now,
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return ofTheBooks(
        context,
        desk,
        (book) => [
          AsyncSection<Json>(
            key: ValueKey(book.key),
            rows: 5,
            panel: true,
            load: () => desk.api.alternatives(desk.about),
            builder: (context, answer) => _Alternatives(desk, answer),
          ),
        ],
      );
    },
  );
}

class _Alternatives extends StatelessWidget {
  const _Alternatives(this.desk, this.answer);

  final TaxDesk desk;
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (data, meta) = (mapOf(answer['data']), mapOf(answer['meta']));
    final offered = rowsOf(data['alternatives']);
    // No rule names one, or none could be asked: two silences, and the server says which it is.
    final none = data['none'] == null ? null : Metric.from(data['none']);
    final note = inLanguage(strings, meta['note'], meta['note_ar']);
    String said(String key) => strings('legal.taxWork.alternatives.$key');

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        StandingLead(
          label: said('lead'),
          standing: offered.isEmpty
              ? said('none')
              : strings.plural('legal.taxWork.alternatives.some', offered.length),
          why: offered.isEmpty && none != null
              ? none.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'))
              : note,
          facts: coveredBy(context, desk),
        ),
        for (final one in offered) _Alternative(one),
        ExplainNotes([
          for (final one in offered)
            for (final line in rowsOf(one['rests_on'])) sentenceOf(strings, line),
        ]),
      ],
    );
  }
}

class _Alternative extends StatelessWidget {
  const _Alternative(this.one);

  final Json one;

  /// Where it comes from: the text of a treaty, or a version of a rule.
  String? _source(BuildContext context, Strings strings) {
    final (rule, treaty) = (mapOrNull(one['rule']), mapOrNull(one['treaty']));
    if (treaty != null) {
      final articles = [for (final article in listOf(treaty['articles'])) '$article'];

      return articles.isEmpty
          ? null
          : strings('legal.taxWork.alternatives.byTreaty', {
              'version': named(treaty['version']),
              'articles': named(formatsOf(context).list(articles)),
            });
    }

    return rule == null
        ? null
        : strings('legal.taxWork.alternatives.byRule', {
            'rule': named(rule['rule_key']),
            'version': named(rule['rule_version_label']),
          });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final covers = mapOrNull(one['covers']);
    final review = mapOf(one['review']);
    final treatment = mapOf(one['treatment']);
    final conditions = rowsOf(one['conditions']);
    final takesOff = one['takes_off'];
    final worth = takesOff ?? one['would_take_off'];
    final figure = worth == null ? null : Metric.from(worth);
    String said(String key, [Json? args]) => strings('legal.taxWork.alternatives.$key', args);
    Widget head(String words) => Text(words, style: theme.textTheme.titleSmall);

    return Panel(
      title: titleOf(strings, one) ?? '',
      rows: [
        PanelRow(
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StateChip(
                inLanguage(strings, one['standing_label'], one['standing_label_ar']) ?? '',
                switch (one['standing']) {
                  'record_meets_it' => Signal.info,
                  'not_established' => Signal.warning,
                  _ => Signal.none,
                },
              ),
            ),
            for (final line in [
              together(strings, [
                inLanguage(strings, one['tax_label'], one['tax_label_ar']),
                nameOf(strings, one['place']),
                inLanguage(strings, treatment['label'], treatment['label_ar']),
              ]),
              if (one['scope'] case final scope?) '$scope',
              if (covers != null)
                strings.plural(
                  'legal.taxWork.alternatives.${covers['kind']}',
                  (covers['count'] as num).toInt(),
                ),
              if (covers?['kind_not_said'] case final num unknown)
                strings.plural('legal.tax.linesOfNoKind', unknown.toInt()),
              ?_source(context, strings),
            ])
              ProseText(line, style: theme.textTheme.bodyMedium),
            ProseText(
              '${inLanguage(strings, review['label'], review['label_ar'])}.',
              style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w500),
            ),
          ],
        ),
        if (conditions.isNotEmpty)
          PanelRow(
            children: [
              head(said('conditions')),
              ...remarksOf(context, [
                for (final one in conditions)
                  said('condition', {
                    'what': inLanguage(strings, one['label'], one['label_ar']),
                    'state': inLanguage(strings, one['record_label'], one['record_label_ar']),
                  }),
              ]),
            ],
          ),
        if (figure != null)
          PanelRow(
            children: [
              // What it takes off, or what it would take off if somebody showed that it holds.
              AmountLine(
                said(takesOff == null ? 'wouldTakeOff' : 'takesOff'),
                figure,
                strong: true,
              ),
              ...remarksOf(context, [
                figure.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
              ]),
            ],
          ),
      ],
    );
  }
}
