Feature: Withdraw a group of notifications
  In order not to be nagged by what is settled elsewhere
  As a service of the platform
  I want to withdraw a group of my notifications

  Rules:
    - A withdrawal needs a dedupe key (1 to 200 characters), a group (1 to 200 characters) and a
      title; a text is optional. A wrong one is rejected with the reason. A service's dedupe key is
      withdrawn once: a repeat is kept as a duplicate and changes nothing.
    - What of the service's group still waits (queued, held) is never sent: it ends as withdrawn.
      Another service's group of the same name is its own.
    - The withdrawal is kept as a row of its own. When the group's newest notification was sent by
      push (a device took it), the withdraw message goes to every device at once, quiet hours or
      not, and lives one day. Otherwise nothing is pushed and the withdrawal is sent with no
      delivery: when nothing of the group reached a device (it was not sent, or only emailed),
      or the group was withdrawn after it already.
    - A withdrawal announces nothing.

  Scenario: What waits is withdrawn, queued or held
    Given the owner's devices "Phone" and "Laptop"
    And the time is "2026-12-14 23:30" in Budapest
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    And the notifications are delivered
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:b |
      | title     | Lunch again  |
      | group     | reminder:1   |
    When automations withdraws the group "reminder:1" with key "w1" and the title "Done: Lunch"
    Then the notification "Lunch" is withdrawn
    And the notification "Lunch again" is withdrawn
    And no event is announced about the notification "Lunch"
    And no event is announced about the notification "Lunch again"
    When the notifications are delivered
    Then nothing went to any device

  Scenario: Pushed to every device when the newest was sent by push
    Given the owner's devices "Phone" and "Laptop"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    And the notifications are delivered
    When automations withdraws the group "reminder:1" with key "w1", the title "Done: Lunch" and the text "Snoozed until 13:00"
    Then the withdrawal "Done: Lunch" is queued
    When the notifications are delivered
    Then "Done: Lunch" went to "Phone" and "Laptop"
    And the message of "Done: Lunch" to "Phone" carries:
      | kind  | "withdraw"               |
      | group | "automations:reminder:1" |
      | text  | "Snoozed until 13:00"    |
    And the withdraw message lives 86400 seconds
    And the withdrawal "Done: Lunch" is sent
    And no event is announced about the withdrawal "Done: Lunch"

  Scenario: The withdraw message has no text when none was given
    Given the owner's devices "Phone" and "Laptop"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    And the notifications are delivered
    When automations withdraws the group "reminder:1" with key "w1" and the title "Done: Lunch"
    And the notifications are delivered
    Then the message of "Done: Lunch" to "Phone" carries no "text"

  Scenario: Quiet hours do not hold the withdraw message
    Given the owner's devices "Phone" and "Laptop"
    And the time is "2026-12-14 23:30" in Budapest
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
      | urgency   | high         |
    And the notifications are delivered
    When automations withdraws the group "reminder:1" with key "w1" and the title "Done: Lunch"
    And the notifications are delivered
    Then "Done: Lunch" went to "Phone" and "Laptop"

  Scenario: A withdraw message refused by every device is tried again, as a notification is
    Given the owner's devices "Phone" and "Laptop"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    And the notifications are delivered
    And the push service of "Phone" refuses with "500 Internal Server Error"
    And the push service of "Laptop" refuses with "500 Internal Server Error"
    And automations withdrew the group "reminder:1" with key "w1" and the title "Done: Lunch"
    When the notifications are delivered
    And 10 seconds pass and the notifications are delivered
    And 60 seconds pass and the notifications are delivered
    And 300 seconds pass and the notifications are delivered
    Then "Done: Lunch" went to "Phone" 4 times
    And the withdrawal "Done: Lunch" is failed

  Scenario: Nothing is pushed when the newest was not sent
    Given automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    And the notifications are delivered
    And the owner registered "Phone"
    When automations withdraws the group "reminder:1" with key "w1" and the title "Done: Lunch"
    Then the withdrawal "Done: Lunch" is sent with no delivery
    When the notifications are delivered
    Then nothing went to any device

  Scenario: Nothing is pushed when the newest was only emailed
    Given the owner's device "Phone"
    And the owner's email address is "owner@example.org"
    And Gmail is connected for notifications
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
      | channels  | email        |
    And the notifications are delivered
    When automations withdraws the group "reminder:1" with key "w1" and the title "Done: Lunch"
    Then the withdrawal "Done: Lunch" is sent with no delivery
    And nothing went to any device

  Scenario: Nothing is pushed twice
    Given the owner's devices "Phone" and "Laptop"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    And the notifications are delivered
    And automations withdrew the group "reminder:1" with key "w1" and the title "Done: Lunch"
    And the notifications are delivered
    When automations withdraws the group "reminder:1" with key "w2" and the title "Done again"
    Then the withdrawal "Done again" is sent with no delivery

  Scenario: A group asked for again after a withdrawal is pushed again when withdrawn again
    Given the owner's devices "Phone" and "Laptop"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    And the notifications are delivered
    And automations withdrew the group "reminder:1" with key "w1" and the title "Done: Lunch"
    And the notifications are delivered
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:b |
      | title     | Lunch again  |
      | group     | reminder:1   |
    And the notifications are delivered
    When automations withdraws the group "reminder:1" with key "w2" and the title "Done again"
    Then the withdrawal "Done again" is queued

  Scenario: An older one is still shown: a newer one that is queued is withdrawn and the withdraw message goes
    Given the owner's devices "Phone" and "Laptop"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    And the notifications are delivered
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:b |
      | title     | Lunch again  |
      | group     | reminder:1   |
    When automations withdraws the group "reminder:1" with key "w1" and the title "Done: Lunch"
    Then the notification "Lunch again" is withdrawn
    And the withdrawal "Done: Lunch" is queued
    When the notifications are delivered
    Then "Done: Lunch" went to "Phone" and "Laptop"

  Scenario: An older one is still shown: a newer one that failed on every device does not change that
    Given the owner's devices "Phone" and "Laptop"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    And the notifications are delivered
    And the push service of "Phone" refuses with "500 Internal Server Error"
    And the push service of "Laptop" refuses with "500 Internal Server Error"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:b |
      | title     | Lunch again  |
      | group     | reminder:1   |
    And the notifications are delivered
    And 10 seconds pass and the notifications are delivered
    And 60 seconds pass and the notifications are delivered
    And 300 seconds pass and the notifications are delivered
    And the notification "Lunch again" is failed
    When automations withdraws the group "reminder:1" with key "w1" and the title "Done: Lunch"
    Then the withdrawal "Done: Lunch" is queued

  Scenario: Withdrawn, then a newer one never delivered: not pushed again
    Given the owner's devices "Phone" and "Laptop"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    And the notifications are delivered
    And automations withdrew the group "reminder:1" with key "w1" and the title "Done: Lunch"
    And the notifications are delivered
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:b |
      | title     | Lunch again  |
      | group     | reminder:1   |
    When automations withdraws the group "reminder:1" with key "w2" and the title "Done again"
    Then the notification "Lunch again" is withdrawn
    And the withdrawal "Done again" is sent with no delivery

  Scenario: Nothing is pushed for a group nothing was sent in
    Given the owner's devices "Phone" and "Laptop"
    When automations withdraws the group "reminder:1" with key "w1" and the title "Done: Lunch"
    Then the withdrawal "Done: Lunch" is sent with no delivery

  Scenario: Another service's group of the same name is its own
    Given the owner's devices "Phone" and "Laptop"
    And wornways asked to notify the owner with:
      | dedupeKey | v:1        |
      | title     | Video      |
      | group     | reminder:1 |
    When automations withdraws the group "reminder:1" with key "w1" and the title "Done: Lunch"
    Then the notification "Video" is queued
    And the withdrawal "Done: Lunch" is sent with no delivery
    When the notifications are delivered
    Then "Video" went to "Phone" and "Laptop"
    When automations withdraws the group "reminder:1" with key "w2" and the title "Done again"
    Then the withdrawal "Done again" is sent with no delivery

  Scenario: A repeated key is a duplicate and withdraws nothing
    Given the owner's devices "Phone" and "Laptop"
    And automations withdrew the group "reminder:1" with key "w1" and the title "Done: Lunch"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:b |
      | title     | Lunch again  |
      | group     | reminder:1   |
    When automations withdraws the group "reminder:1" with key "w1" and the title "Done: Lunch"
    Then the withdrawal is kept as a duplicate
    And the notification "Lunch again" is queued

  Scenario: A request and a withdrawal may have the same key
    Given the owner's devices "Phone" and "Laptop"
    And automations asked to notify the owner with:
      | dedupeKey | same       |
      | title     | Lunch      |
      | group     | reminder:1 |
    When automations withdraws the group "reminder:1" with key "same" and the title "Done: Lunch"
    Then the notification "Lunch" is withdrawn

  Scenario: A withdrawal without a group is rejected, and withdraws nothing
    Given the owner's devices "Phone" and "Laptop"
    And automations asked to notify the owner with:
      | dedupeKey | reminder:1:a |
      | title     | Lunch        |
      | group     | reminder:1   |
    When automations withdraws with:
      | dedupeKey | w1          |
      | title     | Done: Lunch |
    Then the withdrawal is rejected because "group is missing, empty or longer than 200 characters"
    And the notification "Lunch" is queued
    And no event is announced about the withdrawal

  Scenario: A withdrawal without a dedupe key is rejected
    Given the owner's devices "Phone" and "Laptop"
    When automations withdraws with:
      | group | reminder:1  |
      | title | Done: Lunch |
    Then the withdrawal is rejected because "dedupeKey is missing, empty or longer than 200 characters"
