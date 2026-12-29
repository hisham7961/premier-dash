# What is pressed, filled in, chosen and waited for

Which part stands for what, in which order a form asks, and which words stand on a button. The parts are in `backend/resources/js/components/`; their look comes from `design/tokens.json` and from `components/ui/controls.css`, where the ground of every control is written once.

A field is a hollow in the piece it stands in and takes its light from below. A button is a pebble on it and takes its light from above. So one sees what is written into and what is pressed before a word is read.

What cannot be used now has a ground of its own (`--shut`) with words that are still read easily on it (`--on-shut`). It is never made pale, and never lime. Why it is shut is said beside it.

A note (`ui/NoteLine.vue`) is cut between two sentences and never within one. In a narrow box an amount keeps the room for its figures and its currency goes under it; the cells of a code become narrower with their digits; the name of a file goes on to a second line by whole words.

## Which part for what

### Pressed

| Part | For | Never |
|---|---|---|
| `UiButton variant="signal"` | The one act a window waits for: sign in, send, ask, switch the second step on | Twice in a window, or beside a block of lime |
| `variant="primary"` | The act of a piece or of a dialog. It stands on bone, as whatever is chosen does | As decoration of a list: a row has `secondary` or `sm` |
| `variant="secondary"` | What stands beside it, and the act of a row | |
| `variant="ghost"` | The way back or out | For an act that changes something |
| `variant="danger"` | The last press before something is gone, inside its dialog | On the page itself |
| `variant="danger-quiet"` | The press that opens that dialog | Without a dialog after it |
| `UiButton to` | A way that weighs as much as an act, such as back to one's own start. It is a link | For what changes something |
| `UiButton icon`, `done`, `loading` | A mark before the words; a tick for as long as it is told; the wait for an answer, which keeps the keyboard where it is | A mark in place of words where there is room for words |
| `ui/DropMenu.vue` | More than two further acts on one thing | For the act somebody came for |

### Filled in

| Asked for | Part |
|---|---|
| A few words, a number | `UiField` round `UiInput`; `numeric` for figures, which takes the digits of either keyboard |
| An amount | `ui/MoneyInput.vue`: the amount and its currency are one box, for neither says anything alone |
| A day | `UiInput type="date"`, which reads as days read on the page |
| From one day to another | `ui/DateRange.vue`: two boxes and the way between them, with how long it is where a sentence for it is handed in |
| One of a few, where the word is enough | `SegmentedTabs`, or a radio in a group |
| One of a few, where a word is not enough | `ui/ChoiceCards.vue`, each with its picture and what follows from it |
| One of many | `UiSelect`; from where one has to look for it, `legal/PickField.vue`, which searches while one types |
| Several | Boxes to tick up to twelve, then `legal/PickSeveral.vue` |
| Yes or no, at once | `UiSwitch`: it holds as soon as it is pressed. Where it holds only after saving it is a box to tick |
| How much of something, where the exact figure is not the point | `ui/RangeInput.vue`, its value over the bead in words |
| Six digits from a telephone | `ui/CodeInput.vue`: one box for the keyboard, the clipboard and the telephone, a cell for each digit |
| A password or a key | `ui/SecretInput.vue`, with the eye |
| A file | `ui/FileDrop.vue`: pressed or let fall on it, a slip with name and size, and how far it is only where the browser says so |
| Long text | `UiTextArea` |

`legal/FormFields.vue` draws a form out of a list (`lib/formFields.js`) with these parts. A new form is a new list, and seldom a new template.

### Waited for, and said

`StateBlock` has the states in three sizes: `depth="line"` in a sentence, the usual one in a list or a tile, `page` where it is all there is.

| State | Says | Offers |
|---|---|---|
| `loading` | The shape of what comes, never a turning ring | nothing |
| `empty` | What would stand here | The next act |
| `error` | What was not possible | Again |
| `old` | What was known last, and that it is not now | Again |
| `forbidden` | What it needs, and whom to ask | The way to one's own start |
| `partly` | That some of it is missing, so that it is not read as the whole | What came |
| `off`, `offline`, `missing`, `unknown` | Each its own, and none of them says "empty" | |

Its drawings are the current of the house: parted round what is not there, torn, held at a gate, hatched where nobody knows. No picture from elsewhere is used.

What was done is said in passing (`ui.toast`), with a way to take it back where there is one. It goes by itself, and stays for whoever points at it or has the keyboard in it. What was refused is said where it was asked: under the box, or over the acts of the form (`RefusalNote`), and never only in passing.

### Opened over the page

| Part | For |
|---|---|
| `UiModal` | One question, or a form of up to about eight boxes |
| `UiModal place="side"` | A thing beside its list: the page stays in sight |
| `legal/ActDialog.vue`, `legal/ActForm.vue` | The same with an act, its refusals, and a question before what was written is lost |

In a small window both rise from the foot, with a handle, and the acts stay in sight.

## The order inside a form

1. **What it is about**, if that is not plain from the page: the person, the contract, the company.
2. **What decides the rest**: the kind, the company. Whatever hangs on it comes after it and appears where it is needed.
3. **What has to be there**, in the order one has it at hand. A paper is typed from its top down.
4. **Days and amounts**, each beside the one it belongs with: from with to, amount with currency.
5. **What nobody has to fill**, behind one line that names it. It opens by itself where something in it is held or was not taken.
6. **What follows from sending it**, in one sentence over the acts, where it is not plain.

Boxes that belong together stand side by side, two in a row at most in a dialog. A long form has steps (`ui/FormSteps.vue`); each step says how much it still wants, and any of them can be gone to. Nothing is taken away because one went back.

A star says what has to be filled. A dot before the name says that the box held something else when the form was opened, so what stands in it is not saved yet. What is wrong is said under the box once the form was sent, and never while one is still typing.

## The words on a button

- What it does, with what it does it to where the page has more than one: "Add a user", "Delete the role". Not "OK", "Yes" or "Submit".
- The same words on the press that opens a dialog, as its title, and on the act that ends it.
- While it waits: what is happening. When it is done: that it is done, for a moment, in the same place.
- The way out is "Cancel" while something would be lost, and "Close" when nothing would.
- Before something grave the dialog names what goes, how many it touches and that nothing brings it back. The act is red, stands last, and carries the verb.
- No arrow, no exclamation mark and no capitals. A mark stands before the words and repeats them.

## By keyboard

Tab goes through the boxes in the order they are read, and the ring round the one in hand is seen on every ground. Enter sends a form from any box of one line. Escape closes what is on top, and asks first where something was written. In a group of which one stands the arrows go from one to the next. After a dialog the keyboard is where it was before.

## Movement

A dialog comes up once and is still. What waits moves for as long as somebody waits and no longer. Where less movement is asked for, everything stands where it would have come to.
