/// A piece of work, a result, its review and a request for approval, each as a row or a card that leads to
/// its one page.
library;

import 'package:material_ui/material_ui.dart';

import '../../legal/act_sheet.dart' show formatsOf;
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../../strategy/parts/said.dart';
import '../../strategy/parts/statement.dart' show EvidenceList, GapsNote;
import 'amounts.dart';
import 'faced_row.dart';
import 'moments.dart';
import 'states.dart';
import 'who.dart';

/// Until when work is due, on the day of its office, and whether that is over.
String? dueTold(BuildContext context, Json order) => order['due'] == null
    ? null
    : Strings.of(context)('workforce.parts.order.${order['is_overdue'] == true ? 'late' : 'due'}', {
        'day': formatsOf(context).dayInList(order['due'] as String?),
      });

/// `high` and `urgent` are marked. Everything else is as usual and is not said.
Widget? priorityChip(Strings strings, Object? priority) =>
    const {'high', 'urgent'}.contains(priority)
    ? StateChip(
        strings('workforce.parts.priority.$priority'),
        priority == 'urgent' ? Signal.danger : Signal.warning,
      )
    : null;

String? riskTold(Strings strings, Object? risk) =>
    const {'routine', 'moderate', 'sensitive'}.contains(risk)
    ? strings('workforce.parts.risk.$risk')
    : null;

/// Whether the reason only says the stage in other words: "in review", and "somebody has to look at the result".
bool _saysTheStage(Json order) => switch ((order['stage'], mapOrNull(order['why'])?['key'])) {
  ('waiting', 'after_another') || ('in_review', 'somebody_looks_at_it') => true,
  (final stage, final key) => stage != null && stage == key,
};

/// What the marks of a row say of a piece of work, in words: where it stands, how it presses and until when. For the
/// piece that leads a page, which has no row to say it. Where the sentence beside it says the stage in other words, or
/// its heading does, the stage is left out.
String standsSaid(BuildContext context, Json order, {bool withStage = true}) {
  final strings = Strings.of(context);
  final priority = order['priority'];

  return together(strings, [
    if (withStage && order['stage'] != null)
      stateWord(strings, order['of'] == 'task' ? StateOf.task : StateOf.order, order['stage']),
    if (const {'high', 'urgent'}.contains(priority)) strings('workforce.parts.priority.$priority'),
    ?dueTold(context, order),
  ]);
}

/// One piece of work in a line: what, who has it, where it stands, how far it is and until when.
class OrderRow extends StatelessWidget {
  const OrderRow(
    this.order, {
    super.key,
    this.isOwn = false,
    this.tap,
    this.usualStage,
    this.usualWhy,
    this.since,
    this.end,
    this.children = const [],
  });

  /// `{id, title, title_ar, who, stage, why, steps_done, steps_known, due, is_overdue, priority, to}`. Work of
  /// another center has `of: 'task'` and says where it is `from`; `no_steps` where nobody counts any.
  final Json order;

  /// Without who has it, on the page of that person.
  final bool isOwn;
  final VoidCallback? Function(String? link)? tap;

  /// The stage and the reason nearly every row of this list has. The list says them once.
  final Object? usualStage;
  final String? usualWhy;

  /// How long it has been so, in words.
  final String? since;

  /// At the end of the row: what else can be done about it.
  final Widget? end;

  /// What else is said or can be done in it, beneath everything.
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isOver = const {'completed', 'closed', 'cancelled'}.contains(order['stage']);
    final due = dueTold(context, order);
    final who = Somebody.from(order['who']);
    final isSaid = order['stage'] != usualStage && _saysTheStage(order);
    final why = isSaid ? null : sentenceOf(strings, order['why']);

    return FacedRow(
      name: isolated(inLanguage(strings, order['title'], order['title_ar']) ?? ''),
      who: isOwn ? null : who,
      sign: isOwn ? null : Signs.layers,
      onTap: tap?.call(order['to'] as String?),
      isQuiet: isOver,
      end: end,
      states: [
        if (order['stage'] != usualStage)
          StateMark(order['of'] == 'task' ? StateOf.task : StateOf.order, order['stage']),
        ?priorityChip(strings, order['priority']),
        if (due != null)
          Text(
            due,
            style: context.type.bodySmall?.copyWith(
              color: order['is_overdue'] == true ? PremierColors.of(context).negative : null,
            ),
          ),
      ],
      lines: [
        if (why != usualWhy) why,
        together(strings, [
          if (!isOwn) who == null ? strings('workforce.parts.nobody') : isolated(who.name(strings)),
          if (order['from'] case final String from) from,
          ?since,
        ]),
      ],
      children: [
        if (order['steps_known'] != null ||
            (order['no_steps'] != true && const {'running', 'stopping'}.contains(order['stage'])))
          StepsDone(done: order['steps_done'] as int?, known: order['steps_known'] as int?),
        ...children,
      ],
    );
  }
}

/// What a review said of a result: the verdict, by whom and when, and what was found. Not looked at is
/// said, and is no verdict.
class ReviewNote extends StatelessWidget {
  const ReviewNote(this.review, {super.key, this.tap});

  /// `{verdict, by, kind: 'checks'|'person'|'qualified', at, said}`, or null where nobody has looked.
  final Json? review;
  final VoidCallback? Function(String? link)? tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final review = this.review ?? const {};
    final by = Somebody.from(review['by']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        Wrap(
          spacing: 10,
          runSpacing: 2,
          children: [
            StateMark(StateOf.verdict, review['verdict'] ?? 'none'),
            if (const {'checks', 'person', 'qualified'}.contains(review['kind']))
              Text(
                strings('workforce.parts.review.${review['kind']}'),
                style: Theme.of(context).textTheme.bodySmall,
              ),
          ],
        ),
        if (review['at'] != null) SinceWhen(on: review['at']),
        if (by != null) WhoLine(review['by'], size: 32, onTap: tap?.call(by.to)),
        SaidLines(review['said']),
      ],
    );
  }
}

/// A finished result: what it is, who made it and when, how much of what it needed was there, what stayed
/// unknown, what a review said, and what it rests on. The result itself opens on its own page.
class ResultCard extends StatelessWidget {
  const ResultCard(this.result, {super.key, this.tap, this.acts});

  /// `{title, title_ar, summary, summary_ar, by, made_at, version, coverage, unknown, review, evidence, to}`.
  final Json result;
  final VoidCallback? Function(String? link)? tap;
  final Widget? acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final evidence = mapOrNull(result['evidence']);
    final sources = listOf(evidence?['rows']).length;
    final to = tap?.call(result['to'] as String?);
    final title = isolated(inLanguage(strings, result['title'], result['title_ar']) ?? '');
    final by = Somebody.from(result['by']);

    return SectionCard(
      title: to == null ? title : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 10,
        children: [
          if (to != null) LinkText(title, onTap: to),
          Wrap(
            spacing: 10,
            children: [
              if (result['version'] case final Object number)
                Text(
                  strings('workforce.parts.result.version', {'n': isolated('$number')}),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              SinceWhen(on: result['made_at']),
            ],
          ),
          WhoLine(result['by'], size: 32, onTap: tap?.call(by?.to)),
          if (inLanguage(strings, result['summary'], result['summary_ar']) case final words?)
            ProseText(words),
          Coverage(result['coverage']),
          if (listOf(result['unknown']).isNotEmpty) GapsNote(result['unknown']),
          ReviewNote(mapOrNull(result['review']), tap: tap),
          if (evidence != null)
            Folded(
              bare: true,
              title: sources > 0
                  ? strings.plural('workforce.parts.result.evidence', sources)
                  : strings('workforce.parts.result.noEvidence'),
              children: [EvidenceList(evidence)],
            ),
          ?acts,
        ],
      ),
    );
  }
}

/// One request for approval in a line: what is asked, by whom and for whom, what it costs and until when it
/// can be decided. It is read and decided in one place, which [onOpen] leads to; the row decides nothing.
class OfficeApprovalRow extends StatelessWidget {
  const OfficeApprovalRow(this.approval, {super.key, required this.onOpen});

  /// `{id, title, title_ar, status, by, on_behalf_of, risk, amount, currency, asked_at, expires_at, may_decide}`.
  final Json approval;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('workforce.parts.approval.$key', args);
    final isOpen = approval['status'] == 'pending';
    final behalf = switch (approval['on_behalf_of']) {
      final String name => name,
      final Map<dynamic, dynamic> who => inLanguage(strings, who['name'], who['name_ar']),
      _ => null,
    };

    return RowTile(
      title: isolated(inLanguage(strings, approval['title'], approval['title_ar']) ?? ''),
      onTap: onOpen,
      figure: approval['amount'] == null
          ? null
          : MoneyText(approval['amount'], currency: approval['currency'] as String?),
      chips: [
        StateMark(StateOf.approval, approval['status']),
        if (riskTold(strings, approval['risk']) case final risk?)
          Text(risk, style: Theme.of(context).textTheme.bodySmall),
      ],
      lines: [
        together(strings, [
          nameOrNobody(strings, approval['by']),
          if (behalf != null) t('behalf', {'name': isolated(behalf)}),
        ]),
        if (approval['asked_at'] case final at?) t('asked', {'when': momentOf(context, at)}),
        if (isOpen)
          if (approval['expires_at'] case final at?) t('until', {'when': momentOf(context, at)}),
        if (isOpen && approval['may_decide'] == true) t('decide'),
      ],
    );
  }
}
