@mod @mod_hndvideo
Feature: Other activities can wait until a Video Progress activity is complete
  In order to make learners watch a video before they move on
  As a teacher
  I need to restrict another activity until the video's completion rule is met

  Background:
    Given the following "courses" exist:
      | fullname | shortname | format | enablecompletion |
      | Course 1 | C1        | topics | 1                |
    And the following "users" exist:
      | username |
      | teacher1 |
      | student1 |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name            | idnumber | completion | completionpercent |
      | hndvideo | C1     | Safety video    | vid1     | 2          | 80                |
      | page     | C1     | After the video | page1    |            |                   |

  @javascript
  Scenario: A page restricted by the video's completion appears once the learner has watched enough
    Given I am on the "After the video" "page activity editing" page logged in as "teacher1"
    And I expand all fieldsets
    And I click on "Add restriction..." "button"
    And I click on "Activity completion" "button" in the "Add restriction..." "dialogue"
    And I click on ".availability-item .availability-eye img" "css_element"
    And I set the field "Activity or resource" to "Safety video"
    And I press "Save and return to course"
    When I am on the "Course 1" "course" page logged in as "student1"
    Then I should see "Safety video" in the "region-main" "region"
    And I should not see "After the video" in the "region-main" "region"
    And "student1" has watched "12" seconds of video "Safety video"
    When I am on the "Course 1" "course" page logged in as "student1"
    Then I should see "After the video" in the "region-main" "region"
