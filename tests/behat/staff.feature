@local @local_quizmakeup @javascript
Feature: Staff set up sittings and grant dates to many people
  In order to organise one makeup date for everybody
  As a teacher
  I need sittings with places and a way to grant a date to many people at once

  Background:
    Given the following config values are set as admin:
      | enabled | 1   | local_quizmakeup |
      | scope   | all | local_quizmakeup |
    And the following "users" exist:
      | username | firstname | lastname | email             |
      | tess     | Tess      | Weber    | tess@example.com  |
      | mia      | Mia       | Keller   | mia@example.com   |
      | noah     | Noah      | Rossi    | noah@example.com  |
      | robin    | Robin     | Meier    | robin@example.com |
    And the following "courses" exist:
      | fullname    | shortname |
      | Physics 101 | PHY101    |
    And the following "course enrolments" exist:
      | user | course | role           |
      | tess | PHY101 | editingteacher |
      | mia  | PHY101 | student        |
      | noah | PHY101 | student        |
    And the following "activities" exist:
      | activity | course | name    | idnumber | timeopen         | timeclose          | attempts |
      | quiz     | PHY101 | Midterm | midterm  | ##3 days ago##   | ##2 days ago##     | 1        |
      | quiz     | PHY101 | Final   | final    | ##+20 days##     | ##+20 days 2 hours## | 1        |

  @accessibility
  Scenario: A sitting is suggested, and many people get the same date
    Given I am on the "Midterm" "local_quizmakeup > sittings" page logged in as tess
    When I click on "New sitting" "link"
    And I set the following fields to these values:
      | timeopen[year]  | ## +1 year ## %Y ## |
      | timeclose[year] | ## +1 year ## %Y ## |
      | Room            | Lab <1>             |
      | Places          | 2                   |
    And I press "Save changes"
    Then I should see "Lab <1>"
    And the page should meet accessibility standards
    And I click on "Many at once" "link"
    And I set the field "Reason" to "Technical problem"
    And I press "Show changes"
    And I should see "People who get a new date: 2."
    And the page should meet accessibility standards
    And I press "Grant 2 dates"
    And I should see "The work goes on in the background."
    And I run all adhoc tasks
    And I click on "Requests" "link" in the ".quizmakeup-nav" "css_element"
    And I click on "Granted (2)" "link"
    And I should see "Noah Rossi"

  Scenario: The preset of an exam office asks for a document
    Given I am on the "Midterm" "local_quizmakeup > setup" page logged in as tess
    When I click on "Exam office" "link"
    And I should see "The form is filled in."
    And I press "Save changes"
    And I am on the "Midterm" "local_quizmakeup > request" page logged in as mia
    And I click on "I was ill or am ill" "radio"
    And I press "Send request"
    Then I should see "Still missing."

  Scenario: An administrator saves a preset for the site and deletes it again
    Given I am on the "Midterm" "local_quizmakeup > setup" page logged in as admin
    When I press "Save changes"
    And I set the field "Save the stored settings of this quiz as a preset for all quizzes" to "Lab & <b>exam</b>"
    And I press "Save preset"
    Then I should see "The preset is saved."
    And I should see "Lab & <b>exam</b>"
    And I am on the "Final" "local_quizmakeup > setup" page
    And I click on "Lab & <b>exam</b>" "link"
    And I should see "The form is filled in."
    And I press "Save changes"
    And I press "Delete the preset Lab & <b>exam</b>"
    And I should see "The preset is deleted."
    And I should not see "Lab & <b>exam</b>"
