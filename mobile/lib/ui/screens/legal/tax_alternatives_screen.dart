/// What the approved rules let a business do instead: the reliefs and treaty rates they name, what
/// each reads, and what the record says of it.
///
/// All of them stand on the black piece, a field to each thing its rule reads: whole where the record holds it, an outline
/// where it does not. What no record shows grips into it, with who has to look at them first. Every one is for a qualified person to review, and one the record does not show takes nothing off
/// any figure here.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'legal_modules.dart';
import 'legal_page.dart';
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
    hasSides: true,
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
        lead: 'legal.taxWork.alternatives.lead',
      );
    },
  );
}

String _said(Strings strings, String key, [Json? args]) =>
    strings('legal.taxWork.alternatives.$key', args);
String? _named(Strings strings, Json one) => inLanguage(strings, one['label'], one['label_ar']);

/// The record holds what this condition reads.
bool _isHeld(Json condition) => condition['record'] == 'on_record';

/// What it takes off, or what it would if somebody showed that it holds.
Metric? _worthOf(Json one) => switch (one['takes_off'] ?? one['would_take_off']) {
  null => null,
  final worth => Metric.from(worth),
};

/// How large it is, for a bar alone. Null where it is not known.
double? _amountOf(Metric? worth) =>
    worth == null || !worth.isAvailable ? null : double.tryParse('${worth.raw}')?.abs();

/// What every one of [rows] says in the same words. Null where they differ, or where there is only one to say it.
String? _shared(List<Json> rows, String? Function(Json one) says) {
  final said = {for (final one in rows) says(one)};

  return rows.length > 1 && said.length == 1 ? said.single : null;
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
    final restsOn = {
      for (final one in offered)
        for (final line in rowsOf(one['rests_on'])) ?sentenceOf(strings, line),
    };

    return Sides([
      ...gripped(
        context,
        above: (grip) => offered.isEmpty
            ? Tile(
                title: _said(strings, 'lead'),
                about: whoseBooks(strings, desk),
                rank: Rank.lead,
                grip: grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [
                    LeadWord(_said(strings, 'none')),
                    Builder(
                      builder: (_) => SmallWords([
                        none?.refusalText(
                              strings.isArabic,
                              strings.or,
                              strings('metric.unavailable'),
                            ) ??
                            note,
                      ]),
                    ),
                  ],
                ),
              )
            : _Lead(offered, note, whose: whoseBooks(strings, desk), grip: grip),
        below: offered.isEmpty ? null : (grip) => _Before(desk, offered, grip: grip),
      ),
      if (offered.isNotEmpty) InHue((hues) => hues.sky, child: _Offered(offered)),
      if (restsOn.isNotEmpty)
        Aside(
          Tile(
            title: _said(strings, 'restsOn'),
            child: Builder(builder: (_) => SmallWords(restsOn.toList())),
          ),
        ),
    ]);
  }
}

/// How many there are to review, and of each what its rule reads.
class _Lead extends StatelessWidget {
  const _Lead(this.offered, this.note, {this.whose, this.grip});

  final List<Json> offered;
  final String? note;
  final String? whose;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (held, open) = (
      offered.any((one) => rowsOf(one['conditions']).any(_isHeld)),
      offered.any((one) => rowsOf(one['conditions']).any((read) => !_isHeld(read))),
    );

    return Tile(
      title: _said(strings, 'lead'),
      about: whose,
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.sky,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              // The count of the web's sentence, as large as an answer, with its words beside it.
              LeadCount(
                offered.length,
                of: strings('legal.taxWork.alternatives.some', {'n': ''}).trim(),
              ),
              // It is said of the whole page, so it stands in sight under what leads.
              SmallWords([note]),
              for (final one in offered)
                if (rowsOf(one['conditions']) case final reads when reads.isNotEmpty)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.two,
                    children: [
                      NameText(titleOf(strings, one) ?? '', style: context.type.bodyMedium),
                      ExcludeSemantics(
                        child: Row(
                          spacing: Space.one,
                          children: [
                            for (final read in reads)
                              Expanded(child: _Field(isHeld: _isHeld(read), high: 28)),
                          ],
                        ),
                      ),
                    ],
                  ),
              AboveGrip(
                grip,
                child: Wrap(
                  spacing: Space.four,
                  runSpacing: Space.one,
                  children: [
                    if (held) _Key(_said(strings, 'held'), isHeld: true),
                    if (open) _Key(_said(strings, 'lacking'), isHeld: false),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// One thing a rule reads: whole where the record holds it, an outline where it does not.
class _Field extends StatelessWidget {
  const _Field({required this.isHeld, required this.high, this.wide});

  final bool isHeld;
  final double high;
  final double? wide;

  @override
  Widget build(BuildContext context) => Container(
    width: wide,
    height: high,
    decoration: bead(
      context,
      isHeld ? context.hues.sky.hue : null,
      corner: Corner.mark,
      edge: context.shades.text2,
      width: 1.5,
    ),
  );
}

class _Key extends StatelessWidget {
  const _Key(this.word, {required this.isHeld});

  final String word;
  final bool isHeld;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: Space.two,
    children: [
      _Field(isHeld: isHeld, high: 10, wide: 10),
      Flexible(child: Text(word, style: context.type.bodySmall)),
    ],
  );
}

/// What stands before any of them: what no record shows, each once, for one paper may settle several, and who has to look
/// at them. On lime only where something is missing and this reader puts it on record.
class _Before extends StatelessWidget {
  const _Before(this.desk, this.offered, {this.grip});

  final TaxDesk desk;
  final List<Json> offered;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final lacking = {
      for (final one in offered)
        for (final read in rowsOf(one['conditions']))
          if (!_isHeld(read)) ?_named(strings, read),
    };
    final reviews = {for (final one in offered) ?_named(strings, mapOf(one['review']))};
    final isMine = lacking.isNotEmpty && desk.mayRecord;

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      block: isMine ? null : (hues) => hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(_said(strings, lacking.isEmpty ? 'first' : 'lacking')),
            ),
            for (final one in lacking) Text(one, style: context.type.titleLarge),
            for (final one in reviews)
              Text(
                '$one.',
                style: lacking.isEmpty ? context.type.titleMedium : context.type.bodySmall,
              ),
          ],
        ),
      ),
    );
  }
}

/// The reliefs, each by its name with what it takes off. What all of them agree on is said once over them.
class _Offered extends StatelessWidget {
  const _Offered(this.offered);

  final List<Json> offered;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String? tax(Json one) => together(strings, [
      inLanguage(strings, one['tax_label'], one['tax_label_ar']),
      nameOf(strings, one['place']),
    ]);
    String? standing(Json one) =>
        inLanguage(strings, one['standing_label'], one['standing_label_ar']);
    String? why(Json one) =>
        _worthOf(one)?.refusalText(strings.isArabic, strings.or, strings('metric.unavailable'));
    final (oneTax, oneStanding, oneWhy) = (
      _shared(offered, tax),
      _shared(offered, standing),
      _shared(offered, why),
    );
    final most = [for (final one in offered) _amountOf(_worthOf(one)) ?? 0.0]
        .fold(0.0, (most, value) => value > most ? value : most);

    return RowPanel(
      title: _said(strings, 'offered'),
      about: oneTax == null && oneStanding == null
          ? null
          : together(strings, amidLines([?oneTax, ?oneStanding])),
      foot: oneWhy == null ? null : SmallWords.foot(['${_said(strings, 'wouldTakeOff')}: $oneWhy']),
      children: [
        for (final (index, one) in offered.indexed)
          _Relief(
            one,
            key: ValueKey('${one['id']}'),
            tax: oneTax == null ? tax(one) : null,
            standing: oneStanding == null ? standing(one) : null,
            why: oneWhy == null ? why(one) : null,
            most: most,
            isOpen: index == 0,
          ),
      ],
    );
  }
}

class _Relief extends StatelessWidget {
  const _Relief(
    this.one, {
    super.key,
    this.tax,
    this.standing,
    this.why,
    required this.most,
    required this.isOpen,
  });

  final Json one;
  final String? tax;
  final String? standing;
  final String? why;

  /// What the largest of them takes off, for the bar.
  final double most;
  final bool isOpen;

  /// Where it comes from: the text of a treaty, or a version of a rule.
  String? _source(BuildContext context, Strings strings) {
    final (rule, treaty) = (mapOrNull(one['rule']), mapOrNull(one['treaty']));
    if (treaty != null) {
      final articles = [for (final article in listOf(treaty['articles'])) '$article'];

      return articles.isEmpty
          ? null
          : _said(strings, 'byTreaty', {
              'version': named(treaty['version']),
              'articles': named(formatsOf(context).list(articles)),
            });
    }

    return rule == null
        ? null
        : _said(strings, 'byRule', {
            'rule': named(rule['rule_key']),
            'version': named(rule['rule_version_label']),
          });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final treatment = mapOf(one['treatment']);
    final covers = mapOrNull(one['covers']);
    final worth = _worthOf(one);
    final value = _amountOf(worth);
    final isSure = one['takes_off'] != null;
    final conditions = rowsOf(one['conditions']);

    return FoldRow(
      name: titleOf(strings, one) ?? '',
      about: together(
        strings,
        amidLines([?tax, ?inLanguage(strings, treatment['label'], treatment['label_ar'])]),
      ),
      state: standing == null
          ? null
          : NewsMark(
              standing!,
              news: one['standing'] == 'not_established' ? News.watch : News.calm,
            ),
      figure: value == null ? null : Figure(worth!),
      under: value == null ? null : _said(strings, isSure ? 'takesOff' : 'wouldTakeOff'),
      beneath: value == null || most == 0
          ? null
          : Bullet(value: value, of: most, isNotYet: !isSure),
      isOpen: isOpen,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (conditions.isNotEmpty)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                Text(_said(strings, 'conditions'), style: context.type.titleSmall),
                for (final read in conditions)
                  Row(
                    spacing: Space.two,
                    children: [
                      _Field(isHeld: _isHeld(read), high: 12, wide: 12),
                      Expanded(
                        child: ProseText(
                          _said(strings, 'condition', {
                            'what': _named(strings, read),
                            'state': inLanguage(
                              strings,
                              read['record_label'],
                              read['record_label_ar'],
                            ),
                          }),
                          style: context.type.bodyMedium,
                        ),
                      ),
                    ],
                  ),
              ],
            ),
          SmallWords([
            if (one['scope'] case final scope?) '$scope',
            if (covers != null)
              strings.plural(
                'legal.taxWork.alternatives.${covers['kind']}',
                (covers['count'] as num).toInt(),
              ),
            if (covers?['kind_not_said'] case final num unknown when unknown > 0)
              strings.plural('legal.tax.linesOfNoKind', unknown.toInt()),
            _source(context, strings),
            if (why != null) '${_said(strings, isSure ? 'takesOff' : 'wouldTakeOff')}: $why',
          ]),
        ],
      ),
    );
  }
}
