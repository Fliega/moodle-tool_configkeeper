@tool @tool_configkeeper @javascript
Feature: Put the settings of a site back
  In order to keep the settings of this site after an upgrade or a copy of another database
  As an administrator
  I need to save them, see what a restore would change, restore them and undo it

  Background:
    Given the following config values are set as admin:
      | noreplyaddress | noreply@staging.example.com |
      | smtphosts      | mail.staging.example.com    |
      | smtppass       | tulip-mail-77               |

  Scenario: Save a snapshot, restore one of two settings and undo the restore
    Given I log in as "admin"
    And I am on the "tool_configkeeper > Snapshots" page
    And I should see "No snapshots yet"
    When I set the following fields in the "form[action*='index.php']" "css_element" to these values:
      | Environment | staging |
    And I set the field "id_name" to "Before the upgrade"
    And I press "Save snapshot"
    Then I should see "Snapshot saved with"
    And I should see "mail.staging.example.com"
    And I should not see "tulip-mail-77"
    Given the following config values are set as admin:
      | noreplyaddress | noreply@live.example.com |
      | smtphosts      | mail.live.example.com    |
    When I click on "Plan restore" "link"
    Then I should see "Nothing is written until you press the button at the bottom"
    And I should see "mail.live.example.com" in the "smtphosts" "table_row"
    And I should see "mail.staging.example.com" in the "smtphosts" "table_row"
    When I click on "input[aria-label='cfg:core/noreplyaddress']" "css_element"
    And I press "Apply 2 changes"
    Then I should see "Done. 1 settings written, 0 failed"
    And I should see "Written" in the "smtphosts" "table_row"
    And the site setting "smtphosts" should be "mail.staging.example.com"
    And the site setting "noreplyaddress" should be "noreply@live.example.com"
    When I press "Roll this run back"
    Then I should see "Rolled back. 1 settings put back, 0 left alone"
    And "Roll this run back" "button" should not exist
    And the site setting "smtphosts" should be "mail.live.example.com"

  Scenario: A setting changed after the restore is left alone by the rollback
    Given a Config Keeper snapshot "Staging" exists
    And the following config values are set as admin:
      | noreplyaddress | noreply@live.example.com |
      | smtphosts      | mail.live.example.com    |
    When I am on the "Staging" "tool_configkeeper > Plan" page logged in as "admin"
    And I press "Apply 2 changes"
    And the following config values are set as admin:
      | smtphosts | mail.third.example.com |
    And I press "Roll this run back"
    Then I should see "1 settings put back, 1 left alone because they changed since"
    And I should see "Left alone" in the "smtphosts" "table_row"
    And the site setting "smtphosts" should be "mail.third.example.com"
    And the site setting "noreplyaddress" should be "noreply@live.example.com"
    When I am on the "tool_configkeeper > History" page
    Then I should see "Partly rolled back" in the "Staging" "table_row"

  Scenario: A map translates the values while they are restored
    Given a Config Keeper snapshot "Staging" exists
    And a Config Keeper map "Staging to live" exists with rules:
      | type    | find                | replace          |
      | replace | staging.example.com | live.example.com |
    When I am on the "Staging" "tool_configkeeper > Plan" page logged in as "admin"
    Then I should see "Nothing to change"
    When I set the field "Map" to "Staging to live"
    And I press "Update"
    Then I should see "mail.live.example.com" in the "smtphosts" "table_row"
    When I press "Apply 2 changes"
    Then the site setting "smtphosts" should be "mail.live.example.com"

  Scenario: Find a setting in a snapshot and delete the snapshot
    Given a Config Keeper snapshot "Old state" exists
    When I am on the "Old state" "tool_configkeeper > Snapshot" page logged in as "admin"
    And I set the field "q" to "smtphosts"
    And I click on "Search" "button" in the "[role='main']" "css_element"
    Then I should see "mail.staging.example.com"
    And I should not see "noreplyaddress"
    When I set the field "q" to "tulip-mail-77"
    And I click on "Search" "button" in the "[role='main']" "css_element"
    Then I should not see "smtppass"
    When I am on the "tool_configkeeper > Snapshots" page
    And I click on "Delete" "link" in the "Old state" "table_row"
    And I should see "Delete this snapshot?"
    And I press "Cancel"
    Then I should see "Old state"
    When I click on "Delete" "link" in the "Old state" "table_row"
    And I press "Continue"
    Then I should see "No snapshots yet"

  @accessibility
  Scenario: The pages meet the rules for accessibility
    Given a Config Keeper snapshot "Staging" exists
    And a Config Keeper map "Staging to live" exists with rules:
      | type    | find                | replace          |
      | replace | staging.example.com | live.example.com |
    And the following config values are set as admin:
      | smtphosts | mail.live.example.com |
    When I am on the "tool_configkeeper > Snapshots" page logged in as "admin"
    Then the "[role='main']" "css_element" should meet accessibility standards
    When I am on the "Staging" "tool_configkeeper > Snapshot" page
    Then the "[role='main']" "css_element" should meet accessibility standards
    When I am on the "Staging to live" "tool_configkeeper > Map" page
    Then the "[role='main']" "css_element" should meet accessibility standards
    When I am on the "Staging" "tool_configkeeper > Plan" page
    Then the "[role='main']" "css_element" should meet accessibility standards
    When I press "Apply 1 changes"
    Then the "[role='main']" "css_element" should meet accessibility standards
