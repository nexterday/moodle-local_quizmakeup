# Quiz makeup requests

> [!NOTE]
> A missed quiz usually ends in a chain of mails and an override that somebody types in by hand. This plugin tries to make that shorter. It is made for fun, and no confirmed science stands behind it.

A student who has missed a Moodle quiz asks for a new date, and a teacher grants it with one click.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="Without the plugin: three mails and a note on paper, and in the end somebody types an override into the quiz by hand. With the plugin: one card says that Mia Keller missed the midterm on Tuesday because she was ill, suggests Thursday at 14:00 in Lab 1, and has the button Grant."></picture>

Students find the form on the page of the quiz. Teachers find *Makeup requests* in the menu of the quiz, and an exam office has an overview of all its courses. The new date is a normal user override of Moodle, so it stays valid even if the plugin is removed.

Version 1.0.0 has not been used for a real exam yet. Try it with a small quiz first, and read [what it cannot do](#what-it-cannot-do).

## What happens when ...

Names and dates in the drawings are examples.

### ... somebody was ill on the day?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-ill-dark.svg"><img src="docs/images/scene-ill-light.svg" width="100%" alt="Three steps. Mia was ill on Tuesday. The page of the quiz asks whether she has missed it, and she chooses a reason. The teacher sees the suggested sitting on Thursday and presses Grant. On Thursday the quiz opens for Mia, and a message has told her so."></picture>

**Student:** chooses a reason from a short list. **Teacher:** one click, or another date, or a refusal with an answer.

### ... that person has extra time?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-extra-dark.svg"><img src="docs/images/scene-extra-light.svg" width="100%" alt="Three steps, drawn as bars of time. Noah has 90 minutes like everybody and 23 minutes of extra time. The makeup sitting lasts 90 minutes. The new date gets the 23 minutes on top, without anybody typing them."></picture>

**Teacher:** nothing to do. An own time limit, more attempts and a password stay as well.

### ... the bus did not come and 60 people are missing?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-bus-dark.svg"><img src="docs/images/scene-bus-light.svg" width="100%" alt="Three steps. Sixty students have missed the quiz because the buses did not run. The preview says that 57 of them get the new date and why three do not. Everything is granted in the background, and the whole group can be taken back."></picture>

**Teacher:** chooses everybody who has missed the quiz, looks at the list, confirms. **Students:** get a message.

### ... the teacher changes their mind?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-undo-dark.svg"><img src="docs/images/scene-undo-light.svg" width="100%" alt="Three steps. The teacher has granted Thursday and wants to take it back. As long as the student has not begun, one click is enough. The quiz is then as it was for this person before, extra time included, and the request waits again."></picture>

**Teacher:** presses *Undo*. Something that a colleague has changed by hand since then is left alone, and the page says so.

### ... somebody misses the new date too?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-again-dark.svg"><img src="docs/images/scene-again-light.svg" width="100%" alt="Three steps. On Thursday the supervisor notes who came: Mia and Omar did, Lea did not. Her request goes back to those who decide and says that she has missed a new date once. There is no second date until somebody has decided."></picture>

**Supervisor:** notes who came. **Teacher:** decides again.

## How it looks in Moodle

One request, with everything needed to decide.

<img src="docs/images/screen-case.png" width="100%" alt="Request of Amina Ali, who has missed the quiz on 30 December from 9:00 to 10:30. Reason: ill, back on Thursday. The next sitting with a free place is Thursday, 7 January, 14:00 to 15:30 in Lab 1, with the button Grant this date. A note says that the review options show the questions to others before that. Below: Grant another date, Decline, What has happened.">

## Who sees the reason

Only people with the right to see it, and only in their own groups. It is never in a message, a calendar entry, the log or a file for the office. The site decides after how many days reasons and documents are deleted. The form asks for no medical details.

## What it cannot do

- **It does not check whether a reason is true.** It only says whether a document is there.
- **The questions stay the same.** The card warns when others have taken the quiz already or can look at the questions. A second version of a quiz is up to you.
- **Extra time has to be there first.** It is taken from the exception of the person in this quiz. Entered later, it has to be added to the new date by hand.
- **No closing date, no request.** Without one there is nothing to miss.
- **Only the quiz of Moodle.** Assignments have their own extensions. In the Moodle app there is no form, students use the browser.

## Set it up

Needs Moodle 5.0 to 5.3 and a working cron.

1. Copy the plugin to `local/quizmakeup` (from Moodle 5.1 on `public/local/quizmakeup`) and open **Site administration**.
2. Switch it on under **Plugins > Local plugins > Quiz makeup requests**. It is off after the installation.
3. In the menu of a quiz open **Makeup requests > Settings** and choose *Simple*, *Exam office* or *School*. Save.
4. If you use rooms, add the dates under **Sittings**.

| You want to | Page |
|:--|:--|
| Ask, decide, grant to many | [Teachers and students](docs/teachers.md) |
| Rights, overview, deletion, course reset | [Administrators](docs/administrators.md) |
| Connect an exam office system | [Other systems](docs/integration.md) |
| Repeat the tests | [Test plan](docs/TEST_PLAN.md) |
| Report a security problem | [Security policy](SECURITY.md) |

## Evidence

Version 1.0.0, January 2027. The steps are in the [test plan](docs/TEST_PLAN.md).

| What | How much |
|:--|:--|
| Unit tests | 99 tests, 566 checks, on Moodle 5.0, 5.1, 5.2 and 5.3, PostgreSQL and MariaDB |
| Browser tests | 9 scenarios, 139 steps in Chrome on the same four versions, with accessibility checks on the main pages |
| Same date for 400 people | Preview in 3.4 seconds, granted in 7, undone in 4. Stopped once in between: nobody had two dates |
| Backup and restore | A course with 400 requests, all of them there afterwards |
| Beside another plugin | Extra time of `local_accommodation` was kept through grant and undo |

Not tried: a real exam with real students, and themes other than Boost and Classic. Try it on your own site first.

## Colophon

| | |
|:--|:--|
| Checks | [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/moodle-local_quizmakeup/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-local_quizmakeup/actions/workflows/ci.yml) |
| Release | [![Latest release](https://img.shields.io/github/v/release/nexterday/moodle-local_quizmakeup?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/moodle-local_quizmakeup/releases), [changes](CHANGELOG.md) |
| Moodle | 5.0 to 5.3, PHP 8.2 to 8.4 |
| Author | [Nexterday](https://github.com/nexterday) |
| Licence | [GNU GPL v3 or later](LICENSE). Use at your own risk. |
