<p align="center">
  <img src="./src/Assets/header-v2.1.1.png" alt="ZKTeco for Laravel: talk to ZKTeco attendance devices from PHP over UDP" width="100%">
</p>

<p align="center">
  <a href="https://packagist.org/packages/jmrashed/zkteco"><img src="https://img.shields.io/packagist/v/jmrashed/zkteco?label=stable" alt="Latest stable version"></a>
  <a href="https://github.com/jmrashed/zkteco/actions/workflows/tests.yml"><img src="https://github.com/jmrashed/zkteco/actions/workflows/tests.yml/badge.svg?branch=main" alt="Test status"></a>
  <img src="https://img.shields.io/packagist/dependency-v/jmrashed/zkteco/php" alt="Required PHP version">
  <a href="LICENSE"><img src="https://img.shields.io/github/license/jmrashed/zkteco" alt="License"></a>
</p>

A PHP library, with Laravel support, for ZKTeco attendance devices (fingerprint, face recognition and RFID). It talks to the device directly from your server over UDP, with no extra desktop software.

📖 **[Read the full documentation](https://jmrashed.github.io/blogs/zkteco-laravel-package-documentation/)**: setup, every main feature, a Laravel sync example and troubleshooting.

## Project statistics

These badges are live, so the numbers update automatically.

| Packagist | GitHub |
|---|---|
| ![Total downloads](https://img.shields.io/packagist/dt/jmrashed/zkteco?label=total%20downloads) | ![Stars](https://img.shields.io/github/stars/jmrashed/zkteco) ![Forks](https://img.shields.io/github/forks/jmrashed/zkteco) |
| ![Monthly downloads](https://img.shields.io/packagist/dm/jmrashed/zkteco?label=monthly%20downloads) | ![Open issues](https://img.shields.io/github/issues/jmrashed/zkteco) ![Closed issues](https://img.shields.io/github/issues-closed/jmrashed/zkteco) |
| ![Daily downloads](https://img.shields.io/packagist/dd/jmrashed/zkteco?label=daily%20downloads) | ![Open pull requests](https://img.shields.io/github/issues-pr/jmrashed/zkteco) ![Closed pull requests](https://img.shields.io/github/issues-pr-closed/jmrashed/zkteco) |

## Contents

- [Full documentation](https://jmrashed.github.io/blogs/zkteco-laravel-package-documentation/)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Quick start](#quick-start)
- [API reference](#api-reference)
- [Enhanced user management](#enhanced-user-management)
- [Advanced device management](#advanced-device-management)
- [Known limitations](#known-limitations)
- [Contributing](#contributing)
- [Security](#security)
- [License](#license)

## Features

- **Attendance:** read, filter by date range or limit, and clear attendance logs
- **Users:** create, update and remove users, and manage user groups
- **Biometrics:** work with fingerprint and face templates
- **Device:** read device information, set the time, restart, and write to the LCD
- **Door and events:** door control and real-time event monitoring

Support varies between device models and firmware. Test against your own device before using it in production.

## Requirements

- PHP 8.1 or later, with the `sockets` extension
- Laravel 11, 12 or 13 if used in Laravel (the core library does not depend on Laravel)
- Network access to the device over UDP (default port `4370`)

> Tests run on PHP 8.1 to 8.5 on Linux.

## Installation

```bash
composer require jmrashed/zkteco
```

If the `sockets` extension is disabled, enable it in `php.ini`:

```ini
extension=sockets
```

Restart PHP or your web server, then check it with `php -m`. The command line and web server can use different `php.ini` files. If a firewall sits between the server and the device, allow UDP traffic on the device port.

Upgrading from 1.x? Read the [CHANGELOG](CHANGELOG.md) first.

## Quick start

```php
use JmrashedZktecoLibZKTeco;

$zk = new ZKTeco('192.168.1.201'); // optional second argument: port (default 4370)

if ($zk->connect()) {
    $zk->disableDevice();

    $attendance = $zk->getAttendance();

    $zk->enableDevice();
    $zk->disconnect();
}
```

## API reference

### 1. Connect to Device
```php
// Connect to the ZKTeco device
// Returns a boolean indicating whether the connection was successful
$connected = $zk->connect();
```
### 2. Disconnect from Device
```php
// Disconnect from the ZKTeco device
// Returns a boolean indicating whether the disconnection was successful
$disconnected = $zk->disconnect();
```
### 3. Enable Device
```php
// Enable the ZKTeco device
// Returns a boolean or mixed value indicating whether the device was enabled
// Note: This method should be called after reading/writing any device information
$enabled = $zk->enableDevice();
```
Note: It's important to call the enableDevice() method after any read or write operation on the device.
### 4. Disable Device
```php
// Disable the ZKTeco device
// Returns a boolean or mixed value indicating whether the device was disabled
// Note: This method should be called before reading or writing any device information
$disabled = $zk->disableDevice();
```

### 5. Device Version
```php
// Get the firmware version of the ZKTeco device
// Returns a boolean or mixed value containing the device version information
$version = $zk->version();
```

### 6. Device OS Version
```php
// Get the operating system version of the ZKTeco device
// Returns a boolean or mixed value containing the device OS version information
$osVersion = $zk->osVersion(); 
```

### 7. Power Off
```php
// Turn off the ZKTeco device
// Returns a boolean or mixed value indicating whether the device shutdown was successful
$shutdown = $zk->shutdown();
```

### 8. Restart
```php
// Restart the ZKTeco device
// Returns a boolean or mixed value indicating whether the device restart was successful
$restart = $zk->restart();
```

### 9. Sleep
```php
// Put the ZKTeco device into sleep mode
// Returns a boolean or mixed value indicating whether the device entered sleep mode
$sleep = $zk->sleep();
```

### 10. Resume
```php
// Resume the ZKTeco device from sleep mode
// Returns a boolean or mixed value indicating whether the device resumed from sleep mode
$resume = $zk->resume();
```

### 11. Voice Test
```php
// Test the voice functionality of the ZKTeco device by saying "Thank you"
// Returns a boolean or mixed value indicating whether the voice test was successful
$voiceTest = $zk->testVoice();
```

### 12. Platform
```php
// Get the platform information of the ZKTeco device
// Returns a boolean or mixed value containing the platform information
$platform = $zk->platform();
```

### 13. Firmware Version
```php
// Get the firmware version of the ZKTeco device
// Returns a boolean or mixed value containing the firmware version information
$fmVersion = $zk->fmVersion();
```

### 14. Work Code
```php
// Get the work code information of the ZKTeco device
// Returns a boolean or mixed value containing the work code information
$workCode = $zk->workCode(); 

```

### 15. Device Name
```php
// Get the name of the ZKTeco device
// Returns a boolean or mixed value containing the device name information
$deviceName = $zk->deviceName(); 

```

### 16. Get Device Time
```php
// Get the current time of the ZKTeco device
// Returns a boolean or mixed value containing the device time information
// Format: "Y-m-d H:i:s"
$deviceTime = $zk->getTime();

```

### 17. Set Device Time
```php
// Set the time of the ZKTeco device
// Parameters:
// - string $t: Time string in format "Y-m-d H:i:s"
// Returns a boolean or mixed value indicating whether the device time was successfully set
$setTimeResult = $zk->setTime($timeString);
```

### 18. Get Users
```php
// Get the list of users stored in the ZKTeco device
// Returns an array containing user information
$users = $zk->getUser();
```

### 19. Set Users
```php
// Set a user in the ZKTeco device
// Parameters:
// - int $uid: Unique ID (max 65535)
// - int|string $userid: ID in DB (max length = 9, only numbers - depends device setting)
// - string $name: User name (max length = 24)
// - int|string $password: Password (max length = 8, only numbers - depends device setting)
// - int $role: User role (default Util::LEVEL_USER)
// - int $cardno: Card number (default 0, max length = 10, only numbers)
// Returns a boolean or mixed value indicating whether the user was successfully set
$setUserResult = $zk->setUser($uid, $userid, $name, $password, $role, $cardno);
```

### 19.1 Update An Existing User

To edit a user's userid, name, password, role, or card number without deleting them first, call `updateUser()` (or `setUser()` — they're the same operation) with their existing `$uid`. The device's set-user command overwrites the record for that `$uid` in place:

```php
// $uid must match the existing user's uid (from getUser()) to update rather than create
$updated = $zk->updateUser($uid, $newUserid, $newName, $newPassword, $role, $cardno);
```

### 20. Clear All Admin
```php
// Remove all admin users from the ZKTeco device
// Returns a boolean or mixed value indicating whether all admin users were successfully removed
$clearedAdmin = $zk->clearAdmin();
```

### 21. Clear All Users
```php
// Remove all users from the ZKTeco device
// Returns a boolean or mixed value indicating whether all users were successfully removed
$clearedUsers = $zk->clearUsers();
```

### 22. Remove A User
```php
// Remove a user from the ZKTeco device by UID
// Parameters:
// - integer $uid: User ID to remove
// Returns a boolean or mixed value indicating whether the user was successfully removed
$removedUser = $zk->removeUser($uid);
```

### 23. Get Attendance Log
```php
// Get the attendance log from the ZKTeco device
// Returns an array containing attendance log information
// Each entry in the array represents a single attendance record with fields: uid, id, state, timestamp, and type
$attendanceLog = $zk->getAttendance();
```

### 23.1 Get Attendance Log With User Details

`getAttendance()` only returns the raw device fields (`uid`, `id`, `state`, `timestamp`, `type`) since that's all the device sends. To also get the matching user's name/userid/role/cardno (and human-readable state/type labels), use `getAttendanceWithUser()`, which fetches the user list once and merges it in:

```php
$attendanceLog = $zk->getAttendanceWithUser();
```

Sample response:
```php
array (
  'uid' => 33,
  'id' => '108',
  'state' => 1,
  'timestamp' => '2024-04-24 18:13:47',
  'type' => 1,
  'user' => [
    'uid' => 33,
    'userid' => '108',
    'name' => 'John Doe',
    'role' => 0,
    'cardno' => '1234567890',
  ],
  'state_name' => 'Fingerprint',
  'type_name' => '1',
)
```

If no matching user is found for a record's `uid`, `user` will be `null`.

### 24. Get Todays Attendance Log

#### 24.1 getTodaysRecords()
```php
// Get the today attendance log from the ZKTeco device
// Returns an array containing attendance log information
// Each entry in the array represents a single attendance record with fields: uid, id, state, timestamp, and type
$attendanceLog = $zk->getTodaysRecords();

```
#### Sample response
```php
  array (
    'uid' => 33,
    'id' => '108',
    'state' => 1,
    'timestamp' => '2024-04-24 18:13:47',
    'type' => 1,
  )
  ```

#### 24.2 Filter Today's Records Manually
  ```php
    public function zkteco()
    {
        $zk = new ZKTeco('192.168.1.201');
        $connected = $zk->connect();
        $attendanceLog = $zk->getAttendance();

        // Get today's date
        $todayDate = date('Y-m-d');

        // Filter attendance records for today
        $todayRecords = [];
        foreach ($attendanceLog as $record) {
            // Extract the date from the timestamp
            $recordDate = substr($record['timestamp'], 0, 10);

            // Check if the date matches today's date
            if ($recordDate === $todayDate) {
                $todayRecords[] = $record;
            }
        }

        // Now $todayRecords contains attendance records for today
        Log::alert($todayRecords); 
    }
```
#### 24.3 Get Latest Attendance with Limit
```php
// Get the 5 latest attendance records
$latestAttendance = $zk->getAttendanceWithLimit(5);
```
Note: the device protocol always transfers the entire attendance log first — this only limits what's returned client-side after that transfer, it doesn't make fetching faster.

#### 24.4 Get Attendance Within A Date/Time Range
```php
// Get attendance records between two dates/times (inclusive)
// Accepts "Y-m-d H:i:s" or "Y-m-d"
$rangeAttendance = $zk->getAttendanceByDateRange('2024-01-01', '2024-01-31 23:59:59');
```
Like the limit above, the device has no server-side time-range query, so this still downloads the full log and filters client-side — it's an ergonomics helper to avoid re-implementing the same date filtering loop in every project, not a way to speed up slow fetches from large logs.

#### 24.4a Sanitized Attendance Log (corrupted-record mitigation)

Some devices (reported for the SpeedFace-V5L, see issues #7 / #12) return attendance records where only the first entry decodes correctly — later entries can contain `uid = 0`, non-printable badge ids, out-of-range state/type values, or garbage timestamps. This is a genuine record-format mismatch (the parsing in this library matches the iClock 680 layout, and some newer devices apparently use a different one) that needs a raw device packet capture to fix properly.

As a best-effort mitigation, `getSanitizedAttendance()` filters out records that fail basic sanity checks:

```php
// Same as getAttendance(), but drops records that are clearly corrupted
$attendanceLog = $zk->getSanitizedAttendance();
```

This is opt-in (not the default `getAttendance()` behavior) so it can't silently drop legitimate records on devices that already parse correctly. If you're affected by this and can share a raw packet capture, please comment on #7 or #12.

### 24.5 Clear Attendance Log
```php
// Clear the attendance log from the ZKTeco device
// Returns a boolean or mixed value indicating whether the attendance log was successfully cleared
$clearedAttendance = $zk->clearAttendance();
```

## Enhanced user management

### 25. Parse Fingerprint Template Data
```php
// Parse raw fingerprint template data into structured format
// Returns array with template metadata and quality score
$parsedTemplate = $zk->parseFingerprintTemplate($rawTemplateData);

// Example response:
// [
//     'valid' => true,
//     'template_size' => 512,
//     'uid' => 123,
//     'finger_id' => 1,
//     'flag' => 1,
//     'template_data' => '...',
//     'quality_score' => 85
// ]
```

### 26. Enroll Fingerprint Template
```php
// Enroll a new fingerprint template for a user
// Parameters: uid, finger_id (0-9), template_data
$enrolled = $zk->enrollFingerprint(123, 1, $templateData);
```

### 27. Get User Face Data
```php
// Retrieve face recognition templates for a user
// Returns array of face templates with quality scores
$faceData = $zk->getFaceData(123);

// Example response:
// [
//     50 => [
//         'template' => '...',
//         'size' => 1024,
//         'quality' => 92
//     ]
// ]
```

### 28. Set User Face Data
```php
// Set face recognition templates for a user
$faceData = [
    50 => ['template' => $faceTemplateData]
];
$result = $zk->setFaceData(123, $faceData);
```

### 29. Enroll Face Template
```php
// Enroll a face recognition template for a user
// Automatically finds available slot
$enrolled = $zk->enrollFaceTemplate(123, $faceTemplateData);
```

### 30. Get User Card Number
```php
// Retrieve the card number for a specific user
$cardNumber = $zk->getUserCardNumber(123);
// Returns: "1234567890" or false if not found
```

### 31. Advanced User Role Management

#### 31.1 Set User Role with Permissions
```php
// Set advanced user role with granular permissions
$permissions = ['attendance', 'reports', 'user_management'];
$result = $zk->setUserRole(123, Util::LEVEL_ADMIN, $permissions);
```

#### 31.2 Get User Role Information
```php
// Get detailed role information for a user
$roleInfo = $zk->getUserRole(123);

// Example response:
// [
//     'role_id' => 14,
//     'role_name' => 'Administrator',
//     'permissions' => ['all_access', 'user_management', 'system_config'],
//     'can_enroll' => true,
//     'can_manage_users' => true,
//     'can_view_logs' => true
// ]
```

#### 31.3 Get Available Roles
```php
// Get all available user roles and their descriptions
$availableRoles = $zk->getAvailableRoles();

// Example response:
// [
//     0 => [
//         'name' => 'User',
//         'description' => 'Standard user with basic access',
//         'permissions' => ['attendance', 'view_own_records']
//     ],
//     14 => [
//         'name' => 'Administrator', 
//         'description' => 'Full administrative access',
//         'permissions' => ['all_access', 'user_management', 'system_config']
//     ]
// ]
```

### 32. Quality Assessment

#### 32.1 Fingerprint Quality
```php
// Get fingerprint template with quality assessment
$fingerprints = $zk->getFingerprint(123);
foreach ($fingerprints as $fingerId => $template) {
    $parsed = $zk->parseFingerprintTemplate($template);
    echo "Finger {$fingerId} quality: {$parsed['quality_score']}%";
}
```

#### 32.2 Face Template Quality
```php
// Get face templates with quality scores
$faceData = $zk->getFaceData(123);
foreach ($faceData as $faceId => $data) {
    echo "Face template {$faceId} quality: {$data['quality']}%";
}
```

## Advanced device management

### 33. Custom LCD Message Display

#### 33.1 Display Custom Message
```php
// Display custom message on LCD screen
// Parameters: message, line (1-4), duration in seconds (0 = permanent)
$result = $zk->displayCustomMessage('Welcome John!', 1, 10);
```

#### 33.2 Display Permanent Message
```php
// Display permanent message (until manually cleared)
$result = $zk->displayCustomMessage('System Maintenance', 2, 0);
```

#### 33.3 Clear LCD Screen
```php
// Clear all LCD content
$result = $zk->clearLCD();
```

### 34. Door Control Functions

#### 34.1 Open Door
```php
// Open door remotely
$result = $zk->openDoor(1); // Door ID 1
```

#### 34.2 Close Door
```php
// Close door remotely
$result = $zk->closeDoor(1);
```

#### 34.3 Lock Door
```php
// Lock door remotely
$result = $zk->lockDoor(1);
```

#### 34.4 Unlock Door
```php
// Unlock door remotely
$result = $zk->unlockDoor(1);
```

#### 34.5 Get Door Status
```php
// Get current door status
$status = $zk->getDoorStatus(1);

// Example response:
// [
//     'door_open' => true,
//     'door_locked' => false,
//     'sensor_active' => true,
//     'alarm_active' => false,
//     'timestamp' => '2024-10-01 15:30:45'
// ]
```

### 35. Time Zone Synchronization

#### 35.1 Sync with Server Timezone
```php
// Sync device time with server's default timezone
$result = $zk->syncTimeZone();
```

#### 35.2 Sync with Custom Timezone
```php
// Sync device time with specific timezone
$result = $zk->syncTimeZone('America/New_York');
$result = $zk->syncTimeZone('Europe/London');
$result = $zk->syncTimeZone('Asia/Tokyo');
```

### 35.3 User Groups

Assign users to a group, and assign up to 3 time zones to a group. **Note:** unlike most methods in this library, this record layout hasn't been verified against a physical device capture — please report back if it doesn't behave as expected for your device.

```php
// Assign user with uid 1 to group 5
$zk->setUserGroup(1, 5);

// Get the group a user is assigned to
$groupId = $zk->getUserGroup(1);

// Assign up to 3 time zone IDs to group 5
$zk->setGroupTimezones(5, [1, 2]);

// Get the time zone IDs assigned to group 5
$timezones = $zk->getGroupTimezones(5);
```

### 36. Real-time Event Monitoring

#### 36.1 Get Real-time Events
```php
// Get real-time events with timeout
$events = $zk->getRealTimeEvents(30); // 30 seconds timeout

// Example response:
// [
//     [
//         'type' => 'attendance',
//         'uid' => 123,
//         'timestamp' => '2024-10-01 15:30:45',
//         'state' => 1,
//         'raw_data' => '...' 
//     ]
// ]
```

#### 36.2 Start Event Monitoring with Callback
```php
// Start monitoring with custom callback
$callback = function($event) {
    echo "Event: {$event['type']} - User: {$event['uid']} - Time: {$event['timestamp']}\n";
    
    // Handle different event types
    switch($event['type']) {
        case 'attendance':
            // Process attendance event
            break;
        case 'door_open':
            // Handle door open event
            break;
        case 'alarm':
            // Handle alarm event
            break;
    }
};

// Start monitoring (runs for 60 seconds)
$zk->startEventMonitoring($callback, 60);
```

#### 36.3 Advanced Event Monitoring
```php
// Get event monitor instance for advanced handling
$monitor = $zk->getEventMonitor();

// Register specific event handlers
$monitor->on('attendance', function($event) {
    echo "Attendance event for user {$event['uid']}\n";
});

$monitor->on('door_open', function($event) {
    echo "Door opened by user {$event['uid']}\n";
});

$monitor->on('alarm', function($event) {
    echo "ALARM: {$event['timestamp']}\n";
    // Send notification, log to database, etc.
});

// Register handler for all events
$monitor->on('*', function($event) {
    // Log all events to database
    logEventToDatabase($event);
});

// Start monitoring
$monitor->start(); // Runs indefinitely

// Stop monitoring
$monitor->stop();
```

#### 36.4 Stop Event Monitoring
```php
// Stop real-time event monitoring
$result = $zk->stopEventMonitoring();
```

### 37. Event Types

The system supports various event types:

- **attendance**: User attendance punch (check-in/out)
- **door_open**: Door opened event
- **door_close**: Door closed event  
- **alarm**: Security alarm triggered
- **user_enroll**: New user enrolled
- **user_delete**: User deleted
- **system_start**: Device started/rebooted
- **system_shutdown**: Device shutdown

### 38. Door Control Constants

```php
// Door action constants
Util::DOOR_ACTION_OPEN    // Open door
Util::DOOR_ACTION_CLOSE   // Close door
Util::DOOR_ACTION_LOCK    // Lock door
Util::DOOR_ACTION_UNLOCK  // Unlock door

// Event type constants
Util::EVENT_TYPE_ATTENDANCE      // Attendance event
Util::EVENT_TYPE_DOOR_OPEN       // Door open event
Util::EVENT_TYPE_DOOR_CLOSE      // Door close event
Util::EVENT_TYPE_ALARM           // Alarm event
Util::EVENT_TYPE_USER_ENROLL     // User enrollment event
Util::EVENT_TYPE_USER_DELETE     // User deletion event
Util::EVENT_TYPE_SYSTEM_START    // System start event
Util::EVENT_TYPE_SYSTEM_SHUTDOWN // System shutdown event
```

### 39. Usage Examples

#### 39.1 Complete Door Management
```php
// Initialize device
$zk = new ZKTeco('192.168.1.201');
$zk->connect();

// Check door status
$status = $zk->getDoorStatus(1);
if ($status['door_locked']) {
    // Unlock door for authorized access
    $zk->unlockDoor(1);
    $zk->displayCustomMessage('Door Unlocked', 1, 5);
}

// Open door
$zk->openDoor(1);

// Wait and close
sleep(10);
$zk->closeDoor(1);
$zk->lockDoor(1);

$zk->disconnect();
```

#### 39.2 Real-time Monitoring System
```php
$zk = new ZKTeco('192.168.1.201');
$zk->connect();

$monitor = $zk->getEventMonitor();

// Set up event handlers
$monitor->on('attendance', function($event) use ($zk) {
    // Log attendance to database
    $user = getUserById($event['uid']);
    logAttendance($user, $event['timestamp'], $event['state']);
    
    // Display welcome message
    $zk->displayCustomMessage("Welcome {$user['name']}!", 1, 3);
});

$monitor->on('alarm', function($event) use ($zk) {
    // Send alert notifications
    sendSecurityAlert($event);
    
    // Display alarm message
    $zk->displayCustomMessage('SECURITY ALERT!', 1, 0);
});

// Start monitoring
$monitor->start();
```

## Known limitations

- The device protocol has no server-side date filter or limit, so the full attendance log is always downloaded.
- Some newer devices, such as the SpeedFace-V5L, can return incorrectly parsed attendance records (issues [#7](https://github.com/jmrashed/zkteco/issues/7) and [#12](https://github.com/jmrashed/zkteco/issues/12)). See `getSanitizedAttendance()`.
- Real-time event monitoring does not work on Windows, because PHP on Windows does not define `MSG_DONTWAIT`.
- The user group record layout has not been verified against a physical device capture.

## Changelog

See the [CHANGELOG](CHANGELOG.md).

## Contributing

See [CONTRIBUTING](CONTRIBUTING.md). Run the tests with `composer test`.

## Security

Please report security issues by email to `jmrashed@gmail.com`, not through the issue tracker.

## License

Released under the [MIT License](LICENSE).
