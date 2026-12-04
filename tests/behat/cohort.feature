@local @local_courseinsights
Feature: Course detail filters metrics to a cohort
  Background:
    Given the following config values are set as admin:
      | license_token | {"expires_at":4102444800} | local_courseinsights |
    And the following "users" exist:
      | username | firstname | lastname | email |
      | member1 | Alice | Member | member1@example.com |
      | member2 | Bob | Member | member2@example.com |
      | outsider1 | Carol | Outsider | outsider1@example.com |
      | outsider2 | Dave | Outsider | outsider2@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Cohort course | cohortcourse | 0 |
    And the following "course enrolments" exist:
      | user | course | role |
      | member1 | cohortcourse | student |
      | member2 | cohortcourse | student |
      | outsider1 | cohortcourse | student |
      | outsider2 | cohortcourse | student |
    And the following "cohorts" exist:
      | name | idnumber |
      | Example Cohort | examplecohort |
    And the following "cohort members" exist:
      | user | cohort |
      | member1 | examplecohort |
      | member2 | examplecohort |

  Scenario: Administrator sees only cohort members in course detail
    Given I log in as "admin"
    When I open course "cohortcourse" for cohort "examplecohort"
    Then I should see "Showing cohort Example Cohort only"
    And I should see "Alice Member"
    And I should see "Bob Member"
    And I should not see "Carol Outsider"
