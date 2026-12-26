/// Statements and tables brought by hand, and one of them.
library;

import '../../../../state/app_state.dart';
import '../enterprise_modules.dart';
import '../files/file_screen.dart';
import '../files/files_screen.dart';

const filesPages = <EnterpriseModule>[
  EnterpriseModule(
    'enterprise.files',
    piece: 'files',
    name: 'files',
    behind: 'enterprise.integrations',
    about: About.company,
    opens: _files,
  ),
  EnterpriseModule(
    'enterprise.file',
    piece: 'files',
    name: 'file',
    behind: 'enterprise.files',
    about: About.company,
    opens: _file,
  ),
];

FilesScreen _files(AuthController auth, FiltersController filters, Map<String, String> at) =>
    FilesScreen(auth: auth, filters: filters);
FileScreen _file(AuthController auth, FiltersController filters, Map<String, String> at) =>
    FileScreen(numberIn(at, 'id'), auth: auth, filters: filters);
