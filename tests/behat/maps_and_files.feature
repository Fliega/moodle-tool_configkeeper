@tool @tool_configkeeper
Feature: Maps, export files and the command line
  In order to move settings from one site to another
  As an administrator
  I need maps, files with locked secrets, and the same functions on the command line

  @javascript
  Scenario: Make a map with rules, change it and delete it
    Given I am on the "tool_configkeeper > Maps" page logged in as "admin"
    When I set the field "Map name" to "Old & new"
    And I press "Save changes"
    Then I should see "Old & new"
    When I click on "Add rule" "link"
    And I set the following fields to these values:
      | Type         | Replace by pattern |
      | Find         | ~broken(~          |
      | Replace with | new.example.com    |
    And I press "Save changes"
    Then I should see "This is not a valid regular expression"
    When I set the field "Find" to "~old\.example\.com~i"
    And I press "Save changes"
    Then I should see "new.example.com" in the "Replace by pattern" "table_row"
    When I click on "Edit" "link" in the "Replace by pattern" "table_row"
    And I set the field "Treat the value as a secret" to "1"
    And I press "Save changes"
    Then I should not see "new.example.com"
    When I click on "Delete this map" "link"
    Then I should see "Delete the map \"Old & new\" with all its rules?"
    When I press "Cancel"
    Then I should see "Replace by pattern"
    When I click on "Delete this map" "link"
    And I press "Continue"
    Then I should see "There are no maps yet"

  @javascript @_file_upload
  Scenario: Import a file with locked secrets from another site
    Given I am on the "tool_configkeeper > Snapshots" page logged in as "admin"
    When I upload "admin/tool/configkeeper/tests/fixtures/old_site.json" file to "Export file" filemanager
    And I click on "Import" "button"
    Then I should see "Snapshot imported with 3 settings. The file holds locked secrets and no passphrase was given"
    When I click on "Plan restore" "link"
    And I set the field "Map" to "Old to new"
    And I press "Update"
    Then I should see "noreply@new.example.com" in the "noreplyaddress" "table_row"
    And I should see "Secret missing 1"
    And I should not see "old-mail-password"

  Scenario: The whole way on the command line
    Given the following config values are set as admin:
      | smtphosts | mail.staging.example.com |
      | smtppass  | tulip-mail-77            |
    When I run the Config Keeper command "capture --name=Night --environment=staging"
    Then the command should end with code 0 and print "Saved snapshot"
    When I run the Config Keeper command "export --file=[open]"
    Then the command should end with code 0 and print "secrets were left out"
    And the file "open" should not contain "tulip-mail-77"
    When I run the Config Keeper command "export --file=[locked] --passphrase=violet-harbour-58"
    Then the command should end with code 0 and print "secrets are locked"
    And the file "locked" should not contain "tulip-mail-77"
    Given the following config values are set as admin:
      | smtphosts | mail.live.example.com |
      | smtppass  | other                 |
    When I run the Config Keeper command "import --file=[locked] --passphrase=wrong"
    Then the command should end with code 1 and print "Wrong passphrase"
    When I run the Config Keeper command "import --file=[locked] --passphrase=violet-harbour-58 --name=Back"
    Then the command should end with code 0 and print "Imported as snapshot"
    When I run the Config Keeper command "plan"
    Then the command should end with code 0 and print "-> mail.staging.example.com"
    And the command should not print "tulip-mail-77"
    When I run the Config Keeper command "apply"
    Then the command should end with code 0 and print "Run again with --yes"
    And the site setting "smtphosts" should be "mail.live.example.com"
    When I run the Config Keeper command "apply --yes"
    Then the command should end with code 0 and print "0 failed"
    And the site setting "smtphosts" should be "mail.staging.example.com"
    And the site setting "smtppass" should be "tulip-mail-77"
    When I run the Config Keeper command "runs"
    Then the command should end with code 0 and print "Back"

  Scenario: Wrong commands end with a message and change nothing
    When I run the Config Keeper command "plan"
    Then the command should end with code 1 and print "There is no snapshot yet"
    When I run the Config Keeper command "destroy"
    Then the command should end with code 1 and print "Usage:"
    When I run the Config Keeper command "import --file=/does/not/exist.json"
    Then the command should end with code 1 and print "must point to a readable export file"
    When I run the Config Keeper command "export"
    Then the command should end with code 1 and print "--file is required"

  Scenario: Who may look, save and restore
    Given the following "users" exist:
      | username | firstname | lastname |
      | looker   | Lina      | Looker   |
      | student  | Sam       | Student  |
    And the following "roles" exist:
      | name        | shortname | context_system |
      | Site looker | looker    | 1              |
    And the following "permission overrides" exist:
      | capability             | permission | role   | contextlevel | reference |
      | tool/configkeeper:view | Allow      | looker | System       |           |
      | moodle/site:config     | Allow      | looker | System       |           |
    And the following "role assigns" exist:
      | user   | role   | contextlevel | reference |
      | looker | looker | System       |           |
    And a Config Keeper snapshot "Staging" exists
    When I am on the "tool_configkeeper > Snapshots" page logged in as "looker"
    Then I should see "Staging"
    And I should not see "Plan restore"
    And I should not see "Delete" in the "Staging" "table_row"
    And "Save snapshot" "button" should not exist
    When I am on the "Staging" "tool_configkeeper > Snapshot" page
    Then "Download export file" "button" should not exist
    When I am on the "tool_configkeeper > Maps" page
    Then "Save changes" "button" should not exist
    When I log in as "student"
    Then I should not be able to open the "Snapshots" page of Config Keeper
