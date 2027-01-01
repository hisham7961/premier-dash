/// One result: its leading figure and what it says, whether it counts, and what is not known; then what each skill gave,
/// with its tables, notices and sources behind their count, and who looked at it. As a file it is made again with the
/// rights of whoever asks and in their language.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/act_sheet.dart';
import '../../legal/paper_pieces.dart' show shareDownload;
import '../../strategy/parts/record.dart' show RecordSection;
import '../academy/give_remark.dart';
import '../closed_office.dart' show listOfActs;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../quality/quality_words.dart' show saidIn;
import '../workforce_page.dart';
import 'result_parts.dart';
import 'result_says.dart';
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
    hasSides: true,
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
            // The page is there to be read: taking it along is no call to do so.
            isQuiet: true,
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
    final figures = figuresIn(result);
    final leading = figures.known.firstOrNull;
    final untold = untoldIn(strings, result, figures.unknown);
    final parts = partsIn(strings, result, figures.known, leading, t('figures'));
    final isWide = MediaQuery.sizeOf(context).width >= Sides.window;

    Widget lead([Cuts? grip]) => ResultOpens(
      result,
      leading: leading,
      lines: linesIn(strings, result, figures.known),
      tap: tap,
      grip: grip,
    );
    Widget counts([Cuts? grip]) => ResultCounts(
      result,
      grip: grip,
      review: tap(result['to_review'] as String?),
      work: tap(result['to_order'] as String?),
      // Writing one asks for the right to keep knowledge, and not only for the page of lessons.
      lesson: widget.auth.user?.can('workforce.knowledge') ?? false
          ? tap('/workforce/lessons?result=${widget.result}&of=${result['order_id']}')
          : null,
    );

    return [
      Sides([
        if (!isWide && Gripping.isFor(context))
          Gripping(above: lead, below: counts)
        else ...[
          lead(),
          Aside(counts()),
        ],
        if (ResultSpeaks.has(result)) ResultSpeaks(result),
        if (untold.isNotEmpty) Aside(ResultUntold(untold)),
        for (final part in parts)
          ResultPart(part.name, part.figures, part.tables, result: result, tap: tap),
        if (rowsOf(result['figures']).isEmpty && rowsOf(result['tables']).isEmpty)
          QuietLine(t('noFigures')),
        Aside(ResultFolds(result)),
        if (rowsOf(result['opened']) case final opened when opened.isNotEmpty)
          Aside(
            RowPanel(
              title: t('opened'),
              children: [
                for (final one in opened)
                  EntryRow(
                    name:
                        inLanguage(strings, one['title'], one['title_ar']) ??
                        t(one['to'] == null ? 'openedClosed' : 'open'),
                    about: strings.or(
                      'workforce.work.result.sourceKind.${one['kind']}',
                      t('sourceKind.other'),
                    ),
                    goesOn: tap(one['to'] as String?) != null,
                    onTap: tap(one['to'] as String?),
                  ),
              ],
            ),
          ),
        Aside(GiveRemark(academy, order: idOf(result['order_id']), result: widget.result)),
        WorkQuality(
          work,
          order: idOf(result['order_id']),
          result: widget.result,
          auth: widget.auth,
          filters: widget.filters,
        ),
      ]),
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
