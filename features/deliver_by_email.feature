Feature: Deliver notifications by email
  In order to hear about what matters when my phone did not get it
  As the owner
  I want notifications emailed to me from my own Gmail, as the sender asks or as I choose

  Rules:
    - A sender asks for channels: push, email, push-then-email (when it says nothing) or both. The
      owner's choice for a sender wins over what it asks, for what it asks from then on.
    - Email goes from the owner's Gmail to the owner's address (a setting), through the Gmail
      connection granted to the notifier. The subject is the title; the body is the text and the
      link as a full address in the admin app.
    - push-then-email: by push first; by email once no device took it after its retries, or at
      once when there is no device.
    - both: by push and by email in the same round. Delivered by either, the notification is sent.
    - A failing email is tried again after 10 seconds, 1 minute and 5 minutes; an email-only
      notification then goes by push.
    - Without a Gmail connection email is unavailable: it is not tried again, an email-only
      notification goes by push, and the history says why. Without an address email is left out.
    - A notification is emailed once.

  Background:
    Given the owner's email address is "owner@example.org"
    And Gmail is connected for notifications

  Scenario: A device takes it: no email
    Given the owner's device "Phone"
    And wornways asked to notify the owner "Video ready" with key "video:1"
    When the notifications are delivered
    Then "Video ready" went to "Phone"
    And nothing was emailed
    And the notification "Video ready" is sent

  Scenario: No device: emailed at once
    Given bills asked to notify the owner "Bill imported" with key "bill:1"
    When the notifications are delivered
    Then "Bill imported" was emailed to "owner@example.org"
    And the notification "Bill imported" is sent
    And it is announced as sent

  Scenario: Emailed once no device took it after its retries
    Given the owner's device "Phone"
    And the push service of "Phone" refuses with "500 Internal Server Error"
    And wornways asked to notify the owner "Video ready" with key "video:1"
    When the notifications are delivered
    And 10 seconds pass and the notifications are delivered
    And 60 seconds pass and the notifications are delivered
    Then nothing was emailed
    When 300 seconds pass and the notifications are delivered
    Then "Video ready" went to "Phone" 4 times
    And "Video ready" was emailed to "owner@example.org"
    And the notification "Video ready" is sent

  Scenario: Email only
    Given the owner's device "Phone"
    And bills asked to notify the owner "Bill imported" with key "bill:1" by "email"
    When the notifications are delivered
    Then "Bill imported" was emailed to "owner@example.org"
    And nothing went to any device

  Scenario: Both at once
    Given the owner's device "Phone"
    And bills asked to notify the owner "Bill imported" with key "bill:1" by "both"
    When the notifications are delivered
    Then "Bill imported" went to "Phone"
    And "Bill imported" was emailed to "owner@example.org"

  Scenario: The owner's choice for a sender wins
    Given the owner's device "Phone"
    And the owner chose "email" for wornways
    And wornways asked to notify the owner "Video ready" with key "video:1" by "push"
    When the notifications are delivered
    Then "Video ready" was emailed to "owner@example.org"
    And nothing went to any device
    And the notification "Video ready" goes by "email"

  Scenario: Back to what the sender asks
    Given the owner's device "Phone"
    And the owner chose "email" for wornways
    And the owner went back to what wornways asks
    And wornways asked to notify the owner "Video ready" with key "video:1" by "push"
    When the notifications are delivered
    Then "Video ready" went to "Phone"
    And nothing was emailed

  Scenario: The email
    Given matters asked to notify the owner "Renew the insurance" with key "insurance:1", the text "Due on Friday" and the link "/matters/m1"
    When the notifications are delivered
    Then "Renew the insurance" was emailed with the text "Due on Friday" and the link "https://admin.example.org/matters/m1"

  Scenario: The email lists the actions and leaves out group, sticky and silent
    Given lunch asked to notify the owner with:
      | dedupeKey | lunch:1                                                                       |
      | title     | Lunch                                                                         |
      | text      | Eat something                                                                 |
      | link      | /r/1                                                                          |
      | group     | reminder:1                                                                    |
      | sticky    | true                                                                          |
      | silent    | true                                                                          |
      | actions   | [{"title": "Done", "link": "/r/1/done"}, {"title": "Snooze 1h", "link": "/r/1/snooze"}] |
    When the notifications are delivered
    Then "Lunch" was emailed saying:
      """
      Eat something

      https://admin.example.org/r/1

      Done:
      https://admin.example.org/r/1/done

      Snooze 1h:
      https://admin.example.org/r/1/snooze

      — personal hub, from lunch
      """

  Scenario: A failing email is tried again, then an email-only one goes by push
    Given the owner's device "Phone"
    And Gmail refuses emails with "Gmail answered 500"
    And bills asked to notify the owner "Bill imported" with key "bill:1" by "email"
    When the notifications are delivered
    And 10 seconds pass and the notifications are delivered
    And 60 seconds pass and the notifications are delivered
    Then nothing went to any device
    When 300 seconds pass and the notifications are delivered
    Then email was tried 4 times
    And "Bill imported" went to "Phone"
    And the notification "Bill imported" is sent

  Scenario: Without a Gmail connection an email-only one goes by push, and the history says why
    Given Gmail is not granted to the notifier
    And the owner's device "Phone"
    And bills asked to notify the owner "Bill imported" with key "bill:1" by "email"
    When the notifications are delivered
    Then "Bill imported" went to "Phone"
    And the notification "Bill imported" is sent
    And the history of "Bill imported" shows the email as "Email unavailable: not_granted"

  Scenario: Without a connection and no device, it fails with both reasons
    Given Gmail is not granted to the notifier
    And bills asked to notify the owner "Bill imported" with key "bill:1"
    When the notifications are delivered
    Then the notification "Bill imported" is failed because "No device to send it to; Email unavailable: not_granted"
    And email was tried 1 time

  Scenario: Without an address email is left out
    Given the owner has no email address
    And bills asked to notify the owner "Bill imported" with key "bill:1"
    When the notifications are delivered
    Then nothing was emailed
    And the notification "Bill imported" ended with no device because "No device to send it to"

  Scenario: A test email
    When the owner sends a test notification by email
    And the notifications are delivered
    Then "Test notification" was emailed to "owner@example.org"
