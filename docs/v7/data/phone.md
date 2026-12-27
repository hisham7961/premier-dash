# The pages of the center on the phone

The phone has no table of its own and works out no figure. It draws what `GET enterprise/views` and
`GET enterprise/views/{view}` tell, out of the same sixteen kinds of parts as the web, and asks for a file or a planned
one as the web does.

| What is kept on the phone | Where | How long |
|---|---|---|
| The last answer to each question, with the moment it was heard | in memory (`EnterpriseView.lastAnswers`) | until the reader signs out or the app is closed. It goes earlier when the server says that the page is closed or gone, or that a part of it is closed, and then for every choice of companies |
| Which page of an area was read last | in memory (`EnterpriseView.lastRead`) | the same |

Nothing of an answer is written to the disk of the phone, except a file its reader makes and hands on.

| Companies stay apart | By which test |
|---|---|
| Only the companies in view are asked about, and nothing of one company while several are in view | `enterprise_frame_test.dart::asks for the company in view and no other, with the days`, `enterprise_frame_test.dart::nothing of one company is asked while several are in view` |
| A link to a company that is not the reader's names it and shows no other in its place | `enterprise_frame_test.dart::names a company that is not theirs, and nothing is shown in its place` |
| An answer about the company before, late or not, leaves nothing in the page of the next | `enterprise_views_test.dart::of the company before leaves its shops out of the filters of the next` |
| With the right goes everything the phone kept under it | `enterprise_views_test.dart::nothing is left of a page whose right was taken away` |

| What is held | By which test |
|---|---|
| Every kind and every state in both languages, light and dark, at 360 points and in letters twice as large: nothing runs over, nothing is cut, no figure is torn apart from its sign or currency in Arabic | `enterprise_blocks_test.dart`, `all sixteen kinds are whole`, `every state is whole` |
| Contrast, places to press of 48 points, each with a name; a colour never alone | `who cannot see a part, or not its colours, is told all of it` |
| A kind, a state or a form that is not known harms nothing else | the three tests that begin with `a part` and `a state` |
| Eighteen digits stay eighteen digits; what is missing is not a nought | `an amount of eighteen digits`, `an amount that is missing` |
| No figure is worked out on the phone | `no figure is worked out on the phone` |
| States are told apart, and the choices stay above every one | `enterprise_views_test.dart`, `a state is told apart` |
| Without a connection the last answer stays with its age and no file is made of it; with the right it is gone, also without a connection | `without a connection` |
| What there is to choose belongs to the page and the companies in view, whenever an answer comes, and is gone with the right | `an answer that comes late`, `nothing is left of a page` |
| A movement in its own unit, a very small figure not as nought, the ends of a course written as their figures | `enterprise_blocks_test.dart`, by these words |
| Equal figures have bars of one length; what follows the same activity is the same step, as on the web | `equal figures have bars`, `activities that follow` |
| Order and page of the rows are the server's, and how many there are is said | `the rows`, `a table says how many rows` |
| A file and a planned file carry the question, and a file every row | `a file` |
| Notices, search and the assistant open a page with all the address says | `a link` |
| A part on a dashboard is that part, for its days and the companies that are whole in it, with its age where it is an old answer | `a part on a dashboard` |
| The words are the web's | `strings_parity_test.dart`, and `tools/v6/phone_words.mjs`, which writes them |
| Pages the web has and the phone has not | `enterprise_frame_test.dart` fails for each one; there is none, so no list of them is kept |
