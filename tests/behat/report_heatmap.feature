@mod @mod_hndvideo
Feature: View the class heatmap, drop-off point, and rewatch hotspots on the report
  In order to see where learners watch and rewatch a video
  As a teacher
  I need to view the Where learners watch section on the Video Progress report

  Background:
    Given the following "courses" exist:
      | shortname | fullname |
      | C1        | Course 1 |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Alice     | Anderson | student1@example.com |
      | student2 | Bob       | Brown    | student2@example.com |
      | student3 | Cara      | Clark    | student3@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
    And the following "activities" exist:
      | activity | name         | course | idnumber | durationms |
      | hndvideo | Course video | C1     | vid1     | 100000     |

  Scenario: Teacher sees the minimum learners notice when fewer than three learners have started
    Given "student1" watches "0" to "60" seconds of video "Course video"
    And "student2" watches "0" to "60" seconds of video "Course video"
    When I am on the "Course video" "hndvideo activity" page logged in as teacher1
    And I follow "View report"
    Then I should see "Where learners watch"
    And I should see "Based on every learner in the selected group who has started the video."
    And I should see "This appears once 3 learners have started the video."

  @javascript
  Scenario: Teacher sees the heatmap chart and rewatch hotspot when three learners have started
    Given "student1" watches "0" to "60" seconds of video "Course video"
    And "student1" watches "20" to "40" seconds of video "Course video"
    And "student2" watches "0" to "60" seconds of video "Course video"
    And "student2" watches "20" to "40" seconds of video "Course video"
    And "student3" watches "0" to "60" seconds of video "Course video"
    When I am on the "Course video" "hndvideo activity" page logged in as teacher1
    And I follow "View report"
    Then I should see "Where learners watch"
    And I should see "0:20 to 0:40 was watched more than once by up to 2 of 3 learners."
    # Core's toggle is a link on Moodle 4.5 and a button from MDL-66352 on, so it is found by what both have.
    When I click on ".chart-table-expand [aria-controls]" "css_element"
    Then I should see "Learners who watched it more than once"
