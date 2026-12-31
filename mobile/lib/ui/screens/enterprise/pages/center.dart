/// The systems a company connects: the catalogue, the way to connect one, an account, and what is set for all of them.
library;

import '../../../../state/app_state.dart';
import '../connect/account_screen.dart';
import '../connect/catalogue_screen.dart';
import '../connect/connect_screen.dart';
import '../connect/holders_screen.dart';
import '../connect/hosts_screen.dart';
import '../connect/keeping_screen.dart';
import '../connect/provider_screen.dart';
import '../connect/source_screen.dart';
import '../connect/stops_screen.dart';
import '../enterprise_modules.dart';

const centerPages = <EnterpriseModule>[
  EnterpriseModule(
    'enterprise.catalogue',
    piece: 'center',
    name: 'catalogue',
    behind: 'enterprise.integrations',
    about: About.company,
    opens: _catalogue,
  ),
  EnterpriseModule(
    'enterprise.provider',
    piece: 'center',
    name: 'provider',
    behind: 'enterprise.catalogue',
    about: About.company,
    opens: _provider,
  ),
  EnterpriseModule(
    'enterprise.account',
    piece: 'center',
    name: 'account',
    behind: 'enterprise.integrations',
    about: About.company,
    opens: _account,
  ),
  EnterpriseModule(
    'enterprise.connect',
    piece: 'center',
    name: 'connect',
    behind: 'enterprise.account',
    about: About.company,
    opens: _connect,
  ),
  EnterpriseModule(
    'enterprise.source',
    piece: 'center',
    name: 'source',
    behind: 'enterprise.integrations',
    about: About.company,
    opens: _source,
  ),
  EnterpriseModule(
    'enterprise.hosts',
    piece: 'center',
    name: 'hosts',
    behind: 'enterprise.integrations',
    about: About.company,
    opens: _hosts,
  ),
  EnterpriseModule(
    'enterprise.stops',
    piece: 'center',
    name: 'stops',
    behind: 'enterprise.settings',
    about: About.company,
    opens: _stops,
  ),
  EnterpriseModule(
    'enterprise.keeping',
    piece: 'center',
    name: 'keeping',
    behind: 'enterprise.settings',
    about: About.company,
    opens: _keeping,
  ),
  EnterpriseModule(
    'enterprise.holders',
    piece: 'center',
    name: 'holders',
    behind: 'enterprise.settings',
    about: About.company,
    opens: _holders,
  ),
];

CatalogueScreen _catalogue(
  AuthController auth,
  FiltersController filters,
  Map<String, String> at,
) => CatalogueScreen(auth: auth, filters: filters, start: at);
ProviderScreen _provider(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ProviderScreen('${at['provider']}', auth: auth, filters: filters);
AccountScreen _account(AuthController auth, FiltersController filters, Map<String, String> at) =>
    AccountScreen(numberIn(at, 'account') ?? 0, auth: auth, filters: filters, part: at['part']);
ConnectScreen _connect(AuthController auth, FiltersController filters, Map<String, String> at) =>
    ConnectScreen(numberIn(at, 'account') ?? 0, auth: auth, filters: filters);
SourceScreen _source(AuthController auth, FiltersController filters, Map<String, String> at) =>
    SourceScreen(numberIn(at, 'source') ?? 0, auth: auth, filters: filters, part: at['part']);
HostsScreen _hosts(AuthController auth, FiltersController filters, Map<String, String> at) =>
    HostsScreen(auth: auth, filters: filters);
StopsScreen _stops(AuthController auth, FiltersController filters, Map<String, String> at) =>
    StopsScreen(auth: auth, filters: filters);
KeepingScreen _keeping(AuthController auth, FiltersController filters, Map<String, String> at) =>
    KeepingScreen(auth: auth, filters: filters);
HoldersScreen _holders(AuthController auth, FiltersController filters, Map<String, String> at) =>
    HoldersScreen(auth: auth, filters: filters);
