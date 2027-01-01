@tool @tool_configkeeper
Feature: Long work on settings with a break, and with a second administrator
  In order to restore settings without surprises
  As an administrator
  I need to come back to the same page after a new login, and to write only what I have seen

  Background:
    Given the following "users" exist:
      | username        | firstname | lastname   |
      | marybrindlewood | Mary      | Brindle    |
    And the following "roles" exist:
      | name   | shortname | context_system |
      | Keeper | keeper    | 1              |
    And the following "permission overrides" exist:
      | capability                | permission | role   | contextlevel | reference |
      | moodle/site:config        | Allow      | keeper | System       |           |
      | tool/configkeeper:view    | Allow      | keeper | System       |           |
      | tool/configkeeper:capture | Allow      | keeper | System       |           |
      | tool/configkeeper:apply   | Allow      | keeper | System       |           |
    And the following "role assigns" exist:
      | user            | role   | contextlevel | reference |
      | marybrindlewood | keeper | System       |           |
    And the following config values are set as admin:
      | noreplyaddress | noreply@staging.example.com |
      | smtphosts      | mail.staging.example.com    |
    And a Config Keeper snapshot "Staging" exists
    And a Config Keeper map "Staging to live" exists with rules:
      | type    | find                | replace          |
      | replace | staging.example.com | live.example.com |
    And the following config values are set as admin:
      | noreplyaddress | noreply@third.example.com |
      | smtphosts      | mail.third.example.com    |

  Scenario Outline: After a long break people log in and are back at the same page, and nothing has changed
    Given I am on the "<name>" "tool_configkeeper > <page>" page logged in as "marybrindlewood"
    And I <before>
    When the session of "marybrindlewood" ends for Config Keeper
    And I press "<button>"
    And I set the field "Username" to "marybrindlewood"
    And I set the field "Password" to "marybrindlewood"
    And I press "Log in"
    Then I should see "<back>"
    And the site setting "smtphosts" should be "mail.third.example.com"

    Examples:
      | name            | page     | before                         | button               | back                             |
      | Staging to live | Map      | follow "Add rule"              | Save changes         | Applies to settings              |
      | Staging to live | Map      | follow "Edit"                  | Save changes         | Edit rule                        |
      | Staging         | Plan     | should see "Will change"       | Apply 2 changes      | Restore plan for Staging         |
      | Staging         | Snapshot | should see "Export this"       | Download export file | Export this snapshot             |

  Scenario: The plan keeps its map after a new login
    Given I am on the "Staging" "tool_configkeeper > Plan" page logged in as "marybrindlewood"
    And I set the field "Map" to "Staging to live"
    And I press "Update"
    When the session of "marybrindlewood" ends for Config Keeper
    And I press "Apply 2 changes"
    And I set the field "Username" to "marybrindlewood"
    And I set the field "Password" to "marybrindlewood"
    And I press "Log in"
    Then the field "Map" matches value "Staging to live"
    And I should see "mail.live.example.com" in the "smtphosts" "table_row"
    When I press "Apply 2 changes"
    Then I should see "Done. 2 settings written, 0 failed"
    And the site setting "smtphosts" should be "mail.live.example.com"

  Scenario: A setting that somebody else changes while the plan is open is not overwritten
    Given I am on the "Staging" "tool_configkeeper > Plan" page logged in as "marybrindlewood"
    And I should see "mail.third.example.com" in the "smtphosts" "table_row"
    When the following config values are set as admin:
      | smtphosts | mail.fourth.example.com |
    And I press "Apply 2 changes"
    Then I should see "Done. 1 settings written, 1 failed"
    And I should see "changed after the plan was shown" in the "smtphosts" "table_row"
    And the site setting "smtphosts" should be "mail.fourth.example.com"
    And the site setting "noreplyaddress" should be "noreply@staging.example.com"
    When I press "Roll this run back"
    Then I should see "Rolled back. 1 settings put back, 0 left alone"
    And the site setting "smtphosts" should be "mail.fourth.example.com"
    And the site setting "noreplyaddress" should be "noreply@third.example.com"

  Scenario: The page names external tools that cannot be told apart
    Given the following "mod_lti > tool types" exist:
      | name    | baseurl                  | state |
      | Library | https://one.example.com/ | 1     |
      | Library | https://two.example.com/ | 1     |
    When I am on the "tool_configkeeper > Snapshots" page logged in as "marybrindlewood"
    And I press "Save snapshot"
    Then I should see "these settings could not be included"
    And I should see "more than one external tool is called \"Library\""
