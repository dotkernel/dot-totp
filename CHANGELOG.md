# Changelog

## 1.2.0 - TBD

### Added

- `Totp::findTimeStep()`, to reject a code that was already used
- Tests with the RFC 6238 vectors

### Changed

- `Totp` throws `InvalidArgumentException` for a period or a number of digits below 1
- `Totp` throws `InvalidArgumentException` for an unknown algorithm, or a digest below 20 bytes
- `Totp::getCode()` throws `InvalidArgumentException` for an empty or unusable secret
- Recovery codes accept lowercase letters and outer spaces
- PHPStan level 8, and PHPUnit fails on notices, warnings, deprecations and risky tests

### Deprecated

- Nothing

### Removed

- Nothing

### Fixed

- **Security:** an empty or unusable secret no longer accepts a code
- **Security:** the documentation requires a limit on attempts for the app method
- `generateSecretBase32()` and `generateRecoveryCodes()` reject a length below 1
- The inline SVG has no XML declaration
- The provisioning URI contains the normalized secret

## 1.1.0 - 2026-12-08

- PHP 8.6 support, PHPUnit 12.5, StructArmed, and new versions of the GitHub Actions

## 1.0.0 - 2026-09-16

- Separate usage pages for the app, email and SMS methods

## 0.5 - 2026-09-10

- Documentation

## 0.4 - 2026-02-05

- Continuous integration
- PHP 8.2 support removed

## 0.3 - 2026-02-03

- Recovery codes

## 0.2 - 2026-02-02

- Unit tests, and the `BASE32_CHARS` constant

## 0.1 - 2026-01-29

- First release
