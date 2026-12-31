/// One scenario as it was kept: what came of it, its three cases, and what may be done with it. It never changes;
/// another try is another one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../data/enterprise/enterprise_desk.dart';
import '../../../../data/enterprise/what_if_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, amidLine, rowsOf;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../views/view_scope.dart' show opensAt;
import 'cases_drawn.dart';
import 'question_screen.dart';
import 'what_if_parts.dart';

class KeptScenarioScreen extends StatefulWidget {
  const KeptScenarioScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.id,
    required this.companies,
  });

  final AuthController auth;
  final FiltersController filters;
  final int id;
  final List<int> companies;

  @override
  State<KeptScenarioScreen> createState() => _KeptScenarioScreenState();
}

class _KeptScenarioScreenState extends State<KeptScenarioScreen> with Acts {
  late final _desk = WhatIfModelsRepository(
    EnterpriseDesk.ofCompanies(widget.auth.api, widget.companies),
  );

  Future<void> _again() async {
    await act(() async {
      final said = await _desk.again(widget.id);
      if (mounted) sayDone(context, saidIn(Strings.of(context), said['said']));
    });
  }

  Future<void> _board(Json one) async {
    final strings = Strings.of(context);
    final done = await showSheet<bool>(
      context,
      FormSheet(
        title: whatIfSay(strings, 'board'),
        body: whatIfSay(strings, 'boardHow'),
        action: whatIfSay(strings, 'board'),
        asks: (_) => const [],
        send: (_) async {
          await _desk.ask(widget.id, idOf(listOf(one['companies']).first));

          return true;
        },
      ),
    );
    if (done != true || !mounted) return;
    sayDone(context, whatIfSay(strings, 'boardDone'));
    await _load();
  }

  Future<void> _forget() async {
    final strings = Strings.of(context);
    final done = await showSheet<bool>(
      context,
      FormSheet(
        title: whatIfSay(strings, 'forget'),
        about: '${_one?['name'] ?? ''}',
        body: whatIfSay(strings, 'forgetHow'),
        action: whatIfSay(strings, 'forget'),
        danger: true,
        asks: (_) => const [],
        send: (_) async {
          await _desk.forget(widget.id);

          return true;
        },
      ),
    );
    if (done != true || !mounted) return;
    sayDone(context, whatIfSay(strings, 'forgotten'));
    Navigator.of(context).pop();
  }

  Json? _one;
  Object? _failure;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _failure = null);
    try {
      final one = await _desk.scenario(widget.id);
      if (mounted) setState(() => _one = one);
    } on ApiException catch (cause) {
      if (mounted) setState(() => _failure = cause);
    }
  }

  List<Doing> _doings(Strings strings, Json one) {
    if (one['is_open'] != true) return const [];
    return [
      Doing(
        whatIfSay(strings, 'another'),
        Signs.pencil,
        () => openPage<void>(
          context,
          QuestionScreen(
            auth: widget.auth,
            filters: widget.filters,
            model: '${one['model']}',
            companies: [for (final id in listOf(one['companies'])) idOf(id)],
            follows: one,
          ),
        ),
      ),
      Doing(whatIfSay(strings, 'again'), Signs.sync, busy ? () {} : _again, isUnderWay: busy),
      if (one['is_mine'] == true)
        Doing(whatIfSay(strings, 'forget'), Signs.trash, _forget, harms: true),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final one = _one;

    if (one == null || _failure != null) {
      return Scaffold(
        appBar: HeadBar(title: ScreenTitle(strings('whatIf.title'))),
        body: switch (_failure) {
          final ApiException failure => Again(
            refusalsOf(strings, failure).join(' '),
            onPressed: _load,
          ),
          _ => const PageShape(),
        },
      );
    }

    return PageFrame(
      title: strings('whatIf.title'),
      doings: _doings(strings, one),
      pieces: _told(context, strings, one),
    );
  }

  List<Widget> _told(BuildContext context, Strings strings, Json one) {
    final came = rowsOf(one['came']);
    final cases = one['is_open'] == true ? CasesOf.of(rowsOf(one['blocks']), came) : null;
    final decisions = [
      for (final decision in rowsOf(one['decisions']))
        ?opensAt(context, '${decision['link']}', auth: widget.auth, filters: widget.filters),
    ];
    final against = againstIt(one);
    // Until its days are over a sentence says when what came will stand here.
    final waits = [
      for (final block in came)
        if (block['kind'] == 'said')
          for (final sentence in rowsOf(block['sentences']))
            (saidIn(strings, block['title']), saidIn(strings, sentence['said'])),
    ];
    final whose = [
      ?daysOfKept(strings, one),
      amidLine(whoseKept(strings, one)),
    ].join(strings.isArabic ? '، ' : ', ');
    TextStyle? quiet(BuildContext context) =>
        context.type.bodySmall?.copyWith(color: context.shades.text2);
    Widget about(BuildContext context) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.one,
      children: [
        ProseText('${one['name']}', style: FigureSize.head.words(context)),
        ProseText(saidIn(strings, one['question']), style: quiet(context)),
      ],
    );
    // What the board has to do with it stands on the answer itself: asking it, or the way to what it is asked.
    final mayAsk =
        one['is_open'] == true &&
        rowsOf(one['decisions']).isEmpty &&
        (widget.auth.user?.can('strategy.view') ?? false);
    Widget foot() => Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.two,
        children: [
          ProseText(whose, style: quiet(context)),
          if (mayAsk) Act(whatIfSay(strings, 'board'), onPressed: () => _board(one)),
          for (final open in decisions) Act(whatIfSay(strings, 'decision'), onPressed: open),
        ],
      ),
    );
    final head = cases == null
        ? (Cuts? grip) => Tile(
            rank: Rank.lead,
            grip: grip,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.four,
                children: [
                  about(context),
                  if (one['is_open'] != true) ProseText(saidIn(strings, one['closed'])),
                  AboveGrip(grip, child: foot()),
                ],
              ),
            ),
          )
        : (Cuts? grip) => CasesLead(
            cases,
            grip: grip,
            above: Builder(builder: about),
            act: foot(),
          );
    final more = [
      if ('${one['description'] ?? ''}'.isNotEmpty) '${one['description']}',
      if (one['follows'] != null)
        whatIfSay(strings, 'followsOn', {'name': isolated('${mapOf(one['follows'])['name']}')}),
    ];
    final Widget Function(Cuts?)? what = more.isEmpty && waits.isEmpty
        ? null
        : (Cuts? grip) => Tile(
            grip: grip,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  BesideGrip(
                    grip,
                    child: Headline(
                      more.isNotEmpty || waits.isEmpty
                          ? whatIfSay(strings, 'description')
                          : waits.first.$1,
                    ),
                  ),
                  for (final said in more) ProseText(said),
                  for (final (title, said) in waits)
                    ProseText(
                      more.isEmpty ? said : '$title: $said',
                      style: more.isEmpty
                          ? null
                          : context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                ],
              ),
            ),
          );
    final below = what ?? (against == null ? null : (Cuts? grip) => AgainstIt(against, grip: grip));

    return [
      if (refusals.isNotEmpty) RefusalNote(refusals),
      if (below == null)
        head(null)
      else if (Gripping.isFor(context))
        Gripping(above: head, below: below)
      else ...[
        head(null),
        below(null),
      ],
      if (what != null && against != null) AgainstIt(against),
      if (one['is_open'] == true)
        ...restOfAnswer(context, one, auth: widget.auth, filters: widget.filters),
    ];
  }
}
