# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## 1.0.0 - 2027-01-02

First release, for Moodle 5.0 to 5.3.

### Added
- Settings per quiz with three presets, defaults and locks for the site, and the choice which quizzes take part.
- User overrides are completed, never replaced: extra time, attempts and a password that somebody else has set stay.
- A granted date applies even when a group of the person has other dates.
- Undo brings back what was there before and leaves later changes of others alone.
- Students ask for a new date on the page of the quiz: after a missed quiz, before the date, or for a later deadline. They choose from a short list of reasons, see the state and can withdraw.
- Staff who can do the next step get a notification. No message contains a reason.
- Case card for staff: who, what was missed, the reason and a suggested date that needs one click. Another date, time limit or number of attempts can be granted instead.
- Sittings with time, room and places. The next one that fits is suggested, and the last place is given only once. A moved sitting moves the quiz of everybody who is expected.
- Extra time of a person is added to each new date.
- Hints on the card: another quiz or deadline at the same time, a hidden quiz, questions that others know already, and review options that show them too early.
- Undo for single dates and for a whole list, as long as the person has not begun. After a whole list is undone, only those who had asked themselves wait again.
- The same new date for many people, with a preview of each change that also counts the free places. The work runs in the background and can be interrupted.
- Staff can open a case for somebody who has called.
- Hooks for other plugins: `request_changed` and `collect_sittings`.
- Documents: none, shown in person or uploaded. Only the student and those who decide can open them, always as a download. Staff can ask for one again.
- List of a sitting: who is expected, who has begun the quiz, who came. Whoever did not come goes back to those who decide.
- Reminders before the new date, for a missing document, and for staff when requests wait.
- Documents, reasons and whole requests are deleted after times that the site sets.
- Automatic grants for simple requests, off by default: asked before the date, first request in the course, a new date that is near. Everything that would show a note to staff still waits for a person.
- Overview of all courses of a category or the site, by course and by age, with a CSV file. Reasons are never part of it.
- Administrators can save the settings of a quiz as a preset for the whole site.
- Backup, restore and copies: settings always, requests and sittings with user data, documents never.
- Course reset, deleted accounts, and export and deletion through the privacy tools of Moodle.
- Guides for teachers and students, administrators, and developers of other systems.
