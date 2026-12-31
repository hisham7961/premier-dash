/// Somebody's own second factor, and the devices their account is signed in on.
///
/// The password is asked for before anything changes, and beside it a code as soon as there is a second
/// factor to ask. A new authenticator counts once a code from it was right, so whoever leaves half way
/// has changed nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../data/repositories.dart' show AuthRepository;
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart' show Json, named, rowsOf;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'access_gates.dart';
import 'access_pieces.dart';
import 'door.dart' show DoorSays;
import 'legal/act_sheet.dart';
import 'legal/paper_pieces.dart';

class SecondFactorScreen extends StatefulWidget {
  const SecondFactorScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<SecondFactorScreen> createState() => _SecondFactorScreenState();
}

class _SecondFactorScreenState extends State<SecondFactorScreen> with Acts {
  final _code = TextEditingController();

  /// The authenticator being added, and recovery codes nobody has put away yet. Held by this page and
  /// by nothing else.
  Json? _adding;
  List<String>? _codes;
  bool _copied = false;
  bool _warned = false;

  AuthRepository get _api => AuthRepository(widget.auth.api);

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  /// What came back from an act. The state of the account is the server's to say.
  Future<void> _take(Object answer) async {
    final given = answer is Json ? answer : const <String, dynamic>{};

    setState(() {
      _adding = given['secret'] == null ? null : given;
      _codes = given['recovery_codes'] == null
          ? null
          : [for (final one in listOf(given['recovery_codes'])) '$one'];
      _copied = _warned = false;
      _code.clear();
    });
    if (_adding == null) await widget.auth.refreshSession();
  }

  Future<void> _confirm() async {
    FocusScope.of(context).unfocus();
    Json? answer;
    if (await act(() async => answer = await _api.confirmSecondFactor(digitsOf(_code.text)))) {
      await _take(answer!);
    }
  }

  /// Said to whoever is about to lose the codes. The second time they are taken at their word.
  bool get _mayLeave => _codes == null || _copied || _warned;

  @override
  Widget build(BuildContext context) => PopScope(
    canPop: _mayLeave,
    onPopInvokedWithResult: (popped, _) {
      if (!popped) setState(() => _warned = true);
    },
    child: Scaffold(
      appBar: HeadBar(title: ScreenTitle(Strings.of(context)('secondFactor.title'))),
      body: SectionedPage(
        child: ListenableBuilder(
          listenable: widget.auth,
          builder: (context, _) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: switch ((_codes, _adding)) {
              (final codes?, _) => _shown(context, codes),
              (_, final one?) => _add(context, one),
              _ => [_state(context), _Devices(auth: widget.auth)],
            },
          ),
        ),
      ),
    ),
  );

  /// What protects the account, and gripping into it the step that is this reader's: the second factor where there is none,
  /// new codes where none is left, and otherwise what they still have.
  Widget _state(BuildContext context) {
    final isOn = widget.auth.user?.twoFactorEnabled ?? false;
    Widget lead([Cuts? grip]) => _protects(context, isOn, grip);
    Widget below([Cuts? grip]) => isOn ? _codesLeft(context, grip) : _switchOn(context, grip);

    // The step that is missing stands whole: it needs its whole width to say what it takes.
    return isOn && Gripping.isFor(context)
        ? Gripping(above: lead, below: below)
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [lead(), below()],
          );
  }

  Widget _protects(BuildContext context, bool isOn, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) {
          final says = Text(
            strings(isOn ? 'secondFactor.whenOn' : 'secondFactor.whenOff'),
            style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Text(
                strings(isOn ? 'settings.twoFactorOn' : 'settings.twoFactorOff'),
                style: context.type.headlineSmall,
              ),
              Center(
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxHeight: 220),
                  child: TwoGates(hasSecond: isOn),
                ),
              ),
              grip == null ? says : AboveGrip(grip, child: says),
            ],
          );
        },
      ),
    );
  }

  Widget _switchOn(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final says = Text(strings('secondFactor.onLead'), style: context.type.titleMedium);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              grip == null ? says : BesideGrip(grip, child: says),
              ActRow(done: _take, [
                RecordAct.asking(
                  strings('secondFactor.enable'),
                  () => _sheet(strings, 'on'),
                  primary: true,
                ),
              ]),
            ],
          );
        },
      ),
    );
  }

  Widget _codesLeft(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final left = widget.auth.user?.recoveryCodesLeft;
    final isNone = left == 0;

    return Tile(
      rank: isNone ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) {
          final says = Text(
            left == null
                ? strings('recover.stepCodes')
                : isNone
                ? strings('secondFactor.noneLeft')
                : strings.plural('secondFactor.left', left),
            style: context.type.titleMedium,
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              grip == null ? says : BesideGrip(grip, child: says),
              // Each of them opens the account once.
              if (left != null && left > 0)
                ExcludeSemantics(
                  child: Wrap(
                    spacing: Space.two,
                    runSpacing: Space.two,
                    children: [
                      for (var n = 0; n < left; n++)
                        Icon(Signs.key, size: 22, color: context.hues.teal.ink),
                    ],
                  ),
                ),
              ActRow(done: _take, [
                RecordAct.asking(
                  strings('secondFactor.regenerate'),
                  () => _sheet(strings, 'codes'),
                  primary: isNone,
                ),
                RecordAct.asking(
                  strings('secondFactor.off'),
                  () => _sheet(strings, 'off'),
                  quiet: true,
                ),
              ]),
            ],
          );
        },
      ),
    );
  }

  /// What is asked before one of the three acts, and the act itself.
  Widget _sheet(Strings strings, String what) {
    final (title, body, action, send) = switch (what) {
      'on' => (
        'enable',
        'onLead',
        'next',
        (Json proof) => _api.beginSecondFactor(proof['current_password'] as String),
      ),
      'codes' => ('regenerate', 'codesLead', 'makeCodes', _api.newRecoveryCodes),
      _ => ('offTitle', 'offLead', 'off', _api.switchSecondFactorOff),
    };

    return FormSheet(
      title: strings('secondFactor.$title'),
      body: strings('secondFactor.$body'),
      action: strings('secondFactor.$action'),
      danger: what == 'off',
      asks: (answers) => [
        FormAsk.own(
          'current_password',
          strings('auth.currentPassword'),
          (_, onChanged, error) => SecretField(
            label: strings('auth.currentPassword'),
            onChanged: onChanged,
            error: error,
          ),
          required: true,
        ),
        if (what != 'on') ...[
          if (answers['by_recovery_code'] == true)
            FormAsk.words(
              'recovery_code',
              strings('reauth.recoveryCode'),
              hint: strings('reauth.recoveryHint'),
              required: true,
            )
          else
            FormAsk.own(
              'code',
              strings('reauth.code'),
              (_, onChanged, error) => CodeField(
                label: strings('reauth.code'),
                hint: strings('reauth.codeHint'),
                onChanged: onChanged,
                error: error,
              ),
              required: true,
            ),
          FormAsk.yes('by_recovery_code', strings('reauth.useRecovery')),
        ],
      ],
      send: (answers) => send({
        'current_password': '${answers['current_password']}',
        if (what != 'on')
          if (answers['by_recovery_code'] == true)
            'recovery_code': '${answers['recovery_code']}'.trim()
          else
            'code': digitsOf(answers['code']),
      }),
    );
  }

  List<Widget> _add(BuildContext context, Json adding) {
    final strings = Strings.of(context);
    final filled = _code.text.trim().isNotEmpty;

    return [
      Semantics(
        liveRegion: true,
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: Text(strings('secondFactor.add'), style: context.type.titleMedium),
        ),
      ),
      AuthenticatorKey(adding),
      Tile(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            CodeField(
              controller: _code,
              label: strings('recover.code'),
              hint: strings('recover.codeHint'),
              error: refusals.isEmpty ? null : refusals.join('\n'),
              onChanged: (_) => setState(() {}),
              onDone: () => filled ? _confirm() : null,
            ),
            Act(
              strings('secondFactor.finish'),
              kind: ActKind.main,
              isWide: true,
              isUnderWay: busy,
              onPressed: filled ? _confirm : null,
            ),
            Act(
              strings('app.cancel'),
              kind: ActKind.plain,
              isWide: true,
              onPressed: busy ? null : () => _take(const <String, dynamic>{}),
            ),
          ],
        ),
      ),
    ];
  }

  List<Widget> _shown(BuildContext context, List<String> codes) {
    final strings = Strings.of(context);

    return [
      RecoveryCodes(
        codes,
        note: strings('secondFactor.keepLead'),
        onCopied: () => setState(() => _copied = true),
      ),
      if (_warned && !_copied) DoorSays(strings('recover.uncopied')),
      Act(
        strings('secondFactor.kept'),
        kind: ActKind.main,
        isWide: true,
        onPressed: () => _mayLeave ? setState(() => _codes = null) : setState(() => _warned = true),
      ),
    ];
  }
}

/// Where the account is signed in, so that a device nobody knows can be signed out.
class _Devices extends StatelessWidget {
  const _Devices({required this.auth});

  final AuthController auth;

  /// The one in use first, then the others from the latest used, and those never used at the end.
  static List<Json> _latestFirst(List<Json> sessions) => [...sessions]
    ..sort((a, b) {
      final here = (b['current'] == true ? 1 : 0) - (a['current'] == true ? 1 : 0);

      return here != 0
          ? here
          : '${b['last_used_at'] ?? ''}'.compareTo('${a['last_used_at'] ?? ''}');
    });

  Future<Object?> _end(Json session) async {
    if (session['current'] == true) {
      await auth.signOut();

      return null;
    }

    return AuthRepository(auth.api).endSession(idOf(session['id']));
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: AuthRepository(auth.api).sessions,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final formats = formatsOf(context);
      final isLarge = MediaQuery.textScalerOf(context).scale(10) > 12;
      String when(Object? at) => isolated(formats.momentInList('$at'));

      return RowPanel(
        title: strings('secondFactor.devices'),
        about: strings('secondFactor.devicesBody'),
        // Whoever looks for a stranger finds the ones used last; the old ones are behind their number.
        children: [
          ShortList(first: 6, [
            for (final session in _latestFirst(rowsOf(answer['data'])))
              Padding(
                key: ValueKey(session['id']),
                padding: const EdgeInsets.symmetric(vertical: Space.one),
                // Beside each other, and under each other where the letters are large.
                child: Flex(
                  direction: isLarge ? Axis.vertical : Axis.horizontal,
                  crossAxisAlignment: isLarge
                      ? CrossAxisAlignment.start
                      : CrossAxisAlignment.center,
                  mainAxisSize: isLarge ? MainAxisSize.min : MainAxisSize.max,
                  spacing: isLarge ? 0 : Space.two,
                  children: [
                    Flexible(
                      flex: isLarge ? 0 : 1,
                      fit: isLarge ? FlexFit.loose : FlexFit.tight,
                      child: EntryRow(
                        name: named(session['name']),
                        about: session['last_used_at'] == null
                            ? strings('secondFactor.since', {'when': when(session['created_at'])})
                            : strings('secondFactor.lastUsed', {
                                'when': when(session['last_used_at']),
                              }),
                        state: session['current'] == true
                            ? NewsMark(
                                strings('secondFactor.thisDevice'),
                                news: News.good,
                                sign: Signs.phone,
                              )
                            : null,
                      ),
                    ),
                    ConstrainedBox(
                      constraints: BoxConstraints(maxWidth: isLarge ? double.infinity : 136),
                      // As wide as its word, so that it stands at the end of the row.
                      child: IntrinsicWidth(
                        child: ActRow(done: (_) => SectionedPage.refresh(context), [
                          RecordAct(strings('app.signOut'), () => _end(session), quiet: true),
                        ]),
                      ),
                    ),
                  ],
                ),
              ),
          ]),
        ],
      );
    },
  );
}
