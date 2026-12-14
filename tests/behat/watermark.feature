@mod @mod_hndvideo @javascript
Feature: Video watermark overlay and full-screen controls
  In order to tell whose account a screen recording came from
  As a site administrator
  I need the watermark shown over the video, in full screen too

  Background:
    Given the following "courses" exist:
      | shortname | fullname | enablecompletion |
      | C1        | Course 1 | 1                |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Alice     | Anderson | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity | name            | course | idnumber |
      | hndvideo | Watermark video | C1     | vid1     |

  Scenario: Student sees full name watermark and Full screen button when enabled
    Given the following config values are set as admin:
      | watermark     | 1        | mod_hndvideo |
      | watermarktext | fullname | mod_hndvideo |
    When I am on the "Watermark video" "hndvideo activity" page logged in as "student1"
    Then ".mod-hndvideo-video-wrapper .mod-hndvideo-watermark" "css_element" should exist
    And I should see "Alice Anderson" in the ".mod-hndvideo-video-wrapper" "css_element"
    And "Full screen" "button" should exist

  Scenario: Student sees no watermark and no Full screen button when disabled
    Given the following config values are set as admin:
      | watermark | 0 | mod_hndvideo |
    When I am on the "Watermark video" "hndvideo activity" page logged in as "student1"
    Then ".mod-hndvideo-watermark" "css_element" should not exist
    And "Full screen" "button" should not exist

  Scenario: Student sees site name and full name with custom pattern
    Given the following config values are set as admin:
      | watermark       | 1                       | mod_hndvideo |
      | watermarktext   | custom                  | mod_hndvideo |
      | watermarkcustom | {sitename} · {fullname} | mod_hndvideo |
    When I am on the "Watermark video" "hndvideo activity" page logged in as "student1"
    Then I should see "Acceptance test site · Alice Anderson" in the ".mod-hndvideo-watermark" "css_element"
