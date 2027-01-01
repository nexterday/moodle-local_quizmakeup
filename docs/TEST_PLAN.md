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
