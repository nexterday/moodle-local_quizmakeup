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

$string['card_staff'] = 'Makeup requests are on for this quiz.';
$string['documents_none'] = 'None';
$string['documents_person'] = 'Shown in person';
$string['documents_upload'] = 'Uploaded';
$string['error_busy'] = 'Somebody else is changing this at the moment. Please try again.';
$string['error_groupoverride'] = 'A group of this person has other settings in this quiz, and Moodle would use them instead. Change the group override of the quiz first.';
$string['error_off'] = 'Makeup requests are switched off on this site.';
$string['error_othergroup'] = 'This person is not in one of your groups.';
$string['error_range'] = 'Enter a number from {$a->from} to {$a->to}.';
$string['event_settings_updated'] = 'Makeup request settings updated';
$string['group_asking'] = 'Asking';
$string['group_deciding'] = 'Deciding';
$string['group_reminders'] = 'Reminders';
$string['pluginname'] = 'Quiz makeup requests';
$string['preset_filled'] = 'The form is filled in. Nothing changes before you save.';
$string['preset_office'] = 'Exam office';
$string['preset_office_desc'] = 'The office checks the reason, a teacher sets the date. Documents are shown in person.';
$string['preset_school'] = 'School';
$string['preset_school_desc'] = 'Parents call in, and staff open the case. Students have no form.';
$string['preset_simple'] = 'Simple';
$string['preset_simple_desc'] = 'One teacher decides. Short reasons, no documents.';
$string['presets_intro'] = 'Start with the one that is closest. It fills in the form below, and every value can be changed.';
$string['privacy:metadata:quiz'] = 'Settings of a quiz for makeup requests.';
$string['privacy:metadata:timemodified'] = 'When they were saved.';
$string['privacy:metadata:usermodified'] = 'The person who saved the settings last.';
$string['quizmakeup:attendance'] = 'Note who came to a makeup sitting';
$string['quizmakeup:checkreason'] = 'Check reasons and documents of makeup requests';
$string['quizmakeup:decide'] = 'Decide on makeup requests';
$string['quizmakeup:managesittings'] = 'Set up makeup requests and sittings of a quiz';
$string['quizmakeup:request'] = 'Ask for an own new date of a quiz';
$string['quizmakeup:viewoverview'] = 'See makeup requests of all courses of a category';
$string['quizmakeup:viewreasons'] = 'See the reasons of makeup requests';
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
$string['site_scope'] = 'Quizzes that take part';
$string['site_scope_desc'] = 'For quizzes where nobody has saved own settings. Staff can always switch requests on or off in a single quiz.';
