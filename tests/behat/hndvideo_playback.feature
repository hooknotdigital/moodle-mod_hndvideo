@mod @mod_hndvideo
Feature: View Video Progress activities and complete by watching percentage
  In order to track learner video progress
  As a learner and teacher
  I need to play uploaded videos, see progress, and trigger percentage completion

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario: Learner views video progress and reaches completion percentage
    Given the following "activities" exist:
      | activity | course | name         | intro                 | videofile                                  | completion | completionpercent |
      | hndvideo | C1     | Sample video | Watch this intro clip | mod/hndvideo/tests/fixtures/sample-12s.mp4 | 2          | 80                |
    When I am on the "Sample video" "hndvideo activity" page logged in as student1
    Then I should see "Watched 0%"
    And I should see "Needed to complete: 80%"
    And the "Watch at least 80% of the video" completion condition of "Sample video" is displayed as "todo"
    When "student1" watches "0" to "5" seconds of video "Sample video"
    And I am on the "Sample video" "hndvideo activity" page logged in as student1
    Then I should see "Starting where you stopped, at 0:05."
    And I should not see "Watched 0%"
    And the "Watch at least 80% of the video" completion condition of "Sample video" is displayed as "todo"
    When "student1" watches "5" to "11" seconds of video "Sample video"
    And I am on the "Sample video" "hndvideo activity" page logged in as student1
    Then I should see "Watched 91%"
    And the "Watch at least 80% of the video" completion condition of "Sample video" is displayed as "done"

  @javascript @_file_upload
  Scenario: A teacher adds a video with a watching rule and a learner sees what is needed
    Given I log in as "teacher1"
    And I add a "hndvideo" activity to course "Course 1" section "1"
    And I set the field "Name" to "Induction video"
    And I upload "mod/hndvideo/tests/fixtures/sample-12s.webm" file to "Video file" filemanager
    And I set the following fields to these values:
      | Add requirements         | 1  |
      | completionpercentenabled | 1  |
      | completionpercent        | 50 |
    And I press "Save and display"
    Then I should not see "The length of this video could not be read"
    And I log out
    When I am on the "Induction video" "hndvideo activity" page logged in as student1
    Then I should see "Watched 0%"
    And I should see "Needed to complete: 50%"
    And "video" "css_element" should exist

  Scenario: Teacher sees notice when video length cannot be read, while learners do not
    Given the following "activities" exist:
      | activity | course | name           | videofile                                    |
      | hndvideo | C1     | Broken video   | mod/hndvideo/tests/fixtures/not-a-video.mp4  |
    When I am on the "Broken video" "hndvideo activity" page logged in as teacher1
    Then I should see "The length of this video could not be read, so watching cannot be tracked."
    When I am on the "Broken video" "hndvideo activity" page logged in as student1
    Then I should not see "The length of this video could not be read"
    And I should not see "Watched 0%"

  @javascript @_file_upload
  Scenario: A teacher sets the minutes rule and a learner completes by active watching time
    Given I log in as "teacher1"
    And I add a "hndvideo" activity to course "Course 1" section "1"
    And I expand all fieldsets
    Then the field "Pause the video when the learner leaves the page" matches value "Yes"
    When I set the field "Name" to "Focus video"
    And I upload "mod/hndvideo/tests/fixtures/sample-12s.webm" file to "Video file" filemanager
    And I set the following fields to these values:
      | Add requirements         | 1 |
      | completionminutesenabled | 1 |
      | completionminutes        | 1 |
    And I press "Save and display"
    Then I should not see "The length of this video could not be read"
    And I log out
    When I am on the "Focus video" "hndvideo activity" page logged in as student1
    Then I should see "Time spent watching: 0 min"
    And I should see "Needed to complete: 1 min"
    And I should not see "Needed to complete: 80%"
    And the "Spend at least 1 min watching" completion condition of "Focus video" is displayed as "todo"
    When the user "student1" has spent "20" seconds watching "Focus video"
    And I reload the page
    Then I should see "Time spent watching: less than 1 min"
    When the user "student1" has spent "60" seconds watching "Focus video"
    And I reload the page
    Then I should see "Time spent watching: 1 min"
    And the "Spend at least 1 min watching" completion condition of "Focus video" is displayed as "done"
    When I am on "Course 1" course homepage
    Then the "Spend at least 1 min watching" completion condition of "Focus video" is displayed as "done"
