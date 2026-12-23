/// Somebody who lost their phone and their recovery codes comes back into their account, with a link
/// from whoever made sure that it is them. And whoever did not ask for that stops it.
///
/// Their password first, which uses the link up, then a new authenticator, and then the new recovery
/// codes, said once. There is no other order and no step that can be left out, and nothing here signs
/// anybody in: that is done on the sign-in screen like everybody's, with the new authenticator.
///
/// ## On a phone
///
/// A link that is tapped opens in the browser, where the same can be done. Each installation has an
/// address of its own, so the app can claim none, and whoever goes on here pastes the link. The new
/// authenticator is added by its key and not by a picture, because the app that takes it is mostly on
/// this same phone, which cannot point its camera at itself.
library;

import 'dart:async';

import 'package:flutter/services.dart' show AutofillHints, Clipboard, ClipboardData;
import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../data/recoveries_repository.dart';
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../../models/recovery.dart';
import '../../models/user_admin.dart' show PasswordPolicy;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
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
    429 => [strings('auth.locked')],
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

  late final _fields = [_link, _password, _again, _code];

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
      );
      _enrolment = given;
      _session = '${given['session']}';
      _word = null;
      _password.clear();
      _again.clear();
      await widget.auth.keepRecovery(_session!, until: '${given['expires_at']}');
    });
  }

  Future<void> _finish() => _step(() async {
    _done = await _api.finish(_session!, _code.text.replaceAll(RegExp(r'\s'), ''));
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
    child: _Page(
      title: Strings.of(context)('recover.title'),
      step: (_behind != null, _enrolment != null, _done != null),
      children: switch ((_looked, _unreached, _done, _enrolment, _behind)) {
        (false, _, _, _, _) => const [PanelSkeleton(rows: 2, panel: false, scrollable: false)],
        (_, final cause?, _, _, _) => [
          StateBlock(
            state: cause.isOffline ? LoadState.offline : LoadState.error,
            onRetry: () {
              setState(() => _looked = false);

              return _goOn();
            },
          ),
        ],
        (_, _, final done?, _, _) => _codes(context, done),
        (_, _, _, final one?, _) => _authenticator(context, one),
        (_, _, _, _, {'works_now': true} && final one) => _entry(context, one),
        (_, _, _, _, final one?) => _early(context, one),
        _ => _asksForLink(context),
      },
    ),
  );

  // ─── What each step shows ───

  List<Widget> _asksForLink(BuildContext context) {
    final strings = Strings.of(context);

    return [
      TextField(
        controller: _link,
        minLines: 2,
        maxLines: 4,
        autocorrect: false,
        enableSuggestions: false,
        keyboardType: TextInputType.url,
        textDirection: TextDirection.ltr,
        onChanged: (_) => setState(() => _wrongLink = null),
        decoration: InputDecoration(
          labelText: strings('recover.link'),
          helperText: strings('recover.linkBody'),
          helperMaxLines: 3,
          errorText: switch (_wrongLink) {
            'elsewhere' => strings('recover.elsewhere'),
            null => null,
            _ => strings('recover.notALink'),
          },
          errorMaxLines: 4,
        ),
      ),
      RefusalNote(refusals),
      _Go(strings('recover.next'), busy: busy, onPressed: _link.text.trim().isEmpty ? null : _open),
      _notMine(strings),
    ];
  }

  List<Widget> _early(BuildContext context, Json behind) {
    final strings = Strings.of(context);
    final when = isolated(formatsOf(context).dateTime('${behind['usable_from']}'));

    return [
      Semantics(
        liveRegion: true,
        child: ProseText(
          strings('recover.early', {'when': when}),
          style: Theme.of(context).textTheme.bodyLarge,
        ),
      ),
      ProseText(strings('recover.stay')),
      RefusalNote(refusals),
      OutlinedButton(onPressed: busy ? null : _lookAgain, child: Text(strings('recover.look'))),
      _notMine(strings),
    ];
  }

  List<Widget> _entry(BuildContext context, Json behind) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final policy = PasswordPolicy.from(mapOf(behind['password_policy']));
    final filled = _password.text.isNotEmpty && (!_choosesPassword || _again.text.isNotEmpty);

    return [
      ProseText(
        strings('recover.lead', {'name': named(behind['name'])}),
        style: Theme.of(context).textTheme.bodyLarge,
      ),
      _SignsInAs(behind['signs_in_as']),
      NoteBox(lines: [strings('recover.where')]),
      _Secret(
        controller: _password,
        label: strings(_choosesPassword ? 'recover.newPassword' : 'recover.password'),
        fills: _choosesPassword ? AutofillHints.newPassword : AutofillHints.password,
        hint: _choosesPassword
            ? formats.list([
                for (final rule in policy.describe()) strings(rule, {'n': '${policy.minLength}'}),
              ])
            : null,
        onChanged: () => setState(() {}),
      ),
      if (_choosesPassword)
        _Secret(
          controller: _again,
          label: strings('recover.again'),
          fills: AutofillHints.newPassword,
          error: _different ? strings('recover.different') : null,
          onChanged: () => setState(() => _different = false),
        ),
      RefusalNote(refusals),
      _Go(strings('recover.next'), busy: busy, onPressed: filled ? _begin : null),
      ProseText(
        strings('recover.until', {'when': isolated(formats.dateTime('${behind['expires_at']}'))}),
        style: Theme.of(context).textTheme.bodySmall,
      ),
      _notMine(strings),
    ];
  }

  List<Widget> _authenticator(BuildContext context, Json enrolment) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final key = '${enrolment['secret'] ?? ''}';

    return [
      Semantics(liveRegion: true, child: ProseText(strings('recover.add'), style: text.bodyLarge)),
      _Boxed(
        title: strings('recover.key'),
        note: strings('recover.keyHint'),
        copied: key,
        copy: strings('recover.copyKey'),
        // In fours, which is how somebody reads it over to another screen.
        child: _Letters([for (final four in RegExp('.{1,4}').allMatches(key)) four[0]!].join(' ')),
      ),
      TextField(
        controller: _code,
        keyboardType: TextInputType.number,
        autofillHints: const [AutofillHints.oneTimeCode],
        autocorrect: false,
        textDirection: TextDirection.ltr,
        onChanged: (_) => setState(() {}),
        onSubmitted: (_) => _code.text.trim().isEmpty ? null : _finish(),
        decoration: InputDecoration(
          labelText: strings('recover.code'),
          helperText: strings('recover.codeHint'),
          helperMaxLines: 2,
        ),
      ),
      RefusalNote(refusals),
      _Go(
        strings('recover.finish'),
        busy: busy,
        onPressed: _code.text.trim().isEmpty ? null : _finish,
      ),
      ProseText(
        strings('recover.before', {
          'when': isolated(formatsOf(context).dateTime('${enrolment['expires_at']}')),
        }),
        style: text.bodySmall,
      ),
    ];
  }

  List<Widget> _codes(BuildContext context, Json done) {
    final strings = Strings.of(context);
    final meta = mapOf(done['meta']);
    final given = mapOf(done['data']);
    final codes = [for (final one in listOf(given['recovery_codes'])) '$one'];

    return [
      Semantics(
        liveRegion: true,
        child: ProseText(
          inLanguage(strings, meta['message'], meta['message_ar']) ?? '',
          style: Theme.of(context).textTheme.bodyLarge,
        ),
      ),
      _Boxed(
        title: strings('recover.keep'),
        note: strings('recover.keepLead'),
        copied: codes.join('\n'),
        copy: strings('recover.copyCodes'),
        onCopied: () => setState(() => _copied = true),
        child: Wrap(
          spacing: 24,
          runSpacing: 6,
          textDirection: TextDirection.ltr,
          children: [for (final one in codes) _Letters(one)],
        ),
      ),
      _SignsInAs(given['signs_in_as']),
      if (_warned && !_copied)
        Semantics(
          liveRegion: true,
          child: NoteBox(tone: Urgency.warning, lines: [strings('recover.uncopied')]),
        ),
      _Go(strings('recover.back'), busy: false, onPressed: _leave),
    ];
  }

  Widget _notMine(Strings strings) => Align(
    alignment: AlignmentDirectional.centerStart,
    child: TextButton(
      onPressed: () => openPage<void>(context, StopRecoveryScreen(auth: widget.auth)),
      child: Text(strings('recover.notMe')),
    ),
  );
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
        code: _byRecoveryCode ? null : code.replaceAll(RegExp(r'\s'), ''),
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

      return _Page(
        title: t('title'),
        step: true,
        children: [
          Semantics(
            liveRegion: true,
            child: ProseText(
              inLanguage(strings, meta['message'], meta['message_ar']) ?? '',
              style: Theme.of(context).textTheme.bodyLarge,
            ),
          ),
          if (mapOf(answer['data'])['stopped'] == true) ProseText(t('after')),
          _Go(
            strings('recover.back'),
            busy: false,
            onPressed: () => _toSignIn(context, widget.auth),
          ),
        ],
      );
    }

    return _Page(
      title: t('title'),
      children: [
        ProseText(t('lead'), style: Theme.of(context).textTheme.bodyLarge),
        TextField(
          controller: _name,
          autofillHints: const [AutofillHints.username],
          autocorrect: false,
          textDirection: TextDirection.ltr,
          onChanged: (_) => setState(() {}),
          decoration: InputDecoration(labelText: t('name')),
        ),
        _Secret(
          controller: _password,
          label: t('password'),
          fills: AutofillHints.password,
          onChanged: () => setState(() {}),
        ),
        TextField(
          controller: _code,
          keyboardType: _byRecoveryCode ? TextInputType.text : TextInputType.number,
          autofillHints: _byRecoveryCode ? null : const [AutofillHints.oneTimeCode],
          autocorrect: false,
          textDirection: TextDirection.ltr,
          onChanged: (_) => setState(() {}),
          decoration: InputDecoration(labelText: t(_byRecoveryCode ? 'recoveryCode' : 'code')),
        ),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: TextButton(
            onPressed: () => setState(() {
              _byRecoveryCode = !_byRecoveryCode;
              _code.clear();
            }),
            child: Text(t(_byRecoveryCode ? 'useCode' : 'useRecovery')),
          ),
        ),
        RefusalNote(refusals),
        _Go(t('send'), busy: busy, onPressed: _filled ? _stop : null),
        ProseText(t('neither'), style: Theme.of(context).textTheme.bodySmall),
      ],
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
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Semantics(
          expanded: _shown,
          child: TextButton(
            onPressed: () => setState(() => _shown = !_shown),
            child: Text(strings('auth.lostBoth')),
          ),
        ),
        if (_shown)
          Padding(
            padding: const EdgeInsets.fromLTRB(0, 2, 0, 8),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: 8,
              children: [
                ProseText(strings('auth.lostBothBody')),
                OutlinedButton(
                  onPressed: () => openPage<void>(context, WayBackScreen(auth: widget.auth)),
                  child: Text(strings('auth.recoveryLink')),
                ),
              ],
            ),
          ),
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

    return Padding(
      padding: const EdgeInsets.only(top: 10),
      child: Wrap(
        spacing: 10,
        runSpacing: 8,
        children: [
          OutlinedButton(
            onPressed: () => openPage<void>(context, WayBackScreen(auth: auth)),
            child: Text(strings('auth.recoveryLink')),
          ),
          TextButton(
            onPressed: () => openPage<void>(context, StopRecoveryScreen(auth: auth, name: name)),
            child: Text(strings('auth.stopRecovery')),
          ),
        ],
      ),
    );
  }
}

// ─── What they are drawn with ───

/// A page for somebody without a session: one column, no wider than it reads well.
class _Page extends StatelessWidget {
  const _Page({required this.title, required this.children, this.step});

  final String title;
  final List<Widget> children;

  /// Which part of the way it shows. Each begins at its top, wherever the one before was left.
  final Object? step;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: ScreenTitle(title)),
    body: SafeArea(
      child: Align(
        alignment: Alignment.topCenter,
        child: SingleChildScrollView(
          key: ValueKey(step),
          padding: const EdgeInsets.fromLTRB(20, 16, 20, 28),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 480),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 14,
              children: [
                for (final child in children)
                  if (child is! RefusalNote || child.reasons.isNotEmpty) child,
              ],
            ),
          ),
        ),
      ),
    ),
  );
}

/// The button a step ends with.
class _Go extends StatelessWidget {
  const _Go(this.label, {required this.busy, required this.onPressed});

  final String label;
  final bool busy;

  /// Null while there is not enough to go on.
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) => FilledButton(
    onPressed: busy ? null : onPressed,
    child: busy
        ? const SizedBox(height: 18, width: 18, child: CircularProgressIndicator(strokeWidth: 2))
        : Text(label, textAlign: TextAlign.center),
  );
}

/// A password, covered until its reader wants to see it.
class _Secret extends StatefulWidget {
  const _Secret({
    required this.controller,
    required this.label,
    required this.fills,
    required this.onChanged,
    this.hint,
    this.error,
  });

  final TextEditingController controller;
  final String label;

  /// What the phone's own password keeper takes it for.
  final String fills;
  final VoidCallback onChanged;
  final String? hint;
  final String? error;

  @override
  State<_Secret> createState() => _SecretState();
}

class _SecretState extends State<_Secret> {
  bool _covered = true;

  @override
  Widget build(BuildContext context) => TextField(
    controller: widget.controller,
    obscureText: _covered,
    autofillHints: [widget.fills],
    autocorrect: false,
    enableSuggestions: false,
    onChanged: (_) => widget.onChanged(),
    decoration: InputDecoration(
      labelText: widget.label,
      helperText: widget.hint,
      helperMaxLines: 4,
      errorText: widget.error,
      errorMaxLines: 3,
      suffixIcon: IconButton(
        onPressed: () => setState(() => _covered = !_covered),
        icon: Icon(_covered ? Icons.visibility_outlined : Icons.visibility_off_outlined),
      ),
    ),
  );
}

/// The name the account is signed in with, so that whoever has several knows which this is.
class _SignsInAs extends StatelessWidget {
  const _SignsInAs(this.name);

  final Object? name;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(Strings.of(context)('recover.signsInAs'), style: text.bodySmall),
        SelectableText(isolated('${name ?? ''}'), style: text.titleMedium),
      ],
    );
  }
}

/// Something to be carried over to another app or place: what it is, itself, and a button that
/// copies it.
class _Boxed extends StatefulWidget {
  const _Boxed({
    required this.title,
    required this.note,
    required this.child,
    required this.copied,
    required this.copy,
    this.onCopied,
  });

  final String title;
  final String note;
  final Widget child;
  final String copied;
  final String copy;
  final VoidCallback? onCopied;

  @override
  State<_Boxed> createState() => _BoxedState();
}

class _BoxedState extends State<_Boxed> {
  bool _copied = false;

  Future<void> _copy() async {
    await Clipboard.setData(ClipboardData(text: widget.copied));
    if (!mounted) return;
    setState(() => _copied = true);
    widget.onCopied?.call();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: colors.muted.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: colors.muted.withValues(alpha: 0.32)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 8,
        children: [
          Text(widget.title, style: text.titleMedium),
          ProseText(widget.note, style: text.bodySmall),
          widget.child,
          OutlinedButton.icon(
            onPressed: _copy,
            icon: Icon(_copied ? Icons.check_rounded : Icons.copy_rounded, size: 18),
            label: Semantics(
              liveRegion: _copied,
              child: Text(_copied ? strings('app.copied') : widget.copy),
            ),
          ),
        ],
      ),
    );
  }
}

/// A key or a code: left to right in either language, with a zero nobody takes for a letter.
class _Letters extends StatelessWidget {
  const _Letters(this.letters);

  final String letters;

  @override
  Widget build(BuildContext context) => SelectableText(
    letters,
    textDirection: TextDirection.ltr,
    style: Theme.of(context).textTheme.bodyLarge?.copyWith(
      height: 1.5,
      fontFeatures: const [FontFeature.tabularFigures(), FontFeature.slashedZero()],
    ),
  );
}
