/// Whether a company is resident in a country, owes tax there through its dealings, or pays a
/// supplier a treaty protects: what the approved rules indicate, and what an adviser concluded.
///
/// A rule that indicates nothing has not said that nothing is owed, so only a conclusion is an
/// answer.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart';
import 'paper_pieces.dart';
import 'presence_screen.dart';
import 'register_at_rest.dart';
import 'tax_pieces.dart';
import 'tax_standing_acts.dart';
import 'tax_standing_board.dart';
import 'tax_withholding_screen.dart';

class TaxStandingScreen extends StatelessWidget {
  const TaxStandingScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.taxRegistrations,
    page: 'legal.taxStanding',
    title: Strings.of(context)('legal.taxRegister.tabs.standing'),
    auth: auth,
    filters: filters,
    entity: true,
    hasSides: true,
    regions: (context, subject) {
      final desk = TaxDesk(auth, filters, subject);

      return [
        AsyncSection<Json>(
          rows: 5,
          panel: true,
          load: desk.api.registrations,
          builder: (context, answer) => _Standing(desk, answer),
        ),
      ];
    },
  );
}

class _Standing extends StatefulWidget {
  const _Standing(this.desk, this.answer);

  final TaxDesk desk;
  final Json answer;

  @override
  State<_Standing> createState() => _StandingState();
}

class _StandingState extends State<_Standing> {
  Object? _pressed;

  TaxDesk get desk => widget.desk;

  bool _isOpen(Json one) => mapOrNull(one['conclusion']) == null;

  /// The one that is read: what was pressed, and before that the first that somebody can take further. What was
  /// approved comes before what nobody has asked for, and what waits for somebody else after both.
  Json _read(List<Json> answers) {
    int turn(Json one) => switch (mapOrNull(one['approval'])?['status']) {
      _ when !_isOpen(one) => 3,
      null => 1,
      'pending' => 2,
      _ => 0,
    };

    return answers.where((one) => one['id'] == _pressed).firstOrNull ??
        answers.reduce((first, one) => turn(one) < turn(first) ? one : first);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final meta = mapOf(widget.answer['meta']);
    final acts = StandingActs(context, desk.auth, desk.entity);
    final answers = rowsOf(mapOf(widget.answer['data'])['determinations']);
    // Turned off, the register is read and takes no new question.
    final rests = restsFor(desk.subject.entity, LegalModule.taxRegistrations);
    final mayAsk = !rests && meta['may_ask'] == true;
    final mayConclude = !rests && meta['may_conclude'] == true;
    Future<void> done(Object what) => settled(context, what);

    if (answers.isEmpty) {
      return _nothing(acts, asOf: meta['as_of'], mayAsk: mayAsk, done: done);
    }

    final open = answers.where(_isOpen).length;
    final read = _read(answers);

    return Sides([
      ...gripped(
        context,
        above: (grip) => PartLead(
          title: strings('legal.taxRegister.standing.lead'),
          grip: grip,
          answer: Builder(
            builder: (context) => Text(
              open > 0
                  ? strings.plural('legal.taxRegister.standing.open', open)
                  : strings('legal.taxRegister.standing.done'),
              style: FigureSize.head.words(context),
            ),
          ),
          beneath: [
            StandingBoard(
              answers,
              chosen: read['id'],
              onChoose: (id) => setState(() => _pressed = id),
            ),
          ],
          foot: strings('legal.crossBorder.answer.asOf', {
            'on': formatsOf(context).date('${meta['as_of']}'),
          }),
        ),
        below: (grip) => _reading(read, acts, grip: grip, may: mayConclude, done: done),
      ),
      Aside(
        RulesAsked(
          read,
          asOf: meta['as_of'],
          act: mayAsk ? ActRow([acts.ask()], done: done) : null,
          foot: inLanguage(strings, meta['standing_note'], meta['standing_note_ar']),
        ),
      ),
    ]);
  }

  /// The answer that is read, whole, with what can be done about it. On the signal where this reader can take it
  /// further now.
  Widget _reading(
    Json one,
    StandingActs acts, {
    required Cuts? grip,
    required bool may,
    required Future<void> Function(Object) done,
  }) {
    final strings = Strings.of(context);
    final isWaiting = mapOrNull(one['approval'])?['status'] == 'pending';

    return Tile(
      key: ValueKey(one['id']),
      rank: may && _isOpen(one) && !isWaiting ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: AnswerHead(one)),
            AnswerSaid(one),
            AnswerWords(one),
            if (_isOpen(one))
              ApprovalStep(
                auth: desk.auth,
                filters: desk.filters,
                approval: mapOrNull(one['approval']),
                may: may,
                ask: acts.askConclusion(one, isMain: true),
                carryOut: acts.conclude(one),
                done: done,
              ),
            if (one['question'] == 'permanent_establishment' &&
                desk.desk.opens('corporate') &&
                desk.desk.opensWhole('corporate_file'))
              LeadsOn(
                strings('legal.taxRegister.standing.presence'),
                () =>
                    openAndReturn(context, PresenceScreen(auth: desk.auth, filters: desk.filters)),
              ),
            if (one['question'] == 'treaty_entitlement' && desk.auth.opens(LegalModule.otherTaxes))
              LeadsOn(
                strings('legal.taxRegister.standing.withholding'),
                () => openAndReturn(
                  context,
                  TaxWithholdingScreen(auth: desk.auth, filters: desk.filters),
                ),
              ),
          ],
        ),
      ),
    );
  }

  /// Before the first question: the two that can be asked, each a press, and the act that asks.
  Widget _nothing(
    StandingActs acts, {
    required Object? asOf,
    required bool mayAsk,
    required Future<void> Function(Object) done,
  }) {
    final strings = Strings.of(context);
    final why = strings('legal.taxRegister.standing.noneWhy');
    // None was asked up to this day: a day chosen in the past says nothing of what was asked since.
    final day = asOf == null
        ? null
        : '${strings('legal.shared.asOf')} ${formatsOf(context).date('$asOf')}';

    return Sides(
      gripped(
        context,
        above: (grip) => PartLead(
          title: strings('legal.taxRegister.standing.lead'),
          grip: grip,
          answer: Builder(
            builder: (context) => Text(
              strings('legal.taxRegister.standing.none'),
              style: FigureSize.head.words(context),
            ),
          ),
          beneath: [QuestionsToAsk(mayAsk ? acts : null, done: done)],
          foot: day == null ? (mayAsk ? null : why) : (mayAsk ? day : '$day\n$why'),
        ),
        below: !mayAsk
            ? null
            : (grip) => Tile(
                rank: Rank.signal,
                grip: grip,
                child: Builder(
                  builder: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      BesideGrip(grip, child: ProseText(why, style: context.type.bodyLarge)),
                      ActRow([acts.ask(isMain: true)], done: done),
                    ],
                  ),
                ),
              ),
      ),
    );
  }
}
