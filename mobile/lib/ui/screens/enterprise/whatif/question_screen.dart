/// One question about the business: what the facts say, what somebody moves, and the three cases beside each other as
/// the server worked them out. It can be kept as it was seen, and changes nothing in the business.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../core/formats.dart';
import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/what_if_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, amidLine, rowsOf;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../filter_sheet.dart';
import '../../legal/act_sheet.dart';
import '../../legal/choosing.dart';
import '../views/figures.dart';
import 'cases_drawn.dart';
import 'kept_screen.dart';
import 'levers.dart';
import 'what_if_parts.dart';

class QuestionScreen extends StatefulWidget {
  const QuestionScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.model,
    required this.companies,
    this.follows,
    this.scenarios = const [],
  });

  final AuthController auth;
  final FiltersController filters;
  final String model;
  final List<int> companies;

  /// A kept one this try goes on from.
  final Json? follows;

  /// Those the question of the group can be put together from.
  final List<Json> scenarios;

  @override
  State<QuestionScreen> createState() => _QuestionScreenState();
}

class _QuestionScreenState extends State<QuestionScreen> with Acts {
  late final _desk = WhatIfModelsRepository(
    EnterpriseDesk.ofCompanies(widget.auth.api, widget.companies),
  );

  Json? _question;
  Object? _failure;
  TriedForm _form = TriedForm();
  Json? _worked;
  late Json _of = {...mapOf(mapOf(widget.follows?['asked'])['of'])};
  late final Set<int> _from = {
    for (final id in listOf(mapOf(widget.follows?['asked'])['from'])) idOf(id),
  };
  int _loaded = 0;

  @override
  void initState() {
    super.initState();
    widget.filters.addListener(_load);
    _load();
  }

  @override
  void dispose() {
    widget.filters.removeListener(_load);
    super.dispose();
  }

  /// The days that were chosen for the whole app, or those of the one it goes on from.
  Json get _days {
    if (widget.follows != null) {
      final asked = mapOf(widget.follows!['asked']);

      return {
        for (final key in const ['start', 'end', 'currency']) key: asked[key],
      };
    }

    return {
      for (final MapEntry(:key, :value) in widget.filters.analyticsQuery.entries)
        if (const {'range', 'start', 'end', 'currency'}.contains(key) &&
            !(key == 'range' && value == 'custom'))
          key: value,
    };
  }

  Future<void> _load() async {
    final asked = ++_loaded;
    setState(() => _failure = null);
    try {
      final told = await _desk.question(widget.model, {
        ..._days,
        for (final MapEntry(:key, :value) in _of.entries) 'of[$key]': ?value,
        if (_from.isNotEmpty) 'from': _from.toList(),
      });
      if (!mounted || asked != _loaded) return;
      setState(() {
        _question = told;
        _form = TriedForm.of(told, kept: widget.follows);
        _worked = null;
      });
    } on ApiException catch (cause) {
      if (mounted && asked == _loaded) setState(() => _failure = cause);
    }
  }

  Json get _body => {
    ..._days,
    if (_of.isNotEmpty) 'of': _of,
    if (_from.isNotEmpty) 'from': _from.toList(),
    ..._form.body(),
  };

  Future<void> _run() async {
    final body = _body;
    final sent = _form.body();
    await act(() async {
      final told = await _desk.run(widget.model, body);
      if (!mounted) return;
      setState(() => _worked = {...told, 'sent': sent, 'body': body});
    });
    if (mounted) _toHead();
  }

  Future<void> _keep() async {
    final strings = Strings.of(context);
    final worked = _worked!;
    final kept = await showSheet<Json>(
      context,
      FormSheet(
        title: whatIfSay(strings, 'keepTitle'),
        body: whatIfSay(strings, 'keepHow'),
        action: whatIfSay(strings, 'keep'),
        held: const {'shared': false},
        asks: (_) => [
          FormAsk.words('name', whatIfSay(strings, 'name'), required: true),
          FormAsk.words('description', whatIfSay(strings, 'description'), lines: 3),
          FormAsk.yes('shared', whatIfSay(strings, 'shared'), hint: whatIfSay(strings, 'ownYes')),
        ],
        send: (answers) => _desk.keep({
          ...mapOf(worked['body']),
          'model': widget.model,
          'ground': worked['ground'],
          'name': answers['name'],
          if ('${answers['description'] ?? ''}'.trim().isNotEmpty)
            'description': answers['description'],
          'shared': answers['shared'] == true,
          if (widget.follows != null) 'follows': widget.follows!['id'],
        }),
      ),
    );
    if (kept == null || !mounted) return;
    sayDone(context, whatIfSay(strings, 'kept'));
    await Navigator.of(context).pushReplacement(
      MaterialPageRoute<void>(
        builder: (_) => KeptScenarioScreen(
          auth: widget.auth,
          filters: widget.filters,
          id: idOf(kept['id']),
          companies: widget.companies,
        ),
      ),
    );
  }

  /// The answer takes the place of the question at the head of the page.
  final _head = GlobalKey();

  void _toHead() => WidgetsBinding.instance.addPostFrameCallback((_) {
    final head = _head.currentContext;
    if (head != null && head.mounted) {
      Scrollable.ensureVisible(head, duration: glide(context), curve: Curves.easeOutCubic);
    }
  });

  Future<void> _addPart(Json told) async {
    final strings = Strings.of(context);
    final called = await showSheet<String>(
      context,
      FormSheet(
        title: whatIfSay(strings, 'addPart'),
        body: saidIn(strings, told['part']),
        action: whatIfSay(strings, 'addPart'),
        asks: (_) => [FormAsk.words('name', whatIfSay(strings, 'partName'), required: true)],
        send: (answers) async => '${answers['name']}'.trim(),
      ),
    );
    if (called == null || called.isEmpty || !mounted) return;
    setState(() => _form.add(called));
  }

  Future<void> _choose(Json choice) async {
    final strings = Strings.of(context);
    final chosen = await chooseOne(
      context,
      title: saidIn(strings, choice['title']),
      chosen: '${choice['value'] ?? ''}',
      choices: [
        for (final one in rowsOf(choice['options']))
          ('${one['value']}', _nameOf(strings, one), null),
      ],
    );
    if (chosen == null || chosen.$1 == '${choice['value'] ?? ''}' || !mounted) return;
    _of = {..._of, '${choice['key']}': chosen.$1};
    await _load();
  }

  static String _nameOf(Strings strings, Json option) =>
      option['title'] is String ? '${option['title']}' : saidIn(strings, option['title']);

  /// What was typed for a part that is closed; nothing where nothing was.
  static String? _triedOf(Strings strings, List<Json> levers, TriedPart part) {
    final tried = [
      for (final one in levers)
        if (typedNumber(part.values['${one['key']}'] ?? '').isNotEmpty)
          '${saidIn(strings, one['title'])}: ${isolated(part.values['${one['key']}']!)}',
    ];

    return tried.isEmpty ? null : tried.join(strings.isArabic ? '، ' : ', ');
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final question = _question;
    final actions = [if (widget.follows == null) FilterButton(filters: widget.filters)];
    if ((question, _failure) case (final Json told, null)) {
      return _told(context, strings, told, actions);
    }

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('whatIf.title')), actions: actions),
      body: switch (_failure) {
        final ApiException failure => Again(
          refusalsOf(strings, failure).join(' '),
          onPressed: _load,
        ),
        _ => const PageShape(),
      },
    );
  }

  Widget _told(BuildContext context, Strings strings, Json told, List<Widget> actions) {
    final worked = _worked;
    final isOld = isAnother(worked, _form);
    final cases = worked == null ? null : CasesOf.of(rowsOf(worked['blocks']));
    final against = worked == null ? null : againstIt(worked);
    final day = dayOfAll([nowOf(told), for (final part in _form.parts) part.now]);
    final notes = [
      for (final one in rowsOf(told['notes'])) saidIn(strings, one),
      saidIn(strings, told['about']),
    ].where((one) => one.isNotEmpty).toList();
    // What was worked out from other values is not the answer to these.
    final keeps = isOld
        ? ProseText(whatIfSay(strings, 'changed'))
        : Act(whatIfSay(strings, 'keep'), onPressed: _keep);
    final head = cases != null
        ? (Cuts? grip) => CasesLead(
            cases,
            grip: grip,
            about: [saidIn(strings, told['title']), ?daysOfKept(strings, worked!)].join(' '),
            act: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [keeps]),
          )
        : (Cuts? grip) => _QuestionLead(
            told,
            form: _form,
            day: day,
            follows: widget.follows,
            onChanged: () => setState(() {}),
            grip: grip,
          );
    // What the lead draws comes first under it: the accounts and their amounts before what holds for all of them.
    final forms = _forms(context, strings, told, day);
    final below = cases != null && against != null
        ? (Cuts? grip) => AgainstIt(against, grip: grip)
        : forms.removeAt(0);

    return PageFrame(
      title: strings('whatIf.title'),
      actions: actions,
      isMain: true,
      doings: [
        Doing(
          whatIfSay(strings, busy ? 'running' : 'run'),
          Signs.check,
          busy ? () {} : _run,
          isUnderWay: busy,
        ),
      ],
      scope: _scope(strings, told),
      pieces: [
        // Why there is no answer stands where the answer would, and is in sight after the press.
        Column(
          key: _head,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (refusals.isNotEmpty) RefusalNote(refusals),
            if (Gripping.isFor(context))
              Gripping(above: head, below: below)
            else ...[
              head(null),
              below(null),
            ],
          ],
        ),
        // An answer without the three cases leads nothing, and is kept all the same.
        if (worked != null && cases == null) ...[
          Tile(
            title: whatIfSay(strings, 'result'),
            child: Align(alignment: AlignmentDirectional.centerStart, child: keeps),
          ),
          if (against != null) AgainstIt(against),
        ],
        for (final form in forms) form(null),
        ?_areas(strings, told),
        if (worked != null)
          ...restOfAnswer(context, worked, auth: widget.auth, filters: widget.filters),
        if (worked == null && notes.isNotEmpty)
          StateLine([Caution(title: notes.first, points: notes.skip(1).toList(), news: News.calm)]),
      ],
    );
  }

  Widget? _scope(Strings strings, Json told) {
    final choices = [
      for (final one in rowsOf(told['choices']))
        if (rowsOf(one['options']).length > 1) one,
    ];
    if (choices.isEmpty) return null;

    return ScopeLine([
      for (final one in choices)
        ScopePick(
          label: saidIn(strings, one['title']),
          value: switch (rowsOf(one['options'])
              .where((option) => '${option['value']}' == '${one['value']}')
              .firstOrNull) {
            final Json option => _nameOf(strings, option),
            _ => saidIn(strings, one['title']),
          },
          onTap: () => _choose(one),
        ),
    ]);
  }

  /// Which levers stay in sight beside an answer: those that were tried in it. Settled when it comes, so that no box moves
  /// away under whoever types in it.
  Set<String>? _keptOf(Object? sent) => _worked == null ? null : mapOf(sent).keys.toSet();

  /// The pieces in which values are tried, each ready to grip into what stands over it: those of the whole, and each
  /// account, company or way of buying. Those the lead draws stand first.
  List<Widget Function(Cuts? grip)> _forms(
    BuildContext context,
    Strings strings,
    Json told,
    String? day,
  ) {
    // The question leads until an answer with its cases does.
    final isAsked = _worked == null || CasesOf.of(rowsOf(_worked!['blocks'])) == null;
    // The first of the whole stands on the question itself for as long as it leads.
    final whole = leversOf(told)
        .skip(isAsked && _QuestionLead.leadsWithALever(_form, told) ? 1 : 0)
        .toList();
    final sent = mapOf(_worked?['sent']);
    final hasParts = _form.parts.isNotEmpty || told['adds_parts'] == true;
    final isWholeFirst = whole.isNotEmpty || !hasParts;
    final by = (
      whatIfSay(strings, 'by'),
      Padding(
        padding: const EdgeInsets.symmetric(vertical: Space.two),
        child: WordsField(
          label: whatIfSay(strings, 'by'),
          value: _form.by,
          onChanged: (typed) => setState(() => _form.by = typed),
        ),
      ),
    );
    final forms = [
      if (isWholeFirst)
        (Cuts? grip) => _Form(
          whatIfSay(strings, 'levers'),
          grip: grip,
          children: [
            LeverRows(
              key: ValueKey('whole $_loaded $isAsked'),
              levers: whole,
              now: nowOf(told),
              values: _form.whole,
              currency: '${told['currency']}',
              day: day,
              kept: _keptOf(sent['whole']),
              more: [by],
              onChanged: () => setState(() {}),
            ),
            ...whyLine(context, [
              for (final one in leversOf(told)) (saidIn(strings, one['title']), factOf(one['now'])),
            ]),
          ],
        ),
      if (hasParts)
        (Cuts? grip) => _parts(context, strings, told, day, grip, isWholeFirst ? const [] : [by]),
    ];

    return forms.length > 1 && _QuestionLead.drawn(_form, told) != null
        ? forms.reversed.toList()
        : forms;
  }

  Widget _parts(
    BuildContext context,
    Strings strings,
    Json told,
    String? day,
    Cuts? grip,
    List<(String, Widget)> more,
  ) {
    final levers = leversOf(told, ofAPart: true);
    final sent = {
      for (final one in rowsOf(mapOf(_worked?['sent'])['parts'])) '${one['key']}': one['values'],
    };
    Widget rowsOfPart(TriedPart part) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        LeverRows(
          key: ValueKey('${part.key} $_loaded ${_worked == null}'),
          levers: levers,
          now: part.now,
          values: part.values,
          currency: '${told['currency']}',
          called: part.name,
          day: day,
          kept: _keptOf(sent[part.key]),
          more: part == _form.parts.last ? more : const [],
          onChanged: () => setState(() {}),
        ),
        if (part.isOwn)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink(
              whatIfSay(strings, 'removePart'),
              onPressed: () => setState(() => _form.parts.remove(part)),
            ),
          )
        else
          ...whyLine(context, [
            for (final one in levers)
              (saidIn(strings, one['title']), factOf(part.now['${one['key']}'])),
          ]),
      ],
    );
    final isAlone = _form.parts.length == 1;

    return _Form(
      isAlone ? _form.parts.single.name : saidIn(strings, told['part']),
      grip: grip,
      children: [
        if (isAlone)
          rowsOfPart(_form.parts.single)
        else
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final (at, part) in _form.parts.indexed)
                FoldRow(
                  key: ValueKey('part ${part.key}'),
                  name: part.name,
                  about: part.isOwn ? whatIfSay(strings, 'added') : _triedOf(strings, levers, part),
                  isAboutKept: false,
                  figureText: levers.isEmpty
                      ? null
                      : LeverStands.of(
                          strings,
                          levers.first,
                          part.now,
                          '${told['currency']}',
                        ).value,
                  isOpen: part.isOwn || at == 0,
                  within: (_) => rowsOfPart(part),
                ),
            ],
          ),
        if (told['adds_parts'] == true)
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: WordLink(
              '${whatIfSay(strings, 'addPart')}: ${saidIn(strings, told['part'])}',
              sign: Signs.add,
              onPressed: () => _addPart(told),
            ),
          ),
      ],
    );
  }

  /// The kept ones the question of the group can be put together from.
  Widget? _areas(Strings strings, Json told) {
    final areas = [
      for (final one in widget.scenarios)
        if (one['is_open'] == true && one['model'] != 'group') one,
    ];
    if (told['takes_scenarios'] != true || areas.isEmpty) return null;

    return RowPanel(
      title: whatIfSay(strings, 'from'),
      about: whatIfSay(strings, 'fromHow'),
      children: [
        for (final one in areas)
          ChoiceRow(
            '${one['name']}',
            about: aboutKept(strings, one),
            isOfSeveral: true,
            isChosen: _from.contains(one['id']),
            onTap: () {
              final id = idOf(one['id']);
              _from.contains(id) ? _from.remove(id) : _from.add(id);
              _load();
            },
          ),
      ],
    );
  }
}

/// A piece in which values are tried, with what an empty box means at its foot.
class _Form extends StatelessWidget {
  const _Form(this.title, {required this.children, this.grip});

  final String title;
  final List<Widget> children;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(title)),
          ...children,
          // Said where the values are first tried, and once.
          if (grip != null || !Gripping.isFor(context))
            ProseText(
              whatIfSay(Strings.of(context), 'leversHow'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
        ],
      ),
    ),
  );
}

/// The question itself, before anything is tried: the lever it is about with what it is now and the box for another value,
/// or how its accounts, companies or ways of buying compare.
class _QuestionLead extends StatelessWidget {
  const _QuestionLead(
    this.told, {
    required this.form,
    required this.day,
    required this.follows,
    required this.onChanged,
    this.grip,
  });

  final Json told;
  final TriedForm form;
  final String? day;
  final Json? follows;
  final VoidCallback onChanged;
  final Cuts? grip;

  static List<Bar>? drawn(TriedForm form, Json told) =>
      partsDrawn(form.parts, leversOf(told, ofAPart: true).firstOrNull);

  static bool leadsWithALever(TriedForm form, Json told) =>
      drawn(form, told) == null && leversOf(told).isNotEmpty;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final currency = '${told['currency']}';
    final bars = drawn(form, told);
    final first = bars == null ? leversOf(told).firstOrNull : leversOf(told, ofAPart: true).first;
    final one = first == null ? null : LeverStands.of(strings, first, nowOf(told), currency);
    final date = day == null
        ? null
        : whatIfSay(strings, 'asOf', {
            'day': isolated(Formats(strings.locale.languageCode).date(day!)),
          });

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final quiet = context.type.bodySmall?.copyWith(color: context.shades.text2);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              ProseText(saidIn(strings, told['title']), style: FigureSize.head.words(context)),
              if (follows case final kept?)
                ProseText(
                  whatIfSay(strings, 'followsOn', {'name': isolated('${kept['name']}')}),
                  style: quiet,
                ),
              if (one != null)
                ProseText(
                  [
                    one.name,
                    if (bars == null && date != null) amidLine(date),
                  ].join(strings.isArabic ? '، ' : ', '),
                  style: quiet,
                ),
              if (bars != null)
                Bars(
                  bars,
                  measure: first!['unit'] == 'money'
                      ? Measure(currency: currency)
                      : Measure(unit: one!.unit.isEmpty ? '' : ' ${one.unit}'),
                ),
              if (bars == null && one != null)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: one.metric?.currency == null
                      ? Text(
                          one.value ??
                              (isMissing(first!, nowOf(told), form.whole)
                                  ? whatIfSay(strings, 'needed')
                                  : one.label ?? ''),
                          style: one.value == null
                              ? FigureSize.head.words(context)
                              : FigureSize.lead.style(context),
                        )
                      : ViewFigure(one.metric, style: FigureSize.lead.style(context)),
                ),
              AboveGrip(
                grip,
                child: bars != null || one == null
                    ? date == null
                          ? null
                          : ProseText(date, style: quiet)
                    : TriedBox(
                        key: ValueKey('lead ${one.key}'),
                        called: one.called,
                        unit: one.unit,
                        isSigned: one.isSigned,
                        value: form.whole[one.key] ?? '',
                        onChanged: (typed) {
                          form.whole[one.key] = typed;
                          onChanged();
                        },
                      ),
              ),
            ],
          );
        },
      ),
    );
  }
}
