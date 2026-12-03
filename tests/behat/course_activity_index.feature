@mod @mod_externalassignment
Feature: The course page "External assignments" lists the activities of the course
  In order to find all external assignments of a course
  As a student or teacher
  I need the index page to list every external assignment of the course and link to it

  This is the Behat-level test for GitHub issues #17 ("Index.php page is empty") and #24
  ("Wrong links on index.php page").

  Background:
    Given the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
      | Course 2 | C2        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | 1        | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
      | student1 | C2     | student |
    And the following "activities" exist:
      | activity           | course | name         | externalname | externallink                       | manualgrademax |
      | externalassignment | C1     | First task   | m1-first     | https://www.example.com/assignment | 20             |
      | externalassignment | C1     | Second task  | m1-second    | https://www.example.com/assignment | 20             |
      | externalassignment | C2     | Other course | m2-other     | https://www.example.com/assignment | 20             |

  Scenario: The index page lists all external assignments of the course only
    Given I am logged in as "student1"
    When I am on the "C1" "externalassignment index" page
    Then I should see "First task"
    And I should see "Second task"
    And I should not see "Other course"

  Scenario: The links lead to the activities
    Given I am logged in as "student1"
    And I am on the "C1" "externalassignment index" page
    When I follow "Second task"
    Then I should see "Second task" in the "page-header" "region"
    And I should not see "First task"
