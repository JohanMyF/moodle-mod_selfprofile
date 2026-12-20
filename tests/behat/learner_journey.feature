@mod @mod_selfprofile @javascript
Feature: Learners complete their own SelfProfile questionnaires
  As a learner
  I need my answers to be saved separately and scored correctly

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
    And I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Reflection exercise"
    And I follow "Start SelfProfile"

  Scenario: Leave and return to a partially answered questionnaire
    When I click on "#selfprofile-scale-5" "css_element"
    And I press "Save and continue"
    Then I should see "1 of 2 statements answered"
    And I log out
    And I log in as "student1"
    And I am on "Course 1" course homepage
    And I follow "Reflection exercise"
    And I follow "Continue SelfProfile"
    Then I should see "1 of 2 statements answered"
    And "#selfprofile-scale-5[checked]" "css_element" should exist

  Scenario: A second learner starts without the first learner's progress
    When I click on "#selfprofile-scale-5" "css_element"
    And I press "Save and continue"
    Then I should see "1 of 2 statements answered"
    And I log out
    And I log in as "student2"
    And I am on "Course 1" course homepage
    And I follow "Reflection exercise"
    And I follow "Start SelfProfile"
    Then I should see "0 of 2 statements answered"
    And I should not see "Your SelfProfile results"

  Scenario: Normal and reverse answers contribute equally to the category average
    When I click on "#selfprofile-scale-5" "css_element"
    And I press "Save and continue"
    And I click on "#selfprofile-scale-5" "css_element"
    And I press "Save and continue"
    Then I should see "2 of 2 statements answered"
    When I press "Submit SelfProfile"
    Then I should see "Your SelfProfile results"
    And I should see "Planning"
    And I should see "3.00" in the "Planning" "table_row"
    And I should see "Download PDF"
    When I am on "Course 1" course homepage
    And I follow "Reflection exercise"
    Then I should see "This SelfProfile has already been submitted."
    And I should not see "Continue SelfProfile"
