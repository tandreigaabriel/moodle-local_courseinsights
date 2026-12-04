@local @local_courseinsights
Feature: Hidden courses respect course visibility permissions
  Background:
    Given the following config values are set as admin:
      | license_token | {"expires_at":4102444800} | local_courseinsights |
    And the following "users" exist:
      | username | firstname | lastname | email |
      | manager1 | Manager | One | manager1@example.com |
      | teacher1 | Teacher | One | teacher1@example.com |
      | member1 | Alice | Member | member1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category | visible |
      | Visible course | visiblecourse | 0 | 1 |
      | Hidden course | hiddencourse | 0 | 0 |
    And the following "system role assigns" exist:
      | user | role |
      | manager1 | manager |
    And the following "course enrolments" exist:
      | user | course | role |
      | teacher1 | visiblecourse | editingteacher |
      | member1 | visiblecourse | student |
    And the following "cohorts" exist:
      | name | idnumber |
      | Example Cohort | examplecohort |
    And the following "cohort members" exist:
      | user | cohort |
      | member1 | examplecohort |

  Scenario: Manager sees hidden courses but another course teacher does not
    Given I log in as "manager1"
    When I visit "/local/courseinsights/index.php"
    Then I should see "Hidden course"
    And I should see "Hidden"
    And I log out
    And I log in as "teacher1"
    When I visit "/local/courseinsights/index.php"
    Then I should not see "Hidden course"

  Scenario: Student report retains cohort in the back link
    Given I log in as "admin"
    When I open course "visiblecourse" for cohort "examplecohort"
    And I follow "Alice Member"
    Then the "href" attribute of "Back to course" "link" should contain "cohortid="

  Scenario: Manager opens the hidden course detailed report
    Given I log in as "manager1"
    When I visit "/local/courseinsights/index.php"
    And I click on "//div[contains(@class, 'ci-course-card')][.//h4[normalize-space()='Hidden course']]//a" "xpath_element"
    Then I should see "Hidden course"
    And I should see "Hidden"
