/// Somebody who lost their phone and their recovery codes comes back into their account, with a link
/// from whoever made sure that it is them. And whoever did not ask for that stops it.
///
/// Their password first, which uses the link up, then a new authenticator, and then the new recovery
/// codes, said once. There is no other order and no step that can be left out, and nothing here signs
/// anybody in: that is done on the sign-in screen like everybody's, with the new authenticator.
///
/// Where they choose a new password, the six digits that whoever checked them told them come before it.
///
/// ## On a phone
///
/// A link that is tapped opens in the browser, where the same can be done. Each installation has an
/// address of its own, so the app can claim none, and whoever goes on here pastes the link.
library;

import 'dart:async';

import 'package:flutter/services.dart' show Clipboard;
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../data/recoveries_repository.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/recovery.dart';
import '../../models/user_admin.dart' show PasswordPolicy;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import 'access_pieces.dart';
import 'door.dart';
import 'legal/act_sheet.dart';

/// Back to the front door, without what it said before.
void _toSignIn(BuildContext context, AuthController auth) {
  auth.cancelTwoFactor();
  Navigator.of(context).popUntil((route) => route.isFirst);
}

/// What the screen before the session says of these refusals. The person has no role to speak of.
List<String> _whyNot(BuildContext context, ApiException cause) {
  final strings = Strings.of(context);

  return switch (cause.status) {
    0 => [strings('auth.offline')],
    // This server says what else can be done. One that stands in between says nothing.
    429 when cause.payload['message_ar'] == null => [strings('auth.locked')],
    >= 500 => [strings('auth.unavailable')],
    _ => refusalsOf(strings, cause),
  };
}

// ─── Coming back ───

class WayBackScreen extends StatefulWidget {
  const WayBackScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<WayBackScreen> createState() => _WayBackScreenState();
}

class _WayBackScreenState extends State<WayBackScreen> with Acts {
  final _link = TextEditingController();
  final _number = TextEditingController();
  final _password = TextEditingController();
  final _again = TextEditingController();
  final _code = TextEditingController();

  /// What stands in the link, until it is used up.
  String? _word;

  /// What goes on in its place. It reaches the new authenticator and nothing else.
  String? _session;

  /// What is known of the link, until it is used up.
  Json? _behind;

  /// The new authenticator, while it is being set up.
  Json? _enrolment;

  /// The answer that ends it, with the new recovery codes. Held by this page and by nothing else.
  Json? _done;

  /// Whether what this phone kept has been looked at, and why it could not be.
  bool _looked = false;
  ApiException? _unreached;

  String? _wrongLink;
  bool _different = false;
  bool _copied = false;
  bool _warned = false;
  Timer? _timer;

  RecoveryRepository get _api => RecoveryRepository(widget.auth.api);

  bool get _choosesPassword => _behind?['password_mode'] == 'set';

  @override
  void initState() {
    super.initState();
    _goOn();
  }

  late final _fields = [_link, _number, _password, _again, _code];

  @override
  void dispose() {
    _timer?.cancel();
    for (final field in _fields) {
      field.dispose();
    }
    super.dispose();
  }

  @override
  List<String> explain(ApiException cause) => _whyNot(context, cause);

  /// What was under way when the phone put this app away goes on where it stood.
  Future<void> _goOn() async {
    ApiException? unreached;

    if (await widget.auth.keptRecovery() case final kept?) {
      try {
        _enrolment = await _api.enrolment(kept);
        _session = kept;
      } on ApiException catch (cause) {
        // It is over, and a link is asked for. Anything else passes.
        if (cause.status == 404) {
          await widget.auth.forgetRecovery();
        } else {
          unreached = cause;
        }
      }
    }

    if (!mounted) return;
    setState(() {
      _unreached = unreached;
      _looked = true;
    });
  }

  /// One step of it. Where the link or what followed from it is over, there is nothing to go back to
  /// but another link, which is what the refusal says.
  Future<void> _step(Future<void> Function() work) async {
    FocusScope.of(context).unfocus();
    await act(work);
    if (refused?.status != 404) return;

    await widget.auth.forgetRecovery();
    if (!mounted) return;
    setState(() {
      _word = _session = null;
      _behind = _enrolment = null;
      for (final field in _fields) {
        field.clear();
      }
    });
  }

  Future<void> _open() async {
    final (:word, :wrong) = recoveryLink(_link.text, widget.auth.serverBase);
    setState(() => _wrongLink = wrong);
    if (word == null) return;

    await _step(() async {
      _behind = await _api.look(word);
      _word = word;
    });
    _waitForIt();
  }

  /// Asks again when the time comes, and never in a rush: the clock of this phone may be wrong.
  void _waitForIt() {
    _timer?.cancel();
    if (!mounted || _behind?['works_now'] != false) return;

    final from = DateTime.tryParse('${_behind?['usable_from']}') ?? DateTime.now();
    final left = from.difference(DateTime.now()).inSeconds + 1;
    _timer = Timer(Duration(seconds: left.clamp(15, 300)), _lookAgain);
  }

  Future<void> _lookAgain() async {
    await _step(() async => _behind = await _api.look(_word!));
    _waitForIt();
  }

  Future<void> _begin() async {
    setState(() => _different = _choosesPassword && _password.text != _again.text);
    if (_different) return;

    await _step(() async {
      final given = await _api.begin(
        _word!,
        _password.text,
        again: _choosesPassword ? _again.text : null,
        number: _choosesPassword ? _number.text : null,
      );
      _enrolment = given;
      _session = '${given['session']}';
      _word = null;
      _number.clear();
      _password.clear();
      _again.clear();
      await widget.auth.keepRecovery(_session!, until: '${given['expires_at']}');
    });
  }

  Future<void> _finish() => _step(() async {
    _done = await _api.finish(_session!, digitsOf(_code.text));
    _enrolment = null;
    _session = null;
    await widget.auth.forgetRecovery();
  });

  /// Said to whoever is about to lose the codes. The second time they are taken at their word.
  bool get _mayLeave => _done == null || _copied || _warned;

  void _leave() => _mayLeave ? _toSignIn(context, widget.auth) : setState(() => _warned = true);

  @override
  Widget build(BuildContext context) => PopScope(
    canPop: _mayLeave,
    onPopInvokedWithResult: (popped, _) {
      if (!popped) _leave();
    },
    child: switch ((_looked, _unreached, _done, _enrolment, _behind)) {
      (false, _, _, _, _) => _asksForLink(context, isComing: true),
      (_, final cause?, _, _, _) => _notReached(context, cause),
      (_, _, final done?, _, _) => _codes(context, done),
      (_, _, _, final one?, _) => _authenticator(context, one),
      (_, _, _, _, {'works_now': true} && final one) => _entry(context, one),
      (_, _, _, _, final one?) => _early(context, one),
      _ => _asksForLink(context),
    },
  );

  Widget _door(
    BuildContext context, {
    required String asks,
    required double reach,
    required List<Widget> children,
    String? says,
    int? step,
    bool isNamed = true,
    List<Widget> foot = const [],
  }) => Door(
    // The first page is called so itself.
    head: _back(context, Strings.of(context)(isNamed ? 'recover.title' : 'app.name')),
    steps: step == null ? null : (step, 3),
    reach: reach,
    asks: asks,
    says: says,
    foot: foot,
    child: _Column(children),
  );

  /// What was refused, where it is about none of the fields.
  List<Widget> _said([String? at]) => [
    if (refusals.isNotEmpty && at == null)
      DoorSays(refusals.join('\n'), isWrong: !(refused?.isOffline ?? false)),
  ];

  // ─── What each step shows ───

  Widget _notReached(BuildContext context, ApiException cause) {
    final strings = Strings.of(context);

    return _door(
      context,
      asks: strings('session.unreachedTitle'),
      says: explain(cause).join('\n'),
      reach: 0.27,
      children: [
        Act(
          strings('app.retry'),
          sign: Signs.sync,
          kind: ActKind.main,
          isWide: true,
          onPressed: () {
            setState(() => _looked = false);
            _goOn();
          },
        ),
      ],
    );
  }

  Widget _asksForLink(BuildContext context, {bool isComing = false}) {
    final strings = Strings.of(context);
    final isEmpty = _link.text.trim().isEmpty;

    return _door(
      context,
      isNamed: false,
      asks: strings('recover.title'),
      says: strings('recover.linkBody'),
      reach: isEmpty ? 0.27 : 0.42,
      foot: [_notMine(strings)],
      children: [
        ..._said(),
        NamedField(
          strings('recover.link'),
          wrong: switch (_wrongLink) {
            'elsewhere' => strings('recover.elsewhere'),
            null => null,
            _ => strings('recover.notALink'),
          },
          child: TextField(
            controller: _link,
            enabled: !isComing,
            minLines: 2,
            maxLines: 4,
            autocorrect: false,
            enableSuggestions: false,
            keyboardType: TextInputType.url,
            textDirection: TextDirection.ltr,
            textAlign: readersEdge(context),
            onChanged: (_) => setState(() => _wrongLink = null),
            decoration: InputDecoration(
              suffixIcon: isEmpty
                  ? IconButton(
                      tooltip: MaterialLocalizations.of(context).pasteButtonLabel,
                      onPressed: isComing ? null : _paste,
                      icon: const Icon(Signs.checked),
                    )
                  : null,
            ),
          ),
        ),
        Act(
          strings('recover.next'),
          kind: ActKind.main,
          isWide: true,
          isUnderWay: busy || isComing,
          onPressed: isEmpty ? null : _open,
        ),
      ],
    );
  }

  /// The link was copied out of a message: one touch brings it here.
  Future<void> _paste() async {
    final held = (await Clipboard.getData(Clipboard.kTextPlain))?.text?.trim() ?? '';
    if (!mounted || held.isEmpty) return;
    setState(() {
      _wrongLink = null;
      _link.text = held;
    });
  }

  /// The hour leads, and for whoever holds the account and asked for nothing the way to stop it is as near as the other.
  Widget _early(BuildContext context, Json behind) {
    final strings = Strings.of(context);

    return _door(
      context,
      asks: strings('recover.worksFrom'),
      reach: 0.42,
      children: [
        Semantics(
          liveRegion: true,
          child: Text(
            isolated(formatsOf(context).dateTime('${behind['usable_from']}')),
            style: context.type.headlineMedium,
          ),
        ),
        Text(strings('recover.early'), style: context.type.bodyLarge),
        ..._said(),
        Row(
          spacing: Space.two,
          children: [
            Expanded(
              child: Act(
                strings('recover.look'),
                kind: ActKind.bone,
                isWide: true,
                isUnderWay: busy,
                onPressed: _lookAgain,
              ),
            ),
            Expanded(child: Act(strings('recover.notMe'), isWide: true, onPressed: _toStop)),
          ],
        ),
        _Quiet(strings('recover.stay')),
      ],
    );
  }

  Widget _entry(BuildContext context, Json behind) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final policy = PasswordPolicy.from(mapOf(behind['password_policy']));
    final filled =
        _password.text.isNotEmpty &&
        (!_choosesPassword || (_again.text.isNotEmpty && _number.text.trim().isNotEmpty));
    final atNumber = _about(refused, 'spoken_number', refusals);
    final atPassword = _about(refused, 'password', refusals);

    return _door(
      context,
      step: 0,
      asks: strings('recover.stepPassword'),
      says: strings('recover.lead', {'name': named(behind['name'])}),
      reach: 0.52,
      foot: [
        Text(
          strings('recover.until', {'when': isolated(formats.dateTime('${behind['expires_at']}'))}),
        ),
        _notMine(strings),
      ],
      children: [
        _SignsInAs(behind['signs_in_as']),
        if (_choosesPassword)
          NamedField(
            strings('recover.number'),
            help: strings('recover.numberHint'),
            wrong: atNumber,
            child: TextField(
              controller: _number,
              keyboardType: TextInputType.number,
              textInputAction: TextInputAction.next,
              autocorrect: false,
              textDirection: TextDirection.ltr,
              textAlign: readersEdge(context),
              style: const TextStyle(fontFeatures: tabular),
              onChanged: (_) => setState(() {}),
            ),
          ),
        SecretField(
          controller: _password,
          label: strings(_choosesPassword ? 'recover.newPassword' : 'recover.password'),
          fills: _choosesPassword ? AutofillHints.newPassword : AutofillHints.password,
          hint: _choosesPassword
              ? formats.list([
                  for (final rule in policy.describe()) strings(rule, {'n': '${policy.minLength}'}),
                ])
              : null,
          error: atPassword,
          onChanged: (_) => setState(() {}),
        ),
        if (_choosesPassword)
          SecretField(
            controller: _again,
            label: strings('recover.again'),
            fills: AutofillHints.newPassword,
            error: _different ? strings('recover.different') : null,
            onChanged: (_) => setState(() => _different = false),
          ),
        ..._said(atNumber ?? atPassword),
        // Before the link is used up: afterwards there is no picture to scan any more.
        _Quiet(strings('recover.where')),
        Act(
          strings('recover.next'),
          kind: ActKind.main,
          isWide: true,
          isUnderWay: busy,
          onPressed: filled ? _begin : null,
        ),
      ],
    );
  }

  Widget _authenticator(BuildContext context, Json enrolment) {
    final strings = Strings.of(context);
    final isEmpty = _code.text.trim().isEmpty;
    // Whatever the server has against this step it has against the code.
    final atCode = refused?.status == 422 && refusals.isNotEmpty ? refusals.join('\n') : null;

    return _door(
      context,
      step: 1,
      asks: strings('recover.stepApp'),
      says: strings('recover.add'),
      reach: 0.6 + 0.2 * _code.text.length / CodeField.length,
      foot: [
        Text(
          strings('recover.before', {
            'when': isolated(formatsOf(context).dateTime('${enrolment['expires_at']}')),
          }),
        ),
      ],
      children: [
        AuthenticatorKey(enrolment),
        CodeField(
          controller: _code,
          label: strings('recover.code'),
          hint: strings('recover.codeHint'),
          error: atCode,
          onChanged: (_) => setState(() {}),
          onDone: () => isEmpty ? null : _finish(),
        ),
        ..._said(atCode),
        Act(
          strings('recover.finish'),
          kind: ActKind.main,
          isWide: true,
          isUnderWay: busy,
          onPressed: isEmpty ? null : _finish,
        ),
      ],
    );
  }

  Widget _codes(BuildContext context, Json done) {
    final strings = Strings.of(context);
    final meta = mapOf(done['meta']);
    final given = mapOf(done['data']);

    return _door(
      context,
      step: 2,
      asks: strings('recover.stepCodes'),
      says: inLanguage(strings, meta['message'], meta['message_ar']),
      reach: 1,
      children: [
        RecoveryCodes(
          [for (final one in listOf(given['recovery_codes'])) '$one'],
          note: strings('recover.keepLead'),
          onCopied: () => setState(() => _copied = true),
        ),
        _SignsInAs(given['signs_in_as']),
        if (_warned && !_copied) DoorSays(strings('recover.uncopied')),
        Act(strings('recover.back'), kind: ActKind.main, isWide: true, onPressed: _leave),
      ],
    );
  }

  void _toStop() => openPage<void>(context, StopRecoveryScreen(auth: widget.auth));

  Widget _notMine(Strings strings) =>
      Act(strings('recover.notMe'), kind: ActKind.plain, onPressed: _toStop);
}

// ─── Stopping it ───

/// "I did not ask to be let back in."
///
/// For whoever holds the account while somebody else is recovering it. Every session they had was
/// ended, so they show that it is theirs with what they sign in with. It stops the recovery and does
/// nothing else: nobody is signed in by it.
class StopRecoveryScreen extends StatefulWidget {
  const StopRecoveryScreen({super.key, required this.auth, this.name = ''});

  final AuthController auth;

  /// What was just typed on the sign-in screen.
  final String name;

  @override
  State<StopRecoveryScreen> createState() => _StopRecoveryScreenState();
}

class _StopRecoveryScreenState extends State<StopRecoveryScreen> with Acts {
  late final _name = TextEditingController(text: widget.name);
  final _password = TextEditingController();
  final _code = TextEditingController();
  bool _byRecoveryCode = false;
  Json? _answer;

  @override
  void dispose() {
    _name.dispose();
    _password.dispose();
    _code.dispose();
    super.dispose();
  }

  @override
  List<String> explain(ApiException cause) => _whyNot(context, cause);

  bool get _filled => [_name, _password, _code].every((field) => field.text.trim().isNotEmpty);

  Future<void> _stop() async {
    FocusScope.of(context).unfocus();
    await act(() async {
      final code = _code.text.trim();
      _answer = await RecoveryRepository(widget.auth.api).stop(
        name: _name.text.trim(),
        password: _password.text,
        code: _byRecoveryCode ? null : digitsOf(code),
        recoveryCode: _byRecoveryCode ? code : null,
      );
      _password.clear();
      _code.clear();
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('recoverStop.$key');

    if (_answer case final answer?) {
      final meta = mapOf(answer['meta']);

      return Door(
        // The house is whole again.
        head: _back(context, t('title')),
        asks: inLanguage(strings, meta['message'], meta['message_ar']) ?? '',
        says: mapOf(answer['data'])['stopped'] == true ? t('after') : null,
        child: Semantics(
          liveRegion: true,
          child: Act(
            strings('recover.back'),
            kind: ActKind.main,
            isWide: true,
            onPressed: () => _toSignIn(context, widget.auth),
          ),
        ),
      );
    }

    final at = {
      for (final field in const ['email', 'password', 'code', 'recovery_code'])
        field: ?_about(refused, field, refusals),
    };

    return Door(
      head: _back(context, strings('app.name')),
      // Somebody else is under way in it, and is held where they are.
      reach: 0.52,
      asks: t('title'),
      says: t('lead'),
      foot: [Text(t('neither'))],
      child: _Column([
        NamedField(
          t('name'),
          wrong: at['email'],
          child: TextField(
            controller: _name,
            autofillHints: const [AutofillHints.username],
            textInputAction: TextInputAction.next,
            autocorrect: false,
            enableSuggestions: false,
            textDirection: TextDirection.ltr,
            textAlign: readersEdge(context),
            onChanged: (_) => setState(() {}),
          ),
        ),
        SecretField(
          controller: _password,
          label: t('password'),
          error: at['password'],
          onChanged: (_) => setState(() {}),
        ),
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_byRecoveryCode)
              NamedField(
                t('recoveryCode'),
                wrong: at['recovery_code'],
                child: TextField(
                  key: const ValueKey('recovery'),
                  controller: _code,
                  autocorrect: false,
                  enableSuggestions: false,
                  textDirection: TextDirection.ltr,
                  textAlign: readersEdge(context),
                  onChanged: (_) => setState(() {}),
                ),
              )
            else
              CodeField(
                key: const ValueKey('code'),
                controller: _code,
                label: t('code'),
                error: at['code'],
                onChanged: (_) => setState(() {}),
              ),
            // The other proof, under the first.
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink(
                t(_byRecoveryCode ? 'useCode' : 'useRecovery'),
                onPressed: () => setState(() {
                  _byRecoveryCode = !_byRecoveryCode;
                  _code.clear();
                }),
              ),
            ),
          ],
        ),
        if (refusals.isNotEmpty && at.isEmpty)
          DoorSays(refusals.join('\n'), isWrong: !(refused?.isOffline ?? false)),
        Act(
          t('send'),
          kind: ActKind.main,
          isWide: true,
          isUnderWay: busy,
          onPressed: _filled ? _stop : null,
        ),
      ]),
    );
  }
}

// ─── From the sign-in screens ───

/// For whoever has neither their phone nor their recovery codes: whom to go to, and the way on for
/// somebody who was given a link already.
class LostBoth extends StatefulWidget {
  const LostBoth({super.key, required this.auth});

  final AuthController auth;

  @override
  State<LostBoth> createState() => _LostBothState();
}

class _LostBothState extends State<LostBoth> {
  bool _shown = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Semantics(
          expanded: _shown,
          child: Act(
            strings('auth.lostBoth'),
            kind: ActKind.plain,
            isWide: true,
            after: _shown ? Signs.up : Signs.down,
            onPressed: () => setState(() => _shown = !_shown),
          ),
        ),
        if (_shown) ...[
          Text(
            strings('auth.lostBothBody'),
            style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
          ),
          const SizedBox(height: Space.three),
          Act(
            strings('auth.recoveryLink'),
            sign: Signs.link,
            isWide: true,
            onPressed: () => openPage<void>(context, WayBackScreen(auth: widget.auth)),
          ),
        ],
      ],
    );
  }
}

/// Under the refusal of an account that is being recovered: on with the link, or an end to it.
class InRecovery extends StatelessWidget {
  const InRecovery({super.key, required this.auth, this.name = ''});

  final AuthController auth;

  /// What was just typed as the name of the account.
  final String name;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Act(
          strings('auth.recoveryLink'),
          sign: Signs.link,
          isWide: true,
          onPressed: () => openPage<void>(context, WayBackScreen(auth: auth)),
        ),
        Act(
          strings('auth.stopRecovery'),
          kind: ActKind.plain,
          isWide: true,
          onPressed: () => openPage<void>(context, StopRecoveryScreen(auth: auth, name: name)),
        ),
      ],
    );
  }
}

// ─── What they are drawn with ───

/// The way back to the page before, with the name of what is under way.
Widget _back(BuildContext context, String title) => DoorBack(
  says: Strings.of(context)('kit.back'),
  title: title,
  onBack: () => Navigator.of(context).maybePop(),
);

/// What was refused about one field, by its name among the errors or by a problem that is called after it.
String? _about(ApiException? cause, String field, List<String> refusals) {
  if (cause == null || refusals.isEmpty) return null;
  final problems = listOf(cause.payload['problems']);
  final isIt =
      cause.errors.containsKey(field) || problems.any((one) => '$one'.startsWith('${field}_'));

  return isIt ? refusals.join('\n') : null;
}

class _Column extends StatelessWidget {
  const _Column(this.children);

  final List<Widget> children;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.four,
    children: children,
  );
}

/// What is to be known beside the fields.
class _Quiet extends StatelessWidget {
  const _Quiet(this.words);

  final String words;

  @override
  Widget build(BuildContext context) => Row(
    crossAxisAlignment: CrossAxisAlignment.start,
    spacing: Space.two,
    children: [
      Icon(Signs.info, size: 18, color: context.shades.text3),
      Expanded(
        child: Text(words, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
      ),
    ],
  );
}

/// The name the account is signed in with, so that whoever has several knows which this is.
class _SignsInAs extends StatelessWidget {
  const _SignsInAs(this.name);

  final Object? name;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Row(
      spacing: Space.three,
      children: [
        Initial('${name ?? ''}', size: 40),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                Strings.of(context)('recover.signsInAs'),
                style: context.type.bodySmall?.copyWith(color: context.shades.text2),
              ),
              SelectableText(isolated('${name ?? ''}'), style: context.type.titleMedium),
            ],
          ),
        ),
      ],
    ),
  );
}
