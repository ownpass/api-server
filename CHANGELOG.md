# Changelog

All notable changes to the OwnPass server are listed here. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.3.0] - 2026-12-27

### Added

- An account can turn website icons off (`websiteIcons`). The server then fetches none for it.
- The iOS app can log in (client id `ios-app`).
- Folders: an account can store one encrypted document with its folders (`/v1/account/folders`).

### Security

- Releases carry a signed build attestation, so you can check that a download was built from this code.
- Changing the e-mail address and setting up two-factor authentication need the password (`currentAuthKey`).
  Web apps older than this release cannot do either.
- The account is mailed when its address, password or two-factor setting changes.

## [0.2.0] - 2026-12-22

### Added

- Website icons: `POST /v1/icons` fetches the icon of a domain from the site itself, without a third party.
  `ICONS=off` turns it off.
- Emergency access: trusted contacts who can read a vault after a waiting period. `EMERGENCY_ACCESS=off` turns it off.

### Changed

- `bin/purge` now sends mail, so give it `MAIL_DSN`, `MAIL_FROM` and `PUBLIC_URL`.

## [0.1.2] - 2026-12-22

### Added

- The command line client (`cli`) can log in.

### Fixed

- `/v1/server` reports the configured `TOMBSTONE_RETENTION_DAYS`.

## [0.1.1] - 2026-12-22

### Fixed

- `/v1/server` reports the release version of the image.

## [0.1.0] - 2026-12-21

### Added

- A complete rewrite of the server: zero-knowledge vault, sharing, device approval by mail, two-step verification
  and recovery keys.
- SQLite, PostgreSQL and MySQL are supported, chosen with `DATABASE_URL`.
- Published as the image `ghcr.io/ownpass/api-server`.

[Unreleased]: https://github.com/ownpass/api-server/compare/v0.3.0...HEAD
[0.3.0]: https://github.com/ownpass/api-server/compare/v0.2.0...v0.3.0
[0.2.0]: https://github.com/ownpass/api-server/compare/v0.1.2...v0.2.0
[0.1.2]: https://github.com/ownpass/api-server/compare/v0.1.1...v0.1.2
[0.1.1]: https://github.com/ownpass/api-server/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/ownpass/api-server/releases/tag/v0.1.0
