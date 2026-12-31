/// One version of a question, as it is weighed: the options, the choice, and what stands behind it: how far it reaches,
/// what is assumed and what counts for how much. And what one version says otherwise than another.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/countries.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show NoteBox;
import '../../legal/compliance_pieces.dart' show ActBar;
import '../office/brief_points.dart' show PointLight;
import '../parts/said.dart';
import '../parts/statement.dart';
import 'board_forms.dart';
import 'board_parts.dart';
import 'board_words.dart';
import 'decision_lead.dart' show isMoneyHidden;
import 'session_lead.dart';
import 'session_parts.dart' show MoneyOfOption;

/// Null where nobody wrote anything.
String? _wrote(Object? text) => text is String && text.isNotEmpty ? isolated(text) : null;

String _tolerated(BoardWords words, Object? percent) => words.percent(percent) ?? words.notKnown;

/// By whom it is carried out, until when it holds and by what it is judged. What was chosen and why stands with them where
/// the page is not led by it.
List<(String, Object)> choiceFacts(BoardWords words, Json version, {bool isLed = false}) {
  final measure = mapOrNull(version['measure']);
  final before = mapOrNull(measure?['before']);
  String word(String key, [Json? args]) => words('version.$key', args);

  return [
    if (!isLed) ...[
      if (_wrote(optionName(version, version['chosen'])) case final name?) (word('chosen'), name),
      if (_wrote(version['because']) case final why?) (word('because'), why),
    ],
    if (words.person(version['responsible']) case final who?) (word('responsible'), who),
    if (words.day(version['holds_until']) case final day?) (word('holdsUntil'), day),
    if (measure != null)
      (
        word('measure'),
        words.line([
          words.judged(measure),
          word('tolerance', {'percent': _tolerated(words, measure['tolerance'])}),
          if (before != null)
            before['value'] == null
                ? words.said(before['why_none']) ?? word('beforeUnknown')
                : word('before', {
                    'amount': words.amount(before['value'], measure) ?? words.notKnown,
                    'days': words.days(before['from'], before['to']) ?? '',
                  }),
        ]),
      )
    else if (version['measure_withheld'] == true)
      (word('measure'), words('notOpen')),
  ];
}

/// The options, a row each: what it costs and, where the board was heard, where it stands and between what. The chosen one
/// comes first and says so. Pressed, a row tells all that was written of it, and once what nobody wrote.
class OptionsPanel extends StatelessWidget {
  const OptionsPanel({
    super.key,
    required this.version,
    this.goals = const {},
    this.session,
    this.isHeard = false,
    this.note,
  });

  final Json version;

  /// What a goal is called, where this reader has the list of them.
  final Map<String, String> goals;

  /// The last meeting about them, once it is here.
  final Json? session;

  /// There was one: its place is kept until it comes.
  final bool isHeard;
  final String? note;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final options = rowsOf(version['options']);
    final hues = huesOfOptions(options, context.hues);
    final judged = {
      for (final one in rowsOf(mapOf(session?['result'])['options'])) '${one['key']}': one,
    };
    final worked = {
      for (final one in session == null ? const <OptionMoney>[] : workedOptions(session!))
        '${one.option['key']}': one,
    };
    bool isChosen(Json one) => version['chosen'] != null && one['key'] == version['chosen'];

    return RowPanel(
      title: words('version.options'),
      about: words('version.optionsNote'),
      foot: note == null ? null : BoardNote(note!),
      children: [
        for (final one in [...options.where(isChosen), ...options.where((one) => !isChosen(one))])
          () {
            final key = '${one['key']}';
            final its = judged[key];
            final money = _money(words, one);
            final said = [
              if (isChosen(one)) words('options.chosen'),
              if (one['is_nothing'] == true) words('options.same') else ?money,
              if (its != null && its['score'] == null)
                words('matrix.${listOf(its['blockers']).isNotEmpty ? 'blocked' : 'tooLittle'}'),
            ];
            final scale = its == null
                ? isHeard && session == null
                      ? const SizedBox(height: Space.three)
                      : null
                : its['lowest'] == null && its['score'] == null
                ? null
                : OptionScale(its, hue: hues[key]);
            final hasMore = one['is_nothing'] != true || _wrote(one['what']) != null || its != null;

            return hasMore
                ? FoldRow(
                    name: isolated('${one['name']}'),
                    lead: PointLight(hues[key]),
                    about: words.line(said),
                    figureText: pointsSaid(words.strings, its?['score']),
                    beneath: scale,
                    within: (_) =>
                        _OptionInFull(one, goals: goals, judged: its, worked: worked[key]),
                  )
                : EntryRow(
                    name: isolated('${one['name']}'),
                    lead: PointLight(hues[key]),
                    about: words.line(said),
                  );
          }(),
      ],
    );
  }

  static String? _money(BoardWords words, Json one) {
    if (one['money_withheld'] == true) return words('notOpen');
    final said = words.line([
      if (mapOrNull(one['cost']) case final cost?)
        words('options.costs', {
          'amount': words.amount(cost['amount'], cost) ?? words.notKnown,
          'basis': words.basis(cost['basis']),
        }),
      if (mapOrNull(one['project']) case final project?)
        words.counted('options.worked', project['months'], {
          'lines': words.count(listOf(project['lines']).length),
        }),
    ]);

    return said.isEmpty ? null : said;
  }
}

typedef OptionMoney = ({Json option, Json? more, Json? change});

/// All that was written of one option: what it is, what can go wrong, and the rest as facts. What nobody wrote is one line.
class _OptionInFull extends StatelessWidget {
  const _OptionInFull(this.one, {required this.goals, this.judged, this.worked});

  final Json one;
  final Map<String, String> goals;
  final Json? judged;
  final OptionMoney? worked;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final strings = words.strings;
    String word(String key, [Json? args]) => words('options.$key', args);
    final isNothing = one['is_nothing'] == true;
    final risks = rowsOf(one['risks']);

    String? coded(Object? its, String family) => switch (mapOrNull(its)) {
      {'state': final String state, 'because': final Object? because} => words.line([
        words('$family.$state'),
        _wrote(because),
      ]),
      {'state': final String state} => words('$family.$state'),
      _ => null,
    };
    final facts = <(String, String?)>[
      (
        word('where'),
        switch (listOf(one['countries'])) {
          [] => null,
          final all => words.list([for (final code in all) countryName(strings, code) ?? '$code']),
        },
      ),
      (
        word('serves'),
        switch (listOf(one['serves'])) {
          [] => null,
          final all => words.list([for (final key in all) isolated(goals[key] ?? word('aGoal'))]),
        },
      ),
      (word('ability'), coded(one['ability'], 'ability')),
      (word('reaction'), coded(one['reaction'], 'reaction')),
      (
        word('levers'),
        switch (rowsOf(one['levers'])) {
          [] => null,
          final all => words.list([
            for (final lever in all)
              '${words('levers.${lever['lever']}')} '
                  '${words.percent(lever['percent'], signed: true) ?? words.notKnown}',
          ]),
        },
      ),
      (
        word('evidence'),
        switch (listOf(one['evidence_ids']).length) {
          0 => null,
          final count => words.count(count),
        },
      ),
    ];
    final unsaid = [
      if (_wrote(one['what']) == null) word('what'),
      if (OptionsPanel._money(words, one) == null) word('money'),
      for (final (name, value) in facts)
        if (value == null) name,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (_wrote(one['what']) case final what?) ProseText(what),
        if (judged != null) KnownOfOption(judged!),
        if (worked != null) MoneyOfOption(worked!, isWhole: true),
        if (facts.any((fact) => fact.$2 != null))
          Pairs([
            for (final (name, value) in facts)
              if (value != null) (name, value),
          ]),
        if (!isNothing) ...[
          for (final risk in risks)
            EntryRow(
              name: isolated('${risk['text']}'),
              lead: PointLight(_hueOfRisk(risk, context.hues)),
              about: words.line([
                word('risk', {
                  'text': word('risks'),
                  'likelihood': words('steps.${risk['likelihood']}'),
                  'effect': words('steps.${risk['effect']}'),
                }),
                _wrote(risk['answer']),
              ]),
            ),
          if (risks.isEmpty) ProseText('${word('risks')}: ${word('noRisks')}'),
          if (unsaid.isNotEmpty)
            ProseText(
              strings('strategy.phone.decision.unsaid', {'what': words.list(unsaid)}),
              style: context.type.bodySmall?.copyWith(color: context.shades.text3),
            ),
        ],
      ],
    );
  }

  /// As grave as the graver of the two it is made of.
  static HueStep? _hueOfRisk(Json risk, Spectrum hues) =>
      risk['likelihood'] == 'high' && risk['effect'] == 'high'
      ? hues.coral
      : risk['likelihood'] == 'high' || risk['effect'] == 'high'
      ? hues.amber
      : hues.sky;
}

/// One version in full. What is written on the web is read here as well.
class DecisionContent extends StatefulWidget {
  const DecisionContent({
    super.key,
    required this.desk,
    required this.version,
    this.one,
    this.session,
    this.isHeard = false,
  });

  final BoardDesk desk;
  final Json? version;

  /// The whole question, where this is the version that stands now. Null for the one a meeting was about,
  /// which is only read.
  final Json? one;

  /// The last meeting about it, once it is here, and whether there was one.
  final Json? session;
  final bool isHeard;

  @override
  State<DecisionContent> createState() => _DecisionContentState();
}

class _DecisionContentState extends State<DecisionContent> {
  Map<String, String> _goals = const {};

  /// The goals whose names were asked for.
  final _asked = <String>{};

  @override
  void initState() {
    super.initState();
    _nameWhatIsNew();
  }

  @override
  void didUpdateWidget(DecisionContent old) {
    super.didUpdateWidget(old);
    _nameWhatIsNew();
  }

  /// The page is read again, and an option can serve a goal then that none served before.
  void _nameWhatIsNew() {
    final served = {
      for (final option in rowsOf(widget.version?['options']))
        for (final goal in listOf(option['serves'])) '$goal',
    };
    if (_asked.containsAll(served)) return;
    _asked.addAll(served);
    _name();
  }

  /// The names of the goals. Without them each is called a goal of the company, and the page stands.
  Future<void> _name() async {
    try {
      final material = await widget.desk.repository.material();
      if (!mounted) return;
      final words = BoardWords(context);
      setState(
        () => _goals = {
          for (final goal in rowsOf(material['goals'])) '${goal['key']}': words.named(goal['name']),
        },
      );
    } on Object {
      return;
    }
  }

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    String word(String key, [Json? args]) => words('version.$key', args);
    final desk = widget.desk;
    final (version, one) = (widget.version, widget.one);
    final mayWrite = one != null && desk.can(mayPrepare) && mayBeWritten(one);
    if (version == null) {
      // The page of a question says over it that nothing is written; the one of a meeting does not.
      return one == null || mayWrite
          ? Tile(
              padding: const EdgeInsets.all(Space.four),
              child: BoardParts([
                if (one == null) ProseText(word('nothingWritten')),
                if (mayWrite) ProseText(words('phone.writtenOnTheWeb')),
              ], spacing: Space.two),
            )
          : const SizedBox.shrink();
    }

    final options = rowsOf(version['options']);
    final isHidden = isMoneyHidden(version);
    final voided = mapOf(version['void_because']);
    final weights = sharesOf(version['weights']);
    final facts = choiceFacts(words, version, isLed: one != null);
    final assumptions = rowsOf(version['assumptions']);
    final isAsked = _wrote(version['question']);
    final (hasScope, hasBaseline) = (
      _wrote(version['scope']) != null,
      _wrote(version['baseline']) != null,
    );
    final unwritten = [
      if (!hasScope || !hasBaseline)
        word(
          hasScope
              ? 'noBaseline'
              : hasBaseline
              ? 'noScope'
              : 'noReach',
        ),
      if (assumptions.isEmpty) word('noAssumptions'),
      if (weights.isEmpty) word('usualWeights'),
      if (mayWrite && !isHidden) words('phone.writtenOnTheWeb'),
    ];

    return BoardParts([
      if (listOf(voided['said']).isNotEmpty || voided['withheld'] == true)
        NoteBox(
          tone: Urgency.danger,
          title: word('void'),
          lines: [
            ...sentencesOf(words.strings, voided['said']),
            if (voided['withheld'] == true) words('decision.lookAgainWithheld'),
          ],
        ),
      if (options.isNotEmpty)
        OptionsPanel(
          version: version,
          goals: _goals,
          session: widget.session,
          isHeard: widget.isHeard,
          note: mayWrite && isHidden ? word('hidden') : null,
        ),
      if (facts.isNotEmpty)
        Tile(
          title: word('choice'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Pairs(facts),
              if (mayWrite && !isHidden && version['chosen'] != null)
                ActBar(firm: false, first: chooseOption(desk, words, one)),
            ],
          ),
        )
      else if (one == null)
        Tile(padding: const EdgeInsets.all(Space.four), child: ProseText(word('notChosen'))),
      RowPanel(
        title: words.strings('strategy.phone.decision.behind'),
        // What nobody wrote takes no row of its own: it is one line under what stands there.
        foot: unwritten.isEmpty ? null : BoardNote(words.line(unwritten)),
        children: [
          // The question is the name of the page unless it was put in other words.
          if (isAsked != null && (one == null || version['question'] != words.title(one)))
            EntryRow(name: word('question'), about: isAsked),
          for (final part in const ['scope', 'baseline'])
            if (_wrote(version[part]) case final said?) EntryRow(name: word(part), about: said),
          if (one != null)
            EntryRow(
              name: word('evidence'),
              goesOn: true,
              onTap: () => showEvidence(
                context,
                what: words.title(one),
                load: () => desk.repository.evidence(idOf(one['id'])),
              ),
            ),
          if (assumptions.isNotEmpty)
            FoldRow(
              name: word('assumptions'),
              figureText: words.count(assumptions.length),
              about: assumptions.any((one) => one['basis'] == 'assumed')
                  ? word('assumptionsNote')
                  : null,
              beneath: ExcludeSemantics(
                child: Wrap(
                  spacing: Space.one,
                  children: [
                    for (final one in assumptions)
                      PointLight(
                        one['basis'] == 'assumed' ? context.hues.amber : context.hues.teal,
                      ),
                  ],
                ),
              ),
              within: (context) => ShortList([
                for (final one in assumptions)
                  EntryRow(
                    name: isolated('${one['text']}'),
                    lead: PointLight(
                      one['basis'] == 'assumed' ? context.hues.amber : context.hues.teal,
                    ),
                    about: words.line([
                      words.basis(one['basis']),
                      if (_wrote(one['source']) case final source?)
                        word('source', {'what': source})
                      else if (one['basis'] == 'assumed')
                        word('noSource'),
                    ]),
                  ),
              ]),
            ),
          if (weights.isNotEmpty)
            FoldRow(
              name: word('weights'),
              about: switch (_wrote(version['weights_because'])) {
                final because? => '${word('weightsBecause')} $because',
                null => null,
              },
              within: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final MapEntry(:key, :value) in weights.entries)
                    EntryRow(
                      name: words('criteria.$key'),
                      figureText: shareText(value) ?? words.notKnown,
                      beneath: Bullet(value: value?.toDouble(), of: 100, high: Space.two),
                    ),
                ],
              ),
            ),
        ],
      ),
    ], spacing: Space.two);
  }
}

/// What one version says otherwise than another, in the words each was written in.
class VersionDifferences extends StatelessWidget {
  const VersionDifferences({
    super.key,
    required this.desk,
    required this.one,
    required this.from,
    required this.to,
  });

  final BoardDesk desk;
  final Json one;
  final String from;
  final String to;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    // Another pair is another question.
    key: ValueKey('$from-$to'),
    load: () => desk.repository.differences(idOf(one['id']), from: from, to: to),
    builder: (context, answer) {
      final words = BoardWords(context);
      final all = rowsOf(answer['differences']);
      final isWithheld = answer['some_are_withheld'] == true;
      String word(String key) => words('versions.$key');

      return BoardParts([
        if (all.isEmpty && !isWithheld) ProseText(word('noDifference')),
        for (final its in all)
          EntryRow(
            name: words.named(its['name']),
            about:
                '${word('was')}: ${_written(words, all, its['field'], its['before'], its['after'])}',
            beneath: ProseText(
              '${word('is')}: ${_written(words, all, its['field'], its['after'], its['before'])}',
            ),
          ),

        if (isWithheld) const RegionNotes(isWithheld: true),
      ], spacing: 12);
    },
  );

  String _written(BoardWords words, List<Json> all, Object? field, Object? value, Object? other) {
    if (value == null ||
        value == '' ||
        value is List && value.isEmpty ||
        value is Map && value.isEmpty) {
      return words('versions.nothing');
    }

    return switch (field) {
      'options' => words.list([
        for (final option in rowsOf(value))
          switch (rowsOf(other).where((its) => its['key'] == option['key']).firstOrNull) {
            final its? when '$its' != '$option' => words('versions.optionChanged', {
              'name': isolated('${option['name']}'),
            }),
            _ => isolated('${option['name']}'),
          },
      ]),
      // What was chosen is a key: its name stands in the options, those of either version first.
      'chosen' => isolated(
        '${[
              for (final its in all)
                if (its['field'] == 'options') ...[...rowsOf(its['before']), ...rowsOf(its['after'])],
              ...rowsOf(mapOf(one['version'])['options']),
            ].where((option) => option['key'] == value).firstOrNull?['name'] ?? value}',
      ),
      'assumptions' => words.list([
        for (final its in rowsOf(value))
          '${isolated('${its['text']}')} (${words.basis(its['basis'])})',
      ]),
      'weights' => words.list([
        for (final MapEntry(:key, value: share) in sharesOf(value).entries)
          '${words('criteria.$key')} ${shareText(share) ?? words.notKnown}',
      ]),
      'responsible' => words.person(value) ?? words('versions.nothing'),
      'holds_until' => words.day(value) ?? words('versions.nothing'),
      'measure' => words.judged(mapOf(value)),
      _ => isolated('$value'),
    };
  }
}
