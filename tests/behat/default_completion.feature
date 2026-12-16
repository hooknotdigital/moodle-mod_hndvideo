@mod @mod_hndvideo @javascript
Feature: Default activity completion keeps the watched percentage
  In order to give every new video the same completion requirement
  As a teacher or a site administrator
  I need the Default activity completion page to save the watched percentage

  Background:
    Given the following "courses" exist:
      | fullname | shortname | enablecompletion | numsections |
      | Course 1 | C1        | 1                | 1           |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |

  Scenario: A course default of 20% is saved and used for a new video
    Given I am on the "Course 1" course page logged in as teacher1
    When I navigate to "Course completion" in current page administration
    And I set the field "Course completion tertiary navigation" to "Default activity completion"
    And I click on "Expand Video Progress" "button"
    And I set the following fields to these values:
      | id_completion_hndvideo_2           | 1  |
      | completionview_hndvideo            | 0  |
      | completionpercentenabled_hndvideo  | 1  |
      | completionpercent_hndvideo         | 20 |
    And I click on "Save changes" "button" in the "[data-region='activitycompletion-hndvideo']" "css_element"
    Then I should see "Changes saved"
    And I navigate to "Course completion" in current page administration
    And I set the field "Course completion tertiary navigation" to "Default activity completion"
    And I click on "Expand Video Progress" "button"
    And the field "completionpercentenabled_hndvideo" matches value "1"
    And the field "completionpercent_hndvideo" matches value "20"
    And I add a "hndvideo" activity to course "Course 1" section "1"
    And I expand all fieldsets
    And the field "Add requirements" matches value "1"
    And the field "completionview" matches value "0"
    And the field "completionpercentenabled" matches value "1"
    And the field "completionpercent" matches value "20"

  Scenario: A site default of 20% is saved and used for a new video
    Given I log in as "admin"
    When I navigate to "Courses > Default settings > Default activity completion" in site administration
    And I click on "Expand Video Progress" "button"
    And I set the following fields to these values:
      | id_completion_hndvideo_2           | 1  |
      | completionview_hndvideo            | 0  |
      | completionpercentenabled_hndvideo  | 1  |
      | completionpercent_hndvideo         | 20 |
    And I click on "Save changes" "button" in the "[data-region='activitycompletion-hndvideo']" "css_element"
    Then I should see "Changes saved"
    And I navigate to "Courses > Default settings > Default activity completion" in site administration
    And I click on "Expand Video Progress" "button"
    And the field "completionpercentenabled_hndvideo" matches value "1"
    And the field "completionpercent_hndvideo" matches value "20"
    And I add a "hndvideo" activity to course "Course 1" section "1"
    And I expand all fieldsets
    And the field "Add requirements" matches value "1"
    And the field "completionpercentenabled" matches value "1"
    And the field "completionpercent" matches value "20"
