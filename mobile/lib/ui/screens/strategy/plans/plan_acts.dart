/// What can be done with the version of a plan that is shown, what a yes to it would change in the goals, and the other
/// versions that count.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../planning_decisions.dart' show typedIn;
import '../parts/asked_acts.dart';
import '../parts/words.dart' show beside;
import 'plans_words.dart';

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    say(context, 'top.$key', args);

/// Another version of the same plan, and the part of the page it opens on.
typedef ShowVersion = void Function(int version, {String? tab});

typedef PlanActs = ({
  PageAct? yes,
  PageAct? refuse,
  PageAct? submit,
  PageAct? leave,
  PageAct? withdraw,
  List<PageAct> ofPlan,
});

int shownOf(Json plan) => (mapOf(plan['version'])['version'] as num).toInt();

/// The version in force, where the one on the screen would take its place.
int? besideOf(Json plan) {
  final force = (plan['version_in_force'] as num?)?.toInt();
  final version = mapOf(plan['version']);

  return const {'draft', 'waiting'}.contains(codeOf(version['state'])) &&
          force != version['version']
      ? force
      : null;
}

/// A plan with the version of it that is shown, for this reader.
class ShownPlan {
  const ShownPlan(this.plan, {required this.difference, required this.desk, required this.onShow});

  final Json plan;

  /// Against what is in force. Null where nothing is, or where it could not be read.
  final Json? difference;
  final PlansDesk desk;
  final ShowVersion onShow;

  int get _id => (plan['id'] as num).toInt();
  Json get _version => mapOf(plan['version']);

  List<Json> get easier => rowsOf(difference?['easier_targets']);

  /// Goals under the same name that are not the same goal any more.
  List<Json> get otherwise => rowsOf(difference?['measured_otherwise']);

  /// It would take the place of another, and what it changes could not be read.
  bool get isUnread => besideOf(plan) != null && difference == null;

  /// `12000 2027-06-30`, as the server compares two targets, in the words of the page.
  String goal(BuildContext context, Object? key, Object? told) {
    final [amount, ...rest] = '$told'.split(' ');

    return _t(context, 'goal', {
      'amount': amountOf(amount, goalOf(_version, key)) ?? notKnown(context),
      'day': isolated(dayOf(context, rest.firstOrNull) ?? notKnown(context)),
    });
  }

  String otherwiseSaid(BuildContext context, Json one) => _t(context, 'otherwiseOne', {
    'name': asSaid(one['name']),
    'what': listed(context, [
      for (final field in listOf(one['fields'])) say(context, 'difference.fields.$field'),
    ]),
  });

  /// What a yes would do to the goals. It stands on the page and over the button again.
  List<Widget> warnings(BuildContext context) => [
    if (easier.isNotEmpty)
      NoteBox(
        tone: Urgency.warning,
        title: _t(context, 'easier'),
        lines: [
          for (final one in easier)
            _t(context, 'easierOne', {
              'name': asSaid(one['name']),
              'was': goal(context, one['key'], one['was']),
              'now': goal(context, one['key'], one['now']),
            }),
        ],
      ),
    if (otherwise.isNotEmpty)
      NoteBox(
        tone: Urgency.warning,
        title: _t(context, 'otherwise'),
        lines: [for (final one in otherwise) otherwiseSaid(context, one)],
      ),
    if (difference?['withheld'] == true)
      NoteBox(tone: Urgency.warning, lines: [_t(context, 'differenceWithheld')]),
    if (isUnread) NoteBox(tone: Urgency.warning, lines: [_t(context, 'differenceUnread')]),
  ];

  List<(String, int)> others(BuildContext context) {
    final shown = shownOf(plan);
    final draft = rowsOf(plan['versions'])
        .where((one) => codeOf(one['state']) == 'draft' && one['version'] != shown)
        .firstOrNull;

    return [
      for (final (key, other) in [
        ('toForce', plan['version_in_force']),
        ('toWaiting', plan['waiting_version']),
        ('toDraft', draft?['version']),
      ])
        if (other is num && other != shown) (_t(context, key), other.toInt()),
    ];
  }

  PlanActs acts(BuildContext context) {
    final version = _version;
    final may = mapOf(version['may']);
    final number = version['version'];
    final repository = desk.repository;
    final isOver = const {'ended', 'replaced'}.contains(codeOf(plan['state']));
    final hasDraft = rowsOf(plan['versions']).any((one) => codeOf(one['state']) == 'draft');
    final digest = version['digest'];
    String t(String key, [Map<String, Object?>? args]) => _t(context, key, args);

    PageAct act(
      String key,
      Future<Json> Function(Json answers) send, {
      required String done,
      String? title,
      String? body,
      List<Widget> head = const [],
      bool danger = false,
      String? asks,
    }) {
      // What was just written or approved is what stands on the screen next.
      Object? next;

      return askAct(
        t(key),
        title: title,
        // The plan lies under the sheet: without a title that names it, it is named here.
        body: [
          if (title == null)
            beside(Strings.of(context), [
              asSaid(version['name']) ?? '',
              t('version', {'n': isolated('$number')}),
            ]),
          ?body,
        ].join('\n'),
        head: head,
        danger: danger,
        asks: () async =>
            (_) => [
              if (asks != null)
                noteAsk(
                  'because',
                  asks,
                  hint: Strings.of(context)('strategy.parts.decision.reasonHint'),
                ),
            ],
        send: (answers) async => next = mapOf((await send(answers))['version'])['version'],
        done: t(done),
        after: () {
          if (next case final num shown when shown != number) onShow(shown.toInt());
        },
      );
    }

    final why = Strings.of(context)('strategy.parts.decision.reason');
    String because(Json answers) => typedIn(answers['because']) ?? '';

    final yes =
        may['answer'] == true &&
            digest is String &&
            (may['is_among_its_writers'] != true || desk.isOwner)
        ? act(
            'approve',
            (_) => repository.approve(_id, number, digest: digest),
            title: t('approveTitle', {'name': asSaid(version['name'])}),
            body: t('approveBody'),
            head: warnings(context),
            done: 'approved',
          )
        : null;

    return (
      yes: yes,
      refuse: may['answer'] == true && digest is String
          ? act(
              'refuse',
              (answers) => repository.refuse(_id, number, digest: digest, note: because(answers)),
              danger: true,
              asks: why,
              done: 'refused',
            )
          : null,
      submit: may['write'] == true
          ? act(
              'submit',
              (_) => repository.submit(_id, number, revision: version['revision']),
              body: t('submitBody'),
              done: 'submitted',
            )
          : null,
      leave: may['write'] == true
          ? act(
              'leave',
              (_) => repository.leave(_id, number),
              danger: true,
              body: t('leaveBody'),
              done: 'left',
            )
          : null,
      withdraw: may['withdraw'] == true
          ? act(
              'withdraw',
              (_) => repository.withdraw(_id, number),
              body: t('withdrawBody'),
              done: 'withdrawn',
            )
          : null,
      // What belongs to the plan and not to this version of it.
      ofPlan: [
        if (desk.mayPrepare && !isOver && !hasDraft && may['write'] != true)
          act('draft', (_) => repository.draft(_id, number), body: t('draftBody'), done: 'drafted'),
        if (desk.mayApprove && !isOver)
          act(
            'end',
            (answers) => repository.end(_id, because(answers)),
            danger: true,
            body: t('endBody'),
            asks: why,
            done: 'ended',
          ),
      ],
    );
  }
}
