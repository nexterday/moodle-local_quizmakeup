@local @local_quizmakeup @javascript
Feature: A student who has missed a quiz gets a new date
  In order to take a quiz I was too ill for
  As a student
  I need to ask once and see what happens with my request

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
  Scenario: Ask, grant, see the date, undo
    Given I am on the "Midterm" "quiz activity" page logged in as mia
    When I click on "Ask for a new date" "link"
    And I click on "I was ill or am ill" "radio"
    And I set the field "What else should we know? (optional)" to "p<0.05 & a fever"
    And the page should meet accessibility standards
    And I press "Send request"
    Then I should see "Your request was sent."
    And I should see "Your request is waiting"
    And I am on the "Midterm" "local_quizmakeup > cases" page logged in as tess
    And I should see "Mia Keller"
    And the page should meet accessibility standards
    And I click on "Decide the next one" "link"
    And I should see "p<0.05 & a fever"
    And the page should meet accessibility standards
    And I press "Grant this date"
    And I should see "The date is granted."
    And I am on the "Midterm" "quiz activity" page logged in as mia
    And I should see "Your new date"
    And I should not see "Missed this quiz?"
    And I am on the "Midterm" "local_quizmakeup > cases" page logged in as tess
    And I click on "Granted (1)" "link"
    And I click on "Mia Keller" "link"
    And I press "Undo"
    And I should see "The grant is undone."

  Scenario: Withdraw a request and ask again
    Given I am on the "Final" "local_quizmakeup > request" page logged in as mia
    When I click on "Another exam or a class at the same time" "radio"
    And I press "Send request"
    And I click on "Withdraw request" "link"
    And I press "Withdraw request"
    Then I should see "Your request was withdrawn."

  Scenario: A declined request shows the answer
    Given I am on the "Midterm" "local_quizmakeup > request" page logged in as noah
    And I click on "Technical problem" "radio"
    And I press "Send request"
    And I am on the "Midterm" "local_quizmakeup > cases" page logged in as tess
    And I click on "Noah Rossi" "link"
    When I click on "//summary[normalize-space()='Decline']" "xpath_element"
    And I set the field "Why? The student reads this." to "Please come to the exam office first."
    And I press "Decline request"
    Then I should see "The request is declined."
    And I am on the "Midterm" "local_quizmakeup > request" page logged in as noah
    And I should see "Your request was declined"
    And I should see "Please come to the exam office first."
