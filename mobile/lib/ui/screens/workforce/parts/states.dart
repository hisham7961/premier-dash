/// How every state of the center is told: a mark and a word, and nothing by colour alone. The server says
/// which state it is; nothing here works one out.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show signalColor;
import '../../strategy/parts/said.dart' show sentenceOf;

/// Whose state it is: the names of the web's `STATES` (`lib/workforce/states.js`).
enum StateOf {
  figure,
  order,
  deployment,
  version,
  office,
  approval,
  knowledge,
  skill,
  use,
  verdict,

  /// Work of another center, which says less than an order does.
  task,

  /// A project of the Chief of Staff, one version of its plan, and a part of it that is no piece of work.
  project,
  plan,
  part,

  /// Only `passed` counts as a result.
  result,

  /// One attempt at a piece of work, and a step of it.
  run,
  step,

  /// A meeting, one point of its minutes, and what somebody did in it. Being invited is no attendance.
  meeting,
  point,
  attendance,

  /// What comes again, what came of one of its times, what came of something that was heard of, and a look at a
  /// result that was asked for.
  schedule,
  turn,
  heard,
  look,
}

const _check = Icons.check_rounded;
const _pending = Icons.schedule_rounded;
const _close = Icons.close_rounded;
const _pause = Icons.pause_rounded;
const _stop = Icons.stop_rounded;
const _power = Icons.power_settings_new_rounded;
const _free = Icons.circle_outlined;
const _ask = Icons.help_outline_rounded;
const _decide = Icons.how_to_reg_outlined;
const _alert = Icons.priority_high_rounded;
const _running = Icons.play_arrow_rounded;
const _audit = Icons.fact_check_outlined;
const _blocked = Icons.block_rounded;
const _unknown = Icons.remove_rounded;

const _states = <StateOf, Map<String, (Signal, IconData)>>{
  StateOf.figure: {
    'working': (Signal.info, _running),
    'meeting': (Signal.info, Icons.forum_outlined),
    'reviewing': (Signal.info, _audit),
    'waiting_answer': (Signal.warning, _ask),
    'waiting_approval': (Signal.warning, _decide),
    'queued': (Signal.none, _pending),
    'available': (Signal.none, _free),
    'paused': (Signal.warning, _pause),
    'stopping': (Signal.warning, _stop),
    'blocked': (Signal.danger, _blocked),
    'failed': (Signal.danger, _alert),
    'done': (Signal.positive, _check),
    'off': (Signal.none, _power),
  },
  StateOf.order: {
    'requested': (Signal.none, _pending),
    'draft': (Signal.none, _free),
    'planned': (Signal.none, _pending),
    'queued': (Signal.none, _pending),
    'waiting': (Signal.none, _pending),
    'retry_scheduled': (Signal.warning, _pending),
    'reopened': (Signal.warning, _pending),
    'needs_answer': (Signal.warning, _ask),
    'needs_approval': (Signal.warning, _decide),
    'blocked': (Signal.danger, _blocked),
    'paused': (Signal.warning, _pause),
    'failed': (Signal.danger, _alert),
    'running': (Signal.info, _running),
    'in_review': (Signal.info, _audit),
    'stopping': (Signal.warning, _stop),
    'completed': (Signal.positive, _check),
    'closed': (Signal.positive, _check),
    'cancelled': (Signal.none, _close),
  },
  StateOf.deployment: {
    'draft': (Signal.none, _free),
    'testing': (Signal.info, _running),
    'in_review': (Signal.info, _audit),
    'approved': (Signal.positive, _decide),
    'active': (Signal.positive, _check),
    'limited': (Signal.warning, Icons.tune_rounded),
    'suspended': (Signal.danger, _pause),
    'retired': (Signal.none, _power),
  },
  StateOf.version: {
    'draft': (Signal.none, _free),
    'testing': (Signal.info, _running),
    'in_review': (Signal.info, _audit),
    'approved': (Signal.positive, _check),
    'refused': (Signal.danger, _close),
    'replaced': (Signal.none, _power),
  },
  StateOf.office: {
    'on': (Signal.positive, _check),
    'off': (Signal.none, _power),
    'paused': (Signal.warning, _pause),
    'stopped': (Signal.danger, _stop),
    'none': (Signal.none, _free),
  },
  StateOf.approval: {
    'pending': (Signal.warning, _pending),
    'approved': (Signal.positive, _check),
    'rejected': (Signal.danger, _close),
    'withdrawn': (Signal.none, _close),
    'expired': (Signal.none, _pending),
    'consumed': (Signal.positive, _check),
    'superseded': (Signal.none, Icons.sync_rounded),
  },
  StateOf.knowledge: {
    'proposed': (Signal.warning, _pending),
    'approved': (Signal.positive, _check),
    'coming': (Signal.none, _pending),
    'refused': (Signal.danger, _close),
    'expired': (Signal.none, _power),
    'replaced': (Signal.none, Icons.sync_rounded),
    'withdrawn': (Signal.none, _close),
  },
  StateOf.skill: {
    'ready': (Signal.positive, _check),
    'on': (Signal.positive, _check),
    'missing': (Signal.warning, _alert),
    'refused': (Signal.none, _blocked),
    'elsewhere': (Signal.none, _free),
    'waiting': (Signal.warning, _pending),
    'failed': (Signal.danger, _alert),
    'off': (Signal.none, _power),
  },
  StateOf.use: {
    'done': (Signal.positive, _check),
    'nothing_found': (Signal.none, _free),
    'needs_input': (Signal.warning, _ask),
    'refused': (Signal.warning, _blocked),
    'failed': (Signal.danger, _alert),
  },
  StateOf.verdict: {
    'passed': (Signal.positive, _check),
    'changes': (Signal.warning, _alert),
    'rejected': (Signal.danger, _close),
    'escalated': (Signal.warning, _decide),
    'none': (Signal.none, _unknown),
  },
  StateOf.task: {
    'open': (Signal.none, _pending),
    'in_progress': (Signal.info, _running),
    'blocked': (Signal.danger, _blocked),
    'done': (Signal.positive, _check),
    'cancelled': (Signal.none, _close),
  },
  StateOf.project: {
    'planning': (Signal.warning, _ask),
    'proposed': (Signal.warning, _decide),
    'running': (Signal.info, _running),
    'stuck': (Signal.danger, _blocked),
    'to_decide': (Signal.warning, _decide),
    'completed': (Signal.positive, _check),
    'refused': (Signal.danger, _close),
    'cancelled': (Signal.none, _close),
  },
  StateOf.plan: {
    'asks': (Signal.warning, _ask),
    'proposed': (Signal.warning, _decide),
    'accepted': (Signal.positive, _check),
    'replaced': (Signal.none, Icons.sync_rounded),
    'refused': (Signal.danger, _close),
  },
  StateOf.part: {'not_begun': (Signal.none, _pending), 'left_out': (Signal.none, _close)},
  StateOf.result: {
    'passed': (Signal.positive, _check),
    'in_review': (Signal.info, _audit),
    'made': (Signal.none, _pending),
    'sent_back': (Signal.warning, _alert),
    'refused': (Signal.danger, _close),
    'kept_back': (Signal.warning, _stop),
  },
  StateOf.run: {
    'queued': (Signal.none, _pending),
    'running': (Signal.info, _running),
    'stopping': (Signal.warning, _stop),
    'left': (Signal.warning, _alert),
    'completed': (Signal.positive, _check),
    'in_review': (Signal.info, _audit),
    'needs_answer': (Signal.warning, _ask),
    'needs_approval': (Signal.warning, _decide),
    'retry': (Signal.warning, _pending),
    'blocked': (Signal.danger, _blocked),
    'failed': (Signal.danger, _alert),
    'cancelled': (Signal.none, _close),
    'stopped': (Signal.warning, _pause),
  },
  StateOf.step: {
    'waiting': (Signal.none, _free),
    'running': (Signal.info, _running),
    'done': (Signal.positive, _check),
    'kept': (Signal.positive, _check),
    'skipped': (Signal.none, _close),
    'asks': (Signal.warning, _ask),
    'needs_approval': (Signal.warning, _pending),
    'refused': (Signal.warning, _blocked),
    'failed': (Signal.danger, _alert),
    'stopped': (Signal.warning, _pause),
    'unclear': (Signal.warning, _alert),
  },
  StateOf.meeting: {
    'asked': (Signal.warning, _decide),
    'planned': (Signal.none, _pending),
    'open': (Signal.info, Icons.forum_outlined),
    'ended': (Signal.positive, _check),
    'called_off': (Signal.none, _close),
    'declined': (Signal.none, _close),
  },
  StateOf.point: {
    'noted': (Signal.none, _free),
    'open': (Signal.warning, _ask),
    'answered': (Signal.positive, _check),
    'proposed': (Signal.warning, _pending),
    'approved': (Signal.positive, _check),
    'refused': (Signal.danger, _close),
    'given': (Signal.positive, _check),
    'withdrawn': (Signal.none, _close),
  },
  StateOf.attendance: {
    'invited': (Signal.none, _free),
    'joined': (Signal.positive, _check),
    'left': (Signal.none, _check),
    'gave': (Signal.positive, _check),
    'works_on_it': (Signal.info, _running),
    'waits_for_somebody': (Signal.warning, _alert),
    'gave_nothing': (Signal.warning, _alert),
    'could_not': (Signal.danger, _blocked),
    'not_asked_yet': (Signal.none, _pending),
  },
  StateOf.schedule: {
    'proposed': (Signal.warning, _ask),
    'on': (Signal.positive, _check),
    'paused': (Signal.warning, _pause),
    'stopped': (Signal.danger, _stop),
    'ended': (Signal.none, _power),
  },
  StateOf.turn: {
    'given': (Signal.positive, _check),
    'made_up': (Signal.warning, _check),
    'still_open': (Signal.warning, _running),
    'missed': (Signal.danger, _alert),
    'refused': (Signal.danger, _blocked),
    'told': (Signal.positive, _check),
  },
  StateOf.heard: {
    'waiting': (Signal.none, _pending),
    'given': (Signal.positive, _check),
    'joined': (Signal.positive, Icons.sync_rounded),
    'nothing': (Signal.none, _close),
  },
  StateOf.look: {'waiting': (Signal.warning, _audit), 'given': (Signal.positive, _check)},
};

/// The word of a state. One the server says and this app does not know is told as not known, and never as
/// the nearest.
String stateWord(Strings strings, StateOf of, Object? state) => strings(
  'workforce.parts.states.${of.name}.${_states[of]!.containsKey(state) ? state : 'unknown'}',
);

/// The states of a kind with their words, for a list that is narrowed by them.
List<(String, String, String?)> stateChoices(Strings strings, StateOf of) => [
  for (final state in _states[of]!.keys) (state, stateWord(strings, of, state), null),
];

class StateMark extends StatelessWidget {
  const StateMark(this.of, this.state, {super.key, this.why});

  final StateOf of;
  final Object? state;

  /// Why it is so: a sentence of the server, `{text, text_ar}`, or a text.
  final Object? why;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final (signal, icon) = _states[of]![state] ?? (Signal.none, _unknown);
    final tone = signalColor(context, signal) ?? theme.bodySmall?.color;
    final mark = Text.rich(
      TextSpan(
        children: [
          WidgetSpan(
            alignment: PlaceholderAlignment.middle,
            child: Padding(
              padding: const EdgeInsetsDirectional.only(end: 4),
              child: UprightIcon(icon, size: 16, color: tone),
            ),
          ),
          TextSpan(text: stateWord(strings, of, state)),
        ],
      ),
      style: theme.bodySmall?.copyWith(color: tone, fontWeight: FontWeight.w700),
    );
    final reason = sentenceOf(strings, why);

    return reason == null
        ? mark
        : Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            spacing: 2,
            children: [
              mark,
              ProseText(reason, style: theme.bodySmall),
            ],
          );
  }
}
