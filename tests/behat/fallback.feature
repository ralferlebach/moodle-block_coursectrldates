@block @block_coursectrldates @block_coursectrldates_fallback
Feature: The course page survives a failing course dates block
  As a teacher
  I want the course page to stay usable when the course dates cannot be built
  So that a broken optional block never blocks my course

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name             | course | idnumber | duedate         |
      | assign   | Dated assignment | C1     | a1       | ##+2 days##     |
    And the course dates block is added to the "C1" course
    And the Termin-Assistent is disabled in the block config for "C1"

  @javascript
  Scenario: A failing date inventory shows a notice and keeps the course page
    Given the course dates inventory fails for testing
    And I log in as "teacher1"
    When I am on "C1" course homepage
    Then I should see "Course 1" in the "h1" "css_element"
    And I should see "Dated assignment" in the "region-main" "region"
    And I should see "The course dates cannot be shown right now." in the ".block_coursectrldates" "css_element"

  @javascript
  Scenario: A failing calendar keeps the event list
    Given the course dates calendar fails for testing
    And I log in as "teacher1"
    When I am on "C1" course homepage
    Then I should see "Course 1" in the "h1" "css_element"
    And the course dates event list should be visible
    And I should see "Dated assignment" in the ".block_coursectrldates" "css_element"
    And I should see "The calendar cannot be shown right now." in the ".block_coursectrldates" "css_element"
