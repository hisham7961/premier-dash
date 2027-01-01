/// The continuous audit of the books a legal entity answers for, and the law of its past periods.
///
/// Three questions, one at a time: what is open in the books now, what the same checks say about
/// every year before, and what each past period should have come to in tax, or had to be filed,
/// renewed or registered, under the rules in force then. A company that is not on Odoo has its own
/// books checked over any days, so there the first is the second.
library;

import 'package:material_ui/material_ui.dart';
import 'package:share_plus/share_plus.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/audit.dart';
import '../../../models/json.dart';
import '../../../state/app_state.dart';
import '../../../state/legal_scope.dart' show isNotOnOdoo;
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'account_roles_screen.dart';
import 'area_pieces.dart' show gripped;
import 'audit_check_screen.dart';
import 'audit_comparison_screen.dart';
import 'audit_pieces.dart';
import 'audit_year_screen.dart';
import 'choosing.dart' show chooseOne;
import 'company_pieces.dart' show CompanyDesk;
import 'legal_modules.dart';
import 'legal_page.dart';
import 'own_books.dart';
import 'tax_pieces.dart' show TaxDesk;
import 'tax_registrations_screen.dart' show companyFilePart;

const _views = ['now', 'years', 'periods'];

class AuditScreen extends StatefulWidget {
  const AuditScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<AuditScreen> createState() => _AuditScreenState();
}

class _AuditScreenState extends State<AuditScreen> {
  String _view = _views.first;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return LegalPage(
      module: LegalModule.audit,
      title: strings('legal.audit.title'),
      auth: widget.auth,
      filters: widget.filters,
      entity: true,
      hasSides: true,
      regions: (context, subject) {
        final books = AuditBooks(
          auth: widget.auth,
          filters: widget.filters,
          entityId: subject.entityId,
          companyId: widget.filters.legal.booksCompanyIn(subject.entity),
        );
        final ofItsOwn = isNotOnOdoo(subject.entity);
        final views = [
          for (final view in _views)
            if (!ofItsOwn || view != 'years') view,
        ];
        final shown = views.contains(_view) ? _view : views.first;

        return [
          Semantics(
            container: true,
            label: strings('legal.audit.show'),
            child: Segments<String>(
              isWide: true,
              choices: [for (final view in views) (view, strings('legal.audit.view.$view'))],
              chosen: shown,
              onChoose: (view) => setState(() => _view = view),
            ),
          ),
          if (shown == 'periods')
            AsyncSection<Map<String, dynamic>>(
              key: const ValueKey('periods'),
              panel: true,
              load: books.calls.comparisons,
              builder: (context, answer) => AuditComparisons(books: books, answer: answer),
            )
          else if (ofItsOwn)
            OwnChecks(
              CompanyDesk.of(widget.auth, widget.filters, subject),
              onBooks: () => openPage<void>(
                context,
                companyFilePart(context, TaxDesk(widget.auth, widget.filters, subject), 'money'),
              ),
            )
          else
            AsyncSection<Map<String, dynamic>>(
              // What is open and the years before are read from one answer.
              key: ValueKey(books.companyId),
              rows: 5,
              panel: true,
              load: () => books.calls.books(companyId: books.companyId),
              builder: (context, answer) => _Books(books: books, view: shown, answer: answer),
            ),
        ];
      },
    );
  }
}

/// The books of one company the entity answers for: what is open in them now, or year by year.
class _Books extends StatelessWidget {
  const _Books({required this.books, required this.view, required this.answer});

  final AuditBooks books;
  final String view;
  final Map<String, dynamic> answer;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(answer['data']);
    final may = mapOf(mapOf(answer['meta'])['may']);
    final company = mapOrNull(data['company']);

    if (company == null) {
      return Tile(
        rank: Rank.lead,
        child: Blank(
          title: strings('legal.audit.noBooks'),
          body: strings('legal.audit.noBooksBody'),
          sign: Signs.paper,
        ),
      );
    }

    final these = books.of(countOf(company['id']));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (_Whose.tells(data)) _Whose(books: these, answer: data),
        if (view == 'years')
          AsyncSection<Map<String, dynamic>>(
            rows: 5,
            panel: true,
            load: () => these.calls.lookedBack(companyId: these.companyId!),
            builder: (context, history) =>
                AuditYears(books: these, history: history, mayRun: may['run'] == true),
          )
        else
          Following(
            going: listOf(data['running']).isNotEmpty,
            child: _Now(books: these, answer: answer, may: may),
          ),
      ],
    );
  }
}

/// Whose books are being read, where the entity answers for more than one company.
class _Whose extends StatelessWidget {
  const _Whose({required this.books, required this.answer});

  final AuditBooks books;
  final Map<String, dynamic> answer;

  /// Not where there is only one: the frame has already named it.
  static bool tells(Map<String, dynamic> answer) =>
      listOf(answer['companies']).length > 1 || countOf(answer['companies_not_open']) > 0;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final companies = rowsOf(answer['companies']);
    final closed = countOf(answer['companies_not_open']);

    final notes = [if (closed > 0) strings.plural('legal.audit.notOpen', closed)];
    Future<void> choose() async {
      final chosen = await chooseOne(
        context,
        title: strings('legal.audit.company'),
        chosen: '${books.companyId}',
        choices: [
          for (final company in companies) ('${company['id']}', '${company['name']}', null),
        ],
      );
      if (chosen != null) books.filters.legal.chooseBooks(int.parse(chosen.$1));
    }

    return ScopeLine([
      if (companies.length > 1)
        ScopePick(
          label: strings('legal.audit.company'),
          value:
              '${companies.where((one) => countOf(one['id']) == books.companyId).firstOrNull?['name'] ?? strings('legal.audit.company')}',
          onTap: choose,
        ),
    ], notes: notes);
  }
}

/// What stands open in one company's books after the last run of the checks.
class _Now extends StatefulWidget {
  const _Now({required this.books, required this.answer, required this.may});

  final AuditBooks books;
  final Map<String, dynamic> answer;
  final Map<String, dynamic> may;

  @override
  State<_Now> createState() => _NowState();
}

class _NowState extends State<_Now> with Acts {
  AuditBooks get _books => widget.books;

  Future<void> _run() async {
    final started = await act(
      () => _books.calls.startRun(companyId: _books.companyId!, span: 'recent'),
    );
    if (started && mounted) await SectionedPage.refresh(context);
  }

  Future<void> _stop(AuditRow run) async {
    if (!await act(() => _books.calls.stopRun(countOf(run['id']))) || !mounted) return;

    sayDone(context, Strings.of(context)('legal.audit.stopped'));
    await SectionedPage.refresh(context);
  }

  Future<void> _save() async {
    if (await showAct(context, _FileSheet(books: _books)) && mounted) {
      sayDone(context, Strings.of(context)('legal.audit.file.done'));
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final data = mapOf(widget.answer['data']);
    final meta = mapOf(widget.answer['meta']);
    final last = mapOrNull(data['last_run']);
    final running = rowsOf(data['running']);
    final checks = rowsOf(data['checks']);
    final mayRun = widget.may['run'] == true;
    final gravest = AuditOutcomes.gravest(checks, standing: true);
    final runs = [
      for (final run in running)
        RunProgress.of(
          context,
          run,
          action: mayRun ? strings('legal.audit.stop') : null,
          onStop: busy ? null : () => _stop(run),
        ),
      if (refusals.isNotEmpty) RefusalNote(refusals),
    ];
    final mayStart = mayRun && !running.any((run) => run['span'] == 'recent');

    if (last == null) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Tile(
            rank: Rank.lead,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.four,
                children: [
                  Blank(
                    title: strings('legal.audit.never'),
                    body: strings('legal.audit.neverBody'),
                    sign: Signs.paper,
                    act: mayStart
                        ? Act(
                            strings('legal.audit.runNow'),
                            kind: ActKind.main,
                            onPressed: busy ? null : _run,
                          )
                        : null,
                  ),
                  const AuditStanding(),
                ],
              ),
            ),
          ),
          ...runs,
        ],
      );
    }

    void open(AuditRow check) => openPage<void>(
      context,
      AuditCheckScreen(
        books: _books,
        check: '${check['check']}',
        onChanged: () => SectionedPage.refresh(this.context),
      ),
    );

    final lastRun = _LastRun(
      last,
      explained: countOf(data['explained']),
      acts: [
        if (mayStart) Act(strings('legal.audit.runNow'), onPressed: busy ? null : _run),
        if (widget.may['export'] == true)
          Act(strings('legal.audit.file.action'), kind: ActKind.plain, onPressed: _save),
      ],
    );
    // One run under what should not wait is as high as the lead beside them: the last run then opens what follows.
    final isFull = gravest != null && runs.length == 1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        ...gripped(
          context,
          above: (grip) => _Open(data: data, checks: checks, grip: grip),
          // What should not wait is a block of its own; where nothing presses, the gravest there is grips instead.
          below: gravest == null
              ? null
              : (grip) => FoundChecks(
                  AuditOutcomes.ofGravity(checks, gravest, standing: true),
                  title: gravest == 'urgent'
                      ? strings.plural('legal.audit.urgent', countOf(data['urgent']))
                      : strings('legal.audit.severity.$gravest'),
                  hue: AuditOutcomes.hueOf(gravest),
                  isBlock: gravest == 'urgent',
                  standing: true,
                  most: AuditOutcomes.mostOf(checks, standing: true),
                  grip: grip,
                  onOpen: open,
                ),
          beneath: [
            // What is being looked at now stands before what was looked at last.
            ...runs,
            if (!isFull) lastRun,
          ],
        ),
        AuditOutcomes(
          checks: checks,
          withheld: rowsOf(data['withheld']),
          standing: true,
          leads: gravest,
          before: isFull ? lastRun : null,
          onClassify: widget.may['classify'] == true
              ? () => nameAccounts(context, _books.auth, _books.filters, _books.companyId)
              : null,
          onOpen: open,
          about: (
            strings('legal.audit.about'),
            [
              strings('legal.audit.aboutOpen'),
              strings('legal.audit.aboutNew'),
              wordsOf(strings, meta, 'not_an_audit_opinion'),
              wordsOf(strings, meta, 'source_is_read_only'),
            ],
          ),
        ),
      ],
    );
  }
}

/// How many findings stand open, how many of them are new, and every check of the run as a column of what it found.
class _Open extends StatelessWidget {
  const _Open({required this.data, required this.checks, this.grip});

  final Map<String, dynamic> data;
  final List<AuditRow> checks;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final fresh = countOf(data['new']);
    final made = strings('legal.audit.made', {
      'done': formats.count(Outcomes(checks).made),
      'total': formats.count(checks.length),
    });

    return Tile(
      title: strings('legal.audit.open'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Text(formats.count(countOf(data['open'])), style: FigureSize.lead.style(context)),
            CheckSkyline(
              columnsOf(
                strings,
                formats,
                checks,
                (check) => AuditOutcomes.countIn(check, standing: true),
              ),
              says: made,
              names: checkNames(strings),
              atRest: ProseText(made, style: context.type.labelLarge),
            ),
            if (grip != null || fresh > 0)
              AboveGrip(
                grip,
                child: fresh == 0
                    ? null
                    : ProseText(
                        strings.plural('legal.audit.fresh', fresh),
                        style: context.type.bodyMedium,
                      ),
              ),
          ],
        ),
      ),
    );
  }
}

/// Over which days the checks were made and when, what they are worth, and the two things done with them.
class _LastRun extends StatelessWidget {
  const _LastRun(this.run, {required this.explained, required this.acts});

  final Map<String, dynamic> run;
  final int explained;
  final List<Widget> acts;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);

    return Tile(
      title: strings('legal.audit.check.last'),
      about: isolated(formats.range('${run['from']}', '${run['to']}') ?? ''),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          ProseText(
            strings('legal.audit.lookedAt', {'when': formats.dateTime('${run['finished_at']}')}),
            style: context.type.bodyMedium,
          ),
          if (explained > 0)
            ProseText(
              strings.plural('legal.audit.explained', explained),
              style: context.type.bodyMedium,
            ),
          const AuditStanding(),
          if (acts.isNotEmpty) Wrap(spacing: Space.two, runSpacing: Space.two, children: acts),
        ],
      ),
    );
  }
}

/// One company's findings as a file, made by the server and handed to whatever the handset shares
/// with.
class _FileSheet extends StatefulWidget {
  const _FileSheet({required this.books});

  final AuditBooks books;

  @override
  State<_FileSheet> createState() => _FileSheetState();
}

class _FileSheetState extends State<_FileSheet> with Acts {
  String _state = 'open';
  String _format = 'xlsx';

  @override
  List<String> explain(ApiException cause) => cause.code == 'pdf_unavailable'
      ? [Strings.of(context)('legal.audit.file.noPdf')]
      : super.explain(cause);

  Future<void> _save() async {
    final box = context.findRenderObject() as RenderBox?;
    final from = box == null ? null : box.localToGlobal(Offset.zero) & box.size;
    final name = 'audit-findings.$_format';

    final saved = await act(() async {
      final made = await widget.books.calls.makeFile(
        companyId: widget.books.companyId!,
        format: _format,
        state: _state,
      );
      final token = Uri.parse('${mapOf(made['data'])['download_url']}').pathSegments.lastOrNull;
      final file = await widget.books.auth.downloads.fetch(
        '/exports/download/$token',
        filename: name,
      );

      await SharePlus.instance.share(
        ShareParams(
          files: [XFile(file.path)],
          fileNameOverrides: [name],
          sharePositionOrigin: from,
        ),
      );
    });

    if (saved && mounted) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ActSheet(
      title: strings('legal.audit.file.title'),
      body: strings('legal.audit.file.body'),
      action: strings('legal.audit.file.action'),
      busy: busy,
      refusals: refusals,
      onDone: _save,
      children: [
        NamedField(
          strings('legal.audit.file.which'),
          isAsked: false,
          child: Segments<String>(
            isWide: true,
            choices: [
              for (final state in ['open', 'explained', 'gone'])
                (state, strings('legal.audit.state.$state')),
            ],
            chosen: _state,
            onChoose: (state) => setState(() => _state = state),
          ),
        ),
        NamedField(
          strings('legal.audit.file.format'),
          isAsked: false,
          child: Segments<String>(
            isWide: true,
            choices: [
              for (final format in ['xlsx', 'csv', 'pdf'])
                (format, strings('legal.audit.file.$format')),
            ],
            chosen: _format,
            onChoose: (format) => setState(() => _format = format),
          ),
        ),
      ],
    );
  }
}
