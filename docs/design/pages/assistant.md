# The assistant and the notices

## `assistant`

**The question.** What was answered, on what does it rest, what is not known.

The page has two faces, and which one is open is in the address (`?conversation=`), so that going back leaves a conversation and a link leads to it.

**With nothing open** the box to ask in leads, on the ink tile, with four questions that fill it. Each has the colour of the matter it is about, and a stream runs from it into the box (`assistant/QuestionStreams.vue`). What was asked before stands beside it as rows: the question, the day, how long it is, and only where it is near when it goes or what keeps it. The list is as high as the piece beside it and goes on within itself; where nothing was asked yet it is one line under the box.

**With one open** it is read, not chatted. The question is quiet; the answer is large: its first figure at the size of a page's figure, then its words, its tables without lines between the rows, and its warnings where the server put them. The first figure stands on a block in the colour of the matter it was read from, with how it moved under it (`lib/answerFigure.js`: a triangle, the sign and the server's own words) and at its foot the records it rests on, each a way to its page (`assistant/SourcesRead.vue`). An answer without a figure names them under its words. Last and small stand how many times something was looked up, who answered, with which model and when. An answer for which nothing was looked up says so. A figure and its currency are never parted by the end of a line. The width of the answer decides how it is laid out, since `AnswerTurn.vue` is drawn on the page and in the panel beside a record.

A table draws its first measured column as a bar under the name of each row, hatched where the figure is an estimate; a period is written as its month or day, and the places after the point and the currency are quiet. Where the answer is narrow, each row stands as a block with its columns named. The first question names the conversation and is written once. A refusal is read in the language of the reader alone.

The box is one line while a conversation is read. What to check before acting on an answer is said whole before the first question, and is one press away once a conversation has begun.

A new question brings itself to the top of the window, so its answer is read from its beginning. The box stays at the foot.

While an answer is being made, threads run together for as long as it takes (`assistant/ThinkingStream.vue`); it claims no share of what is done. A question stands on bone, so that what somebody asked and what was answered are never taken for each other. A question that was told to wait goes on in the conversation it waited for, and "New" stands beside the act for whoever means another.

**The files** belong to the question and stand in its box: those it is about and those that want attention are in sight, the others behind one press. Each says what was read out of it, or why nothing was.

**Before something goes** a dialog names what goes with it and that nothing brings it back: a conversation with its turns, a file. The act is the red one, and it says what it does.

## `notifications`

**The question.** What was I told, and what needs me.

**What leads.** When they came: a stream for each of the last seven days on the page, which widens at the hour something came in, with a bead for every notice in the colour of how grave it is (`notices/DaysAndHours.vue`). The hours run from left to right in both languages, as time does everywhere. Beside it on lime, and before it in a small window, how many nobody has read yet, and the one press that marks them. Under it what this person is not told yet, because a quiet list would read as a quiet business.

**What moved.** The notices stand under the day they came, so a row needs only its hour. Where several say the same after one another, the name is written once and what differs is the way in (`lib/notices.js`, `saysTheSame`); whoever listens to the page still hears it each time. A notice for information says no more of itself; a warning and a critical one carry their word. One not read yet has a mark and a heavier name. One that waits for somebody stands on ground of its own with its act at its end. The whole row leads to its page. The bar has no switch of companies or days here: a person is told of every company they hold, whatever is chosen.

**The rules.** First how an alert reaches this person at all, because a rule that is on reaches nobody by a way that is not connected. Then what is switched off, counted, and the rules by the side of the business they speak of, in as many columns as there is room for. A limit stands under its own rule, and an empty one says that it lets every case through. What cannot be switched off comes last.

Where the assistant is not ready, the box says so itself, the examples are shut and no stream runs from them; the reason stands in the tile over the box, where one would type, and over the conversation when one is open.
