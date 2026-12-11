@mod @mod_hndvideo
Feature: View the Video Progress report, message learners, and reset learner progress
  In order to monitor and support learners watching a video
  As a teacher
  I need to view the report summary, filter learners, export data, message unfinished learners, and reset individual progress

  Background:
    Given the following "courses" exist:
      | shortname | fullname | enablecompletion |
      | C1        | Course 1 | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Alice     | Anderson | student1@example.com |
      | student2 | Bob       | Brown    | student2@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity | name         | course | idnumber | completion | completionpercent |
      | hndvideo | Course video | C1     | vid1     | 2          | 80                |
    And "student1" has watched "12" seconds of video "Course video"

  @javascript
  Scenario: Teacher filters unfinished learners and opens the bulk message modal
    When I am on the "Course video" "hndvideo activity" page logged in as teacher1
    Then I should see "1 of 2 learners have finished."
    When I follow "View report"
    Then I should see "Alice Anderson"
    And I should see "Finished" in the "Alice Anderson" "table_row"
    And I should see "Bob Brown"
    And I should see "Not started" in the "Bob Brown" "table_row"
    When I set the field "Status" to "Not finished"
    And I press "Apply"
    Then I should see "Bob Brown"
    And I should not see "Alice Anderson"
    And "Message learners who have not finished (1)" "button" should be visible
    When I click on "Message learners who have not finished (1)" "button"
    Then I should see "Send message to 1 person"

  Scenario: Teacher sees download selector and resets one learner's progress
    When I am on the "Course video" "hndvideo activity" page logged in as teacher1
    And I follow "View report"
    Then "Download table data as" "select" should exist
    And "Download" "button" should exist
    And I should see "Finished" in the "Alice Anderson" "table_row"
    When I click on "Reset" "link" in the "Alice Anderson" "table_row"
    Then I should see "Reset the progress of Alice Anderson in Course video?"
    When I press "Continue"
    Then I should see "The progress of Alice Anderson was reset."
    And I should see "Not started" in the "Alice Anderson" "table_row"

  Scenario: Students see no report and no class summary
    When I am on the "Course video" "hndvideo activity" page logged in as student1
    Then I should not see "View report"
    And I should not see "learners have finished"
    And "a[href*='/mod/hndvideo/report.php']" "css_element" should not exist
