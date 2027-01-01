/// The forms a company may take in a place, and what the rules ask of each: on the page of a place,
/// on a version of its rules, and on the record of a company that has one of them.
///
/// What no rule says is written as not said. A form with a line missing reads as one without a limit.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_pieces.dart';
import 'expansion_words.dart' show unsettledIn;
import 'law_pieces.dart';
import 'paper_pieces.dart';
import 'source_pieces.dart' show OptionalPart;

/// A row for each form, and in the last one the matters no rule here speaks of.
///
/// [inForce] is false for the forms of a version that is being written, which say how far each is.
List<Widget> formRows(
  BuildContext context,
  Desk desk,
  List<Json> forms, {
  int? place,
  bool inForce = true,
}) {
  if (forms.isEmpty) return const [];

  final strings = Strings.of(context);
  final asked = {
    for (final form in forms)
      for (final limit in rowsOf(form['limits'])) '${limit['field']}',
  };
  final unsaid = {
    for (final form in forms)
      for (final matter in rowsOf(form['not_said']))
        if (!asked.contains('${matter['field']}')) '${matter['field']}': saidOf(strings, matter),
  };

  return [
    for (final form in forms)
      _FormRow(form, asked: asked, place: place, inForce: inForce, desk: desk),
    if (unsaid.isNotEmpty) PanelRow(children: [_Unsaid(unsaid.values)]),
  ];
}

/// The forms the rules in force in a place describe on a day. Nothing is drawn where none describes
/// one: the subject is then among those with nothing on record.
class FormsOfPlace extends StatelessWidget {
  const FormsOfPlace({super.key, required this.desk, required this.place, this.day});

  final Desk desk;
  final int place;

  /// The day they are read on, or null for today.
  final String? day;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return OptionalPart(
      title: strings('legal.place.form.title'),
      note: strings('legal.place.form.subtitle'),
      load: () => desk.rules.forms(place, day: day),
      rows: (context, answer) {
        final data = mapOf(answer['data']);

        return [
          ...formRows(context, desk, rowsOf(data['forms']), place: place),
          if (unsettledIn(strings, data['unsettled']) case final words?)
            PanelRow(children: [ProseText(words, style: Theme.of(context).textTheme.bodyMedium)]),
        ];
      },
    );
  }
}

/// What the rules in force ask of the form this company has.
///
/// It is what the law asks and not whether the company meets it: that is answered duty by duty. A
/// form no rule describes is said to be so, because its name is typed by hand and may be spelled
/// otherwise in the rules.
class FormOfCompany extends StatelessWidget {
  const FormOfCompany(this.desk, {super.key});

  final CompanyDesk desk;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 2,
    load: desk.record.formOfCompany,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final theme = Theme.of(context).textTheme;
      final asks = rowsOf(answer['asks']);
      final offered = rowsOf(answer['offered']);
      final unsettled = unsettledIn(strings, answer['unsettled']);
      final laws = Desk(auth: desk.auth, filters: desk.filters, entity: desk.company);

      // Nothing is said of it: one line under its name, and no empty piece.
      if (asks.isEmpty) {
        return RowPanel(
          children: [
            EntryRow(
              name: strings('legal.record.particulars.formAsks'),
              about:
                  unsettled ??
                  (offered.isEmpty
                      ? strings('legal.record.particulars.noForms')
                      : strings('legal.record.particulars.formUnknown', {
                          'forms': formatsOf(context)
                              .list([for (final form in offered) named(nameOf(strings, form))]),
                        })),
            ),
          ],
        );
      }

      return RowPanel(
        title: strings('legal.record.particulars.formAsks'),
        children: [
          for (final form in asks) ..._asked(context, strings, laws, form),
          if (unsettled != null) ProseText(unsettled, style: theme.bodySmall),
        ],
      );
    },
  );

  List<Widget> _asked(BuildContext context, Strings strings, Desk laws, Json form) {
    final rule = mapOf(form['rule']);
    final unsaid = [for (final matter in rowsOf(form['not_said'])) saidOf(strings, matter)];

    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

    return [
      // What is asked, each with its measure; the rule it stands in is one press away.
      if (rowsOf(form['limits']) case final limits when limits.isNotEmpty)
        Pairs([
          for (final limit in limits)
            (
              saidOf(strings, limit['label']) ?? '',
              isolated(saidOf(strings, limit['value']) ?? ''),
            ),
        ]),
      if (unsaid.isNotEmpty) _Unsaid(unsaid),
      if (form['only_where'] != null) ProseText(strings('legal.place.form.onlySome'), style: quiet),
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: WordLink.on(
          isolated(inLanguage(strings, rule['title'], rule['title_ar']) ?? ''),
          onPressed: intoRule(context, laws, rule['rule_version_id']),
        ),
      ),
    ];
  }
}

List<Widget> _limits(Strings strings, Json form) => [
  for (final limit in rowsOf(form['limits']))
    Fact(saidOf(strings, limit['label']) ?? '', isolated(saidOf(strings, limit['value']) ?? '')),
];

class _Unsaid extends StatelessWidget {
  const _Unsaid(this.matters);

  final Iterable<String?> matters;

  @override
  Widget build(BuildContext context) => ProseText(
    Strings.of(context)('legal.place.form.noneSays', {
      'fields': formatsOf(context).list([...matters.nonNulls]),
    }),
    style: Theme.of(context).textTheme.bodySmall,
  );
}

class _FormRow extends StatelessWidget {
  const _FormRow(
    this.form, {
    required this.asked,
    required this.place,
    required this.inForce,
    required this.desk,
  });

  final Json form;

  /// Every matter at least one of the forms beside it is asked.
  final Set<String> asked;
  final int? place;
  final bool inForce;
  final Desk desk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final standing = mapOf(form['standing']);
    final from = mapOf(form['place']);
    // One of this form alone: another beside it is asked, and no rule says anything of this one.
    final unsaid = [
      for (final matter in rowsOf(form['not_said']))
        if (asked.contains('${matter['field']}')) saidOf(strings, matter),
    ];

    return PanelRow(
      onTap: intoRule(context, desk, mapOf(form['rule'])['rule_version_id'] ?? form['version_id']),
      children: [
        Text(isolated(nameOf(strings, form) ?? ''), style: theme.titleMedium),
        if (!inForce)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StatusChip(
              saidOf(strings, standing) ?? '',
              tone: standingTone(context, standing['code']),
            ),
          ),
        if (from.isNotEmpty && place != null && from['id'] != place)
          ProseText(
            strings('legal.place.form.lawOf', {'place': named(nameOf(strings, from))}),
            style: theme.bodySmall,
          ),
        if (form['only_where'] != null)
          ProseText(strings('legal.place.form.onlySome'), style: theme.bodySmall),
        ..._limits(strings, form),
        if (unsaid.isNotEmpty)
          ProseText(
            '${strings('legal.place.form.notSaid')}: ${formatsOf(context).list([...unsaid.nonNulls])}',
            style: theme.bodySmall,
          ),
        ProseText(_restsOn(context, strings), style: theme.bodySmall),
      ],
    );
  }

  /// The texts behind it by name, or how many a version still being written cites.
  String _restsOn(BuildContext context, Strings strings) {
    final cites = (form['cites'] as num?)?.toInt() ?? 0;
    final texts = [
      for (final text in rowsOf(form['sources']))
        together(strings, [
          named(nameOf(strings, text)),
          if (text['article'] != null) named(text['article']),
        ]),
    ];

    if (texts.isNotEmpty) return formatsOf(context).list(texts);

    return cites > 0
        ? strings.plural('legal.place.form.cites', cites)
        : strings('legal.place.noSource');
  }
}
