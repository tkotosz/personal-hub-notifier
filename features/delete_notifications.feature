Feature: Delete notifications
  In order to keep the history to what still matters to me
  As the owner
  I want to delete a notification, or clear the whole history

  Rules:
    - Deleting is for good: no restore.
    - A notification still waiting to go (queued, or held by quiet hours) is never deleted.
    - Clearing the history deletes every notification that ended and leaves the waiting ones.

  Background:
    Given the owner's device "Phone"

  Scenario: A notification that was sent is deleted
    Given matters asked to notify the owner "Dentist tomorrow" with key "dentist"
    And the notifications are delivered
    When the owner deletes the notification "Dentist tomorrow"
    Then the history is empty

  Scenario: A waiting notification is not deleted
    Given matters asked to notify the owner "Dentist tomorrow" with key "dentist"
    When the owner deletes the notification "Dentist tomorrow"
    Then the notification is refused because it has not gone yet
    And the notification "Dentist tomorrow" is queued

  Scenario: Deleting a notification that isn't there
    When the owner deletes a notification that isn't there
    Then the notification is unknown

  Scenario: Clearing the history leaves the waiting ones
    Given matters asked to notify the owner "Dentist tomorrow" with key "dentist"
    And the notifications are delivered
    And matters asked to notify the owner "Car test in a month" with key "car-test"
    When the owner clears the history
    Then 1 notification was deleted
    And the history holds "Car test in a month"
