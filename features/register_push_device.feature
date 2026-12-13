Feature: Register a device for notifications
  In order to get notifications on my phone
  As the owner
  I want the installed admin app on it registered

  Rules:
    - A device is a push subscription (an https endpoint and its keys) and a name of 1 to 60
      characters.
    - Registering the same endpoint again updates the device (its name, its keys): never a second
      device.
    - A device removed gets no more notifications.

  Scenario: A device is registered
    When the owner registers "Phone"
    Then the owner's devices are "Phone"

  Scenario: The same endpoint again updates the device
    Given the owner registered "Phone"
    When the owner registers the same subscription as "My phone"
    Then the owner's devices are "My phone"

  Scenario: A subscription that isn't one is refused
    When the owner registers "Phone" with the endpoint "http://push.example/abc"
    Then the device is refused because of its endpoint
    And the owner has no device

  Scenario: An empty name is refused
    When the owner registers ""
    Then the device is refused because of its name

  Scenario: A device is removed
    Given the owner registered "Phone"
    When the owner removes "Phone"
    Then the owner has no device

  Scenario: Removing a device that isn't there
    When the owner removes a device that isn't there
    Then the device is unknown
