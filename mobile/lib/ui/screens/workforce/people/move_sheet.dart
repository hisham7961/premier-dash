/// What a move of an employee would change, read before it is done: what stands in its way, who goes on with its work,
/// what it changes from and to, and then the button. Nothing is worked out here. Every time the office or
/// whoever takes over is chosen the server is asked again.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show ApiException;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/choice_menu.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/form_asks.dart' show Choice;
import '../parts/asking.dart' show PutAway, QuietLine, doneOrReadAgain;
import 'hand_over.dart' show numberIn;
import 'staff_words.dart';

/// What was chosen on the sheet.
typedef MoveChoice = ({int? office, int? successor, String? reason});

/// What an employee that goes away leaves behind: how much of it is in its hands, how much it has to review,
/// how much stands open with it in all, and whether it manages, reviews or leads anybody.
typedef LeftBehind = ({int inHand, int toReview, int open, bool stands});

class MoveSheet extends StatefulWidget {
  const MoveSheet({
    super.key,
    required this.page,
    required this.title,
    required this.action,
    required this.ask,
    required this.send,
    this.body,
    this.isDanger = false,
    this.offices,
    this.successors,
    this.leaves,
    this.handOver,
    this.needsAReason = false,
    this.head,
    this.takesOver,
    this.typed = const {},
  });

  /// The page the employee stands on, which is read again where the server refuses.
  final BuildContext page;
  final String title;
  final String? body;
  final String action;
  final bool isDanger;

  /// `{problems, details, open_orders, changes, needs}`.
  final Future<Json> Function(int? office, int? successor) ask;
  final Future<void> Function(MoveChoice chosen) send;

  /// The offices it can go to. Null for a move within its own.
  final List<(String, String, String?)>? offices;

  /// Who could take over: the employees for what it leads, manages and reviews, and they and the people for its
  /// work. Null where nothing is left behind.
  final Future<({List<Choice> employees, List<Choice> people})> Function()? successors;
  final LeftBehind? leaves;

  /// Gives its work on before it goes, and answers what stayed and why.
  final Future<List<String>> Function({String? to, String? reviews, required String done})?
  handOver;

  /// A reason is asked for whatever the server says of it.
  final bool needsAReason;

  /// What stands beside the questions where an advice opened them, and whoever it names to take over. Both may be
  /// chosen otherwise.
  final Widget? head;
  final String? takesOver;

  /// What was put in before the employee turned out to have changed.
  final Json typed;

  @override
  State<MoveSheet> createState() => _MoveSheetState();
}

class _MoveSheetState extends State<MoveSheet> with Acts {
  late int? _office = widget.typed['office'] as int?;

  /// `d13`, whoever leads, manages and reviews in its place.
  late String? _heir = widget.typed['heir'] as String? ?? widget.takesOver;

  /// `d13` or `u7`, whoever has its work from then on.
  late String? _worker = widget.typed['worker'] as String? ?? widget.takesOver;
  late String _done = widget.typed['done'] as String? ?? '';
  late String _reason = widget.typed['reason'] as String? ?? '';
  Json? _told;

  /// The last answer, which stays in sight while the server is asked again with somebody else.
  Json? _before;
  late ({List<Choice> employees, List<Choice> people})? _others =
      widget.typed['others'] as ({List<Choice> employees, List<Choice> people})?;

  Json get _typed => {
    'office': ?_office,
    'heir': ?_heir,
    'worker': ?_worker,
    'others': ?_others,
    'done': _done,
    'reason': _reason,
  };

  @override
  void initState() {
    super.initState();
    if (widget.takesOver == null || widget.successors == null) return;
    // Their names, for whoever is filled in already.
    act(() async {
      final others = await widget.successors!();
      if (mounted) setState(() => _others = others);
    });
  }

  /// The employee named for it, or the one its work goes to.
  int? get _successor => numberIn(_heir ?? _worker, 'd');

  bool get _isAsked => widget.offices == null || _office != null;

  Future<Json> _ask() async {
    final asked = (_office, _successor);
    final told = await widget.ask(_office, _successor);
    if (mounted && asked == (_office, _successor)) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) setState(() => _before = _told = told);
      });
    }

    return told;
  }

  List<Choice> get _workers => [...?_others?.employees, ...?_others?.people];

  Future<void> _choose({required bool isWork}) => act(() async {
    final others = _others ??= await widget.successors!();
    if (!mounted) return;
    final strings = Strings.of(context);
    final choices = isWork ? _workers : others.employees;
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('workforce.parts.move.field.${isWork ? 'successor' : 'heir'}'),
      note: choices.isEmpty
          ? peopleSay(strings, 'move.noSuccessor')
          : strings('workforce.parts.move.${isWork ? 'successorHint' : 'heirHint'}'),
      value: (isWork ? _worker : _heir) ?? '',
      choices: [('', peopleSay(strings, 'move.nobodyTakesOver'), null), ...choices],
    );
    if (chosen == null || !mounted) return;
    final before = _successor;
    setState(() {
      final who = chosen.isEmpty ? null : chosen;
      isWork ? _worker = who : _heir = who;
      // What it would change is asked again only where the server is asked with somebody else.
      if (_successor != before) _told = null;
    });
  });

  Future<void> _chooseOffice() async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: peopleSay(Strings.of(context), 'move.office'),
      value: _office == null ? null : '$_office',
      choices: widget.offices!,
    );
    if (chosen == null || !mounted) return;
    setState(() {
      _office = int.tryParse(chosen);
      _before = _told = null;
    });
  }

  Future<void> _send() async {
    final strings = Strings.of(context);
    String field(String key) => strings('workforce.parts.move.field.$key');
    final (reason, done) = (_reason.trim(), _done.trim());
    final leaves = widget.leaves;
    final missing = [
      if ((leaves?.inHand ?? 0) > 0 && _worker == null) field('successor'),
      if ((leaves?.toReview ?? 0) > 0 && _successor == null) field('heir'),
      if ((leaves?.open ?? 0) > 0 && done.isEmpty) field('done'),
    ];
    if (missing.isNotEmpty) {
      setState(
        () => refusals = [
          strings('legal.form.needed', {'fields': missing.join(strings.isArabic ? '، ' : ', ')}),
        ],
      );

      return;
    }
    if (_asksWhy && reason.isEmpty) {
      setState(() => refusals = [strings('workforce.parts.stop.reasonMissing')]);

      return;
    }
    var stayed = const <String>[];
    PutAway? away;
    final isDone = await act(
      () => doneOrReadAgain(widget.page, () async {
        if ((leaves?.open ?? 0) > 0) {
          stayed = await widget.handOver!(to: _worker, reviews: _heir ?? _worker, done: done);
          // It keeps its place as long as something stays with it.
          if (stayed.isNotEmpty) return;
        }
        try {
          await widget.send((
            office: _office,
            successor: _successor,
            reason: reason.isEmpty ? null : reason,
          ));
        } on ApiException catch (cause) {
          if (cause.status != 409) rethrow;
          away = PutAway(cause, _typed);
        }
      }),
    );
    if (!mounted) return;
    if (stayed.isNotEmpty) return setState(() => refusals = stayed);
    if (isDone) Navigator.of(context).pop(away ?? true);
  }

  bool get _asksWhy => widget.needsAReason || mapOf(_told?['needs'])['reason'] == true;

  static String? _called(List<Choice> choices, Object? id) =>
      choices.where((one) => one.$1 == '$id').firstOrNull?.$2;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => peopleSay(strings, 'move.$key');
    final told = _told;
    // Its work goes to somebody first, so it no longer stands in the way once they are named.
    bool stops(Object? code) => !(_worker != null && code == 'work_is_in_hand');
    final problems = [
      for (final line in rowsOf(told?['details']))
        if (stops(line['code'])) ?inLanguage(strings, line['en'], line['ar']),
    ];
    final needs = mapOf(told?['needs']);
    final isInTheWay = listOf(told?['problems']).any(stops);
    final leaves = widget.leaves;
    final needsAnHeir =
        leaves != null &&
        (leaves.stands ||
            leaves.toReview > 0 ||
            _heir != null ||
            listOf(told?['problems']).contains('somebody_has_to_review_in_its_place'));

    return ActSheet(
      title: widget.title,
      body: widget.body,
      action: widget.action,
      danger: widget.isDanger,
      busy: busy,
      refusals: refusals,
      onDone: told == null || isInTheWay || needs['held'] == false ? null : _send,
      children: [
        ?widget.head,
        if (widget.offices case final offices?)
          ChooserRow(
            label: t('office'),
            value: _called(offices, _office) ?? t('chooseOffice'),
            empty: _office == null,
            onTap: _chooseOffice,
          ),
        if (_isAsked)
          AsyncSection<Json>(
            key: ValueKey('$_office,$_successor'),
            load: _ask,
            rows: 3,
            builder: (context, told) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 12,
              children: [
                if (problems.isNotEmpty)
                  NoteBox(tone: Urgency.warning, title: t('inTheWay'), lines: problems),
                if (idOf(told['open_orders'] ?? 0) case final many when many > 0)
                  ProseText(strings.plural('workforce.phone.people.move.inHand', many)),
              ],
            ),
          ),
        if (_isAsked && (leaves?.inHand ?? 0) > 0)
          ChooserRow(
            label: strings('workforce.parts.move.field.successor'),
            value: _called(_workers, _worker) ?? t('nobodyTakesOver'),
            empty: _worker == null,
            onTap: busy ? null : () => _choose(isWork: true),
          ),
        if (_isAsked && needsAnHeir)
          ChooserRow(
            label: strings('workforce.parts.move.field.heir'),
            value: _called(_others?.employees ?? const [], _heir) ?? t('nobodyTakesOver'),
            empty: _heir == null,
            onTap: busy ? null : () => _choose(isWork: false),
          ),
        if (_isAsked && (leaves?.open ?? 0) > 0)
          WordsField(
            label: strings('workforce.parts.move.field.done'),
            hint: strings('workforce.parts.move.doneHint'),
            lines: 3,
            value: _done,
            onChanged: (words) => _done = words,
          ),
        // What follows from it, once it is settled who goes on with its work.
        if (_before case final known?) ...[
          if (rowsOf(known['changes']).isNotEmpty)
            Text(t('changes'), style: Theme.of(context).textTheme.titleMedium),
          ChangesList(known['changes']),
          if (mapOf(known['needs'])['approval'] == true) QuietLine(t('approval')),
          if (mapOf(known['needs'])['held'] == false) QuietLine(t('notHeld')),
          WordsField(
            label: strings('workforce.parts.stop.reason'),
            hint: _asksWhy
                ? strings('workforce.parts.stop.reasonHint')
                : strings('workforce.parts.move.reasonHint'),
            lines: 2,
            value: _reason,
            onChanged: (words) => _reason = words,
          ),
        ],
      ],
    );
  }
}
