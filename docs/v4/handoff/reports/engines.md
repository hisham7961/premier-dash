# engines: reading a scan, scanning a file, sealing what is made

All three gaps are closed on the server, the web and the phone: S31.3, S22.16 and S22.4. **No test was run, no image and no web build was made, and nobody has looked at a picture of a new screen.** Last commit `6840c7aa`, with the integration branch joined at `df5a672c`. Checked on the joined tree: my four migrations back and forward, `php -l` and `pint` on every PHP file that changed, every class my files name, the 16 ways a file comes in, the table of limits, the words of both languages, `vuecheck`, `dart analyze lib`. The new code was called through its real addresses with invented papers, and all of it was rolled back.

## What was built
- **S31.3** Reports, returns, closing packages, evidence and exports are written in a folder that goes with the work and stored sealed, a part at a time, under the key of the originals. A file attached to a question is sealed on arrival too. Downloads, filings sent through a connection and what an adviser takes are read as a stream, and every digest is of the content. `premier:reencrypt` brings all of it to a new key; `premier:seal-files` seals what is there from before and can be stopped and run again. Backups take the files as they lie.
- **S22.16** ClamAV over INSTREAM, a service under the profile `scan` on a network of its own. Off as delivered, and every file says so. Once it is on, a file that was not scanned opens for nobody, older ones included. One with a finding is set aside, told to whoever decides about files, and kept shut or destroyed with a permission, a reason and the password, on the web and the phone. No answer means waiting. A file that is read once and not kept is looked at at the door.
- **S22.4** Tesseract and `pdftoppm` read photographs and scans in Arabic and English, in the background on a lane of their own, wherever the programs and both languages answer. Both clients and a model are told the engine, the certainty of each page, what was left out and which page gave nothing. All of it is a proposal, never surer than its page. `premier:read-scans` reads what was filed before.
- RUNBOOK §8, §10, §11, UPGRADE, DEPLOYMENT, LIMITS, SECURITY, the threat model, and the words that said nothing is read or scanned.

## What recognition read (Tesseract 5.3.4, invented pages, each figure compared with what was drawn)
- English: 99 words in 100, 18 of 20 figures given and right, none wrong. Arabic with 0 to 9: 97 in 100, 15 of 17 right, one wrong (`120.500` came as `120500`); in two other faces 97 and 77 in 100, 13 right, none and one wrong. Both side by side: 98 in 100, 19 of 20 right, one wrong. The same three as telephone photographs: 82 to 92 in 100, 11 to 14 right, up to four wrong.
- Arabic with ٠ to ٩: 50 to 84 in 100 and no figure. What the program knows of Arabic holds two of these ten signs. None is given, the file says so, and that some may be missing without a mark.
- 1.5 to 8 seconds a page and half a gigabyte of memory, a whole one for a large photograph.

## Decided where the brief left it open
- Reading is on where the programs are; `TEXT_RECOGNITION=false` is the way back. A figure read without certainty stands as `[?]` and the next one on the line does not take its place. The text of a law is never taken from a picture, and a law with scanned pages among others names them.
- An address nobody answers at holds every file, and one that is public is sent nothing. A finding is not released: the paper is sent again once the definitions are newer. `admin.decide_files` is in no role as delivered. A name is shown only to who could read the file where it lay.
- A stored file no record names is sealed and not deleted. An older release does not open what is sealed (UPGRADE §6).

## Not built or not tried
- "No network" holds as far as the programs ask nothing of one (traced). Nothing keeps them from one, and the threat model says so. HEIC is kept and not read; handwriting and a third language were not tried.
- Never built or started: the image with the new packages and the pipeline's step in it, the ClamAV container, its full definitions and the 3 to 4 GB they are said to take, the harmless test file, the lane `reading` under a running Horizon. The scanner was tried against ClamAV 1.5.5 with one invented phrase. No model was asked about a recognised file.

## Existing tests changed because the owner's words ask for the opposite ("دعم Encryption at Rest … وحماية المستندات الحساسة")
- Those that opened a made file on the disk open it through its seal and expect the same content. `AttachmentApiTest` tells bytes nobody sealed from another sealed file, `KeyRotationTest` covers made files, `DeploymentDocumentTest` asks for more. Nothing was weakened.

## Written or changed and never run
New: `Feature/Platform/{StoredFilesAreSealed,UploadedFilesAreScanned}Test`, `Feature/Ai/TextRecognitionTest`, `Support/OpensPackages`. Changed: `Architecture/{DeploymentDocument,WordsOfCodes}Test`, `Feature/Access/{PermissionOpensWhatItSays,TaxDoors,TaxGrantsByCompany}Test`, `Feature/Ai/AttachmentApiTest`, `Feature/Budgeting/BudgetApiTest`, `Feature/Intelligence/{ReorderDecision,WhatIfScenario}Test`, `Feature/Legal/{ClosingPackage,CustomReport,PrivilegedPaperGoesOut,RelatedPartyReports,ReportsOfAnEntityWithoutACompany,RuleReports,TaxInCashFlow,TransferPricingWorkpaper}Test`, `Feature/Platform/KeyRotationTest`, `Feature/Reporting/{AdHocExport,BoundedExport,DataFormats,ExportMatchesTheScreen,Export,ScheduledReport}Test`, `Support/{OpensAWorkpaper,PreparesFilings}`. No test of either client.

## Shared files touched
`routes/{api,console}.php`, `bootstrap/app.php`, `config/{premier,horizon}.php`, `phpunit.xml`, `Permissions`, `AuditLogger`, `Notification{Types,Engine,ServiceProvider}`, `GenerateOpenApi`, `UpgradeInstallation`, `ReportRunner`, `SendsExportedFiles`, `CutOffWork`, `Providers/Legal/{FilingDocuments,WorkWatch}`, `Filings/{FilingApproval,FilingCarrier}`, `Legal/Documents/{DocumentDisclosure,DocumentReadings,Reading/*}`, `DataRooms/PaperFitness`, `Closing/ClosingDocuments`, `Legal/Monitoring/{ReadsSourceText,SourceReading,SourceTexts,ChangeView}`, `Http/Support/{StoredFile,RoomProof,RedactedCopies,LegalDocumentView}`, `lang/*/{legal_data_rooms,monitoring}.php`, `router.js`, `endpoints.js`, `i18n/{en,ar}.js`, `SideNav.vue`, `strings.dart`, the pages of papers, letters, sources and the assistant on both clients, `Dockerfile`, `docker-compose.prod.yml`, both env examples, `ci.yml`, `scripts/backup.sh`.

## Seen outside my piece, by reading
- `docs/v4/handoff/FOR_THE_OWNER.md` says that text recognition is off as shipped: only the scanner is. `docs/v4/ARCHITECTURE_AND_REUSE.md` line 165 still speaks of a place for an engine; `TesseractRecognition.php` is it.
- The phone's search by name does not know the pages under Settings, files set aside among them; the web's does.
