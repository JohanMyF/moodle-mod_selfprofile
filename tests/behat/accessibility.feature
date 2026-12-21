@mod @mod_selfprofile @javascript @accessibility
Feature: Check accessibility of SelfProfile learner and teacher pages
  As a course participant
  I need accessible controls and results

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username |
      | teacher1 |
      | student1 |
      | student2 |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity    | name                | course | showresults | jsonimport |
      | selfprofile | Reflection exercise | C1     | 1           | {"schema":"mod_selfprofile","schemaVersion":2,"name":"Reflection exercise","scale":[{"value":1,"label":"Never"},{"value":2,"label":"Rarely"},{"value":3,"label":"Sometimes"},{"value":4,"label":"Often"},{"value":5,"label":"Always"}],"categories":[{"id":"planning","name":"Planning","statements":[{"id":"plan","text":"I plan ahead.","scoringdirection":"normal"},{"id":"delay","text":"I put off planning.","scoringdirection":"reverse"}]}]} |

  Scenario: Check the learner introduction
    Given I log in as "student1"
    And I am on "Course 1" course homepage
    When I follow "Reflection exercise"
    Then the page should meet accessibility standards

  Scenario: Check the scale and progress display
    Given I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Reflection exercise"
    When I follow "Start SelfProfile"
    Then I should see "0 of 2 statements answered"
    And the page should meet accessibility standards

  Scenario: Check the result table after submission
    Given I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Reflection exercise"
    And I follow "Start SelfProfile"
    When I click on "#selfprofile-scale-5" "css_element"
    And I press "Save and continue"
    And I click on "#selfprofile-scale-5" "css_element"
    And I press "Save and continue"
    And I press "Submit SelfProfile"
    Then I should see "3.00" in the "Planning" "table_row"
    And the page should meet accessibility standards

  Scenario: Check teacher access to a report with no submissions
    Given I log in as "teacher1"
    And I am on "Course 1" course homepage
    And I follow "Reflection exercise"
    When I follow "View SelfProfile reports"
    Then I should see "No report data is available yet."
    And the page should meet accessibility standards
