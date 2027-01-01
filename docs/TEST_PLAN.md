# Test plan

Written so that somebody who does not know the plugin can repeat the tests. Case numbers never change; new cases get the next free number. Tick your own copy, the boxes here stay empty.

| | |
|:--|:--|
| Tester | |
| Date | |
| Plugin version | |
| Moodle, PHP, database | |
| Browser and device | |

## Automatic tests

From the Moodle root:

```bash
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite local_quizmakeup_testsuite
```

A single test: `vendor/bin/phpunit --filter test_extra_time_survives local/quizmakeup/tests/local/override_writer_test.php`. From Moodle 5.1 on the plugin lies under `public/`. A pass is a line `OK` without skipped or risky tests.

Browser tests, with a browser and the `behat_` settings in `config.php`:

```bash
php admin/tool/behat/cli/init.php --axe
vendor/bin/behat --config <behat_dataroot>/behatrun/behat/behat.yml --tags @local_quizmakeup
```

`init.php` prints the exact command for your site. A pass says `9 scenarios (9 passed)`. They cover TP-30, TP-32, TP-50, TP-56, TP-57, TP-70, TP-130 and the accessibility of the pages they open.

## Smoke test, about 15 minutes

One quiz that closed yesterday, one teacher, two students.

- [ ] **TP-01** Nothing shows before the plugin is switched on.
- [ ] **TP-02** The preset *Simple* is saved for the quiz.
- [ ] **TP-30** A student asks for a new date.
- [ ] **TP-31** The teacher has a message without the reason.
- [ ] **TP-50** One click grants the date, and the student can begin then.
- [ ] **TP-57** Undo brings the old dates back.
- [ ] **TP-56** A declined request shows the answer.
- [ ] **TP-32** The student withdraws the next request.
- [ ] **TP-70** *Many at once* shows both students and grants after cron has run.
- [ ] **TP-59** A student opens `cases.php` by address and is refused.
- [ ] **TP-141** A copy of the quiz has the settings and no request.

## Test data

| What | Values |
|:--|:--|
| Course | Physics 101: Mechanics & Energy, separate groups A and B |
| Staff | Alex Weber (editing teacher, no group), Sam Baumann (non-editing teacher, group A), Robin Meier (manager of the category) |
| Students | Mia Keller (A), Luca Brunner (B), ten more in turns |
| Midterm: mechanics & energy | closed two days ago, 60 minutes, one attempt |
| Worksheet: heat and work | open for two more days, no limits |
| Final exam: optics | in ten days, 90 minutes, one attempt |

## Settings

- [ ] **TP-01 First use.** Install. Nothing shows on any quiz page. Switch the plugin on: still nothing, because no quiz takes part yet.
- [ ] **TP-02 Presets.** As Alex open *More > Makeup requests* of the midterm. Choose "Exam office": the form is filled in and says that nothing is saved. Leave the page and come back: old values. Choose it again and save.
- [ ] **TP-03 Locked by the site.** Lock "Two steps" to "No". The form of the midterm shows it as text, and the quiz follows the site although "Yes" was saved.
- [ ] **TP-04 Scope.** Choose "All quizzes in some categories" and the parent of the course category. The worksheet takes part. Switch it off in the worksheet: it stays off.
- [ ] **TP-05 Refused.** Mia and Sam open the address of the settings page: "no permission", no empty page.

## Dates in the quiz (automatic: `override_writer_test.php`)

- [ ] **TP-10 Extra time stays.** Luca has an override with 90 instead of 60 minutes. Grant a new date. The override now has the new date and still 90 minutes.
- [ ] **TP-11 Group with other dates.** Group A has an override that closes the quiz yesterday. Grant Mia exactly the closing time of the quiz. The quiz is open for her.
- [ ] **TP-12 Undo.** Undo the date of TP-10. The old closing time and the 90 minutes are there.
- [ ] **TP-13 Changed by hand meanwhile.** Grant a date, change the closing time by hand, undo. The closing time set by hand stays, the opening time goes back.
- [ ] **TP-14 Due date (Moodle 5.3).** The quiz has a due date ten minutes before it closes. After a grant, the due date is ten minutes before the new closing time.
- [ ] **TP-15 Running attempt.** Move the closing time while an attempt runs. The timer of the attempt follows after a reload.

## On the page of the quiz

- [ ] **TP-20 Beside others.** With another plugin that shows a box under the description, both boxes are there. Try Boost and Classic.
- [ ] **TP-21 Extra time from another plugin.** With `local_accommodation`, give Noah 25 percent more time before the quiz. Let him miss it, grant a sitting of 90 minutes: open for 113 minutes, limit 113 minutes. Run the tasks of the other plugin: nothing changes. Undo: his old exception is back.
- [ ] **TP-22 Extra time entered too late.** The same, but enter it after the quiz was missed. The new date has no extra time; add it under *Grant another date*.

## Asking for a new date

- [ ] **TP-30 Missed quiz.** As Mia open the midterm. The box says "Missed this quiz?" and until when she can ask. Send without a reason: the form says what is missing. Choose "I was ill", write `Back on Thursday. <b>bold</b> & p<0.05`, send. The text appears as typed, not in bold.
- [ ] **TP-31 State.** The quiz page shows "Your request is waiting", without the reason. Alex has a notification that names Mia and the quiz, but not the reason.
- [ ] **TP-32 Withdraw.** Withdraw and confirm. The page offers to ask again. Send a second request and withdraw it: two requests are the limit, no third one.
- [ ] **TP-33 Two tabs.** Open the form in two tabs and send both. The second tab shows the request of the first, there is only one.
- [ ] **TP-34 Later deadline.** As Luca open the worksheet, which is still open. "Need more time?" asks for a deadline. One before the present deadline is refused.
- [ ] **TP-35 Before the date.** The final exam in ten days shows "Not possible on this date?".
- [ ] **TP-36 After an attempt.** Hand in the worksheet. The box is gone.
- [ ] **TP-37 Own closing time.** Give Noah an override that closes the midterm in one hour. He sees "Need more time?", after the hour "Missed this quiz?".
- [ ] **TP-38 Last day.** Set "Days to ask after a missed quiz" to 1. Two days after the quiz there is no box, and the address of the form says that the time is over.
- [ ] **TP-39 Not for others.** Alex, Sam and a guest open the address of the form: "no permission".
- [ ] **TP-40 Own list of reasons.** Enter `Illness & accident` and `Military service` in the site settings. The form shows these two. Empty the list: older requests keep their reason.

## Deciding (automatic: `grants_test.php`, `sittings_test.php`)

- [ ] **TP-50 One click.** Mia has missed the quiz and asked. As teacher open *Makeup requests* > *Decide the next one*, then *Grant this date*. The next waiting request opens. Mia sees the new date above the quiz and in a message.
- [ ] **TP-51 Two teachers.** Open the same request in two browsers. Grant in the first, decline in the second. The second is told that something has changed, and the date stays.
- [ ] **TP-52 Extra time.** Noah has an override with 15 minutes more time. Grant him a sitting from 9:00 to 10:30. The quiz is open for him until 10:45, and his time limit stays.
- [ ] **TP-53 Same time.** Create another quiz at the time of the suggested date. The card names it with its course. In a course the teacher cannot open, only "Another quiz or deadline" appears. An own date at that time has to be saved twice.
- [ ] **TP-54 Last place.** A sitting with one place, two requests, two browsers. Only one gets it, the other is told that no place is free.
- [ ] **TP-55 Move a sitting.** Change time and room of a sitting with two people. After the next cron run both have the new time in the quiz, and a message with the new room.
- [ ] **TP-56 Decline.** Without a text nothing is sent. With `Ask the office, p<0.05` the student reads exactly this.
- [ ] **TP-57 Undo.** Undo a grant: the quiz shows the old dates, and the request waits. After the student has begun there is no undo.
- [ ] **TP-58 Two steps.** Switch on *Reason and date in two steps*. The teacher without the right for reasons waits, the office accepts the reason, then the teacher grants.
- [ ] **TP-59 Refused.** As student open `cases.php`, `case.php`, `new.php`, `bulk.php`, `sittings.php` and `sitting.php` by address, as tutor the first four and `sittings.php?action=edit`. Each says that the permission is missing.
- [ ] **TP-60 Groups.** With separate groups a tutor who may decide sees only requests of the own group, also by address. A tutor in no group is told why the list is empty.
- [ ] **TP-61 Summer time.** A quiz on Friday at 9:00 before the clocks change. The suggested date a week later is at 9:00 too.

## Many at once (automatic: `bulk_test.php`)

- [ ] **TP-70 Bus strike.** *Many at once* for everybody who has missed the quiz. The preview shows each person with the old and the new date. After the next cron run each has one grant, and the teacher gets one message.
- [ ] **TP-71 Stopped in the middle.** Stop cron during the work and start it again. Nobody has two grants.
- [ ] **TP-72 Undo all.** Undo the list after one person has begun. Everybody else has the old dates, this person keeps the new one.
- [ ] **TP-73 Right lost.** Take the role away between the confirmation and the next cron run. Nothing is granted.
- [ ] **TP-74 No reason chosen.** The form is not sent before a reason is chosen.
- [ ] **TP-75 Too few places.** Choose a sitting with two free places for ten people. The preview names two with a new date, and eight for whom no place is free.
- [ ] **TP-76 Who never asked.** Mia has asked, Luca has not. Grant both the same date in one list and undo it. Mia waits again. Luca does not, and reads that the new date was taken back.

## Documents (automatic: `documents_test.php`)

- [ ] **TP-80 Upload.** Set *Documents* to *Uploaded*. Mia asks and adds `note.pdf` in the same form. Luca asks without, and hands it in later on the page of his request.
- [ ] **TP-81 Opened by address.** Copy the address of `note.pdf`. Mia and the teacher get a download. Luca, the tutor and somebody who is not logged in do not. The log names each member of staff who has opened it.
- [ ] **TP-82 Asked for again.** As teacher press *Ask for it again*. The file is gone, and Mia gets a message with the new last day.
- [ ] **TP-83 In person.** Set *Shown in person*. The student sees until when, the teacher presses *Document is here*.
- [ ] **TP-84 Withdrawn.** Mia withdraws. The file is deleted at once.
- [ ] **TP-85 Wrong file.** A `.docx`, a fourth file and a file above the limit are refused by the form.

## Who came (automatic: `attendance_test.php`)

- [ ] **TP-90 The list.** Open a sitting before it begins: names and extra time, nothing to mark. After the beginning note who came. Somebody who has begun the quiz is set to *Came* already.
- [ ] **TP-91 Did not come.** Note Amina as absent. Her request waits again with one miss, those who decide get a message, and Amina reads that somebody decides what happens next.
- [ ] **TP-92 Corrected.** Set Amina to *Came*. Her request is granted again.
- [ ] **TP-93 Own group.** A tutor with separate groups sees only the own people in the list.

## Reminders and deletion (automatic: `reminders_test.php`)

- [ ] **TP-100 Before the date.** With 24 hours set, a student with a date in three days gets one message on the second day. Somebody whose date was granted today for tomorrow gets none.
- [ ] **TP-101 Requests that wait.** After three days each teacher gets one message with the number, not one per request.
- [ ] **TP-102 Deletion.** Set the three times under *Deletion* to 1, 2 and 3 days. Documents, reasons and requests disappear one after the other, the date in the quiz stays.

## Without a person (automatic: `rules_test.php`)

- [ ] **TP-110 Granted at once.** In *Final exam: optics*, ten days ahead and with nothing shown to students after it closes, switch on *Grant some requests automatically*. Elif asks because of another exam and reads the new date on the same page. The teacher finds *A rule granted a date* under *What has happened* and can undo it.
- [ ] **TP-111 The second request.** Elif asks in another quiz of the course. It waits. Withdrawing the first one does not change that.
- [ ] **TP-112 Left to people.** One by one: a missing document, two steps, another quiz at the suggested time, all places taken, answers shown after the quiz has closed. Each request waits.

## Overview (automatic: `overview_test.php`)

- [ ] **TP-120 Category.** As manager of a category open *Makeup requests: overview* in its menu. Courses are ordered by the oldest request. Choose a course, then *7 days or longer*.
- [ ] **TP-121 Not everybody.** Take the right to see all groups away in one course. That course disappears, and a line says that one is left out.
- [ ] **TP-122 The file.** Download the CSV and open it in a spreadsheet. No reason anywhere, a quiz named `=1+1` stays text. The log has an entry with the number of requests.
- [ ] **TP-123 Refused.** Teacher and student open `office.php` by address and read that the permission is missing.

## Presets of the site

- [ ] **TP-130 Saved and used.** As administrator save the settings of a quiz as *Lab exam*. A teacher chooses it in another quiz, sees no *Delete*, and saves. Delete the preset: both quizzes keep their settings.

## Copies, reset and privacy (automatic: `backup_test.php`, `provider_test.php`)

- [ ] **TP-140 Restored.** Back up *Physics 101* with users and restore it as a new course that starts a week later. Settings, requests and sittings are there, the sitting is a week later, the document is missing, nobody gets a message. Undo a grant in the copy.
- [ ] **TP-141 Duplicated.** Duplicate the quiz. It has the settings and no request.
- [ ] **TP-142 Reset.** Reset the course with *Delete all user overrides*. Requests and sittings are gone, the settings stay.
- [ ] **TP-143 Own data.** As data protection officer export the data of Mia: her requests with dates, history and document, no name of a teacher.
- [ ] **TP-144 Deleted.** Delete the data of the teacher. The history of the request says *Somebody who is no longer known here*.

## Life of a request (automatic: `flow_test.php`)

- [ ] **TP-150 Each preset.** Ask, decide and begin the quiz once with *Simple*, *Exam office* and *School*. In *School* the student has no form and staff open the case.
- [ ] **TP-151 Settings changed on the way.** Mia has asked. Switch on documents and two steps. Her request can still be decided, and nothing is lost.
- [ ] **TP-152 Suspended.** Suspend Luca in the course after his date was granted. He cannot open the quiz and gets no reminder. Make him active again: the date is still there.

## Real test

A trial on a running site, from the request to the undo.

**Data.** `tests/trial/trial.php` is in the repository, not in the download. On a test site:

```bash
php local/quizmakeup/tests/trial/trial.php
```

It makes the course *Physics 101: Mechanics & Energy* with ten students in two separate groups and a midterm that everybody has missed. Half of them ask, with texts like `p<0.05 & <b>x</b>`. Then it grants a date to all, stops after a third, starts again, and undoes everything. Another number can be given: `trial.php 400`. A second value sets the password of `trial1`, `trial2` and so on, to look at the pages as one of them.

**Pass.** Each line of the result ends with `ok`: one exception per person, no doubles, nothing left after the undo, and only those who asked wait again.

**By hand afterwards.** As teacher look at the list, a card, *Many at once* and *Sittings* at a width of 390, 768, 1366 and 1920 pixels. As student look at the quiz and the request on a phone. Back up the course and restore it (TP-140). Let cron run and look for failed tasks.

**Failures on purpose.** The stop in the middle is part of the script. Add TP-51 (two teachers), TP-54 (last place) and TP-73 (right lost).

**Figures** of version 1.0.0, 1 January 2027, PHP 8.3, PostgreSQL, on a laptop that was busy with other work:

| Step | 10 people, 5.0 | 10 people, 5.3 | 400 people, 5.0 | 400 people, 5.3 |
|:--|--:|--:|--:|--:|
| Find who has missed it | 0.01 s | 0.02 s | 0.55 s | 0.45 s |
| Preview | 0.09 s | 0.11 s | 3.44 s | 3.40 s |
| Grant, with one stop | 0.18 s | 0.17 s | 7.2 s | 6.6 s |
| Undo all | 0.10 s | 0.11 s | 4.2 s | 3.9 s |

Backup of the course with 400 people took 2 to 3 seconds, restore 4 to 6 seconds.

## Tracing a fault

- **No card on the quiz page:** *Site administration > Plugins > Local plugins > Quiz makeup requests* (switched on, which quizzes), the settings of the quiz, its closing date, and whether the person has an attempt.
- **The quiz is not open at the new date:** *Overrides* in the quiz. The table `quiz_overrides` has one row per person; `local_quizmakeup_grant` holds what was there before.
- **Granted for many, nothing happens:** cron. The table `task_adhoc` shows what waits, *Task logs* what failed.
- **Who did what:** *What has happened* on the card, and the log of the course.
- **A card that fails** never stops the quiz. With developer debugging the quiz page names the fault.

A report needs the versions of Moodle and the plugin, the settings of the quiz, the dates and exceptions of the person, and the steps. No reasons and no names of students, please.
