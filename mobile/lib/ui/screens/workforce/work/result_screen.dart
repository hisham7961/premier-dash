/// One result: the answer first, then its figures with what is not known said beside them, its tables, sources and
/// checks, and who looked at it. As a file it is made again with the rights of whoever asks and in their language.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show shareDownload;
import '../../strategy/parts/record.dart' show RecordSection;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/give_remark.dart';
import '../closed_office.dart' show listOfActs;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../people/employee_screen.dart' show LinkOrWords;
import '../quality/quality_words.dart' show saidIn;
import '../quality/result_whole.dart';
import '../workforce_page.dart';
import 'work_quality.dart';
import 'work_words.dart';

class ResultScreen extends StatefulWidget {
  const ResultScreen(this.result, {super.key, required this.auth, required this.filters});

  final int result;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<ResultScreen> createState() => _ResultScreenState();
}

class _ResultScreenState extends State<ResultScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.results.item',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final work = OrdersRepository(office.desk);

      return [
        RecordSection(
          missing: workSay(Strings.of(context), 'result.notThere'),
          load: () => work.result(widget.result),
          builder: (context, result) => SaysItsActs(
            _foot,
            acts: [if (listOfActs(result).contains('file')) _file(context, work, result)],
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: _parts(context, work, AcademyRepository(office.desk), result),
            ),
          ),
        ),
      ];
    },
  );

  List<Widget> _parts(
    BuildContext context,
    OrdersRepository work,
    AcademyRepository academy,
    Json result,
  ) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => workSay(strings, 'result.$key', args);
    VoidCallback? tap(String? link) =>
        anywhere(context, link, auth: widget.auth, filters: widget.filters);

    return [
      SectionCard(
        title: isolated('${result['title'] ?? workSay(strings, 'pages.result')}'),
        subtitle: workSay(strings, 'results.number', {'n': countOf(context, result['number'])}),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 10,
          children: [
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: StateMark(StateOf.result, result['state'], why: result['why']),
            ),
            if (result['is_final'] != true) ProseText(t('draft')),
            if (result['is_of_a_former_aim'] == true) ProseText(t('former')),
            WhoLine(result['who'], size: 36, onTap: tap(Somebody.from(result['who'])?.to)),
            SinceWhen(on: result['at']),
          ],
        ),
      ),
      SectionCard(child: ResultInWhole(result, tap: tap)),
      if (rowsOf(result['opened']) case final opened when opened.isNotEmpty)
        SectionCard(
          title: t('opened'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final one in opened)
                FactRow(
                  t('sourceKind.${one['kind']}'),
                  child: LinkOrWords(
                    inLanguage(strings, one['title'], one['title_ar']) ??
                        t(one['to'] == null ? 'openedClosed' : 'open'),
                    onTap: tap(one['to'] as String?),
                    isQuiet: one['to'] == null,
                  ),
                ),
            ],
          ),
        ),
      GiveRemark(academy, order: idOf(result['order_id']), result: widget.result),
      WorkQuality(
        work,
        order: idOf(result['order_id']),
        result: widget.result,
        auth: widget.auth,
        filters: widget.filters,
      ),
      if (tap(result['to_order'] as String?) case final open?) LinkLine(t('toWork'), open),
      if (tap(result['to_review'] as String?) case final open?) LinkLine(t('review'), open),
      // Writing one asks for the right to keep knowledge, and not only for the page of lessons.
      if (widget.auth.user?.can('workforce.knowledge') ?? false)
        if (tap('/workforce/lessons?result=${widget.result}&of=${result['order_id']}')
            case final open?)
          LinkLine(strings('workforce.academy.lessons.fromResult'), open),
    ];
  }

  PageAct _file(BuildContext context, OrdersRepository work, Json result) {
    final strings = Strings.of(context);
    String t(String key) => workSay(strings, 'result.file.$key');
    final formats = [for (final one in listOf(result['formats'])) '$one'];
    final tables = rowsOf(result['tables']);

    return askAct(
      t('title'),
      title: t('title'),
      body: t('body'),
      action: t('make'),
      held: {'format': formats.firstOrNull},
      asks: () async =>
          (_) => [
            FormAsk.choice('format', t('format'), [
              for (final one in formats) (one, t('formats.$one'), null),
            ], required: true),
            if (tables.isNotEmpty)
              FormAsk.choice('table', t('what'), [
                for (final one in tables)
                  ('${one['id']}', saidIn(strings, one['title']) ?? '${one['id']}', null),
              ], hint: t('whole')),
          ],
      send: (answers) async {
        final format = '${answers['format']}';
        final way = await work.file(
          widget.result,
          format: format,
          table: answers['table'] as String?,
        );
        if (!context.mounted) return;
        await shareDownload(context, widget.auth, way, 'result-${widget.result}.$format');
      },
      done: t('saved'),
    );
  }
}
