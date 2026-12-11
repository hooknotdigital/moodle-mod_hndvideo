@mod @mod_hndvideo
Feature: Captions and interactive transcript
  In order to read and search spoken video content
  As a student and a teacher
  I need caption tracks in the player, a searchable transcript, and caption file validation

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
      | activity | name            | course | idnumber | captionfile         |
      | hndvideo | Captioned video | C1     | vid1     | captions-12s.en.vtt |

  @javascript
  Scenario: Student sees caption track and searches the transcript
    When I am on the "Captioned video" "hndvideo activity" page logged in as "student1"
    Then "track[kind='captions'][label='English']" "css_element" should exist
    When I click on ".mod-hndvideo-transcript summary" "css_element"
    Then I should see "Wear your safety gear."
    When I set the field "Search the transcript" to "gear"
    Then I should see "1 line found"
    And I should not see "Welcome to the site walk-through."

  @javascript @_file_upload
  Scenario: Teacher sees an error when uploading a caption file with no cues
    When I am on the "Captioned video" "hndvideo activity" page logged in as "teacher1"
    And I navigate to "Settings" in current page administration
    And I expand all fieldsets
    And I upload "mod/hndvideo/tests/fixtures/no-cues.vtt" file to "Captions" filemanager
    And I press "Save and display"
    Then I should see "No captions found in no-cues.vtt"
