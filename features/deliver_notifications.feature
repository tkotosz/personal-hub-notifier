Feature: Deliver notifications
  In order to see a notification on my phone soon, but not in the night
  As the owner
  I want what services ask for sent to my devices

  Rules:
    - A queued notification goes to every registered device. Accepted by one, it is sent, and
      announced as sent.
    - In quiet hours (22:00 to 07:00 in Budapest by default) a low or normal one waits until they
      end; a high one goes at once.
    - Refused by every device, it is tried again after 10 seconds, 1 minute and 5 minutes, then
      it fails, announced as failed.
    - A device whose subscription is gone is removed; with no device left, the notification ends
      as "no device", announced as failed.
    - One that expires before it can be sent ends as expired.

  Scenario: Sent to every device
    Given the owner's devices "Phone" and "Laptop"
    And wornways asked to notify the owner "Video ready" with key "video:1"
    When the notifications are delivered
    Then "Video ready" went to "Phone" and "Laptop"
    And the notification "Video ready" is sent
    And it is announced as sent

  Scenario: Held through quiet hours, sent when they end
    Given the owner's device "Phone"
    And the time is "2026-12-14 23:30" in Budapest
    And wornways asked to notify the owner "Video ready" with key "video:1"
    When the notifications are delivered
    Then nothing went to any device
    And the notification "Video ready" is held
    When the time is "2026-12-15 07:00" in Budapest
    And the notifications are delivered
    Then "Video ready" went to "Phone"
    And the notification "Video ready" is sent

  Scenario: A high one goes through quiet hours
    Given the owner's device "Phone"
    And the time is "2026-12-14 23:30" in Budapest
    And wornways asked to notify the owner "Garmin key expires" with key "garmin" and urgency "high"
    When the notifications are delivered
    Then "Garmin key expires" went to "Phone"

  Scenario: Refused by every device: tried again three times, then failed
    Given the owner's device "Phone"
    And the push service of "Phone" refuses with "500 Internal Server Error"
    And wornways asked to notify the owner "Video ready" with key "video:1"
    When the notifications are delivered
    Then the notification "Video ready" is queued
    When 10 seconds pass and the notifications are delivered
    And 60 seconds pass and the notifications are delivered
    And 300 seconds pass and the notifications are delivered
    Then "Video ready" went to "Phone" 4 times
    And the notification "Video ready" is failed because "No device accepted it: 500 Internal Server Error"
    And it is announced as failed

  Scenario: A retry is not sent again to a device that accepted it
    Given the owner's devices "Phone" and "Laptop"
    And the push service of "Laptop" refuses with "503 Service Unavailable"
    And wornways asked to notify the owner "Video ready" with key "video:1"
    When the notifications are delivered
    Then the notification "Video ready" is sent
    And "Video ready" went to "Phone" 1 time

  Scenario: A device whose subscription is gone is removed
    Given the owner's devices "Phone" and "Old tablet"
    And the subscription of "Old tablet" is gone
    And wornways asked to notify the owner "Video ready" with key "video:1"
    When the notifications are delivered
    Then the notification "Video ready" is sent
    And the owner's devices are "Phone"

  Scenario: No device to send it to
    Given wornways asked to notify the owner "Video ready" with key "video:1"
    When the notifications are delivered
    Then the notification "Video ready" ended with no device because "No device to send it to"
    And it is announced as failed

  Scenario: Expired before it could be sent
    Given the owner's device "Phone"
    And the time is "2026-12-14 23:30" in Budapest
    And wornways asked to notify the owner "Video ready" with key "video:1", expiring at "2026-12-15T05:00:00Z"
    When the time is "2026-12-15 07:00" in Budapest
    And the notifications are delivered
    Then nothing went to any device
    And the notification "Video ready" is expired because "Expired before it could be sent"

  Scenario: The message carries the group with its source, sticky, silent and the actions
    Given the owner's device "Phone"
    And lunch asked to notify the owner with:
      | dedupeKey | lunch:1                                                                       |
      | title     | Lunch                                                                         |
      | group     | reminder:1                                                                    |
      | sticky    | true                                                                          |
      | silent    | true                                                                          |
      | actions   | [{"title": "Done", "link": "/r/1/done"}, {"title": "Snooze 1h", "link": "/r/1/snooze"}] |
    When the notifications are delivered
    Then the message of "Lunch" to "Phone" carries:
      | group   | "lunch:reminder:1"                                                                      |
      | sticky  | true                                                                                    |
      | silent  | true                                                                                    |
      | actions | [{"title": "Done", "link": "/r/1/done"}, {"title": "Snooze 1h", "link": "/r/1/snooze"}] |

  Scenario: A message without them is as it was
    Given the owner's device "Phone"
    And lunch asked to notify the owner with:
      | dedupeKey | lunch:2 |
      | title     | Lunch   |
      | sticky    | false   |
      | silent    | false   |
      | actions   | []      |
    When the notifications are delivered
    Then the message of "Lunch" to "Phone" carries no "group"
    And the message of "Lunch" to "Phone" carries no "sticky"
    And the message of "Lunch" to "Phone" carries no "silent"
    And the message of "Lunch" to "Phone" carries no "actions"

  Scenario: Each repeat is a notification of its own
    Given the owner's device "Phone"
    And lunch asked to notify the owner with:
      | dedupeKey | lunch:3    |
      | title     | Lunch      |
      | group     | reminder:1 |
      | sticky    | true       |
    And lunch asked to notify the owner with:
      | dedupeKey | lunch:3#2  |
      | title     | Lunch      |
      | group     | reminder:1 |
      | sticky    | true       |
      | silent    | true       |
    When the notifications are delivered
    Then "Lunch" went to "Phone" 2 times
    And 0 notifications are queued
