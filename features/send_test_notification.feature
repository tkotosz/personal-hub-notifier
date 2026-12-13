Feature: Send a test notification
  In order to know notifications reach my devices
  As the owner
  I want to send myself a test notification

  Rules:
    - A test notification goes to every device, or to the one named; it goes through quiet hours.
    - Each test is new: asking again sends again.

  Scenario: A test goes to every device, even in quiet hours
    Given the owner's devices "Phone" and "Laptop"
    And the time is "2026-12-14 23:30" in Budapest
    When the owner sends a test notification
    And the notifications are delivered
    Then "Test notification" went to "Phone" and "Laptop"

  Scenario: A test to one device
    Given the owner's devices "Phone" and "Laptop"
    When the owner sends a test notification to "Laptop"
    And the notifications are delivered
    Then "Test notification" went to "Laptop"

  Scenario: Asking again sends again
    Given the owner's device "Phone"
    When the owner sends a test notification
    And 1 seconds pass
    And the owner sends a test notification
    And the notifications are delivered
    Then "Test notification" went to "Phone" 2 times

  Scenario: A test to a device that isn't there
    When the owner sends a test notification to a device that isn't there
    Then the device is unknown
