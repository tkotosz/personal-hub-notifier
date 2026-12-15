Feature: Request a notification
  In order to tell the owner something while they are away from the admin app
  As a service of the platform
  I want to ask the notifier to notify the owner

  Rules:
    - A request needs a dedupe key (1 to 200 characters) and a title. A link is a path in the
      admin app; the urgency is low, normal or high.
    - A request that breaks a rule is rejected with the reason, and announced as failed.
    - A service's dedupe key is delivered once: a repeat is kept as a duplicate. Another service's
      same key is its own.
    - A title longer than 100 characters and a text longer than 300 are cut, ending with "…".

  Scenario: A request is queued
    When wornways asks to notify the owner "Video ready" with key "video:1"
    Then the notification "Video ready" is queued

  Scenario: A repeated key is a duplicate
    Given wornways asked to notify the owner "Video ready" with key "video:1"
    When wornways asks to notify the owner "Video ready again" with key "video:1"
    Then the request is kept as a duplicate
    And 1 notification is queued

  Scenario: The same key from another service is that service's own
    Given wornways asked to notify the owner "Video ready" with key "k"
    When activities asks to notify the owner "Sync failed" with key "k"
    Then 2 notifications are queued

  Scenario: A request without a title is rejected and announced
    When wornways asks to notify the owner with:
      | dedupeKey | video:2 |
    Then the request is rejected because "title is missing or empty"
    And the failure is announced

  Scenario: A link outside the admin app is rejected
    When wornways asks to notify the owner with:
      | dedupeKey | video:3                 |
      | title     | Video ready             |
      | link      | https://example.com/x   |
    Then the request is rejected because "link is not a path in the admin app (/…, at most 500 characters)"

  Scenario: An unknown urgency is rejected
    When wornways asks to notify the owner with:
      | dedupeKey | video:4     |
      | title     | Video ready |
      | urgency   | urgent      |
    Then the request is rejected because "urgency is not low, normal or high"

  Scenario: A long title is cut
    When wornways asks to notify the owner with a title of 120 characters
    Then the queued title is 100 characters long and ends with "…"

  Scenario: Unknown channels are rejected
    When wornways asks to notify the owner with:
      | dedupeKey | video:5     |
      | title     | Video ready |
      | channels  | pigeon      |
    Then the request is rejected because "channels is not push, email, push-then-email or both"
