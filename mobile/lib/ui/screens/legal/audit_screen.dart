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
import '../../../theme/app_theme.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/states.dart';
import 'account_roles_screen.dart';
import 'audit_check_screen.dart';
import 'audit_comparison_screen.dart';
import 'audit_pieces.dart';
import 'audit_year_screen.dart';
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
          ChoiceMenu<String>(
            // Another company can have other questions, and the menu keeps what it was first given.
            key: ValueKey(ofItsOwn),
            value: shown,
            label: strings('legal.audit.show'),
            choices: [for (final view in views) (view, strings('legal.audit.view.$view'))],
            onChanged: (view) {
              if (view != null) setState(() => _view = view);
            },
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
      return Padding(
        padding: const EdgeInsets.symmetric(vertical: 28),
        child: StateBlock(
          state: LoadState.empty,
          title: strings('legal.audit.noBooks'),
          body: strings('legal.audit.noBooksBody'),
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        if (companies.length > 1)
          ChoiceMenu<int>(
            value: books.companyId,
            label: strings('legal.audit.company'),
            choices: [
              for (final company in companies) (countOf(company['id']), '${company['name']}'),
            ],
            onChanged: (company) {
              if (company != null) books.filters.legal.chooseBooks(company);
            },
          ),
        if (closed > 0)
          Text(
            strings.plural('legal.audit.notOpen', closed),
            style: Theme.of(context).textTheme.bodySmall,
          ),
      ],
    );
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
    final formats = formatsOf(context);
    final data = mapOf(widget.answer['data']);
    final meta = mapOf(widget.answer['meta']);
    final last = mapOrNull(data['last_run']);
    final running = rowsOf(data['running']);
    final checks = rowsOf(data['checks']);
    final mayRun = widget.may['run'] == true;
    final urgent = countOf(data['urgent']);
    final fresh = countOf(data['new']);
    final explained = countOf(data['explained']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        for (final run in running)
          RunProgress.of(
            context,
            run,
            action: mayRun ? strings('legal.audit.stop') : null,
            onStop: busy ? null : () => _stop(run),
          ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
        AuditLead(
          label: strings('legal.audit.open'),
          count: countOf(data['open']),
          statement: last == null ? strings('legal.audit.never') : null,
          said: last == null
              ? strings('legal.audit.neverBody')
              : [
                  if (urgent > 0) strings.plural('legal.audit.urgent', urgent),
                  if (fresh > 0) strings.plural('legal.audit.fresh', fresh),
                ].join(' '),
          days: last == null ? null : formats.range('${last['from']}', '${last['to']}'),
          lines: [
            if (last != null) ...[
              strings('legal.audit.made', {
                'done': formats.count(Outcomes(checks).made),
                'total': formats.count(checks.length),
              }),
              if (explained > 0) strings.plural('legal.audit.explained', explained),
              strings('legal.audit.lookedAt', {'when': formats.dateTime('${last['finished_at']}')}),
            ],
          ],
          actions: [
            if (mayRun && !running.any((run) => run['span'] == 'recent'))
              AuditButton(
                strings('legal.audit.runNow'),
                primary: last == null,
                onPressed: busy ? null : _run,
              ),
            if (widget.may['export'] == true && last != null)
              AuditButton(strings('legal.audit.file.action'), onPressed: _save),
          ],
        ),
        const AuditStanding(),
        if (last != null)
          AuditOutcomes(
            checks: checks,
            withheld: rowsOf(data['withheld']),
            standing: true,
            onClassify: widget.may['classify'] == true
                ? () => nameAccounts(context, _books.auth, _books.filters, _books.companyId)
                : null,
            onOpen: (check) => openPage<void>(
              context,
              AuditCheckScreen(
                books: _books,
                check: '${check['check']}',
                onChanged: () => SectionedPage.refresh(this.context),
              ),
            ),
            about: AuditNote(
              title: strings('legal.audit.about'),
              children: paragraphs(context, [
                strings('legal.audit.aboutOpen'),
                strings('legal.audit.aboutNew'),
                wordsOf(strings, meta, 'not_an_audit_opinion'),
                wordsOf(strings, meta, 'source_is_read_only'),
              ]),
            ),
          ),
      ],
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
        ChoiceMenu<String>(
          value: _state,
          label: strings('legal.audit.file.which'),
          choices: [
            for (final state in ['open', 'explained', 'gone'])
              (state, strings('legal.audit.state.$state')),
          ],
          onChanged: (state) => setState(() => _state = state ?? _state),
        ),
        ChoiceMenu<String>(
          value: _format,
          label: strings('legal.audit.file.format'),
          choices: [
            for (final format in ['xlsx', 'csv', 'pdf'])
              (format, strings('legal.audit.file.$format')),
          ],
          onChanged: (format) => setState(() => _format = format ?? _format),
        ),
      ],
    );
  }
}
