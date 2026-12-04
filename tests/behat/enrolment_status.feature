@local @local_courseinsights
Feature: Filter the dashboard by enrolment status

  Scenario: Select inactive enrolments
    Given I log in as "admin"
    And the following config values are set as admin:
      | license_token | {"expires_at":4102444800} | local_courseinsights |
    And the following "courses" exist:
      | fullname | shortname |
      | Example course | C1 |
    And I visit "/local/courseinsights/index.php"
    When I set the field "Enrolment status" to "Inactive"
    And I press "Apply filters"
    Then I should see "Inactive enrolments"
    And I should see "Account status"
