@mod @mod_hndvideo @javascript
Feature: Watching that is interrupted
  In order to get credit for what I watched
  As a learner
  I need to be told when watching does not count and be taken back to where counting stopped

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity | course | name         | videofile                                   |
      | hndvideo | C1     | Sample video | mod/hndvideo/tests/fixtures/sample-12s.webm |
    And I am on the "Sample video" "hndvideo activity" page logged in as "student1"

  Scenario: The learner is told when watching is not being saved, and what was watched is saved later
    Given requests from the video page fail
    When I play the video until "1" seconds
    And I pause the video
    And I play the video until "2" seconds
    And I pause the video
    And I play the video until "3" seconds
    And I pause the video
    Then I should see "Your watching is not being saved at the moment."
    # Another message on the page leaves this one where it is while saving still fails.
    When I play the video until "4" seconds
    And the video page is hidden
    And the video page is shown again
    Then I should see "The video paused because you left the page."
    And I should see "Your watching is not being saved at the moment."
    When requests from the video page work again
    And I play the video until "5" seconds
    And I pause the video
    Then I should not see "Your watching is not being saved at the moment."
    And I should see "The video paused because you left the page."
    And I should not see "Watched 0%"

  Scenario: Watching is saved when the first call of the visit fails
    Given the player of a video cannot start a session
    And I am on the "Sample video" "hndvideo activity" page
    When I play the video until "3" seconds
    And I pause the video
    Then I should not see "Watched 0%"
    And I should not see "Your watching is not being saved at the moment."

  Scenario: Watching counts when play was pressed before the player was ready
    Given play is pressed "2" seconds before the player of the video is ready
    When I play the video until "5" seconds
    And I pause the video
    Then I should not see "Watched 0%"
    And I should not see "This part did not count"

  Scenario: A move of less than a second ahead does not stop the rest of the video from counting
    When I play the video until "2" seconds
    And I move the video "800" milliseconds ahead
    And I play the video until "5" seconds
    And I pause the video
    And I play the video until "8" seconds
    And I pause the video
    Then I should not see "This part did not count"

  Scenario: Playing while the page is hidden does not count and the learner is told
    When I play the video until "1" seconds
    And the video page is hidden
    And I play the video until "4" seconds
    And the video page is shown again
    Then I should see "The part that played while this page was hidden did not count."

  Scenario: After a refused part the learner is told how to go back and cannot jump past it
    Given "student1" has watched "7" seconds of video "Sample video"
    And I am on the "Sample video" "hndvideo activity" page
    # The page still allows positions up to 0:07, but the server counts from the start again.
    And the progress of "student1" in video "Sample video" is deleted
    When I play the video until "9" seconds
    And I pause the video
    Then I should see "to carry on from where counting stopped."
    When I move the video to "5" seconds
    Then I should see "You can skip ahead only to parts you have watched."

  Scenario: The message about a refused part goes away when watching counts again
    Given "student1" has watched "7" seconds of video "Sample video"
    And I am on the "Sample video" "hndvideo activity" page
    And the progress of "student1" in video "Sample video" is deleted
    And I play the video until "9" seconds
    And I pause the video
    And I should see "This part did not count because skipping ahead is not allowed."
    When I press "Go to the next part you have not watched"
    And I play the video until "2" seconds
    And I pause the video
    Then I should not see "This part did not count"
    And I should not see "Watched 0%"

  Scenario: A part refused as too fast names the button that goes back when the learner may not skip
    Given I play the video until "1" seconds
    And I pause the video
    And no time has passed for "student1" in video "Sample video"
    When I play the video until "5" seconds
    And I pause the video
    Then I should see "Keep the video playing normally."
    And I should see "to carry on from where counting stopped."

  Scenario: A part refused as too fast does not name the button when skipping is allowed
    Given the following "activities" exist:
      | activity | course | name       | videofile                                   | noskip |
      | hndvideo | C1     | Free video | mod/hndvideo/tests/fixtures/sample-12s.webm | 0      |
    And I am on the "Free video" "hndvideo activity" page
    And I play the video until "1" seconds
    And I pause the video
    And no time has passed for "student1" in video "Free video"
    When I play the video until "5" seconds
    And I pause the video
    Then I should see "Keep the video playing normally."
    And I should not see "to carry on from where counting stopped."

  Scenario: The position slider follows the progress bar on right-to-left pages
    Then the position slider of the video controls should run from left to right
