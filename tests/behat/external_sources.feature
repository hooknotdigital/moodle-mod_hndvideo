@mod @mod_hndvideo
Feature: YouTube, Vimeo, and direct video links with watching progress
  In order to track learners watching external videos
  As a teacher
  I need to add a Video Progress activity using an external video link and length

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  @javascript
  Scenario: Teacher adds a YouTube video activity and a student completes it by watching
    When I am on the "Course 1" "Course" page logged in as "teacher1"
    And I add a "hndvideo" activity to course "Course 1" section "1"
    And I expand all fieldsets
    And I set the field "Video source" to "YouTube"
    And I set the field "Name" to "YouTube Lesson"
    And I set the field "Video link" to "https://youtu.be/dQw4w9WgXcQ"
    And I set the field "Length of the video" to "3:33"
    And I set the field "Add requirements" to "1"
    And I set the field "completionpercentenabled" to "1"
    And I set the field "completionpercent" to "50"
    And I press "Save and display"
    And I navigate to "Settings" in current page administration
    Then the field "Video link" matches value "https://www.youtube.com/watch?v=dQw4w9WgXcQ"
    And the field "Length of the video" matches value "3:33"
    When I am on the "YouTube Lesson" "hndvideo activity" page logged in as "student1"
    Then I should see "Watched 0%"
    And I should see "Needed to complete: 50%"
    When "student1" watches "0" to "60" seconds of video "YouTube Lesson"
    And "student1" watches "60" to "107" seconds of video "YouTube Lesson"
    And I reload the page
    Then I should see "Watched 50%"
    And the "Watch at least 50% of the video" completion condition of "YouTube Lesson" is displayed as "done"

  @javascript
  Scenario: Teacher sees a validation error for an invalid YouTube link
    When I am on the "Course 1" "Course" page logged in as "teacher1"
    And I add a "hndvideo" activity to course "Course 1" section "1"
    And I set the field "Video source" to "YouTube"
    And I set the field "Name" to "Invalid YouTube Lesson"
    And I set the field "Video link" to "https://www.youtube.com/channel/abc"
    And I press "Save and display"
    Then I should see "Enter a full link to a video on YouTube."

  @javascript
  Scenario: The length is looked up again when the link changes to another video
    Given the following "activities" exist:
      | activity | course | name        | sourcetype | sourceref                      | durationms |
      | hndvideo | C1     | Link lesson | url        | https://example.com/lesson.mp4 | 120000     |
    When I am on the "Link lesson" "hndvideo activity editing" page logged in as "teacher1"
    Then the field "Length of the video" matches value "2:00"
    # Nothing answers at this address, so the old length is taken out and the teacher is asked for the new one.
    When I set the field "Video link" to "https://127.0.0.1:9/other.mp4"
    And I wait until "The length could not be found. Type it in." "text" exists
    Then the field "Length of the video" matches value ""

  @javascript
  Scenario: The old length cannot be saved with a new link
    Given the following "activities" exist:
      | activity | course | name        | sourcetype | sourceref                      | durationms |
      | hndvideo | C1     | Link lesson | url        | https://example.com/lesson.mp4 | 120000     |
    And I am on the "Link lesson" "hndvideo activity editing" page logged in as "teacher1"
    # No waiting for the length of the new video here.
    When I set the field "Video link" to "https://127.0.0.1:9/other.mp4"
    Then the field "Length of the video" matches value ""
    When I press "Save and display"
    And I am on the "Link lesson" "hndvideo activity editing" page
    Then the field "Video link" matches value "https://127.0.0.1:9/other.mp4"
    And the field "Length of the video" does not match value "2:00"

  @javascript
  Scenario: The old length does not come back with a wrong link and stay for the right one
    Given the following "activities" exist:
      | activity | course | name        | sourcetype | sourceref                      | durationms |
      | hndvideo | C1     | Link lesson | url        | https://example.com/lesson.mp4 | 120000     |
    And I am on the "Link lesson" "hndvideo activity editing" page logged in as "teacher1"
    When I set the field "Video link" to "https://example.com/page.html"
    And I press "Save and display"
    Then I should see "Enter a full https link that ends in .mp4 or .webm."
    And the field "Length of the video" matches value ""
    When I set the field "Video link" to "https://127.0.0.1:9/other.mp4"
    And I wait until "The length could not be found. Type it in." "text" exists
    Then the field "Length of the video" matches value ""
    # The saved link brings its own length back.
    When I set the field "Video link" to "https://example.com/lesson.mp4"
    Then the field "Length of the video" matches value "2:00"

  @javascript
  Scenario: The old length sent with a new link is taken out when the form comes back with an error
    Given the following "activities" exist:
      | activity | course | name        | sourcetype | sourceref                      | durationms |
      | hndvideo | C1     | Link lesson | url        | https://example.com/lesson.mp4 | 120000     |
    And I am on the "Link lesson" "hndvideo activity editing" page logged in as "teacher1"
    And I expand all fieldsets
    And the video link is changed to "https://127.0.0.1:9/other.mp4" without the page noticing
    And I set the field "Chapters" to "No time here"
    When I press "Save and display"
    Then the field "Video link" matches value "https://127.0.0.1:9/other.mp4"
    And the field "Length of the video" matches value ""

  @javascript
  Scenario: A length typed for a new link stays after an error when it is the same as the old one
    Given the following "activities" exist:
      | activity | course | name        | sourcetype | sourceref                      | durationms |
      | hndvideo | C1     | Link lesson | url        | https://example.com/lesson.mp4 | 120000     |
    And I am on the "Link lesson" "hndvideo activity editing" page logged in as "teacher1"
    And I expand all fieldsets
    And I set the field "Video link" to "https://127.0.0.1:9/other.mp4"
    And I set the field "Length of the video" to "2:00"
    And I set the field "Chapters" to "No time here"
    When I press "Save and display"
    Then the field "Video link" matches value "https://127.0.0.1:9/other.mp4"
    And the field "Length of the video" matches value "2:00.0"
    # The same again when the error is still there.
    When I press "Save and display"
    Then the field "Length of the video" matches value "2:00.0"

  @javascript
  Scenario: The length is looked up when the form opens with a link and no length
    Given the following "activities" exist:
      | activity | course | name        | sourcetype | sourceref                     | durationms |
      | hndvideo | C1     | Link lesson | url        | https://127.0.0.1:9/other.mp4 | 0          |
    When I am on the "Link lesson" "hndvideo activity editing" page logged in as "teacher1"
    And I wait until "The length could not be found. Type it in." "text" exists
    Then the field "Length of the video" matches value ""
