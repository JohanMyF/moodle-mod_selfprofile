@mod @mod_selfprofile
Feature: Empty SelfProfile activity
  As a course participant
  I need to see the appropriate options before the questionnaire is ready

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username |
      | teacher1 |
      | student1 |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity    | name       | course |
      | selfprofile | Reflection exercise | C1     |

  Scenario: A teacher can see the import control
    Given I log in as "teacher1"
    When I am on "Course 1" course homepage
    And I follow "Reflection exercise"
    Then I should see "This SelfProfile activity does not yet contain categories and statements."
    And I should see "Import JSON"

  Scenario: A learner cannot start an empty activity
    Given I log in as "student1"
    When I am on "Course 1" course homepage
    And I follow "Reflection exercise"
    Then I should see "This SelfProfile activity does not yet contain categories and statements."
    And I should not see "Import JSON"
    And I should not see "Start SelfProfile"
