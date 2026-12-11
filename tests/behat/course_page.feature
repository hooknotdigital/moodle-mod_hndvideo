@mod @mod_hndvideo
Feature: Show video length and watched progress on the course page
  In order to see video length and progress before opening an activity
  As a student and a teacher
  I need the course page to display the video length and watched percentage

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Alice     | Anderson | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name         | videofile                                  |
      | hndvideo | C1     | Course video | mod/hndvideo/tests/fixtures/sample-12s.mp4 |

  Scenario: Learner sees length and watched percentage while teacher with no progress sees only length
    Given "student1" has watched "6" seconds of video "Course video"
    When I log in as "student1"
    And I am on "Course 1" course homepage
    Then I should see "0:12 video · Watched 50%" in the ".mod-hndvideo-cmline" "css_element"
    And I log out
    When I log in as "teacher1"
    And I am on "Course 1" course homepage
    Then I should see "0:12 video" in the ".mod-hndvideo-cmline" "css_element"
    And I should not see "Watched" in the ".mod-hndvideo-cmline" "css_element"
