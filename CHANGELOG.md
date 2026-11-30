# Change log
All notable changes to `jmrashed/zkteco` will be documented in this file

## Version 2.2.0 at 1 December 2026
### What's Changed
#### ✨ New Features
- **NEW**: Comm Key authentication
- **NEW**: TCP transport and `auto` mode (UDP stays the default)
- **NEW**: Configurable timeout, `setTimeout()`, `connectWithRetry()`, `isConnected()`, `getActiveProtocol()`, `ping()`
- **NEW**: `getDeviceOption()`, `setDeviceOption()`, `refreshData()`, `startEnroll()`, `startVerify()`, `cancelCapture()`, `unlockDoorFor()`, voice index for `testVoice()`
- **NEW**: `pushUsers()`, `getAttendanceSince()`
- **NEW**: `postAttendance()` / `postUsers()` HTTP sync with batches and a saved position
- **NEW**: Signed webhooks and local event listeners (`WebhookDispatcher`)
- **NEW**: ADMS / iClock push endpoint (`AdmsServer`) with a serial number allow list
- **NEW**: Laravel auto-discovery, `config/zkteco.php`, `ZKTeco` facade
- **NEW**: Labels for Break-out, Break-in, Face, Palm, Enroller and Manager

#### 🐛 Bug Fixes
- **FIXED**: Real-time event monitoring works on Windows (it no longer uses `MSG_DONTWAIT`)
- **FIXED**: Real-time packets are now read as protocol events and acknowledged. The earlier parser read the event type from the wrong place.
- **FIXED**: `connect()` could treat a reply left from an earlier session as success
- **FIXED**: The README quick start had a broken `use` line

#### ⚠️ Upgrade notes
- Real-time events: `uid` is now the numeric badge ID (or 0). New keys `id` and `punch`. `state` is the verification method. `door_close`, `user_delete`, `system_start` and `system_shutdown` are no longer reported.
- Returning `false` from a monitoring callback now stops monitoring. Monitoring also unregisters from the device when it ends.
- `setUser()` accepts a `userid` of up to 24 characters (before: 9). The record sent to the device has the same layout.
- `Util::getAttState()`, `getAttType()` and `getUserRole()` return labels for the new values instead of "Unknown" / "Undefined".
- Laravel now discovers the service provider automatically. If you registered it by hand, you can remove that line.

#### 🧪 Testing
- New tests use a simulated device over real UDP and TCP sockets. The new device features have not been verified on physical hardware.

## Version 2.1.1 at 29 November 2026
### What's Changed
#### 🐛 Bug Fixes
- **FIXED**: Card numbers with an odd number of hexadecimal digits were written incorrectly by `setUser()` / `updateUser()`, for example `1016618` was stored as `33578` (#29, thanks @ChandanShakya)
- **FIXED**: `getUser()` no longer returns `cardno` with a trailing space, which made `setUser()` reject it and broke `setUserRole()` (#29)
- **FIXED**: Event monitoring now polls in 1-second slices so that its timeout is followed more closely

#### ⚠️ Upgrade note
- `cardno` from `getUser()` is now a 10-character zero-padded string without a trailing space. Update any code that compares the old format. Check card numbers written with earlier versions.

#### 🔧 Maintenance
- Tests now run on PHP 8.1 to 8.5; PHPUnit 11/12 and PHPStan 2 are allowed for development
- Removed the unused `orchestra/testbench` development dependency and fixed outdated tests

#### 📚 Documentation
- New README, header image and [full documentation](https://jmrashed.github.io/blogs/zkteco-laravel-package-documentation/)

#### Known issue
- Real-time event monitoring fails on Windows because `MSG_DONTWAIT` is not defined there

## Version 2.1.0 at 25 July 2026
### What's Changed
#### 🐛 Bug Fixes
- **FIXED**: `getTodaysRecords()` threw a fatal error when called as documented (`$zk->getTodaysRecords()`) due to a static/instance method mismatch (#3)
- **FIXED**: `setFingerprint()` / `enrollFingerprint()` failed on real fingerprint templates because the library sent the whole template in a single UDP packet instead of using the device's chunked `CMD_PREPARE_DATA`/`CMD_DATA` buffer protocol (#6, #11)
- **FIXED**: `getAttendanceWithLimit($limit)` silently ignored the `$limit` argument and always returned the full log (#5)
- **FIXED**: `unpack(): Type H: not enough input` warnings/errors when a socket response was short or empty, e.g. after a failed `connect()` (#2)

#### ✨ New Features
- **NEW**: `updateUser()` for editing an existing user's userid/name/password/role/cardno in place, without deleting and recreating them (#14)
- **NEW**: User group management — `setUserGroup()`, `getUserGroup()`, `setGroupTimezones()`, `getGroupTimezones()` (#15)
- **NEW**: `getAttendanceByDateRange($start, $end)` for client-side date/time range filtering of attendance logs (#5)
- **NEW**: `getSanitizedAttendance()` — opt-in filtering of attendance records that fail basic sanity checks, mitigating corrupted entries reported on some devices (#7, #12)

#### 📚 Documentation
- **DOCUMENTED**: `getAttendanceWithUser()`, which merges attendance logs with the matching user's name/role/cardno (#13)
- **DOCUMENTED**: user update flow, user group usage, attendance limit/range/sanitization helpers, and known device-specific parsing caveats

## Version 2.0.0 at 3 April 2026
### What's Changed
#### 🚀 Major Architecture Refactor (Breaking Changes)
- **REFACTORED**: Complete architectural overhaul with dependency injection and focused facades
- **BREAKING**: Replaced monolithic ZKTeco class with specialized facades (Users, Attendance, Biometrics, Device, Security, Time)
- **BREAKING**: Introduced exception-based error handling instead of mixed return types
- **BREAKING**: Added comprehensive input validation and type safety

#### ✨ New Features
- **NEW**: Real-time event monitoring with callback system
- **NEW**: Door control functions (open, close, lock, unlock) with status monitoring
- **NEW**: Custom LCD message display with duration control
- **NEW**: Time zone synchronization
- **NEW**: Advanced user role management with granular permissions
- **NEW**: Batch operations support for improved performance
- **NEW**: Connection pooling and retry mechanisms

#### 🔧 Technical Improvements
- **IMPROVED**: Exception-based error handling with custom exception classes
- **IMPROVED**: Comprehensive input validation and security hardening
- **IMPROVED**: Type hints and return types throughout the codebase
- **IMPROVED**: Code duplication elimination with shared base classes
- **IMPROVED**: Performance optimizations with connection resilience
- **IMPROVED**: Better separation of concerns and SOLID principles compliance

#### 🧪 Quality Assurance
- **ADDED**: Comprehensive test suite with 80%+ coverage
- **ADDED**: Integration tests with Docker-based testing environment
- **ADDED**: CI/CD pipeline with automated quality checks
- **ADDED**: Performance benchmarks and security auditing

#### 📚 Documentation
- **UPDATED**: Complete API documentation with PHPDoc
- **UPDATED**: README with API reference and usage examples
- **ADDED**: Troubleshooting guide and performance tuning tips

#### 🔒 Security Enhancements
- **SECURITY**: Input validation to prevent injection attacks
- **SECURITY**: Secure defaults and configuration validation
- **SECURITY**: Audit logging for security events

## Version 1.3.3 at 3 April 2026
### What's Changed
#### Dependency Updates
- **UPGRADED**: orchestra/testbench from ^7.0 to ^9.0 for Laravel 11 compatibility
- **UPGRADED**: Updated all dependencies to latest stable versions
- **SECURITY**: Resolved security advisories in Laravel framework dependencies

#### Bug Fixes
- **FIXED**: Fingerprint template data handling to avoid double header issues during enrollment

#### Improvements
- **IMPROVED**: Compatibility with PHP 8.3
- **IMPROVED**: Better composer dependency resolution

## Version 1.3.2 at 31 March 2026
### What's Changed
- **FIXED**: Minor release fixes and improvements

## Version 1.3.1 at 31 March 2026
### What's Changed
- **FIXED**: Minor release fixes and improvements

## Version 1.3.0 at 5 October 2025
### What's Changed
#### Bug Fixes
- **FIXED**: enrollFingerprint method now properly handles raw template data from getFingerprint()
- **FIXED**: Resolved "unpack(): Type H: not enough input" error when transferring fingerprint templates between devices
- **FIXED**: Template data corruption issue caused by double header addition
- **IMPROVED**: Enhanced template data validation and header detection
- **IMPROVED**: Better error handling for fingerprint enrollment operations

#### Technical Improvements
- Enhanced Fingerprint::enroll() method with intelligent header detection
- Added validation for existing template headers before processing
- Improved compatibility for transferring templates between different ZKTeco devices
- Better handling of both raw and parsed fingerprint template data

## Version 1.2.0 at 1 October 2025
### What's Changed
#### Advanced Device Management Features
- **NEW**: Real-time Event Monitoring - Monitor device events like attendance punches, door events, and system alerts
- **NEW**: Door Control Functions - Remotely open, close, lock, and unlock doors with status monitoring
- **NEW**: Custom LCD Message Display - Send custom formatted messages to device LCD screen with duration control
- **NEW**: Time Zone Synchronization - Automatically sync device time with server timezone
- **NEW**: Event Handler System - Advanced event handling with callback registration and filtering
- **NEW**: Door Status Monitoring - Real-time door status including lock state, sensor status, and alarms
- **NEW**: Event Monitor Class - Dedicated class for managing real-time event subscriptions
- **IMPROVED**: Enhanced device communication with better error handling
- **ADDED**: Comprehensive test suite for device management features

#### Technical Improvements
- Enhanced Device helper class with advanced control functions
- Added EventMonitor helper class for event management
- New constants for door actions and event types
- Improved real-time communication protocols
- Enhanced LCD message formatting and duration control
- Production-ready event polling and parsing

## Version 1.1.0 at 1 October 2025
### What's Changed
#### Enhanced User Management Features
- **NEW**: Parse and Set Fingerprint Data - Enhanced fingerprint template parsing with quality assessment
- **NEW**: Get/Set User Face Data - Complete face recognition template management
- **NEW**: Retrieve User Card Number - Dedicated method to fetch user card numbers
- **NEW**: Advanced User Role Management - Granular role control with permission system
- **NEW**: Fingerprint Template Enrollment - Production-ready fingerprint enrollment system
- **NEW**: Face Template Enrollment - Face recognition template enrollment capabilities
- **NEW**: Quality Score Calculation - Template quality assessment for both fingerprint and face data
- **NEW**: Role Permission System - Comprehensive permission management for different user roles
- **IMPROVED**: Enhanced error handling and validation
- **ADDED**: Comprehensive test suite for all new features
- **ADDED**: PHPUnit configuration for automated testing

#### Technical Improvements
- Enhanced Fingerprint helper class with template parsing and enrollment
- Enhanced Face helper class with complete template management
- Enhanced User helper class with advanced role and card management
- Added quality assessment algorithms for biometric templates
- Improved code documentation and type hints
- Production-ready error handling and validation

## Version 1.0.0 at 22 April 2024
### What's Changed
- Initial Release V1.0.0

