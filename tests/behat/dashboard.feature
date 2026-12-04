@local @local_courseinsights
Feature: Course Insights dashboard access and content

  Background:
    Given the following config values are set as admin:
      | license_token | {"expires_at":4102444800} | local_courseinsights |
    And the following "users" exist:
      | username | firstname | lastname | email          |
      | student1 | Student   | One      | s1@example.com |
    And the following "courses" exist:
      | fullname        | shortname   | category |
      | Test course: XS | Web1to1     | 0        |
      | Web Development | Development | 0        |
    And the following "course enrolments" exist:
      | user     | course      | role    |
      | student1 | Web1to1     | student |
      | student1 | Development | student |

  @javascript
  Scenario: Site administrator can access the Course Insights dashboard
    Given I log in as "admin"
    When I visit "/local/courseinsights/index.php"
    Then I should see "Course Insights"

  @javascript
  Scenario: Dashboard shows courses from the site
    Given I log in as "admin"
    When I visit "/local/courseinsights/index.php"
    Then I should see "Web Development"

  @javascript
  Scenario: Site admin can switch to the Site Overview tab
    Given I log in as "admin"
    And I visit "/local/courseinsights/index.php"
    When I follow "Site Overview"
    Then I should see "Course Insights"

  @javascript
  Scenario: Site admin can open a course detail page
    Given I log in as "admin"
    And I visit "/local/courseinsights/index.php"
    When I follow "Detailed Report"
    Then I should not see "Access denied"

  Scenario: Period completions and inactive column are visible
    Given I log in as "admin"
    When I visit "/local/courseinsights/index.php"
    Then I should see "Completed" in the ".ci-course-card" "css_element"
    When I follow "Detailed Report"
    Then I should see "Inactive"

  Scenario: Inactive-only course report hides active students
    Given student "student1" recently accessed course "Web1to1"
    And I log in as "admin"
    When I open the inactive report for course "Web1to1"
    Then I should see "Showing only students inactive"
    And I should not see "Student One"

  Scenario: KPI tiles have labels and values
    Given I log in as "admin"
    When I visit "/local/courseinsights/index.php"
    Then ".ci-kpi" "css_element" should exist
    And I should see "Courses" in the ".ci-kpi-grid" "css_element"
    And I should see "Students" in the ".ci-kpi-grid" "css_element"

  Scenario: Course card shows health label and four key metrics
    Given I log in as "admin"
    When I visit "/local/courseinsights/index.php"
    Then I should see "Enrolled" in the ".ci-course-card:first-child" "css_element"
    And I should see "Active enrolments" in the ".ci-course-card:first-child" "css_element"
    And I should see "Completed" in the ".ci-course-card:first-child" "css_element"
    And I should see "Submissions" in the ".ci-course-card:first-child" "css_element"
    And I should see "·" in the ".ci-course-card:first-child .ci-health-badge" "css_element"
