@mod @mod_hndvideo
Feature: Video chapters for learners and teachers
  In order to navigate a video by topic and see which parts have been watched
  As a student and a teacher
  I need to view chapters, see watched chapter indicators, validate chapter times, and view the chapter report

  Background:
    Given the following "courses" exist:
      | shortname | fullname | enablecompletion |
      | C1        | Course 1 | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Alice     | Anderson | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | name          | course | idnumber | chapters                        |
      | hndvideo | Chapter video | C1     | vid1     | 0:00 Welcome\n0:06 Main part    |

  @javascript
  Scenario: Student sees chapters and watched status updates after watching the first chapter
    When I am on the "Chapter video" "hndvideo activity" page logged in as "student1"
    Then I should see "Chapters"
    And I should see "Welcome"
    And I should see "Main part"
    When "student1" has watched "6" seconds of video "Chapter video"
    And I am on the "Chapter video" "hndvideo activity" page
    Then I should see "watched" in the "Welcome" "button"
    And I should not see "watched" in the "Main part" "button"

  Scenario: Teacher sees chapter validation error past video end and sees chapter counts in report
    When I am on the "Chapter video" "hndvideo activity" page logged in as "teacher1"
    And I navigate to "Settings" in current page administration
    And I set the field "Chapters" to multiline:
      """
      0:00 Welcome
      0:06 Main part
      0:20 Too late
      """
    And I press "Save and display"
    Then I should see "Line 3: 0:20 is after the end of the video (0:12)."
    When "student1" has watched "6" seconds of video "Chapter video"
    And I am on the "Chapter video" "hndvideo activity" page logged in as "teacher1"
    And I follow "View report"
    Then I should see "By chapter"
    And I should see "1 of 1 learner" in the "0:00 Welcome" "table_row"
    And I should see "0 of 1 learner" in the "0:06 Main part" "table_row"
