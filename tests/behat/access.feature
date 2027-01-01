@local @local_quizmakeup @javascript
Feature: Only the right people see makeup requests
  In order to keep reasons private
  As an administrator
  I need pages that refuse everybody else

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

  Scenario: A student finds no way to the pages of staff
    When I am on the "Midterm" "quiz activity" page logged in as mia
    Then I should see "Missed this quiz?"
    And I should not see "All requests"
    And "Makeup requests" "link" should not exist

  Scenario: The overview is for the office
    Given the following "system role assigns" exist:
      | user  | role    |
      | robin | manager |
    And I am on the "Midterm" "local_quizmakeup > request" page logged in as mia
    And I click on "Family reasons" "radio"
    And I press "Send request"
    When I am on the "local_quizmakeup > office" page logged in as robin
    Then I should see "Physics 101"
    And I should not see "Family reasons"

  Scenario: Switched off, nothing is left on the quiz page
    Given the following config values are set as admin:
      | enabled | 0 | local_quizmakeup |
    When I am on the "Midterm" "quiz activity" page logged in as mia
    Then I should not see "Ask for a new date"
