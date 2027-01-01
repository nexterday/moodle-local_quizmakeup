<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Texts of the plugin in English.
 *
 * @package    local_quizmakeup
 * @copyright  2027 Nexterday {@link https://github.com/nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['ask_until'] = 'You can ask until {$a}.';
$string['backtoquiz'] = 'Back to the quiz';
$string['card_ahead'] = 'Not possible on this date?';
$string['card_later'] = 'Need more time?';
$string['card_missed'] = 'Missed this quiz?';
$string['card_staff'] = 'Makeup requests are on for this quiz.';
$string['documents_none'] = 'None';
$string['documents_person'] = 'Shown in person';
$string['documents_upload'] = 'Uploaded';
$string['earlier'] = 'Earlier requests';
$string['error_busy'] = 'Somebody else is changing this at the moment. Please try again.';
$string['error_changed'] = 'This request has changed in the meantime. Please look at it again.';
$string['error_groupoverride'] = 'A group of this person has other settings in this quiz, and Moodle would use them instead. Change the group override of the quiz first.';
$string['error_nocase'] = 'This request does not exist in this quiz.';
$string['error_notnow'] = 'A request is not possible at the moment.';
$string['error_off'] = 'Makeup requests are switched off on this site.';
$string['error_open'] = 'There is a request for this quiz already.';
$string['error_othergroup'] = 'This person is not in one of your groups.';
$string['error_range'] = 'Enter a number from {$a->from} to {$a->to}.';
$string['error_reason'] = 'Please choose a reason.';
$string['error_wanted'] = 'Choose a time after the present deadline ({$a}), within the next 180 days.';
$string['event_grant_undone'] = 'Grant of a makeup request undone';
$string['event_reason_checked'] = 'Reason of a makeup request accepted';
$string['event_request_declined'] = 'Makeup request declined';
$string['event_request_granted'] = 'Makeup request granted';
$string['event_request_sent'] = 'Makeup request sent';
$string['event_request_withdrawn'] = 'Makeup request withdrawn';
$string['event_settings_updated'] = 'Makeup request settings updated';
$string['group_asking'] = 'Asking';
$string['group_deciding'] = 'Deciding';
$string['group_reminders'] = 'Reminders';
$string['kind_ahead'] = 'The date for you is {$a->date}.';
$string['kind_later'] = 'The quiz is open for you: {$a->date}.';
$string['kind_missed'] = 'This quiz was open for you: {$a->date}.';
$string['message_link'] = 'Open';
$string['message_sent'] = '{$a->name} asks for a new date for the quiz "{$a->quiz}" in the course "{$a->course}".';
$string['message_sent_subject'] = 'New makeup request: {$a->quiz}';
$string['messageprovider:decision'] = 'Decision on your makeup request';
$string['messageprovider:reminder'] = 'Reminders about your makeup date';
$string['messageprovider:staff'] = 'Makeup requests that wait for you';
$string['opened_by_staff'] = 'entered by staff for you';
$string['pluginname'] = 'Quiz makeup requests';
$string['preset_filled'] = 'The form is filled in. Nothing changes before you save.';
$string['preset_office'] = 'Exam office';
$string['preset_office_desc'] = 'The office checks the reason, a teacher sets the date. Documents are shown in person.';
$string['preset_school'] = 'School';
$string['preset_school_desc'] = 'Parents call in, and staff open the case. Students have no form.';
$string['preset_simple'] = 'Simple';
$string['preset_simple_desc'] = 'One teacher decides. Short reasons, no documents.';
$string['presets_intro'] = 'Start with the one that is closest. It fills in the form below, and every value can be changed.';
$string['privacy:metadata:case'] = 'Requests for a new date of a quiz.';
$string['privacy:metadata:case:answer'] = 'What the student was told about the decision.';
$string['privacy:metadata:case:checkedby'] = 'Who accepted the reason.';
$string['privacy:metadata:case:decidedby'] = 'Who decided.';
$string['privacy:metadata:case:docdue'] = 'Until when the document is expected.';
$string['privacy:metadata:case:docstate'] = 'Whether a document is missing or was seen.';
$string['privacy:metadata:case:kind'] = 'Whether the quiz was missed, cannot be taken on its date, or needs more days.';
$string['privacy:metadata:case:misses'] = 'How often the person did not come to a granted date.';
$string['privacy:metadata:case:openedby'] = 'Who sent the request.';
$string['privacy:metadata:case:reason'] = 'The reason chosen from the list.';
$string['privacy:metadata:case:reasontext'] = 'What the student wrote beside the reason.';
$string['privacy:metadata:case:state'] = 'What has become of the request.';
$string['privacy:metadata:case:timechecked'] = 'When the reason was accepted.';
$string['privacy:metadata:case:timecreated'] = 'When the request was sent.';
$string['privacy:metadata:case:timedecided'] = 'When it was decided.';
$string['privacy:metadata:case:userid'] = 'The student.';
$string['privacy:metadata:case:wanted'] = 'The deadline the student asked for.';
$string['privacy:metadata:grant'] = 'What a granted request changed in the quiz.';
$string['privacy:metadata:grant:timecreated'] = 'When it was granted.';
$string['privacy:metadata:grant:timeundone'] = 'When it was undone.';
$string['privacy:metadata:grant:undoneby'] = 'Who undid it.';
$string['privacy:metadata:grant:userid'] = 'The student.';
$string['privacy:metadata:grant:usermodified'] = 'Who granted it.';
$string['privacy:metadata:grant:valuesbefore'] = 'The exception of the student before.';
$string['privacy:metadata:grant:valuesset'] = 'The dates that were granted.';
$string['privacy:metadata:log'] = 'Who did what with a request.';
$string['privacy:metadata:log:action'] = 'What was done.';
$string['privacy:metadata:log:details'] = 'Dates and figures of the change.';
$string['privacy:metadata:log:relateduserid'] = 'The student.';
$string['privacy:metadata:log:timecreated'] = 'When it was done.';
$string['privacy:metadata:log:userid'] = 'Who did it.';
$string['privacy:metadata:messages'] = 'Messages about requests go through the message system of Moodle.';
$string['privacy:metadata:quiz'] = 'Settings of a quiz for makeup requests.';
$string['privacy:metadata:rule'] = 'Rules that grant without a person.';
$string['privacy:metadata:rule:usermodified'] = 'Who saved the rule last.';
$string['privacy:metadata:seat'] = 'Who is expected at a makeup sitting.';
$string['privacy:metadata:seat:came'] = 'Whether the student came.';
$string['privacy:metadata:seat:markedby'] = 'Who noted it.';
$string['privacy:metadata:seat:timemarked'] = 'When it was noted.';
$string['privacy:metadata:seat:userid'] = 'The student.';
$string['privacy:metadata:sitting'] = 'Makeup sittings of a quiz.';
$string['privacy:metadata:sitting:usermodified'] = 'Who saved the sitting last.';
$string['privacy:metadata:timemodified'] = 'When they were saved.';
$string['privacy:metadata:usermodified'] = 'The person who saved the settings last.';
$string['quizmakeup:attendance'] = 'Note who came to a makeup sitting';
$string['quizmakeup:checkreason'] = 'Check reasons and documents of makeup requests';
$string['quizmakeup:decide'] = 'Decide on makeup requests';
$string['quizmakeup:managesittings'] = 'Set up makeup requests and sittings of a quiz';
$string['quizmakeup:request'] = 'Ask for an own new date of a quiz';
$string['quizmakeup:viewoverview'] = 'See makeup requests of all courses of a category';
$string['quizmakeup:viewreasons'] = 'See the reasons of makeup requests';
$string['range'] = '{$a->from} to {$a->to}';
$string['range_until'] = 'until {$a}';
$string['reason'] = 'Reason';
$string['reason_else'] = 'Something else';
$string['reason_family'] = 'Family reasons';
$string['reason_ill'] = 'I was ill or am ill';
$string['reason_otherexam'] = 'Another exam or a class at the same time';
$string['reason_technical'] = 'Technical problem';
$string['reasontext'] = 'What else should we know? (optional)';
$string['reasontext_note'] = 'Please do not write any medical details. Only people who decide on requests read this.';
$string['reasontext_own'] = 'Your text';
$string['request_again'] = 'Ask again';
$string['request_later'] = 'Ask for more time';
$string['request_see'] = 'See your request';
$string['request_send'] = 'Send request';
$string['request_sent'] = 'Your request was sent.';
$string['request_title'] = 'Ask for a new date';
$string['request_withdraw'] = 'Withdraw request';
$string['request_withdraw_sure'] = 'Withdraw this request? Nobody will decide on it then. It still counts as one of your requests for this quiz.';
$string['request_withdrawn'] = 'Your request was withdrawn.';
$string['requests'] = 'Makeup requests';
$string['scope_all'] = 'All quizzes';
$string['scope_categories'] = 'All quizzes in some categories';
$string['scope_chosen'] = 'Only where staff switch it on';
$string['set_askafter'] = 'Days to ask after a missed quiz';
$string['set_askafter_help'] = 'Counted from the moment the quiz closes for this person. 0 means that nobody can ask afterwards.';
$string['set_askahead'] = 'Ask before the date';
$string['set_askahead_help'] = 'For somebody who knows already that the date is not possible, such as a second exam on the same day.';
$string['set_docdays'] = 'Days to hand in the document';
$string['set_docdays_help'] = 'Counted from the request.';
$string['set_documents'] = 'Documents';
$string['set_documents_help'] = 'Whether a document is needed, and how it arrives. Uploaded files are seen only by those who decide, and are deleted after a time the administrator has set.';
$string['set_enabled'] = 'Makeup requests in this quiz';
$string['set_enabled_help'] = 'When this is off, students see nothing and staff get no requests. Dates that were granted already stay.';
$string['set_freetext'] = 'Free text beside the reason';
$string['set_freetext_help'] = 'The form asks not to write down any medical details.';
$string['set_instructions'] = 'Text above the form';
$string['set_instructions_help'] = 'For example whom to call on the day of the exam. Filters such as multi-language content work.';
$string['set_later'] = 'Later deadline without a miss';
$string['set_later_help'] = 'A second kind of request: more days while the quiz is still open.';
$string['set_maxrequests'] = 'Requests per person';
$string['set_maxrequests_help'] = 'How often a person can ask in this quiz. Withdrawn requests count too.';
$string['set_remindhours'] = 'Reminder before the new date, in hours';
$string['set_remindhours_help'] = '0 switches the reminder off.';
$string['set_setattempt'] = 'A grant can give one more attempt';
$string['set_setattempt_help'] = 'For somebody whose attempt was lost, for example through a network fault.';
$string['set_settimelimit'] = 'A grant can change the time limit';
$string['set_settimelimit_help'] = 'Extra time that somebody has already stays either way.';
$string['set_staffdays'] = 'Reminder for staff after days';
$string['set_staffdays_help'] = 'When a request waits longer than this, those who decide get a reminder. 0 switches it off.';
$string['set_studentform'] = 'Students can ask';
$string['set_studentform_help'] = 'Students ask on the page of the quiz. When this is off, only staff open a case, for example after a phone call.';
$string['set_suggestdays'] = 'Suggested date in days';
$string['set_suggestdays_help'] = 'Used when no makeup sitting fits: the new date is suggested this many days from today.';
$string['set_twosteps'] = 'Two steps';
$string['set_twosteps_help'] = 'First somebody with the right to check reasons looks at the reason, then a teacher sets the date.';
$string['settings_title'] = 'Settings for makeup requests';
$string['site_categories'] = 'Course categories';
$string['site_categories_desc'] = 'Quizzes in these categories and in the categories below them take part.';
$string['site_defaults'] = 'Defaults for quizzes';
$string['site_defaults_desc'] = 'What a quiz starts with. A locked setting has the same value in all quizzes, also in those with own settings.';
$string['site_enabled'] = 'Makeup requests';
$string['site_enabled_desc'] = 'Switches the plugin on for the whole site. When it is off, nothing is shown and nobody can ask. Dates that were granted already stay in the quizzes.';
$string['site_reasons'] = 'Reasons to choose from';
$string['site_reasons_desc'] = 'One per line, without medical details. Filters such as multi-language content work. Leave it empty for the built-in list: ill, family, another exam, technical problem, something else. Requests that exist keep the reason they were sent with.';
$string['site_scope'] = 'Quizzes that take part';
$string['site_scope_desc'] = 'For quizzes where nobody has saved own settings. Staff can always switch requests on or off in a single quiz.';
$string['state_checked'] = 'A teacher sets the new date next. You get a message then.';
$string['state_checked_short'] = 'Reason accepted';
$string['state_checked_title'] = 'Your reason is accepted';
$string['state_declined'] = 'Decided on {$a->decided}. If something is unclear, please talk to your teacher.';
$string['state_declined_short'] = 'Declined';
$string['state_declined_title'] = 'Your request was declined';
$string['state_granted'] = 'The quiz is open for you: {$a->date}.';
$string['state_granted_short'] = 'Granted';
$string['state_granted_title'] = 'Your new date';
$string['state_over'] = 'The quiz was open for you: {$a->date}.';
$string['state_over_title'] = 'Your new date is over';
$string['state_sent'] = 'Sent on {$a->sent}. You get a message as soon as somebody has decided.';
$string['state_sent_short'] = 'Waiting';
$string['state_sent_title'] = 'Your request is waiting';
$string['state_withdrawn'] = 'Nobody decides on it any more.';
$string['state_withdrawn_short'] = 'Withdrawn';
$string['state_withdrawn_title'] = 'You withdrew your request';
$string['wanted'] = 'Deadline you ask for';
$string['why_attempt'] = 'You have an attempt in this quiz already. Please talk to your teacher.';
$string['why_late'] = 'The time to ask for a new date is over. Please talk to your teacher.';
$string['why_nodate'] = 'This quiz has no closing date, so there is nothing to ask for.';
$string['why_off'] = 'There are no makeup requests for this quiz.';
$string['why_toomany'] = 'You have asked as often as possible for this quiz. Please talk to your teacher.';
