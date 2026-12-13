Feature: Update the notification settings
  In order to sleep without my phone buzzing
  As the owner
  I want to set my quiet hours

  Rules:
    - Quiet hours are from a start to an end (HH:MM) in a time zone; both ends, or neither (off).
    - Until changed, they are 22:00 to 07:00 in Budapest.

  Scenario: The default
    Then the quiet hours are from "22:00" to "07:00" in "Europe/Budapest"

  Scenario: Quiet hours set
    When the owner sets the quiet hours from "23:00" to "06:30" in "Europe/Budapest"
    Then the quiet hours are from "23:00" to "06:30" in "Europe/Budapest"

  Scenario: Quiet hours turned off
    When the owner turns the quiet hours off
    Then there are no quiet hours

  Scenario: One end only is refused
    When the owner sets the quiet hours from "23:00" to "" in "Europe/Budapest"
    Then the settings are refused because of "quietHoursEnd"

  Scenario: A time zone that isn't one is refused
    When the owner sets the quiet hours from "23:00" to "06:30" in "Budapest"
    Then the settings are refused because of "timeZone"
