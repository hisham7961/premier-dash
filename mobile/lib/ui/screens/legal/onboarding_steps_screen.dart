/// Entering a company part by part. Each part is saved as it is written, so it can be left at any
/// moment and taken up by somebody else at the first part nobody went through.
///
/// Going through a part says that somebody did, and not that the record is whole: what it lacks is
/// named over it either way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show countOf;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../../theme/app_theme.dart';
import '../../kit/head.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'company_part_screen.dart';
import 'company_pieces.dart';
import 'company_words.dart' show lacking;
import 'entities_screen.dart';
import 'of_entity.dart';
import 'paper_pieces.dart';
import 'searched_list.dart' show bringIntoView;

/// The company as it is being entered. Nothing where nobody began to.
typedef _Read = ({Json? begun});

class OnboardingStepsScreen extends StatefulWidget {
  const OnboardingStepsScreen({super.key, required this.desk, this.step});

  final CompanyDesk desk;

  /// The server's name for the part it opens on. Without one it opens where it was left.
  final String? step;

  /// For a company of which only the number is at hand.
  static Widget of(AuthController auth, FiltersController filters, int entity, {String? step}) =>
      Builder(
        builder: (context) => OfEntity(
          auth: auth,
          filters: filters,
          entityId: entity,
          title: Strings.of(context)('legal.onboarding.title'),
          page: (row) => OnboardingStepsScreen(
            desk: CompanyDesk(
              auth: auth,
              filters: filters,
              company: row,
              companies: rowsOf(filters.legal.directoryFor(filters.companyIds)?['data']),
            ),
            step: step,
          ),
        ),
      );

  @override
  State<OnboardingStepsScreen> createState() => _OnboardingStepsState();
}

class _OnboardingStepsState extends State<OnboardingStepsScreen> {
  final _section = GlobalKey<AsyncSectionState<_Read>>();
  final _top = GlobalKey();

  late String? _at = widget.step;
  Json? _begun;

  /// What an act answered with, which is the whole of it once more.
  Json? _answered;

  CompanyDesk get _desk => widget.desk;

  Future<_Read> _ask() async {
    final begun = _answered ?? await _asEntered();
    _answered = null;
    if (mounted) {
      setState(() {
        _begun = begun;
        _at = begun == null ? null : '${_stepOf(begun)['key']}';
      });
    }

    return (begun: begun);
  }

  Future<Json?> _asEntered() async {
    try {
      return await _desk.record.entering();
    } on ApiException catch (cause) {
      if (cause.status == 404) return null;
      rethrow;
    }
  }

  /// The part being read, or where it is taken up: the first one nobody went through, else the last.
  Json _stepOf(Json begun) {
    final steps = rowsOf(begun['steps']);
    Json? called(Object? key) => steps.where((step) => step['key'] == key).firstOrNull;

    return called(_at) ?? called(mapOf(begun['next'])['key']) ?? steps.last;
  }

  void _go(String step) {
    setState(() => _at = step);
    // The next part is read from its beginning.
    bringIntoView(_top);
  }

  Future<void> _take(Object answer) async {
    final begun = answer as Json;
    if (begun['finished_at'] != null && _begun?['finished_at'] == null) return _leave();

    _answered = begun;
    final next = mapOf(begun['next'])['key'];
    if (next != null && next != _at) _go('$next');
    await _section.currentState?.refresh();
  }

  /// The company is entered, and its own page takes the place of this one.
  void _leave() {
    final (auth, filters) = (_desk.auth, _desk.filters);
    sayDone(context, Strings.of(context)('legal.onboarding.finished'));
    filters.legal
      ..forgetDirectory()
      ..chooseEntity(_desk.id);
    Navigator.of(context).pushReplacement(
      MaterialPageRoute<void>(
        builder: (context) => OfEntity(
          auth: auth,
          filters: filters,
          entityId: _desk.id,
          title: Strings.of(context)('legal.entities.title'),
          page: (_) => EntitiesScreen(auth: auth, filters: filters),
        ),
      ),
    );
  }

  // ─── What may be said of the part ───

  List<RecordAct?> _acts(Json begun) {
    final strings = Strings.of(context);
    String t(String key) => strings('legal.onboarding.$key');

    final steps = rowsOf(begun['steps']);
    final step = _stepOf(begun);
    final after = steps.skipWhile((one) => one['key'] != step['key']).skip(1).firstOrNull;
    final (isDone, isOpen) = (step['state'] == 'done', step['state'] == 'open');
    Future<Json> say(String state, [Json said = const {}]) =>
        _desk.record.sayOfPart('${step['key']}', state, note: said['note'] as String?);

    return [
      if (!isDone)
        RecordAct.asking(
          t('done'),
          () => FormSheet(
            title: t('done'),
            // What it still lacks is said once more to whoever says it is finished.
            body: t(rowsOf(step['lacks']).isEmpty ? 'doneWhole' : 'doneLacking'),
            action: t('done'),
            send: (_) => say('done'),
          ),
          primary: true,
        ),
      if (begun['finished_at'] == null && steps.every((one) => one['state'] != 'open'))
        RecordAct.asking(
          t('finish'),
          () => FormSheet(
            title: t('finish'),
            body: t('finishBody'),
            action: t('finish'),
            send: (_) => _desk.record.finishEntering(),
          ),
          primary: isDone,
        ),
      if (isOpen)
        RecordAct.asking(
          t('later'),
          () => FormSheet(
            title: t('later'),
            body: t('laterBody'),
            action: t('later'),
            asks: (_) => [FormAsk.words('note', t('laterWhy'), required: true)],
            held: {'note': ?step['note']},
            send: (said) => say('later', said),
          ),
          quiet: true,
        )
      else if (after != null)
        RecordAct(t('nextPart'), () async {
          _go('${after['key']}');

          return null;
        }),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('legal.onboarding.title'))),
      bottomNavigationBar: switch (_begun) {
        final begun? when _desk.mayWrite => ReachBar(child: ActRow(_acts(begun), done: _take)),
        _ => null,
      },
      body: SectionedPage(
        child: AsyncSection<_Read>(
          key: _section,
          load: _ask,
          rows: 6,
          builder: (context, read) => switch (read.begun) {
            final begun? => _part(context, begun),
            null => Padding(
              padding: const EdgeInsets.symmetric(vertical: 28),
              child: StateBlock(
                state: LoadState.empty,
                title: strings('legal.onboarding.notHere'),
                body: strings('legal.onboarding.notHereBody'),
              ),
            ),
          },
        ),
      ),
    );
  }

  Widget _part(BuildContext context, Json begun) {
    final strings = Strings.of(context);
    final step = _stepOf(begun);
    final part = '${step['key']}';
    final lacks = lacking(strings, rowsOf(step['lacks']));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RecordHead(
          key: _top,
          title: legalEntityName(strings, mapOf(begun['entity'])),
          lines: [if (begun['finished_at'] == null) strings('legal.onboarding.stepsBody')],
        ),
        _Parts(begun, step, onChosen: _go),
        if (lacks.isNotEmpty)
          SectionCard(title: strings('legal.onboarding.lacks'), child: LackLines(lacks)),
        AsyncSection<PartRead>(
          key: ValueKey(part),
          load: () => readPart(_desk, part),
          rows: 4,
          builder: (context, read) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: PartRecords(
              context,
              desk: _desk,
              part: part,
              section: step,
              read: read,
              isEntered: false,
              onWritten: () => SectionedPage.refresh(context),
            ).panels(),
          ),
        ),
      ],
    );
  }
}

/// Which part is being read, how it stands, and how many of them somebody went through.
class _Parts extends StatelessWidget {
  const _Parts(this.begun, this.step, {required this.onChosen});

  final Json begun;
  final Json step;
  final ValueChanged<String> onChosen;

  String _stands(BuildContext context, Json step) {
    final strings = Strings.of(context);
    if (step['state'] != 'later') return strings('legal.onboarding.state.${step['state']}');
    if (step['note_masked'] == true) return strings('legal.record.noteWithheld');

    return strings('legal.onboarding.putOff', {
      'on': formatsOf(context).date('${step['at']}'),
      'why': named(step['note']),
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final (gone, all) = (countOf(begun['gone_through']), countOf(begun['parts']));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ChoiceField(
          label: strings('legal.onboarding.parts'),
          value: '${step['key']}',
          hint: _stands(context, step),
          choices: [
            for (final (index, one) in rowsOf(begun['steps']).indexed)
              (
                '${one['key']}',
                '${formats.count(index + 1)}. ${nameOf(strings, one) ?? ''}',
                strings('legal.onboarding.state.${one['state']}'),
              ),
          ],
          required: true,
          onChanged: (key) => onChosen(key!),
        ),
        const SizedBox(height: 14),
        ProgressBar(percent: all == 0 ? 0 : 100 * gone / all, height: 6),
        const SizedBox(height: 6),
        ProseText(
          strings('legal.onboarding.gone', {'n': formats.count(gone), 'all': formats.count(all)}),
          style: Theme.of(context).textTheme.bodySmall,
        ),
      ],
    );
  }
}
