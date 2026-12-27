# The Enterprise Connectivity & Operational Intelligence Center: a guide for whoever uses it

The same pages are on the web and on the phone, in English and Arabic. Everything here reads. Nothing you press changes a shop, an advertisement, a payment or a record in Odoo.

ملخّص بالعربية في آخر الصفحة.

## 1. Before there is anything to see

The center is off after an update. The owner turns it on for the installation and then for one company at a time in **Settings of the center** (`/enterprise/settings`). Until then the older parts of Premier Dash work as before.

| Step | Where | Permission |
|---|---|---|
| 1. Turn the center on, then a company | `/enterprise/settings` | `enterprise.administer` |
| 2. Say who may see and do what | Administration, Users | whoever gives permissions there |
| 3. Choose a system | Catalogue (`/enterprise/integrations/catalogue`) | `enterprise.connect` |
| 4. Give it the right to read. The page names the scopes to choose at the provider, and refuses or warns about a key that could do more | the account's own page | `enterprise.connect`, with the password asked again |
| 5. Say which company each store, account or bank belongs to. Nothing is read before | the account's own page | `enterprise.assign_sources` |
| 6. Try it on one day, look at what came, and turn reading on | the account's own page | `enterprise.connect` |

A system that gives no way to read it can still be brought in as a file (`/enterprise/integrations/files`): a statement of a bank, a settlement of a payer, a table. The page shows what it understood before anything is kept, and a file can be taken back whole.

**Seeing an area does not give its figures away.** A permission of the center opens its page. The figures of the books behind it still need the permission they always needed. Where a part is closed to you the page names it and shows the rest.

## 2. How to read any page

- **At the top** stands what to know first, in sentences. What needs you comes before what is only good to know.
- **Company and days** are chosen above and stay while you move between pages. Several companies are added up only if you may see them together, and only in one currency at the rate of each day.
- **A figure always says how sure it is.** *Verified* means every source behind it was read over all its days. *Estimated*, *incomplete*, *stale* and *conflicting* say what stands in the way when you open them. **"Not known" is never a nought.**
- **Press a figure** to see how it is worked out, who tells it, and the records it counts.
- **A table** can be sorted, narrowed and taken as a file with exactly what you see. Large files are written in the background, and you are told when they are ready.
- **Words that are not the same thing**: *ordered* (the shop), *recognised* (the books), *captured* (the payment company took it), *claimed* (an advertising platform says it sold it), *settled* (a payer says it sent it), *received* (it is in the bank). One order is one order in all of them, and they are never added together.

## 3. The nine areas

| Area | Ask it | Good to know |
|---|---|---|
| **Control tower** `/enterprise` | What needs somebody today, in every area? What may come next month? | One place for what the other areas found. It adds nothing up that could be the same sale twice |
| **Integrations** `/enterprise/integrations` | What is connected, was it read well, what is missing? | An account is well only while everything chosen of it can be read. A gap can be read again from here |
| **Data and trust** `/enterprise/data` | Can I believe this figure? Which two sources say different things? | Who is believed is proposed by one person and approved by another |
| **Marketing** `/enterprise/marketing` | What did advertising bring and what was left of it? Where would the next amount bring most? | What platforms claim stands beside what was really sold, never as a sale |
| **Commerce** `/enterprise/commerce` | What did each store, order and article leave? What loses money? | A cost nobody told is named, and that order is in no sum of what is left |
| **Treasury** `/enterprise/treasury` | What is in the bank, what may I use, who owes a payout, what falls due? | Money held back, on its way or lent is never told as free |
| **Supply** `/enterprise/supply` | What is late, what runs out, what does a piece cost once it is here, which lot goes first? | A proposal to move or order goods is a proposal. Nothing is ordered |
| **Technology** `/enterprise/technology` | What does each project bring and cost? Do the services run? What is paid and not used? | Time nobody watched is neither up nor down |
| **Excellence** `/enterprise/excellence` | Where does work wait? What was agreed? What could be better, and what did it bring? | It speaks of work and never of how good a person is |

## 4. What you do here

| You want to | Go to | What happens |
|---|---|---|
| Find out why two sides differ | What does not agree (`/enterprise/cases`) | The case names both sides, what explains the difference and what would close it. Tie the right pair or accept it with a reason. Above a limit a second person agrees |
| Follow one sale to the bank | The way of the money (`/enterprise/money`) | Order, invoice, payment, payout and movement one after the other |
| Say that two articles are one, or not | Which things are one (`/enterprise/matches`) | Your answer stays and no rule changes it. It can be undone |
| Go after money that is missing | Missing money, in Treasury or Commerce | Take it on, write what was done. "Brought back" is said only when the money is seen |
| Make something better and know whether it helped | Improvements, in Excellence | Write down the state before, what was promised and who answers. Somebody else confirms what it was worth |
| Plan a budget | Budgets (`/enterprise/budgets`) | Each version is approved by another person. What was approved stays as it was |
| Try a price, a budget or a later payment | What if (`/what-if`) | Three answers and the lever that matters most. It changes nothing; lay it before the board to decide |
| Write down what a contract promises | Agreements (`/enterprise/agreements`) | One enters it, another verifies it. Then the areas say what happened beside it |
| Write down how something is done here | How things are done here, in Excellence | One version holds at a time. Work begun by an older one ends by it |
| Prepare for a service that fails | When something is gone, in Excellence | What hangs on it, who can take over, and which plan was tried when |

## 5. Being told

Turn the guardians of the areas on under Guardians (`/strategy/guardians`): each is off until somebody does. What several of them see at once is one matter, and each reader is told only the part they may see. Choose for yourself what arrives as a notice, on the phone or in the summary under Notifications. A guardian says what it saw, how sure it is and what could be done. It does nothing by itself.

## 6. When something looks wrong

| You see | It means | Do this |
|---|---|---|
| "Not known" where you expect a figure | Nobody connected tells it, those days were not read, or a rate is missing | Open the figure: it says which one, and leads to where it is mended |
| An old figure with its age | The source was not read lately, or you have no connection | Integrations shows when it last answered and what stopped it |
| "This area is not open to you" | You lack the permission it names | Ask whoever gives permissions |
| A right that ends soon | The provider lets the key run out | Renew it on the account's page. Nothing is lost meanwhile and it goes on where it stopped |
| Two companies' figures you did not expect | You hold both. Choose one above | If you should not hold it, tell whoever gives permissions at once |
| Reading has to stop now | Stops (`/enterprise/settings/stops`) | It ends all questions to one account, one provider or everything. What was recorded can still be read |

## 7. For everybody

Every page can be used with the keyboard alone and is read out in order. No state is told by colour only. Letters can be made twice as large, and movement stops where your device asks for that. In Arabic the pages run from right to left while amounts, codes and dates stay readable the way they are written. Dates are those of the office; the times of a source also say their own zone.

## 8. ملخّص بالعربية

- **ما هو؟** مركز يقرأ المتاجر والإعلانات وشركات الدفع والبنوك والشحن والخدمات السحابية إلى جانب Odoo، ويضعها أمامك في تسعة أقسام. وهو يقرأ فقط: لا يدفع ولا يعلن ولا يغيّر شيئاً في أي نظام خارجي ولا في Odoo.
- **هو مغلق بعد التحديث.** يفتحه المالك من إعدادات المركز، ثم لكل شركة وحدها. وإلى أن يفتحه يعمل كل ما سبق كما كان.
- **ربط نظام:** اختره من الدليل، وأعطه حق القراءة بالصلاحيات التي تذكرها الصفحة، ثم حدّد الشركة التي يتبعها كل متجر أو حساب. لا يُقرأ شيء قبل ذلك. وما لا يمكن ربطه يمكن إدخاله من ملف.
- **كل رقم يذكر مدى الثقة به.** اضغط عليه لترى طريقة حسابه ومصدره وسجلاته. و«غير معروف» لا تعني صفراً.
- **المطلوب والمفوتر والمحصّل والمُدّعى والمسوّى والمستلم** ستة أشياء مختلفة لا تُجمع معاً، والطلب الواحد يُحسب مرة واحدة.
- **ما يحتاج قراراً يمرّ بشخصين:** من يُعتمد قوله، والفروق الكبيرة، والميزانيات، وبنود العقود، وقيمة التحسينات.
- **الحرّاس** مغلقون حتى تشغّلهم، وينبّهون ولا ينفّذون شيئاً.
- **للإيقاف الفوري:** صفحة الإيقاف في إعدادات المركز توقف القراءة من حساب أو مزوّد أو من الجميع، ويبقى المسجَّل متاحاً للقراءة.
