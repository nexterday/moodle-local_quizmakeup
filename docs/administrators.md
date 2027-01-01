# Guide for administrators

## First steps

1. *Site administration > Plugins > Local plugins > Quiz makeup requests*: switch it on.
2. Choose which quizzes take part: only those where a teacher switches it on, all, or all in some categories. What a teacher has decided for a quiz counts more.
3. Set defaults for new quizzes. The lock beside a setting fixes it for all quizzes, also for those that exist.
4. Check that cron runs. Messages, reminders, grants for many people and the deletion need it.

Own **reasons** go into *Reasons to choose from*, one per line. They replace the built-in list.

**Presets for the whole site:** set a quiz up as you like, save it, and use *Save preset* at the end of its settings page. Up to twelve.

## Who may do what

| Right | Default | For |
|:--|:--|:--|
| `local/quizmakeup:request` | Student | Ask for the own new date |
| `local/quizmakeup:decide` | Editing teacher, manager | Grant, decline, undo. Needs `mod/quiz:manageoverrides` too |
| `local/quizmakeup:checkreason` | Manager | First of two steps, and documents |
| `local/quizmakeup:viewreasons` | Editing teacher, manager | See the reason and the text |
| `local/quizmakeup:managesittings` | Editing teacher, manager | Settings and sittings of a quiz. Needs `mod/quiz:manageoverrides` too |
| `local/quizmakeup:attendance` | Teacher, editing teacher, manager | Note who came |
| `local/quizmakeup:viewoverview` | Manager | Overview of a category or the site, and its file |

With separate groups everybody sees only the own groups. The overview leaves out courses in which the person may not see all groups, and says how many.

An **exam office** that checks reasons needs a role in the category with `checkreason` and `viewoverview`. Without `decide` it cannot set a date.

## Overview

*Makeup requests: overview* is in the menu of each course category and under *Site administration > Reports*. It shows courses, ages and states, never a reason. The CSV file holds the same. Each download is in the log.

## Private data

Reasons can touch health. So the plugin asks for a short reason from a list, never puts it into a message, event, calendar entry or file, and deletes it:

| Setting | Default | Deletes |
|:--|:--|:--|
| Keep documents | 30 days | Uploaded files |
| Keep reasons and answers | 180 days | Reason, text, answer |
| Keep requests | 730 days | The whole request, its history and the list of the sitting |

The days count from the last change; a granted date that is still to come does not count as old. The exception in the quiz stays, because it belongs to the quiz.

- A withdrawn request loses its document at once. A deleted account loses its requests.
- Documents are never in a backup. Reasons are in a backup with user data, unless it is anonymised. Your own copies of database and files follow your rules, not these settings.
- The privacy tools of Moodle export and delete everything about a person. Deleting a teacher keeps the request and forgets the name.

## Course reset

A reset with *Delete all user overrides* of the quizzes deletes requests and sittings as well. A new start date moves the sittings.

## When something does not work

| Seen | Look at |
|:--|:--|
| No messages, no reminders | *Scheduled tasks* and *Ad hoc tasks*, component `local_quizmakeup` |
| "Many at once" stays at the same number | The same list. A grant that is not possible is left out and named in the result |
| The card is missing on the quiz page | The theme replaces the activity header. The menu entry and `request.php?id=` with the id of the activity still work |
| A new date does not count | *Overrides* of the quiz. An exception of the person counts more than one of a group |

Switching the plugin off hides everything and keeps granted dates. Uninstalling deletes the requests and keeps the exceptions in the quizzes.
