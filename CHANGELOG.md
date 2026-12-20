# Changelog

All notable changes to the OwnPass server are listed here, following
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## Unreleased

- A complete rewrite of the server: zero-knowledge vault, sharing, device approval by mail, two-step verification
  and recovery keys.
- SQLite, PostgreSQL and MySQL are supported, chosen with `DATABASE_URL`.
- Published as the image `ghcr.io/ownpass/api-server`.
