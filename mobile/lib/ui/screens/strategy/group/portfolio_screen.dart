/// The companies somebody chose beside one another: how healthy each is and what waits in each, every other matter on
/// one scale, where each works, where they meet, and what is missing before anybody can plan with one.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/states.dart' show AsyncSection;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/paper_pieces.dart' show shareDownload;
import '../parts/said.dart' show sentenceOf;
import '../strategy_page.dart';
import 'group_forms.dart';
import 'group_frame.dart';
import 'group_words.dart';
import 'portfolio_drawn.dart';
import 'portfolio_ground.dart';

class PortfolioScreen extends StatelessWidget {
  const PortfolioScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.portfolio',
    auth: auth,
    filters: filters,
    hasSides: true,
    regions: (context, subject) => [
      GroupBody(
        auth: auth,
        filters: filters,
        subject: subject,
        current: 'portfolio',
        parts: (context, desk) => [
          AsyncSection<Json>(
            called: told(context, 'portfolio.beside'),
            load: desk.heard(desk.repository.overview),
            shape: const LeadShape(),
            builder: (context, answer) => _Beside(desk, answer),
          ),
          AsyncSection<Json>(
            called: told(context, 'portfolio.ground'),
            load: desk.heard(desk.repository.ground),
            builder: (context, answer) => WhereTheyMeet(desk, answer),
          ),
          ?_acts(context, desk),
        ],
      ),
    ],
  );

  /// What can be done with the whole of it, once it is read: keep the choice, or take it along.
  Widget? _acts(BuildContext context, GroupDesk desk) {
    final mayTake = const [
      'strategy.view_finance',
      'strategy.export',
      'reports.export',
    ].every(desk.can);
    final acts = [
      if (desk.mayKeepChoice) (keepChoice(context, desk), null, Signs.bookmark),
      if (mayTake)
        (
          PageAct.asking(
            told(context, 'portfolio.file'),
            (page) => showSheet<void>(page, _FileSheet(desk)),
          ),
          told(context, 'portfolio.fileBody'),
          Signs.download,
        ),
    ];

    return acts.isEmpty
        ? null
        : RowPanel(
            children: [
              for (final (act, about, sign) in acts)
                EntryRow(
                  lead: SignMark(sign),
                  name: act.label,
                  about: about,
                  goesOn: true,
                  onTap: () => unawaited(act.form!(context)),
                ),
            ],
          );
  }
}

/// Asks what kind of file, has it made, and hands it to the phone's own sheet.
class _FileSheet extends StatelessWidget {
  const _FileSheet(this.desk);

  final GroupDesk desk;

  @override
  Widget build(BuildContext context) => FormSheet(
    title: told(context, 'portfolio.fileTitle'),
    about: namesIn(context, desk.companies),
    body: told(context, 'portfolio.fileBody'),
    action: told(context, 'portfolio.fileAct'),
    held: const {'format': 'xlsx'},
    asks: (_) => [
      FormAsk.choice('format', told(context, 'portfolio.format'), required: true, [
        for (final one in const ['xlsx', 'csv', 'pdf'])
          (one, told(context, 'portfolio.formats.$one'), null),
      ]),
    ],
    send: (answers) async {
      final name = told(context, 'pages.portfolio');
      final made = await desk.repository.export('${answers['format']}');
      final token = Uri.parse('${made['download_url'] ?? ''}').pathSegments.lastOrNull;
      if (token != null && token.isNotEmpty && context.mounted) {
        await shareDownload(
          context,
          desk.auth,
          '/exports/download/$token',
          '$name.${made['format']}',
        );
      }

      return true;
    },
  );
}

/// How each stands by what every part of the center says of it. A line is drawn for what it holds, whichever part sent
/// it, and one company's answer never stands in for another's.
class _Beside extends StatelessWidget {
  const _Beside(this.desk, this.answer);

  final GroupDesk desk;
  final Json answer;

  @override
  Widget build(BuildContext context) {
    final standing = Standing(mapOf(answer['data']));
    final called = calledIn(context, answer.scope['companies']);
    Widget lead([Cuts? grip]) => HealthOfEach(desk, standing, called: called, grip: grip);
    Widget waits([Cuts? grip]) => WaitsInEach(desk, standing, called: called, grip: grip);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (!WaitsInEach.isFor(standing))
          lead()
        else if (Gripping.isFor(context))
          Gripping(above: lead, below: waits, share: 0.5)
        else ...[
          lead(),
          waits(),
        ],
        InViewLine(desk),
        Sides([
          if (standing.incidents != null) WrongInEach(desk, standing, called: called),
          for (final (index, MapEntry(key: about, value: lines))
              in standing.matters.entries.indexed)
            if (index.isEven)
              Aside(_matters(context, standing, about, lines, called))
            else
              _matters(context, standing, about, lines, called),
          if (standing.nought.isNotEmpty || standing.unknown.isNotEmpty)
            _Nothing(desk, standing, called: called),
          Aside(WhereEachWorks(standing.companies, called: called)),
          if (MissingInEach.isFor(standing.companies))
            MissingInEach(desk, standing.companies, called: called),
        ]),
      ],
    );
  }

  Widget _matters(
    BuildContext context,
    Standing standing,
    String about,
    List<Json> lines,
    Called called,
  ) => MattersOfAll(
    desk,
    standing,
    title: told(context, 'stand.matters.$about'),
    lines: lines,
    called: called,
  );
}

/// What nobody has any of, and what is known of none of them: a line each that opens.
class _Nothing extends StatelessWidget {
  const _Nothing(this.desk, this.standing, {required this.called});

  final GroupDesk desk;
  final Standing standing;
  final Called called;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final ids = [for (final one in standing.companies) one['id']];
    String names(List<Json> lines) =>
        formatsOf(context).list([for (final line in lines) ?sentenceOf(strings, line['title'])]);
    Widget within(List<Json> lines) => Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        for (final line in lines)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(sentenceOf(strings, line['title']) ?? '', style: context.type.titleSmall),
              EachOnItsOwn(desk, line, ids, called: called),
            ],
          ),
      ],
    );

    return RowPanel(
      children: [
        if (standing.nought case final lines when lines.isNotEmpty)
          FoldRow(
            name: told(context, 'phone.nought'),
            about: names(lines),
            isAboutKept: false,
            within: (_) => within(lines),
          ),
        if (standing.unknown case final lines when lines.isNotEmpty)
          FoldRow(
            name: told(context, 'lines.unknown'),
            about: names(lines),
            isAboutKept: false,
            within: (_) => within(lines),
          ),
      ],
    );
  }
}
